<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Service;

use PortailAsso\Core\Domain\Listes\ValeurListe;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\JournalWriter;
use PortailAsso\Core\Infrastructure\Persistence\ListeDepot;
use PortailAsso\Core\Infrastructure\Persistence\TiersDepot;
use PortailAsso\Core\Service\ChampsPersonnalises;
use PortailAsso\Core\Service\EvenementsDiffuses;
use PortailAsso\Core\Service\GestionTiers;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Modules\Stock\Domain\DisponibiliteCalculator;
use PortailAsso\Modules\Stock\Domain\EtapeConfie;
use PortailAsso\Modules\Stock\Domain\FaitsDisponibilite;
use PortailAsso\Modules\Stock\Domain\Famille;
use PortailAsso\Modules\Stock\Domain\Objet;
use PortailAsso\Modules\Stock\Domain\ReglesObjet;
use PortailAsso\Modules\Stock\Domain\SaisieObjet;
use PortailAsso\Modules\Stock\Infrastructure\CategorieDepot;
use PortailAsso\Modules\Stock\Infrastructure\CiblesChampsStock;
use PortailAsso\Modules\Stock\Infrastructure\FamilleDepot;
use PortailAsso\Modules\Stock\Infrastructure\LieuDepot;
use PortailAsso\Modules\Stock\Infrastructure\MouvementObjetDepot;
use PortailAsso\Modules\Stock\Infrastructure\ObjetDepot;
use PortailAsso\Modules\Stock\Module;

/**
 * Création, correction et déplacement des objets (SPECIFICATION.md §3, §4, §11 ;
 * ACCEPTANCE_TESTS 6.1 à 6.6). Toute écriture se fait en une transaction avec
 * son journal et, le cas échéant, son mouvement.
 *
 * Les valeurs proposées doivent être actives ; une valeur désactivée depuis
 * reste acceptée pour l'objet qui la porte déjà (on peut corriger un autre champ
 * sans être forcé de la changer). Le mode d'entrée « Confié » n'est proposé qu'à
 * la création, avec un propriétaire obligatoire (phase 9) ; il ne se change ni ne
 * se choisit ensuite : un objet confié devient un don par l'action dédiée
 * (GestionConfies).
 */
final class GestionObjets
{
    public const TYPE = 'stock.objet';

    public const MODE_CONFIE = 'confie';

    /** Listes de valeurs utilisées par la fiche, par champ. */
    public const LISTES = [
        'etat' => 'stock.etat',
        'destination' => 'stock.destination',
        'mode_entree' => 'stock.mode_entree',
    ];

    public function __construct(
        private readonly ObjetDepot $objets,
        private readonly FamilleDepot $familles,
        private readonly CategorieDepot $categories,
        private readonly LieuDepot $lieux,
        private readonly ListeDepot $listes,
        private readonly MouvementObjetDepot $mouvements,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
        private readonly GestionReferentiels $referentiels,
        private readonly TiersDepot $tiers,
        private readonly ChampsPersonnalises $champs,
        private readonly CiblesChampsStock $cibles,
        private readonly EvenementsDiffuses $evenements,
        private readonly SaisieRapide $saisieRapide,
    ) {
    }

    /**
     * Valide les champs personnalisés saisis (`cp[…]`) pour la famille et la
     * catégorie choisies ; les valeurs des autres champs sont conservées.
     *
     * @param array<string, mixed> $saisie
     * @param array<string, mixed> $actuelles
     *
     * @return array{0: array<string, mixed>, 1: string, 2: array<string, string>} valeurs, texte de recherche, erreurs
     */
    private function validerChamps(int $familleId, array $saisie, array $actuelles): array
    {
        $categorie = (int) (\is_scalar($saisie['categorie'] ?? null) ? $saisie['categorie'] : 0);
        $definitions = $this->champs->pour($this->cibles->objets(), $familleId, $categorie);
        [$valeurs, $erreurs] = $this->champs->valider($this->cibles->objets(), $definitions, $saisie['cp'] ?? null, $actuelles);

        return [$valeurs, $this->champs->texteRecherche($this->champs->pour($this->cibles->objets(), $familleId, $categorie), $valeurs), $erreurs];
    }

