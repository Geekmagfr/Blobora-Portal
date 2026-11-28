<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Service;

use PortailAsso\Core\Domain\Adhesion\AdhesionsInterface;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\JournalWriter;
use PortailAsso\Core\Infrastructure\Persistence\ListeDepot;
use PortailAsso\Core\Infrastructure\Persistence\TiersDepot;
use PortailAsso\Core\Service\GestionTiers;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Modules\Stock\Domain\Disponibilite;
use PortailAsso\Modules\Stock\Domain\Objet;
use PortailAsso\Modules\Stock\Domain\Pret\Pret;
use PortailAsso\Modules\Stock\Domain\Pret\ReglesPret;
use PortailAsso\Modules\Stock\Domain\Pret\StatutPret;
use PortailAsso\Modules\Stock\Infrastructure\FamilleDepot;
use PortailAsso\Modules\Stock\Infrastructure\ObjetDepot;
use PortailAsso\Modules\Stock\Infrastructure\PretDepot;
use PortailAsso\Modules\Stock\Infrastructure\RegroupementDepot;

/**
 * Prêts (SPECIFICATION.md §9, ACCEPTANCE_TESTS phase 10) : création (réservation
 * si la date de début est future), remise d'une réservation, retours partiels,
 * prolongation, annulation d'une réservation, restitution de la caution.
 *
 * Exclusivité : vérification de disponibilité sous verrou (`SELECT … FOR UPDATE`),
 * puis UNIQUE(objet_actif_id) en dernier rempart, y compris en concurrence.
 * Chaque opération écrit son journal (prêt et objets concernés) et recalcule la
 * disponibilité dans la même transaction. Le journal désigne l'emprunteur par
 * son numéro (`T-12`), jamais par son nom (ADR 0016).
 */
final class GestionPrets
{
    public const TYPE = 'stock.pret';

    public const NOUVEL_EMPRUNTEUR = 'nouveau';

    public function __construct(
        private readonly PretDepot $prets,
        private readonly ObjetDepot $objets,
        private readonly FamilleDepot $familles,
        private readonly ListeDepot $listes,
        private readonly TiersDepot $tiers,
        private readonly GestionTiers $gestionTiers,
        private readonly Disponibilites $disponibilites,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
        private readonly RegroupementDepot $regroupements,
        private readonly AdhesionsInterface $adhesions,
    ) {
    }

    public function aujourdhui(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('today');
    }

