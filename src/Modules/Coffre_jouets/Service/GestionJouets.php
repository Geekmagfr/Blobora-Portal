<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Service;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\ListeDepot;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Coffre_jouets\Domain\CodePublic;
use Blobora\Modules\Coffre_jouets\Domain\DateObtention;
use Blobora\Modules\Coffre_jouets\Domain\FicheACompleter;
use Blobora\Modules\Coffre_jouets\Domain\Montant;
use Blobora\Modules\Coffre_jouets\Domain\Repartition;
use Blobora\Modules\Coffre_jouets\Domain\StatutJouet;
use Blobora\Modules\Coffre_jouets\Domain\TypeSortie;
use Blobora\Modules\Coffre_jouets\Infrastructure\CoffreDepot;
use Blobora\Modules\Coffre_jouets\Infrastructure\JouetDepot;
use Blobora\Modules\Coffre_jouets\Infrastructure\MouvementDepot;

/**
 * Jouets (SPECIFICATION §4.2) : création rapide, fiche, proches et parts, transfert,
 * sortie et annulation, corbeille. Chaque écriture produit sa ligne de journal dans sa
 * transaction ; le journal ne garde que l'identifiant des proches (`T-12`, ADR 0016).
 */
final class GestionJouets
{
    public const TYPE = 'coffre_jouets.jouet';

    /** Types de photos du noyau : photos du jouet, visuels de référence, images de notice. */
    public const TYPE_VISUEL = 'coffre_jouets.visuel';

    public const TYPE_NOTICE = 'coffre_jouets.notice';

    public const NATURES = ['photo' => self::TYPE, 'visuel' => self::TYPE_VISUEL, 'notice' => self::TYPE_NOTICE];

    public const MEDIAS_MAX = 20;

    public const PHOTOS_CREATION_MAX = 10;

    public const NOM_MAX = 150;

    public const NOTES_MAX = 5000;

    public const COMMENTAIRE_MAX = 500;

    public const SELECTION_MAX = 100;

    /** Listes de valeurs du module : champ => code de la liste du noyau. */
    public const LISTES = ['categorie_id' => 'coffre_jouets.categorie', 'etat_id' => 'coffre_jouets.etat', 'occasion_id' => 'coffre_jouets.occasion'];

    public const LISTE_MOTIFS = 'coffre_jouets.motif_sortie';