    /**
     * Enregistre un objet. Si `nouveau_lieu` est saisi (et permis), le lieu est
     * créé dans la même transaction que l'objet : tout ou rien.
     *
     * @param array<string, mixed> $saisie
     * @param bool $peutCreerLieu gestionnaire, ou personne quand aucun lieu actif n'existe
     *
     * @return array{0: ?Objet, 1: array<string, string>}
     */
    public function creer(Famille $famille, array $saisie, Utilisateur $auteur, bool $peutCreerLieu = false): array
    {
        if (!$famille->actif) {
            return [null, ['general' => 'stock.objets.erreurs.famille_inactive']];
        }
        $nouveauLieu = trim(\is_string($saisie['nouveau_lieu'] ?? null) ? $saisie['nouveau_lieu'] : '');
        $creerLieu = '' !== $nouveauLieu;
        // Ajout rapide (ADR 0027) : ce qui est laissé vide prend une valeur par défaut.
        [$saisie, $aCompleter] = $this->saisieRapide->completerObjet($famille, $saisie, $auteur, $creerLieu);
        [$donnees, $erreurs] = ReglesObjet::valider($saisie, self::aujourdhui(), !$creerLieu);
        $erreurs += $this->verifierReferences($famille, $saisie, null, !$creerLieu);
        [$champs, $texteChamps, $erreursChamps] = $this->validerChamps($famille->id, $saisie, []);
        $erreurs += $erreursChamps;
        $lieu = ['nom' => $nouveauLieu, 'type' => $saisie['nouveau_lieu_type'] ?? null];
        if ($creerLieu && !$peutCreerLieu) {
            $erreurs['nouveau_lieu'] = 'stock.objets.erreurs.nouveau_lieu_interdit';
        } elseif ($creerLieu) {
            foreach ($this->referentiels->verifierNouveauLieu($lieu) as $champ => $cle) {
                $erreurs['nom' === $champ ? 'nouveau_lieu' : 'nouveau_lieu_type'] = $cle;
            }
        }
        if (null === $donnees || [] !== $erreurs) {
            return [null, $erreurs];
        }
        $donnees = $donnees->avecProprietaire($this->estModeConfie($donnees->modeEntreeId) ? $donnees->proprietaireId : null)->avecChamps($champs, $texteChamps);
        $id = $this->connexion->transaction(function () use ($famille, $donnees, $auteur, $creerLieu, $lieu, $aCompleter): int {
            if ($creerLieu) {
                [$lieuId] = $this->referentiels->creerLieu($lieu, $auteur);
                $donnees = $donnees->avecLieu((int) $lieuId);
            }
            $code = $famille->codeObjet($this->familles->reserverNumero($famille->id));
            $confie = null !== $donnees->proprietaireId;
            $faits = $confie ? new FaitsDisponibilite(confie: true, etapeConfie: EtapeConfie::Depose) : new FaitsDisponibilite();
            $id = $this->objets->creer($code, $famille->id, $donnees, $auteur->id, DisponibiliteCalculator::calculer($faits));
            if ($aCompleter) {
                $this->objets->definirACompleter($id, true);
            }
            if (null !== $donnees->proprietaireId) {
                $this->mouvements->depotConfie($id, null, $donnees->lieuId, $donnees->proprietaireId, null, $auteur->id);
                $this->tiers->noterInteraction($donnees->proprietaireId);
            } else {
                $this->mouvements->entree($id, $donnees->lieuId, null, $auteur->id);
            }
            if (null !== $donnees->provenanceId) {
                $this->tiers->noterInteraction($donnees->provenanceId);
            }
            $this->journal->ecrire($auteur, self::TYPE, 'creation', [
                'entite_id' => $id,
                'entite_code' => $code,
                'nouvelle' => $donnees->designation,
                'contexte' => ['lieu' => $this->lieux->parId($donnees->lieuId)?->nom, 'mode_entree' => $this->libelle($donnees->modeEntreeId)]
                    + ($confie ? ['proprietaire' => GestionTiers::code((int) $donnees->proprietaireId)] : []),
            ]);
            if ($confie) {
                // Diffusé (Talk…) sans donnée personnelle : ni le déposant, ni ses coordonnées.
                $this->evenements->emettre(Module::EVENEMENT_OBJET_CONFIE, ['code' => $code, 'designation' => $donnees->designation, 'lien' => '/objets/'.rawurlencode($code)], $auteur->estDemo);
            }

            return $id;
        });

        return [$this->objets->parId($id), []];
    }