    /**
     * Crée un prêt (ou une réservation). Erreurs par champ ; les objets refusés ont
     * une clé `objets.CODE`. Création rapide de l'emprunteur si `emprunteur` vaut
     * « nouveau » (champs `tiers_*`, case d'information obligatoire).
     *
     * @param array<string, mixed> $saisie
     *
     * @return array{0: ?int, 1: array<string, string>, 2: list<array{id: int, nom: string}>} identifiant du prêt, erreurs, doublons de l'emprunteur
     *
     * @throws OperationRefusee un objet est devenu indisponible entre la saisie et l'enregistrement
     */
    public function creer(array $saisie, Utilisateur $auteur): array
    {
        $jour = $this->aujourdhui();
        [$donnees, $erreurs] = ReglesPret::valider($saisie, $jour);
        if (null !== ($saisie['caution_mode'] ?? null) && '' !== $saisie['caution_mode'] && !$this->modeCautionValide($saisie['caution_mode'])) {
            $erreurs['caution_mode'] = 'stock.prets.erreurs.caution_mode';
        }
        [$objets, $erreursObjets] = $this->objetsPretables(ReglesPret::codes($saisie['objets'] ?? []));
        $erreurs += $erreursObjets;
        $nouveau = self::NOUVEL_EMPRUNTEUR === ($saisie['emprunteur'] ?? null);
        $tiersId = $nouveau ? 0 : (int) (\is_scalar($saisie['emprunteur'] ?? null) ? $saisie['emprunteur'] : 0);
        if (!$nouveau) {
            $tiers = 0 === $tiersId ? null : $this->tiers->parId($tiersId);
            if (null === $tiers || $tiers->estAnonymise()) {
                $erreurs['emprunteur'] = 'stock.prets.erreurs.emprunteur';
            }
        }
        if (null === $donnees || [] !== $erreurs) {
            return [null, $erreurs, []];
        }

        return $this->connexion->transaction(function () use ($donnees, $objets, $nouveau, $tiersId, $saisie, $auteur, $jour): array {
            $this->objets->verrouiller(array_map(static fn (Objet $o): int => $o->id, $objets));
            foreach ($objets as $objet) {
                if (Disponibilite::Disponible !== $this->disponibilites->calculer($objet)) {
                    throw new OperationRefusee('stock.prets.erreurs.deja_prete');
                }
            }
            if ($nouveau) {
                [$tiers, $erreursTiers, $doublons] = $this->gestionTiers->creer(self::saisieTiers($saisie), $auteur);
                if (null === $tiers) {
                    $prefixees = [];
                    foreach ($erreursTiers as $champ => $cle) {
                        $prefixees['tiers_'.$champ] = $cle;
                    }

                    return [null, $prefixees + ([] === $doublons ? [] : ['tiers_doublon' => 'stock.prets.erreurs.doublon']), $doublons];
                }
                $tiersId = $tiers->id;
            }
            $reservation = $donnees->estReservation($jour);
            $statut = $reservation ? StatutPret::Reserve : StatutPret::EnCours;
            $pretId = $this->prets->creer($donnees, $tiersId, $statut, $auteur->id);
            // Prêt d'un ensemble (« Prêter l'ensemble ») : le prêt garde le lien vers le kit.
            $ensemble = \is_string($saisie['ensemble'] ?? null) && '' !== $saisie['ensemble'] ? $this->regroupements->parCode($saisie['ensemble']) : null;
            if (null !== $ensemble && $ensemble->estEnsemble() && $ensemble->estActif()) {
                $this->prets->lierRegroupement($pretId, $ensemble->id);
            } else {
                $ensemble = null;
            }
            try {
                foreach ($objets as $objet) {
                    $this->prets->ajouterLigne($pretId, $objet->id, !$reservation);
                }
            } catch (\PDOException $e) {
                // UNIQUE(objet_actif_id) : un autre prêt a pris l'objet entre-temps.
                throw '23000' === $e->getCode() ? new OperationRefusee('stock.prets.erreurs.deja_prete') : $e;
            }
            $codes = array_map(static fn (Objet $o): string => $o->code, $objets);
            $code = Pret::codeDe($pretId);
            $this->journal->ecrire($auteur, self::TYPE, $reservation ? 'reservation' : 'creation', [
                'entite_id' => $pretId,
                'entite_code' => $code,
                'commentaire' => $donnees->commentaire,
                'contexte' => ['emprunteur' => GestionTiers::code($tiersId), 'objets' => $codes, 'debut' => $donnees->dateDebut->format('Y-m-d'),
                    'retour_prevu' => $donnees->dateRetourPrevue->format('Y-m-d')] + (null === $donnees->cautionMontant ? [] : ['caution' => $donnees->cautionMontant])
                    + (null === $ensemble ? [] : ['ensemble' => $ensemble->code])
                    // Alerte seulement (§4.6 de la spécification Adhérents) : le prêt garde la trace d'un emprunteur non à jour.
                    + ($this->adhesions->disponible() && !($this->adhesions->statuts([$tiersId])[$tiersId]['a_jour'] ?? true) ? ['adhesion' => 'non_a_jour'] : []),
            ]);
            foreach ($objets as $objet) {
                $this->disponibilites->recalculer($objet->id);
                $this->journalObjet($auteur, $objet->id, $objet->code, $reservation ? 'reservation' : 'pret', $code, ['retour_prevu' => $donnees->dateRetourPrevue->format('Y-m-d')]);
            }
            $this->tiers->noterInteraction($tiersId);

            return [$pretId, [], []];
        });
    }