    public function __construct(
        private readonly JouetDepot $jouets,
        private readonly CoffreDepot $coffres,
        private readonly MouvementDepot $mouvements,
        private readonly ListeDepot $listes,
        private readonly Proches $proches,
        private readonly PhotoService $photos,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    public static function aujourdhui(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('today');
    }

    /**
     * Valide la saisie du formulaire (sans écrire).
     *
     * @param array<string, mixed> $saisie
     * @param array<string, mixed>|null $actuel fiche modifiée
     *
     * @return array{0: array<string, mixed>, 1: list<array{tiers_id: int, part: ?int}>, 2: array<string, string>, 3: bool} données, proches, erreurs, parts remises à égalité
     */
    public function valider(array $saisie, ?array $actuel = null): array
    {
        $texte = static fn (string $cle): string => \is_scalar($saisie[$cle] ?? null) ? trim(str_replace("\r\n", "\n", (string) $saisie[$cle])) : '';
        $ligne = static fn (string $cle): string => trim(preg_replace('/\s+/u', ' ', $texte($cle)) ?? '');
        $entier = static fn (string $cle): ?int => 1 === preg_match('/^[1-9]\d{0,18}$/', $texte($cle)) ? (int) $texte($cle) : null;
        $erreurs = [];
        $d = [];

        $d['nom'] = $ligne('nom');
        if ('' === $d['nom'] || mb_strlen($d['nom']) > self::NOM_MAX) {
            $erreurs['nom'] = 'coffre_jouets.jouets.erreurs.nom';
        }
        if (null === $actuel) {
            $coffre = $entier('coffre_id');
            $fiche = null === $coffre ? null : $this->coffres->parId($coffre);
            if (null === $fiche || !$fiche['actif']) {
                $erreurs['coffre_id'] = 'coffre_jouets.jouets.erreurs.coffre';
            }
            $d['coffre_id'] = $coffre;
        } else {
            $d['coffre_id'] = (int) $actuel['coffre_id'];
        }
        foreach (['marque' => 80, 'modele' => 80, 'reference' => 50] as $champ => $max) {
            $d[$champ] = $ligne($champ);
            if (mb_strlen($d[$champ]) > $max) {
                $erreurs[$champ] = 'coffre_jouets.jouets.erreurs.trop_long';
            }
            $d[$champ] = '' === $d[$champ] ? null : $d[$champ];
        }
        $annee = $texte('annee');
        $d['annee'] = null;
        if ('' !== $annee) {
            if (1 !== preg_match('/^\d{4}$/', $annee) || (int) $annee < 1900 || (int) $annee > (int) self::aujourdhui()->format('Y')) {
                $erreurs['annee'] = 'coffre_jouets.jouets.erreurs.annee';
            } else {
                $d['annee'] = (int) $annee;
            }
        }
        foreach (self::LISTES as $champ => $liste) {
            $d[$champ] = $entier($champ);
            if (null !== $d[$champ] && !$this->valeurValide($liste, $d[$champ], (int) ($actuel[$champ] ?? 0))) {
                $erreurs[$champ] = 'coffre_jouets.jouets.erreurs.valeur';
            }
        }
        $mode = $texte('mode_acquisition');
        $d['mode_acquisition'] = \in_array($mode, ['neuf', 'occasion'], true) ? $mode : null;
        if ('' !== $mode && null === $d['mode_acquisition']) {
            $erreurs['mode_acquisition'] = 'coffre_jouets.jouets.erreurs.valeur';
        }
        try {
            $obtention = DateObtention::lire($texte('obtention'), self::aujourdhui());
        } catch (\InvalidArgumentException) {
            $obtention = null;
            $erreurs['obtention'] = 'coffre_jouets.jouets.erreurs.obtention';
        }
        $d['obtention_date'] = $obtention['date'] ?? null;
        $d['obtention_precision'] = $obtention['precision'] ?? null;
        $prix = [];
        foreach (['prix_acquisition', 'prix_indicatif', 'valeur_actuelle'] as $champ) {
            try {
                $prix[$champ] = Montant::lire($texte($champ));
            } catch (\InvalidArgumentException) {
                $prix[$champ] = null;
                $erreurs[$champ] = 'coffre_jouets.jouets.erreurs.montant';
            }
            $d[$champ] = Montant::versBase($prix[$champ]);
        }
        $notice = $texte('notice_url');
        $d['notice_url'] = '' === $notice ? null : $notice;
        if (null !== $d['notice_url'] && (mb_strlen($notice) > 500 || !str_starts_with(strtolower($notice), 'https://') || false === filter_var($notice, \FILTER_VALIDATE_URL))) {
            $erreurs['notice_url'] = 'coffre_jouets.jouets.erreurs.notice_url';
        }
        $d['notes'] = $texte('notes');
        if (mb_strlen($d['notes']) > self::NOTES_MAX) {
            $erreurs['notes'] = 'coffre_jouets.jouets.erreurs.trop_long';
        }
        $d['notes'] = '' === $d['notes'] ? null : $d['notes'];

        // Origine : un ou plusieurs proches, ou « Achat direct » — exclusifs.
        $d['achat_direct'] = \in_array($saisie['achat_direct'] ?? null, ['1', 'on'], true);
        $dejaLies = null === $actuel ? [] : array_column($this->jouets->proches((int) $actuel['id']), 'tiers_id');
        $choisis = [];
        foreach (\is_array($saisie['proches'] ?? null) ? $saisie['proches'] : [] as $id) {
            if (\is_string($id) && 1 === preg_match('/^[1-9]\d{0,18}$/', $id) && !\in_array((int) $id, $choisis, true)) {
                if (!$this->proches->utilisable((int) $id, \in_array((int) $id, $dejaLies, true))) {
                    $erreurs['proches'] = 'coffre_jouets.jouets.erreurs.proche';
                    continue;
                }
                $choisis[] = (int) $id;
            }
        }
        $nouveauProche = '' !== $ligne('proche_nom');
        if ($d['achat_direct'] && ([] !== $choisis || $nouveauProche)) {
            $erreurs['origine'] = 'coffre_jouets.jouets.erreurs.origine';
        }

        // Parts : égales par défaut ; saisies si « Répartir autrement » (somme = prix).
        $remises = false;
        $prixAcquisition = $prix['prix_acquisition'];
        $nombre = \count($choisis) + ($nouveauProche ? 1 : 0);
        $partsSaisies = '1' === ($saisie['repartir'] ?? null) && $nombre > 1 && null !== $prixAcquisition && !$nouveauProche;
        if ($partsSaisies && null !== $actuel && 1 === (int) $actuel['parts_saisies']) {
            $ancienPrix = Montant::depuisBase($actuel['prix_acquisition']);
            $anciens = $dejaLies;
            sort($anciens);
            $nouveaux = $choisis;
            sort($nouveaux);
            if ($ancienPrix !== $prixAcquisition || $anciens !== $nouveaux) {
                // Prix ou proches changés : la répartition saisie revient à parts égales (avec avertissement).
                $partsSaisies = false;
                $remises = true;
            }
        }
        $parts = [];
        if ($partsSaisies) {
            $saisies = \is_array($saisie['parts'] ?? null) ? $saisie['parts'] : [];
            foreach ($choisis as $id) {
                try {
                    $parts[] = Montant::lire(\is_scalar($saisies[(string) $id] ?? null) ? (string) $saisies[(string) $id] : '') ?? 0;
                } catch (\InvalidArgumentException) {
                    $parts[] = -1;
                }
            }
            if (!Repartition::valide($parts, $prixAcquisition)) {
                $erreurs['parts'] = 'coffre_jouets.jouets.erreurs.parts';
            }
        }
        $d['parts_saisies'] = $partsSaisies;
        $proches = [];
        foreach ($choisis as $i => $id) {
            $proches[] = ['tiers_id' => $id, 'part' => $partsSaisies ? $parts[$i] : null];
        }

        return [$d, $proches, $erreurs, $remises];
    }

    /**
     * @param array<string, mixed> $saisie
     *
     * @return array{0: ?string, 1: array<string, string>, 2: list<array{id: int, nom: string}>} code créé, erreurs, doublons du nouveau proche
     */
    public function creer(array $saisie, Utilisateur $auteur): array
    {
        [$donnees, $proches, $erreurs] = $this->valider($saisie);
        if ([] !== $erreurs) {
            return [null, $erreurs, []];
        }

        return $this->connexion->transaction(function () use ($donnees, $proches, $saisie, $auteur): array {
            [$proches, $erreurs, $doublons] = $this->ajouterNouveauProche($proches, $saisie, $auteur);
            if ([] !== $erreurs) {
                return [null, $erreurs, $doublons];
            }
            $code = CodePublic::generer();
            $proches = self::partsEgales($proches, $donnees);
            $aCompleter = FicheACompleter::estACompleter(false, null !== $donnees['categorie_id'], null !== $donnees['prix_acquisition'], $donnees['achat_direct'] || [] !== $proches);
            $id = $this->jouets->creer($code, $donnees, (int) $donnees['coffre_id'], $aCompleter, $auteur->id);
            $this->jouets->remplacerProches($id, $proches);
            $this->mouvements->ajouter($id, 'creation', null, (int) $donnees['coffre_id'], self::aujourdhui()->format('Y-m-d'), $auteur->id, null, $auteur->estDemo);
            $this->journal->ecrire($auteur, self::TYPE, 'creation', ['entite_id' => $id, 'entite_code' => $code,
                'contexte' => ['coffre' => (int) $donnees['coffre_id'], 'proches' => self::codesTiers($proches)]]);

            return [$code, [], []];
        });
    }

    /**
     * @param array<string, mixed> $jouet fiche actuelle
     * @param array<string, mixed> $saisie
     *
     * @return array{0: array<string, string>, 1: bool, 2: list<array{id: int, nom: string}>} erreurs, parts remises à égalité, doublons
     *
     * @throws OperationRefusee fiche modifiée entre-temps, ou jouet sorti
     */
    public function modifier(array $jouet, array $saisie, Utilisateur $auteur): array
    {
        if (null !== $jouet['sortie_type']) {
            throw new OperationRefusee('coffre_jouets.jouets.erreurs.sorti');
        }
        [$donnees, $proches, $erreurs, $remises] = $this->valider($saisie, $jouet);
        if ([] !== $erreurs) {
            return [$erreurs, false, []];
        }

        return $this->connexion->transaction(function () use ($jouet, $donnees, $proches, $saisie, $auteur, $remises): array {
            [$proches, $erreurs, $doublons] = $this->ajouterNouveauProche($proches, $saisie, $auteur);
            if ([] !== $erreurs) {
                return [$erreurs, false, $doublons];
            }
            $proches = self::partsEgales($proches, $donnees);
            $id = (int) $jouet['id'];
            if (!$this->jouets->modifier($id, (int) ($saisie['version'] ?? 0), $donnees)) {
                throw new OperationRefusee('coffre_jouets.erreurs.conflit');
            }
            $anciens = $this->jouets->proches($id);
            $this->jouets->remplacerProches($id, $proches);
            $changements = [];
            foreach (JouetDepot::CHAMPS as $champ) {
                if ('coffre_id' === $champ || 'parts_saisies' === $champ) {
                    continue;
                }
                $ancienne = self::comparable($champ, $jouet[$champ]);
                $nouvelle = self::comparable($champ, $donnees[$champ]);
                if ($ancienne !== $nouvelle) {
                    $changements[$champ] = [$ancienne, $nouvelle];
                }
            }
            $avant = self::codesTiers(array_map(static fn (array $p): array => ['tiers_id' => $p['tiers_id']], $anciens));
            $apres = self::codesTiers($proches);
            if ($avant !== $apres) {
                $changements['proches'] = [implode(', ', $avant), implode(', ', $apres)];
            }
            $this->journal->ecrireModifications($auteur, self::TYPE, $id, (string) $jouet['code'], $changements);
            $this->recalculer($id);

            return [[], $remises, []];
        });
    }

    /**
     * Transfère des jouets vers un coffre actif, tout ou rien (SPECIFICATION §4.2.5).
     *
     * @param list<array<string, mixed>> $jouets
     *
     * @throws OperationRefusee destination invalide, ou jouets refusés (paramètre `liste`)
     */
    public function transferer(array $jouets, int $destination, ?string $commentaire, Utilisateur $auteur): void
    {
        if ([] === $jouets || \count($jouets) > self::SELECTION_MAX) {
            throw new OperationRefusee('coffre_jouets.transfert.erreurs.selection', ['maximum' => self::SELECTION_MAX]);
        }
        $coffre = $this->coffres->parId($destination);
        if (null === $coffre || !$coffre['actif']) {
            throw new OperationRefusee('coffre_jouets.transfert.erreurs.destination');
        }
        $this->connexion->transaction(function () use ($jouets, $coffre, $commentaire, $auteur): void {
            $refus = [];
            $verrouilles = [];
            foreach ($jouets as $j) {
                $actuel = $this->jouets->parId((int) $j['id'], false, true);
                if (null === $actuel || null !== $actuel['sortie_type'] || (int) $actuel['coffre_id'] === $coffre['id']) {
                    $refus[] = (string) $j['nom'];
                    continue;
                }
                $verrouilles[] = $actuel;
            }
            if ([] !== $refus) {
                throw new OperationRefusee('coffre_jouets.transfert.erreurs.refus', ['liste' => implode(', ', $refus)]);
            }
            $jour = self::aujourdhui()->format('Y-m-d');
            foreach ($verrouilles as $j) {
                $id = (int) $j['id'];
                $this->jouets->mettreAJour($id, ['coffre_id' => $coffre['id']]);
                $this->mouvements->ajouter($id, 'transfert', (int) $j['coffre_id'], $coffre['id'], $jour, $auteur->id, self::commentaire($commentaire), $auteur->estDemo);
                $this->journal->ecrire($auteur, self::TYPE, 'transfert', ['entite_id' => $id, 'entite_code' => (string) $j['code'],
                    'ancienne' => (string) $j['coffre_nom'], 'nouvelle' => $coffre['nom']]);
            }
        });
    }

    /**
     * Sortie du coffre : donné, vendu ou archivé (SPECIFICATION §4.2.6).
     *
     * @param array<string, mixed> $saisie type, date, motif_id, tiers_id, prix_vente, commentaire
     *
     * @return array<string, string> erreurs de saisie
     *
     * @throws OperationRefusee jouet prêté ou déjà sorti
     */
    public function sortir(int $id, array $saisie, Utilisateur $auteur): array
    {
        $texte = static fn (string $cle): string => \is_scalar($saisie[$cle] ?? null) ? trim((string) $saisie[$cle]) : '';
        $erreurs = [];
        $type = TypeSortie::tryFrom($texte('type'));
        if (null === $type) {
            $erreurs['type'] = 'coffre_jouets.sortie.erreurs.type';
        }
        $date = '' === $texte('date') ? self::aujourdhui()->format('Y-m-d') : $texte('date');
        if (1 !== preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4)) || $date > self::aujourdhui()->format('Y-m-d')) {
            $erreurs['date'] = 'coffre_jouets.sortie.erreurs.date';
        }
        $motif = 1 === preg_match('/^[1-9]\d*$/', $texte('motif_id')) ? (int) $texte('motif_id') : null;
        if (null !== $motif && !$this->valeurValide(self::LISTE_MOTIFS, $motif, 0)) {
            $erreurs['motif_id'] = 'coffre_jouets.jouets.erreurs.valeur';
        }
        $tiers = 1 === preg_match('/^[1-9]\d*$/', $texte('tiers_id')) ? (int) $texte('tiers_id') : null;
        if (null !== $tiers && !$this->proches->utilisable($tiers, false)) {
            $erreurs['tiers_id'] = 'coffre_jouets.jouets.erreurs.proche';
        }
        try {
            $prix = Montant::lire($texte('prix_vente'));
        } catch (\InvalidArgumentException) {
            $prix = null;
            $erreurs['prix_vente'] = 'coffre_jouets.jouets.erreurs.montant';
        }
        if (TypeSortie::Vendu === $type && null === $prix && !isset($erreurs['prix_vente'])) {
            $erreurs['prix_vente'] = 'coffre_jouets.sortie.erreurs.prix';
        }
        if (TypeSortie::Vendu !== $type) {
            $prix = null;
        }
        $commentaire = self::commentaire($texte('commentaire'));
        if ([] !== $erreurs || null === $type) {
            return $erreurs;
        }
        $this->connexion->transaction(function () use ($id, $type, $date, $motif, $tiers, $prix, $commentaire, $auteur): void {
            $j = $this->jouets->parId($id, false, true) ?? throw new OperationRefusee('coffre_jouets.erreurs.introuvable');
            if (null !== $j['sortie_type']) {
                throw new OperationRefusee('coffre_jouets.jouets.erreurs.sorti');
            }
            if ($this->jouets->pretEnCours($id)) {
                throw new OperationRefusee('coffre_jouets.sortie.erreurs.prete');
            }
            $this->jouets->mettreAJour($id, ['sortie_type' => $type->value, 'sortie_date' => $date, 'sortie_motif_id' => $motif, 'sortie_tiers_id' => $tiers,
                'sortie_prix' => Montant::versBase($prix), 'sortie_commentaire' => $commentaire, 'statut_cache' => StatutJouet::calculer(false, $type, false)->cache(), 'public' => 0]);
            $this->mouvements->ajouter($id, 'sortie', (int) $j['coffre_id'], null, $date, $auteur->id, $commentaire, $auteur->estDemo);
            $this->journal->ecrire($auteur, self::TYPE, 'sortie', ['entite_id' => $id, 'entite_code' => (string) $j['code'],
                'contexte' => array_filter(['type' => $type->value, 'date' => $date, 'destinataire' => null === $tiers ? null : 'T-'.$tiers, 'prix_vente' => Montant::versBase($prix)], static fn (mixed $v): bool => null !== $v)]);
        });