    /**
     * Correction de la fiche (mode édition). Chaque champ modifié est journalisé
     * avec ancienne et nouvelle valeur lisibles.
     *
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs par champ
     *
     * @throws OperationRefusee conflit de version (modifiée entre-temps)
     */
    public function modifier(Objet $objet, array $saisie, Utilisateur $auteur): array
    {
        $famille = $this->familles->parId($objet->familleId);
        if (null !== $famille && (!\is_string($saisie['designation'] ?? null) || '' === trim($saisie['designation']))) {
            $saisie['designation'] = $this->saisieRapide->designation($famille, $saisie);
        }
        [$donnees, $erreurs] = ReglesObjet::valider($saisie, self::aujourdhui());
        if (null !== $famille) {
            $erreurs += $this->verifierReferences($famille, $saisie, $objet);
        }
        [$champs, $texteChamps, $erreursChamps] = $this->validerChamps($objet->familleId, $saisie, $objet->champsPerso);
        $erreurs += $erreursChamps;
        if (null === $donnees || [] !== $erreurs) {
            return $erreurs;
        }
        $donnees = $donnees->avecProprietaire($objet->estConfie() ? $donnees->proprietaireId : null)->avecChamps($champs, $texteChamps);
        $version = (int) (\is_scalar($saisie['version'] ?? null) ? $saisie['version'] : 0);
        $this->connexion->transaction(function () use ($objet, $donnees, $version, $auteur): void {
            if (!$this->objets->modifier($objet, $version, $donnees)) {
                throw new OperationRefusee('stock.objets.erreurs.conflit');
            }
            if ($objet->lieuId !== $donnees->lieuId) {
                $this->mouvements->changementLieu($objet->id, $objet->lieuId, $donnees->lieuId, null, $auteur->id);
            }
            // Relue et corrigée : la fiche n'est plus « à compléter », sauf si l'état reste « À vérifier ».
            $this->objets->definirACompleter($objet->id, $this->listes->valeurParCode('stock.etat', SaisieRapide::ETAT_A_VERIFIER)?->id === $donnees->etatId);
            $this->journal->ecrireModifications($auteur, self::TYPE, $objet->id, $objet->code, $this->changements($objet, $donnees));
            $this->champs->journaliser($auteur, self::TYPE, $objet->id, $objet->code, $this->cibles->objets(), $objet->champsPerso, $donnees->champsPerso);
        });

        return [];
    }

    /**
     * Action « Déplacer » : nouveau lieu actif et différent de l'actuel, commentaire facultatif.
     *
     * @param array<string, mixed> $saisie lieu, commentaire, version
     *
     * @return array<string, string> erreurs par champ
     *
     * @throws OperationRefusee conflit de version
     */
    public function deplacer(Objet $objet, array $saisie, Utilisateur $auteur): array
    {
        if (EtapeConfie::Rendu === $objet->etapeConfie) {
            return ['general' => 'stock.confies.erreurs.rendu'];
        }
        if ($objet->estArchive()) {
            return ['general' => 'stock.sorties.erreurs.archive'];
        }
        $lieu = $this->lieux->parId((int) (\is_scalar($saisie['lieu'] ?? null) ? $saisie['lieu'] : 0));
        $commentaire = \is_string($saisie['commentaire'] ?? null) ? trim($saisie['commentaire']) : '';
        $erreurs = [];
        if (null === $lieu || !$lieu->actif) {
            $erreurs['lieu'] = 'stock.objets.erreurs.lieu';
        } elseif ($lieu->id === $objet->lieuId) {
            $erreurs['lieu'] = 'stock.objets.erreurs.meme_lieu';
        }
        if (mb_strlen($commentaire) > 2000) {
            $erreurs['commentaire'] = 'stock.objets.erreurs.trop_long';
        }
        if ([] !== $erreurs || null === $lieu) {
            return $erreurs;
        }
        $version = (int) (\is_scalar($saisie['version'] ?? null) ? $saisie['version'] : 0);
        $commentaire = '' === $commentaire ? null : $commentaire;
        $this->connexion->transaction(function () use ($objet, $lieu, $version, $commentaire, $auteur): void {
            if (!$this->objets->changerLieu($objet, $version, $lieu->id)) {
                throw new OperationRefusee('stock.objets.erreurs.conflit');
            }
            $this->mouvements->changementLieu($objet->id, $objet->lieuId, $lieu->id, $commentaire, $auteur->id);
            $this->journal->ecrire($auteur, self::TYPE, 'deplacement', [
                'entite_id' => $objet->id,
                'entite_code' => $objet->code,
                'champ' => 'lieu',
                'ancienne' => $this->lieux->parId($objet->lieuId)?->nom,
                'nouvelle' => $lieu->nom,
                'commentaire' => $commentaire,
            ]);
        });

        return [];
    }

    /**
     * Valeurs proposées dans les formulaires : actives, plus la valeur actuelle de l'objet.
     *
     * @return list<ValeurListe>
     */
    public function valeursProposees(string $champ, ?Objet $objet = null): array
    {
        $actuelle = null === $objet ? null : match ($champ) {
            'etat' => $objet->etatId,
            'destination' => $objet->destinationId,
            'mode_entree' => $objet->modeEntreeId,
            default => null,
        };
        $liste = $this->listes->liste(self::LISTES[$champ]);
        $valeurs = [];
        foreach (null === $liste ? [] : $this->listes->valeurs($liste->id) as $valeur) {
            // « Confié » : seulement à la création ; un objet confié garde ce mode (il en sort par le don).
            $confie = 'mode_entree' === $champ && self::MODE_CONFIE === $valeur->code;
            $proposee = match (true) {
                'mode_entree' === $champ && null !== $objet && $objet->estConfie() => $valeur->id === $actuelle,
                $confie => null === $objet && $valeur->actif,
                default => $valeur->actif || $valeur->id === $actuelle,
            };
            if ($proposee) {
                $valeurs[] = $valeur;
            }
        }

        return $valeurs;
    }