    /**
     * La réservation part : l'objet est remis à l'emprunteur (décision du 20/11/2026).
     * L'état au départ est l'état actuel de chaque objet ; une remise anticipée avance la date de début.
     *
     * @param array<string, mixed> $saisie version
     *
     * @throws OperationRefusee
     */
    public function remettre(Pret $pret, array $saisie, Utilisateur $auteur): void
    {
        if (StatutPret::Reserve !== $pret->statut) {
            throw new OperationRefusee('stock.prets.erreurs.action');
        }
        $jour = $this->aujourdhui();
        $this->connexion->transaction(function () use ($pret, $saisie, $auteur, $jour): void {
            $champs = ['statut' => StatutPret::EnCours->value];
            if ($pret->dateDebut > $jour) {
                $champs['date_debut'] = $jour->format('Y-m-d');
            }
            $this->ecrire($pret, $saisie, $champs);
            $this->prets->noterEtatsDepart($pret->id);
            $this->journal->ecrire($auteur, self::TYPE, 'remise', ['entite_id' => $pret->id, 'entite_code' => $pret->code()]);
            foreach ($this->prets->lignes($pret->id) as $ligne) {
                $this->disponibilites->recalculer($ligne['objet_id']);
                $this->journalObjet($auteur, $ligne['objet_id'], $ligne['code'], 'pret', $pret->code(), ['retour_prevu' => $pret->dateRetourPrevue->format('Y-m-d')]);
            }
        });
    }

    /**
     * Retour de tout ou partie des objets. Le prêt est clos quand toutes les lignes sont revenues.
     * L'état de l'objet prend l'état constaté au retour.
     *
     * @param array<string, mixed> $saisie version, lignes (ids cochés), etat[ligne], commentaire[ligne]
     *
     * @return array{0: array<string, string>, 1: list<string>} erreurs, codes des objets revenus dégradés
     *
     * @throws OperationRefusee
     */
    public function retourner(Pret $pret, array $saisie, Utilisateur $auteur): array
    {
        if (StatutPret::EnCours !== $pret->statut) {
            throw new OperationRefusee('stock.prets.erreurs.action');
        }
        $lignes = [];
        foreach ($this->prets->lignes($pret->id) as $ligne) {
            $lignes[$ligne['id']] = $ligne;
        }
        $choisies = array_values(array_unique(array_map('intval', \is_array($saisie['lignes'] ?? null) ? array_filter($saisie['lignes'], 'is_scalar') : [])));
        $etats = \is_array($saisie['etat'] ?? null) ? $saisie['etat'] : [];
        $commentaires = \is_array($saisie['commentaire_retour'] ?? null) ? $saisie['commentaire_retour'] : [];
        $erreurs = [];
        $retours = [];
        foreach ($choisies as $id) {
            if (!isset($lignes[$id]) || $lignes[$id]['revenue']) {
                $erreurs['lignes'] = 'stock.prets.erreurs.ligne';
                continue;
            }
            $etat = $this->listes->valeur((int) (\is_scalar($etats[$id] ?? null) ? $etats[$id] : 0));
            $liste = $this->listes->liste('stock.etat');
            if (null === $etat || null === $liste || $etat->listeId !== $liste->id || !$etat->actif) {
                $erreurs['etat.'.$id] = 'stock.prets.erreurs.etat';
                continue;
            }
            $commentaire = \is_string($commentaires[$id] ?? null) ? trim($commentaires[$id]) : '';
            if (mb_strlen($commentaire) > ReglesPret::LONGUEUR_COMMENTAIRE) {
                $erreurs['commentaire.'.$id] = 'stock.prets.erreurs.trop_long';
                continue;
            }
            $retours[] = [$lignes[$id], $etat, '' === $commentaire ? null : $commentaire];
        }
        if ([] === $choisies) {
            $erreurs['lignes'] = 'stock.prets.erreurs.aucune_ligne';
        }
        if ([] !== $erreurs) {
            return [$erreurs, []];
        }
        $jour = $this->aujourdhui();
        $restantes = \count(array_filter($lignes, static fn (array $l): bool => !$l['revenue'])) - \count($retours);
        $degrades = [];
        $this->connexion->transaction(function () use ($pret, $saisie, $auteur, $jour, $retours, $restantes, &$degrades): void {
            $this->ecrire($pret, $saisie, 0 === $restantes ? ['statut' => StatutPret::Clos->value] : []);
            foreach ($retours as [$ligne, $etat, $commentaire]) {
                if (!$this->prets->retournerLigne($ligne['id'], $jour, $etat->id, $commentaire)) {
                    throw new OperationRefusee('stock.objets.erreurs.conflit');
                }
                $avant = $this->listes->valeur($ligne['etat_actuel_id']);
                if ($etat->id !== $ligne['etat_actuel_id']) {
                    $this->objets->changerEtat($ligne['objet_id'], $etat->id);
                }
                $degrade = ReglesPret::degrade($ligne['etat_depart_ordre'], $etat->ordre);
                if ($degrade) {
                    $degrades[] = $ligne['code'];
                }
                $this->disponibilites->recalculer($ligne['objet_id']);
                $this->journal->ecrire($auteur, GestionObjets::TYPE, 'retour', [
                    'entite_id' => $ligne['objet_id'],
                    'entite_code' => $ligne['code'],
                    'champ' => $etat->id !== $ligne['etat_actuel_id'] ? 'etat' : null,
                    'ancienne' => $etat->id !== $ligne['etat_actuel_id'] ? $avant?->libelle : null,
                    'nouvelle' => $etat->id !== $ligne['etat_actuel_id'] ? $etat->libelle : null,
                    'commentaire' => $commentaire,
                    'contexte' => ['pret' => $pret->code(), 'degrade' => $degrade],
                ]);
            }
            $this->journal->ecrire($auteur, self::TYPE, 0 === $restantes ? 'cloture' : 'retour_partiel', [
                'entite_id' => $pret->id,
                'entite_code' => $pret->code(),
                'contexte' => ['objets' => array_map(static fn (array $r): string => $r[0]['code'], $retours), 'restants' => $restantes],
            ]);
            $this->tiers->noterInteraction($pret->tiersId);
        });

        return [[], $degrades];
    }