        return [];
    }

    /**
     * Annule une sortie : le jouet revient dans son coffre, ou dans « Commun » si ce coffre
     * est archivé ; la sortie annulée reste dans l'historique.
     *
     * @throws OperationRefusee motif absent, ou jouet non sorti
     */
    public function annulerSortie(int $id, ?string $motif, Utilisateur $auteur): void
    {
        $motif = self::commentaire($motif);
        if (null === $motif) {
            throw new OperationRefusee('coffre_jouets.sortie.erreurs.motif_annulation');
        }
        $this->connexion->transaction(function () use ($id, $motif, $auteur): void {
            $j = $this->jouets->parId($id, false, true) ?? throw new OperationRefusee('coffre_jouets.erreurs.introuvable');
            if (null === $j['sortie_type']) {
                throw new OperationRefusee('coffre_jouets.sortie.erreurs.pas_sorti');
            }
            $coffre = $this->coffres->parId((int) $j['coffre_id']);
            $retour = null !== $coffre && $coffre['actif'] ? $coffre['id'] : $this->coffres->commun();
            $this->jouets->mettreAJour($id, ['coffre_id' => $retour, 'sortie_type' => null, 'sortie_date' => null, 'sortie_motif_id' => null, 'sortie_tiers_id' => null,
                'sortie_prix' => null, 'sortie_commentaire' => null, 'statut_cache' => StatutJouet::EnPossession->value]);
            $this->mouvements->ajouter($id, 'annulation_sortie', null, $retour, self::aujourdhui()->format('Y-m-d'), $auteur->id, $motif, $auteur->estDemo);
            $this->journal->ecrire($auteur, self::TYPE, 'annulation_sortie', ['entite_id' => $id, 'entite_code' => (string) $j['code'],
                'contexte' => ['ancien_type' => (string) $j['sortie_type'], 'motif' => $motif]]);
            $this->recalculer($id);
        });
    }

    /**
     * Coche ou décoche « Proposer au public » (SPECIFICATION §4.8).
     *
     * @throws OperationRefusee jouet sorti ou prêté
     */
    public function proposerAuPublic(int $id, bool $public, Utilisateur $auteur): bool
    {
        return $this->connexion->transaction(function () use ($id, $public, $auteur): bool {
            $j = $this->jouets->parId($id, false, true) ?? throw new OperationRefusee('coffre_jouets.erreurs.introuvable');
            if ($public && (null !== $j['sortie_type'] || null !== $j['pret_id'])) {
                throw new OperationRefusee('coffre_jouets.public.erreurs.indisponible');
            }
            if ($public !== (1 === (int) $j['public'])) {
                $this->jouets->mettreAJour($id, ['public' => $public ? 1 : 0]);
                $this->journal->ecrire($auteur, self::TYPE, 'modification', ['entite_id' => $id, 'entite_code' => (string) $j['code'],
                    'champ' => 'public', 'ancienne' => $public ? '0' : '1', 'nouvelle' => $public ? '1' : '0']);
            }

            return $public;
        });
    }

    /** @throws OperationRefusee jouet prêté */
    public function mettreALaCorbeille(int $id, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($id, $auteur): void {
            $j = $this->jouets->parId($id, false, true) ?? throw new OperationRefusee('coffre_jouets.erreurs.introuvable');
            if ($this->jouets->pretEnCours($id)) {
                throw new OperationRefusee('coffre_jouets.jouets.erreurs.corbeille_prete');
            }
            $this->jouets->mettreAJour($id, ['supprime_le' => gmdate('Y-m-d H:i:s'), 'public' => 0]);
            $this->journal->ecrire($auteur, self::TYPE, 'corbeille', ['entite_id' => $id, 'entite_code' => (string) $j['code']]);
        });
    }

    /**
     * Ajoute des médias (photos, visuels, images de notice) par le service du noyau.
     *
     * @param array<string, mixed> $jouet
     * @param list<array<string, mixed>> $fichiers
     *
     * @return int nombre ajouté
     *
     * @throws \Blobora\Core\Domain\Fichier\FichierRefuse
     * @throws OperationRefusee limite atteinte
     */
    public function ajouterMedias(array $jouet, string $nature, array $fichiers, Utilisateur $auteur, bool $verifierOrigine = true): int
    {
        $type = self::NATURES[$nature] ?? throw new OperationRefusee('coffre_jouets.medias.erreurs.nature');
        $id = (int) $jouet['id'];
        if (\count($this->photos->photos($type, $id)) + \count($fichiers) > self::MEDIAS_MAX) {
            throw new OperationRefusee('coffre_jouets.medias.erreurs.maximum', ['maximum' => self::MEDIAS_MAX]);
        }
        $ajoutes = 0;
        try {
            foreach ($fichiers as $fichier) {
                $this->photos->ajouter($type, $id, (string) $jouet['code'], $fichier, $auteur, $verifierOrigine);
                ++$ajoutes;
            }
        } finally {
            if ($ajoutes > 0) {
                $this->connexion->transaction(fn () => $this->recalculer($id));
            }
        }

        return $ajoutes;
    }

    /** Recalcule la marque « à compléter » et le cache du statut d'un jouet. */
    public function recalculer(int $id): void
    {
        $j = $this->jouets->parId($id, true);
        if (null === $j) {
            return;
        }
        $aCompleter = FicheACompleter::estACompleter([] !== $this->photos->photos(self::TYPE, $id), null !== $j['categorie_id'], null !== $j['prix_acquisition'],
            1 === (int) $j['achat_direct'] || (int) $j['nb_proches'] > 0);
        $statut = StatutJouet::calculer(false, TypeSortie::tryFrom((string) $j['sortie_type']), $this->jouets->pretEnCours($id))->cache();
        if ($aCompleter !== (1 === (int) $j['a_completer']) || $statut !== $j['statut_cache']) {
            $this->connexion->pdo()->prepare('UPDATE coffre_jouets_jouets SET a_completer = :completer, statut_cache = :statut WHERE id = :id')
                ->execute(['completer' => $aCompleter ? 1 : 0, 'statut' => $statut, 'id' => $id]);
        }
    }

    public static function commentaire(?string $commentaire): ?string
    {
        $texte = null === $commentaire ? '' : trim($commentaire);

        return '' === $texte ? null : mb_substr($texte, 0, self::COMMENTAIRE_MAX);
    }

    /**
     * @param list<array{tiers_id: int, part: ?int}> $proches
     * @param array<string, mixed> $saisie
     *
     * @return array{0: list<array{tiers_id: int, part: ?int}>, 1: array<string, string>, 2: list<array{id: int, nom: string}>}
     */
    private function ajouterNouveauProche(array $proches, array $saisie, Utilisateur $auteur): array
    {
        if ('' === trim(\is_scalar($saisie['proche_nom'] ?? null) ? (string) $saisie['proche_nom'] : '')) {
            return [$proches, [], []];
        }
        [$tiers, $erreurs, $doublons] = $this->proches->creerRapide($saisie, $auteur);
        if (null === $tiers) {
            return [$proches, $erreurs + ([] === $doublons ? [] : ['proche_doublon' => 'coffre_jouets.jouets.erreurs.doublon']), $doublons];
        }
        if (!\in_array($tiers, array_column($proches, 'tiers_id'), true)) {
            $proches[] = ['tiers_id' => $tiers, 'part' => null];
        }

        return [$proches, [], []];
    }

    /**
     * Parts égales (le reste d'arrondi au premier) quand la répartition n'est pas saisie.
     *
     * @param list<array{tiers_id: int, part: ?int}> $proches
     * @param array<string, mixed> $donnees
     *
     * @return list<array{tiers_id: int, part: ?int}>
     */
    private static function partsEgales(array $proches, array $donnees): array
    {
        $prix = Montant::depuisBase($donnees['prix_acquisition']);
        if ($donnees['parts_saisies'] || [] === $proches) {
            return $proches;
        }
        $parts = null === $prix ? [] : Repartition::egale($prix, \count($proches));
        foreach ($proches as $i => $p) {
            $proches[$i]['part'] = $parts[$i] ?? null;
        }

        return $proches;
    }

    private function valeurValide(string $liste, int $id, int $actuelle): bool
    {
        $valeur = $this->listes->valeur($id);
        $fiche = $this->listes->liste($liste);

        return null !== $valeur && null !== $fiche && $valeur->listeId === $fiche->id && ($valeur->actif || $id === $actuelle);
    }

    private static function comparable(string $champ, mixed $valeur): mixed
    {
        if (null === $valeur || '' === $valeur) {
            return null;
        }

        return match (true) {
            str_ends_with($champ, '_id'), 'annee' === $champ => (int) $valeur,
            'achat_direct' === $champ => (bool) $valeur,
            \in_array($champ, ['prix_acquisition', 'prix_indicatif', 'valeur_actuelle'], true) => Montant::versBase(Montant::depuisBase($valeur)),
            default => (string) $valeur,
        };
    }

    /**
     * @param list<array{tiers_id: int, part?: ?int}> $proches
     *
     * @return list<string>
     */
    private static function codesTiers(array $proches): array
    {
        return array_map(static fn (array $p): string => 'T-'.$p['tiers_id'], $proches);
    }
}