    /**
     * Contrôle les références saisies contre les référentiels, pour signaler
     * toutes les erreurs en une fois (les champs vides sont déjà signalés par ReglesObjet).
     *
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string>
     */
    private function verifierReferences(Famille $famille, array $saisie, ?Objet $objet, bool $avecLieu = true): array
    {
        $id = static fn (string $champ): int => (int) (\is_scalar($saisie[$champ] ?? null) ? $saisie[$champ] : 0);
        $erreurs = [];
        $categorie = $this->categories->parId($id('categorie'));
        if (null === $categorie || $categorie->familleId !== $famille->id || (!$categorie->actif && $categorie->id !== $objet?->categorieId)) {
            $erreurs['categorie'] = 'stock.objets.erreurs.categorie';
        }
        foreach (['etat', 'destination', 'mode_entree'] as $champ) {
            $ids = array_map(static fn (ValeurListe $v): int => $v->id, $this->valeursProposees($champ, $objet));
            if (!\in_array($id($champ), $ids, true)) {
                $erreurs[$champ] = 'stock.objets.erreurs.'.$champ;
            }
        }
        if (0 !== $id('provenance')) {
            $provenance = $this->tiers->parId($id('provenance'));
            if (null === $provenance || ($provenance->estAnonymise() && $provenance->id !== $objet?->provenanceId)) {
                $erreurs['provenance'] = 'stock.objets.erreurs.provenance';
            }
        }
        $modeConfie = null !== $objet ? $objet->estConfie() : $this->estModeConfie($id('mode_entree'));
        if ($modeConfie) {
            $proprietaire = 0 === $id('proprietaire') ? null : $this->tiers->parId($id('proprietaire'));
            if (null === $proprietaire || ($proprietaire->estAnonymise() && $proprietaire->id !== $objet?->proprietaireId)) {
                $erreurs['proprietaire'] = 'stock.objets.erreurs.proprietaire';
            }
        }
        $lieu = $this->lieux->parId($id('lieu'));
        if ($avecLieu && (null === $lieu || (!$lieu->actif && $lieu->id !== $objet?->lieuId))) {
            $erreurs['lieu'] = 'stock.objets.erreurs.lieu';
        }

        return $erreurs;
    }

    /** @return array<string, array{0: ?string, 1: ?string}> */
    private function changements(Objet $o, SaisieObjet $s): array
    {
        return [
            'categorie' => [$this->categories->parId($o->categorieId)?->libelle, $this->categories->parId($s->categorieId)?->libelle],
            'designation' => [$o->designation, $s->designation],
            'marque' => [$o->marque, $s->marque],
            'modele' => [$o->modele, $s->modele],
            'couleur' => [$o->couleur, $s->couleur],
            'numero_serie' => [$o->numeroSerie, $s->numeroSerie],
            'numero_marquage' => [$o->numeroMarquage, $s->numeroMarquage],
            'taille' => [$o->taille, $s->taille],
            'etat' => [$this->libelle($o->etatId), $this->libelle($s->etatId)],
            'destination' => [$this->libelle($o->destinationId), $this->libelle($s->destinationId)],
            'lieu' => [$this->lieux->parId($o->lieuId)?->nom, $this->lieux->parId($s->lieuId)?->nom],
            'date_entree' => [$o->dateEntree->format('Y-m-d'), $s->dateEntree->format('Y-m-d')],
            'mode_entree' => [$this->libelle($o->modeEntreeId), $this->libelle($s->modeEntreeId)],
            'prix_vente_envisage' => [$o->prixVenteEnvisage, $s->prixVenteEnvisage],
            // Tiers noté par son numéro, jamais par son nom (ADR 0016).
            'provenance' => [null === $o->provenanceId ? null : GestionTiers::code($o->provenanceId), null === $s->provenanceId ? null : GestionTiers::code($s->provenanceId)],
            'proprietaire' => [null === $o->proprietaireId ? null : GestionTiers::code($o->proprietaireId), null === $s->proprietaireId ? null : GestionTiers::code($s->proprietaireId)],
            'commentaire' => [$o->commentaire, $s->commentaire],
        ];
    }

    public function estModeConfie(int $modeEntreeId): bool
    {
        return self::MODE_CONFIE === $this->listes->valeur($modeEntreeId)?->code;
    }

    private function libelle(int $valeurId): ?string
    {
        return $this->listes->valeur($valeurId)?->libelle;
    }

    private static function aujourdhui(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('today');
    }
}