    /**
     * Nouvelle date de retour prévue (prêt en cours ou réservation), journalisée.
     *
     * @param array<string, mixed> $saisie date_retour_prevue, commentaire, version
     *
     * @return array<string, string> erreurs
     *
     * @throws OperationRefusee
     */
    public function prolonger(Pret $pret, array $saisie, Utilisateur $auteur): array
    {
        if (!$pret->statut->estActif()) {
            throw new OperationRefusee('stock.prets.erreurs.action');
        }
        [$date, $erreur] = ReglesPret::prolongation($saisie['date_retour_prevue'] ?? null, $pret, $this->aujourdhui());
        $commentaire = \is_string($saisie['commentaire'] ?? null) ? trim($saisie['commentaire']) : '';
        if (null !== $erreur || null === $date) {
            return ['date_retour_prevue' => $erreur ?? 'stock.prets.erreurs.date'];
        }
        if (mb_strlen($commentaire) > ReglesPret::LONGUEUR_COMMENTAIRE) {
            return ['commentaire' => 'stock.prets.erreurs.trop_long'];
        }
        $this->connexion->transaction(function () use ($pret, $saisie, $date, $commentaire, $auteur): void {
            $this->ecrire($pret, $saisie, ['date_retour_prevue' => $date->format('Y-m-d')]);
            $this->journal->ecrire($auteur, self::TYPE, 'prolongation', [
                'entite_id' => $pret->id,
                'entite_code' => $pret->code(),
                'champ' => 'date_retour_prevue',
                'ancienne' => $pret->dateRetourPrevue->format('d/m/Y'),
                'nouvelle' => $date->format('d/m/Y'),
                'commentaire' => '' === $commentaire ? null : $commentaire,
            ]);
        });

        return [];
    }

    /**
     * Annulation d'une réservation (un prêt parti se termine par un retour).
     *
     * @param array<string, mixed> $saisie version
     *
     * @throws OperationRefusee
     */
    public function annuler(Pret $pret, array $saisie, Utilisateur $auteur): void
    {
        if (StatutPret::Reserve !== $pret->statut) {
            throw new OperationRefusee('stock.prets.erreurs.action');
        }
        $this->connexion->transaction(function () use ($pret, $saisie, $auteur): void {
            $this->ecrire($pret, $saisie, ['statut' => StatutPret::Annule->value]);
            $this->prets->libererLignes($pret->id);
            $this->journal->ecrire($auteur, self::TYPE, 'annulation', ['entite_id' => $pret->id, 'entite_code' => $pret->code()]);
            foreach ($this->prets->lignes($pret->id) as $ligne) {
                $this->disponibilites->recalculer($ligne['objet_id']);
                $this->journalObjet($auteur, $ligne['objet_id'], $ligne['code'], 'reservation_annulee', $pret->code(), []);
            }
        });
    }

    /**
     * La caution est rendue à l'emprunteur (date du jour).
     *
     * @param array<string, mixed> $saisie version
     *
     * @throws OperationRefusee
     */
    public function rendreCaution(Pret $pret, array $saisie, Utilisateur $auteur): void
    {
        if (!$pret->cautionARendre()) {
            throw new OperationRefusee('stock.prets.erreurs.action');
        }
        $jour = $this->aujourdhui();
        $this->connexion->transaction(function () use ($pret, $saisie, $auteur, $jour): void {
            $this->ecrire($pret, $saisie, ['caution_rendue_le' => $jour->format('Y-m-d')]);
            $this->journal->ecrire($auteur, self::TYPE, 'caution_rendue', ['entite_id' => $pret->id, 'entite_code' => $pret->code(), 'contexte' => ['montant' => $pret->cautionMontant]]);
        });
    }

    /**
     * Résout les codes saisis et vérifie que chaque objet peut être prêté.
     *
     * @param list<string> $codes
     *
     * @return array{0: list<Objet>, 1: array<string, string>}
     */
    private function objetsPretables(array $codes): array
    {
        if ([] === $codes) {
            return [[], ['objets' => 'stock.prets.erreurs.aucun_objet']];
        }
        $objets = [];
        $erreurs = [];
        foreach ($codes as $code) {
            $objet = $this->objets->parCode($code);
            if (null === $objet) {
                $erreurs['objets.'.$code] = 'stock.prets.erreurs.objet_inconnu';
            } elseif (true !== $this->familles->parId($objet->familleId)?->pretable) {
                $erreurs['objets.'.$code] = 'stock.prets.erreurs.famille_non_pretable';
            } elseif ($objet->aCompleter) {
                // Décision du 26/11/2026 : une fiche ajoutée rapidement se complète avant d'être prêtée.
                $erreurs['objets.'.$code] = 'stock.prets.erreurs.a_completer';
            } elseif (Disponibilite::Disponible !== ($disponibilite = $this->disponibilites->calculer($objet))) {
                $erreurs['objets.'.$code] = 'stock.prets.erreurs.indisponible.'.$disponibilite->value;
            } else {
                $objets[] = $objet;
            }
        }

        return [$objets, $erreurs];
    }

    private function modeCautionValide(mixed $mode): bool
    {
        $valeur = $this->listes->valeur((int) (\is_scalar($mode) ? $mode : 0));
        $liste = $this->listes->liste('stock.mode_caution');

        return null !== $valeur && null !== $liste && $valeur->listeId === $liste->id && $valeur->actif;
    }

    /**
     * @param array<string, mixed> $saisie
     * @param array<string, string|int|null> $champs
     *
     * @throws OperationRefusee
     */
    private function ecrire(Pret $pret, array $saisie, array $champs): void
    {
        $version = (int) (\is_scalar($saisie['version'] ?? null) ? $saisie['version'] : 0);
        if (!$this->prets->mettreAJour($pret, $version, $champs)) {
            throw new OperationRefusee('stock.objets.erreurs.conflit');
        }
    }

    /** @param array<string, mixed> $contexte */
    private function journalObjet(Utilisateur $auteur, int $objetId, string $code, string $evenement, string $pret, array $contexte): void
    {
        $this->journal->ecrire($auteur, GestionObjets::TYPE, $evenement, ['entite_id' => $objetId, 'entite_code' => $code, 'contexte' => ['pret' => $pret] + $contexte]);
    }

    /**
     * Champs `tiers_*` du formulaire de prêt → saisie d'un tiers personne.
     *
     * @param array<string, mixed> $saisie
     *
     * @return array<string, mixed>
     */
    private static function saisieTiers(array $saisie): array
    {
        $tiers = ['type' => 'personne'];
        foreach (['nom', 'prenom', 'telephone', 'email', 'informee', 'confirmer_doublon'] as $champ) {
            $tiers[$champ] = $saisie['tiers_'.$champ] ?? null;
        }

        return $tiers;
    }
}
