<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Http;

use PortailAsso\Core\Domain\Fichier\FichierRefuse;
use PortailAsso\Core\Domain\Securite\Policy;
use PortailAsso\Core\Http\Controller\ControleurAbstrait;
use PortailAsso\Core\Http\Televersements;
use PortailAsso\Core\Infrastructure\Persistence\JournalLecteur;
use PortailAsso\Core\Infrastructure\Persistence\ListeDepot;
use PortailAsso\Core\Infrastructure\Persistence\TiersDepot;
use PortailAsso\Core\Infrastructure\Persistence\UtilisateurDepot;
use PortailAsso\Core\Kernel\Environnement;
use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Kernel;
use PortailAsso\Core\Kernel\Traducteur;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Core\Service\PhotoService;
use PortailAsso\Modules\Stock\Domain\ActionConfie;
use PortailAsso\Modules\Stock\Domain\Disponibilite;
use PortailAsso\Modules\Stock\Domain\EtapeConfie;
use PortailAsso\Modules\Stock\Domain\Famille;
use PortailAsso\Modules\Stock\Domain\Objet;
use PortailAsso\Modules\Stock\Domain\Pret\StatutPret;
use PortailAsso\Modules\Stock\Infrastructure\ArticleDepot;
use PortailAsso\Modules\Stock\Infrastructure\CategorieDepot;
use PortailAsso\Modules\Stock\Infrastructure\FamilleDepot;
use PortailAsso\Modules\Stock\Infrastructure\InterventionDepot;
use PortailAsso\Modules\Stock\Infrastructure\LieuDepot;
use PortailAsso\Modules\Stock\Infrastructure\MouvementObjetDepot;
use PortailAsso\Modules\Stock\Infrastructure\ObjetDepot;
use PortailAsso\Modules\Stock\Infrastructure\PretDepot;
use PortailAsso\Modules\Stock\Infrastructure\RegroupementDepot;
use PortailAsso\Modules\Stock\Permissions;
use PortailAsso\Modules\Stock\Service\CataloguePublic;
use PortailAsso\Modules\Stock\Service\ChampsStock;
use PortailAsso\Modules\Stock\Service\Corbeille\CorbeilleObjets;
use PortailAsso\Modules\Stock\Service\GestionObjets;
use PortailAsso\Modules\Stock\Service\GestionReferentiels;
use PortailAsso\Modules\Stock\Service\GestionSorties;
use PortailAsso\Modules\Stock\Service\SaisieRapide;

/**
 * Objets : liste filtrée, création, fiche en consultation, édition explicite,
 * action « Déplacer », historique (SPECIFICATION.md §3.1, §4, §14).
 */
final class ObjetsController extends ControleurAbstrait
{
    /** Champs du formulaire de fiche, dans l'ordre d'affichage. */
    private const CHAMPS = ['nouveau_lieu', 'nouveau_lieu_type', 'provenance', 'proprietaire', 'categorie', 'designation', 'marque', 'modele', 'couleur', 'taille', 'numero_serie', 'numero_marquage',
        'etat', 'destination', 'lieu', 'date_entree', 'mode_entree', 'prix_vente_envisage', 'commentaire', 'version'];

    public function __construct(
        private readonly Vues $vues,
        private readonly ObjetDepot $objets,
        private readonly FamilleDepot $familles,
        private readonly CategorieDepot $categories,
        private readonly LieuDepot $lieux,
        private readonly ListeDepot $listes,
        private readonly MouvementObjetDepot $mouvements,
        private readonly GestionObjets $gestion,
        private readonly PhotoService $photos,
        private readonly JournalLecteur $journal,
        private readonly Policy $policy,
        private readonly Traducteur $traducteur,
        private readonly Kernel $kernel,
        private readonly TiersDepot $tiers,
        private readonly UtilisateurDepot $utilisateurs,
        private readonly PretDepot $prets,
        private readonly InterventionDepot $interventions,
        private readonly ArticleDepot $articles,
        private readonly ChampsStock $champs,
        private readonly RegroupementDepot $regroupements,
        private readonly CorbeilleObjets $corbeille,
        private readonly CataloguePublic $catalogue,
        private readonly SaisieRapide $saisieRapide,
        private readonly GestionSorties $sorties,
    ) {
    }

    /** Champs de fichier du formulaire de création : `photos[]` (plusieurs à la fois), et les deux champs d'avant la phase 29. */
    private const CHAMPS_PHOTO = ['photos', 'photo_camera', 'photo_galerie'];

    /** Photos jointes au plus en une fois (ajout rapide, ADR 0027). */
    public const PHOTOS_MAX = 10;

    public function liste(Request $requete): Response
    {
        $filtres = [];
        foreach (ObjetDepot::FILTRES as $nom) {
            $valeur = $requete->query($nom);
            $filtres[$nom] = \is_string($valeur) ? trim($valeur) : '';
        }
        if (!\in_array($filtres['vue'], ['', 'archives', 'tous'], true)) {
            $filtres['vue'] = '';
        }
        $page = max(1, (int) $requete->query('page', '1'));
        $cp = $this->champs->filtres($this->champs->objets(), $filtres['famille'], $requete->query('cp'), 'o');
        [$lignes, $total] = $this->objets->rechercher($filtres, $page, $cp['conditions']);
        $miniatures = $this->photos->principales(GestionObjets::TYPE, array_map(static fn (array $l): int => (int) $l['id'], $lignes));

        $categories = [];
        foreach ($this->familles->toutes() as $famille) {
            foreach ($this->categories->deLaFamille($famille->id) as $categorie) {
                if ('' === $filtres['famille'] || $filtres['famille'] === $famille->code) {
                    $categories[] = ['id' => $categorie->id, 'libelle' => $famille->libelle.' › '.$categorie->libelle];
                }
            }
        }

        return $this->vues->reponse('@stock/objets/liste.html.twig', [
            'lignes' => $lignes,
            'miniatures' => $miniatures,
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / ObjetDepot::PAR_PAGE)),
            'filtres' => $filtres,
            'filtres_actifs' => \count(array_filter($filtres, static fn (string $v): bool => '' !== $v)) - ('' !== $filtres['q'] ? 1 : 0) - ('' !== $filtres['vue'] ? 1 : 0) + \count($cp['retenues']),
            'requete_filtres' => implode('&', array_filter([http_build_query(array_filter($filtres, static fn (string $v): bool => '' !== $v)), $cp['requete']])),
            'champs_filtres' => $cp['definitions'],
            'cp' => $cp['retenues'],
            'familles' => $this->familles->toutes(),
            'categories' => $categories,
            'etats' => $this->listes->valeursActives('stock.etat'),
            'destinations' => $this->listes->valeursActives('stock.destination'),
            'lieux' => $this->lieux->tous(),
            'types_sortie' => $this->listes->valeursActives('stock.type_sortie'),
            'ventes' => 'archives' === $filtres['vue'] ? $this->objets->ventes($filtres, $cp['conditions']) : null,
        ], $requete);
    }

    public function nouveau(Request $requete): Response
    {
        $code = $requete->query('famille');
        $famille = \is_string($code) ? $this->familles->parCode($code) : null;
        $actives = array_values(array_filter($this->familles->toutes(), static fn (Famille $f): bool => $f->actif));
        // Ajout rapide (ADR 0027) : sans famille demandée, la première (Vélo) ; on en change d'une touche.
        if (null === $famille || !$famille->actif) {
            $famille = $actives[0] ?? null;
        }
        if (null === $famille) {
            return $this->vues->reponse('@stock/objets/choix_famille.html.twig', ['familles' => []], $requete);
        }

        return $this->formulaire($requete, $famille, null, $this->saisieRapide->valeursObjet($this->utilisateur($requete)), []);
    }

    public function creer(Request $requete): Response
    {
        $code = $requete->post('famille');
        $famille = \is_string($code) ? $this->familles->parCode($code) : null;
        if (null === $famille) {
            throw HttpException::introuvable();
        }
        $auteur = $this->utilisateur($requete);
        [$objet, $erreurs] = $this->gestion->creer($famille, $requete->toutPost(), $auteur, $this->peutCreerLieu($requete));
        $photos = $this->photosEnvoyees($requete);
        if (null === $objet) {
            return $this->formulaire($requete, $famille, null, $this->saisie($requete), $erreurs, 422, false, [] !== $photos);
        }

        // Photos jointes à la création : un refus n'annule pas l'objet, il est signalé.
        foreach ($photos as $televersement) {
            try {
                // Origine (is_uploaded_file) toujours vérifiée, sauf en environnement de test.
                $this->photos->ajouter(GestionObjets::TYPE, $objet->id, $objet->code, $televersement, $auteur, Environnement::Test !== $this->kernel->config()->environnement());
            } catch (FichierRefuse $e) {
                return $this->rediriger($requete, '/objets/'.$objet->code.'#photos', 'stock.objets.messages.cree_photo_refusee', 'erreur', [
                    'code' => $objet->code,
                    'raison' => $this->traducteur->t($e->cleMessage, $e->parametres),
                ]);
            }
        }

        if ('autre' === $requete->post('suite')) {
            return $this->rediriger($requete, '/objets/nouveau?famille='.rawurlencode($famille->code), 'stock.ajout_rapide.cree_suivant', 'succes', ['code' => $objet->code]);
        }

        return $this->rediriger($requete, '/objets/'.$objet->code, 'stock.objets.messages.cree', 'succes', ['code' => $objet->code]);
    }

    /** @return list<array<string, mixed>> fichiers réellement choisis dans le formulaire */
    private function photosEnvoyees(Request $requete): array
    {
        return Televersements::choisis($requete->fichiers(), self::CHAMPS_PHOTO, self::PHOTOS_MAX);
    }

    /** Créer un lieu depuis la fiche : gestionnaire, ou n'importe quel créateur tant qu'aucun lieu actif n'existe. */
    private function peutCreerLieu(Request $requete): bool
    {
        if ($this->policy->autorise($this->utilisateur($requete), Permissions::REFERENTIELS_GERER)) {
            return true;
        }
        foreach ($this->lieux->tous() as $lieu) {
            if ($lieu->actif) {
                return false;
            }
        }

        return true;
    }

    public function fiche(Request $requete, string $code): Response
    {
        $objet = $this->trouver($code);
        if ($objet->code !== $code) {
            return Response::redirection('/objets/'.$objet->code, 301);
        }

        return $this->afficherFiche($requete, $objet);
    }

    /**
     * Fiche en consultation, éventuellement avec le refus d'une action rapide
     * (objet confié…) : message général et erreurs par champ, statut 409 ou 422.
     *
     * @param array<string, string> $erreurs
     */
    public function afficherFiche(Request $requete, Objet $objet, array $erreurs = [], int $statut = 200): Response
    {
        return $this->vues->reponse('@stock/objets/fiche.html.twig', $this->contexteFiche($objet) + [
            'photos' => $this->photos->photos(GestionObjets::TYPE, $objet->id),
            'photos_max' => self::PHOTOS_MAX,
            'onglet' => 'fiche',
            'erreurs_action' => $erreurs,
            'regroupements_actifs' => $this->regroupements->actifs(),
        ], $requete, $statut);
    }

    public function historique(Request $requete, string $code): Response
    {
        $objet = $this->trouver($code);

        return $this->vues->reponse('@stock/objets/historique.html.twig', $this->contexteFiche($objet) + [
            'evenements' => $this->journal->historique(GestionObjets::TYPE, $objet->id, 200),
            'mouvements' => $this->mouvements->delObjet($objet->id),
            'onglet' => 'historique',
        ], $requete);
    }

    public function edition(Request $requete, string $code): Response
    {
        $objet = $this->trouver($code);
        $this->exigerModifiable($requete, $objet);

        return $this->formulaire($requete, $this->familleDe($objet), $objet, self::valeurs($objet), []);
    }

    public function enregistrer(Request $requete, string $code): Response
    {
        $objet = $this->trouver($code);
        $this->exigerModifiable($requete, $objet);
        try {
            $erreurs = $this->gestion->modifier($objet, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->formulaire($requete, $this->familleDe($objet), $objet, $this->saisie($requete), ['general' => $e->cleMessage], 409, true);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $this->familleDe($objet), $objet, $this->saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, '/objets/'.$objet->code, 'stock.objets.messages.modifie');
    }

    /** Mise à la corbeille (bénévole ; fiche archivée : gestionnaire). Restauration : /corbeille. */
    public function corbeille(Request $requete, string $code): Response
    {
        $objet = $this->trouver($code);
        $this->exigerModifiable($requete, $objet);
        try {
            $this->corbeille->mettre($objet, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->afficherFiche($requete, $this->trouver($code), ['general' => $e->cleMessage], 409);
        }

        return $this->rediriger($requete, '/objets', 'stock.corbeille.messages.objet', 'succes', ['code' => $objet->code]);
    }

    public function formulaireDeplacer(Request $requete, string $code): Response
    {
        $objet = $this->trouver($code);

        return $this->pageDeplacer($requete, $objet, ['lieu' => '', 'commentaire' => '', 'version' => (string) $objet->version], []);
    }

    public function deplacer(Request $requete, string $code): Response
    {
        $objet = $this->trouver($code);
        $saisie = [
            'lieu' => self::texte($requete->post('lieu')),
            'commentaire' => self::texte($requete->post('commentaire')),
            'version' => self::texte($requete->post('version')),
        ];
        try {
            $erreurs = $this->gestion->deplacer($objet, $saisie, $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            $relu = $this->trouver($code);

            return $this->pageDeplacer($requete, $relu, ['version' => (string) $relu->version] + $saisie, ['general' => $e->cleMessage], 409);
        }
        if ([] !== $erreurs) {
            return $this->pageDeplacer($requete, $objet, $saisie, $erreurs, 422);
        }

        return $this->rediriger($requete, '/objets/'.$objet->code, 'stock.objets.messages.deplace', 'succes', ['lieu' => (string) $this->lieux->parId((int) $saisie['lieu'])?->nom]);
    }

    /** Fiche archivée (objet sorti) : seul un gestionnaire la corrige (SPECIFICATION.md §19). */
    private function exigerModifiable(Request $requete, Objet $objet): void
    {
        if ($objet->estArchive() && !$this->policy->autorise($this->utilisateur($requete), Permissions::SORTIE_GERER)) {
            throw HttpException::interdit();
        }
    }

    public function trouver(string $code): Objet
    {
        $objet = $this->objets->parCode(strtoupper($code));
        if (null === $objet || $objet->supprime) {
            throw HttpException::introuvable();
        }

        return $objet;
    }

    private function familleDe(Objet $objet): Famille
    {
        return $this->familles->parId($objet->familleId) ?? throw HttpException::introuvable();
    }

    /** @return array<string, mixed> en-tête et valeurs lisibles communs à la fiche et à l'historique */
    private function contexteFiche(Objet $objet): array
    {
        $famille = $this->familleDe($objet);
        $etat = $this->listes->valeur($objet->etatId);

        return [
            'publie' => $this->catalogue->estPublie($objet->code),
            'objet' => $objet,
            'famille' => $famille,
            'categorie' => $this->categories->parId($objet->categorieId),
            'etat' => $etat,
            'destination' => $this->listes->valeur($objet->destinationId),
            'mode_entree' => $this->listes->valeur($objet->modeEntreeId),
            'lieu' => $this->lieux->parId($objet->lieuId),
            'provenance' => null === $objet->provenanceId ? null : ['id' => $objet->provenanceId, 'nom' => $this->tiers->nomDe($objet->provenanceId)],
            'proprietaire' => null === $objet->proprietaireId ? null : ['id' => $objet->proprietaireId, 'nom' => $this->tiers->nomDe($objet->proprietaireId)],
            'confie' => $this->contexteConfie($objet),
            'pret_actif' => $this->pretActif($objet),
            'sortie' => null === $objet->sortieId ? null : $this->sortieDe($objet->sortieId, $objet),
            'sortable' => !$objet->estConfie() && !$objet->estArchive() && !$objet->supprime,
            'pretable' => $famille->pretable && Disponibilite::Disponible === $objet->disponibilite && !$objet->aCompleter,
            'pret_bloque_a_completer' => $famille->pretable && Disponibilite::Disponible === $objet->disponibilite && $objet->aCompleter,
            'interventions' => $this->interventions->pourObjet($objet->id),
            'pieces_recuperees' => $this->articles->recupereesSur($objet->id),
            'peut_signaler' => !$objet->supprime && Disponibilite::Sorti !== $objet->disponibilite,
            'aujourdhui' => new \DateTimeImmutable('today'),
            'regroupements' => $this->regroupements->deLObjet($objet->id),
            'caracteristiques' => $this->champs->consultation($this->champs->objets(), $objet->familleId, $objet->categorieId, $objet->champsPerso),
        ];
    }

    /** @return array<string, mixed>|null type, date, prix, destinataire (nom si permis), auteur */
    private function sortieDe(int $mouvementId, ?Objet $objet = null): ?array
    {
        $sortie = $this->mouvements->detailSortie($mouvementId);
        if (null === $sortie) {
            return null;
        }

        $encaissement = $this->sorties->encaissementDe($sortie['id']);

        return $sortie + [
            'tiers_nom' => null === $sortie['tiers_id'] ? null : $this->tiers->nomDe($sortie['tiers_id']),
            'encaissement' => $encaissement,
            'adresse_encaisser' => null === $encaissement && null !== $objet ? $this->sorties->adresseEncaisser($objet, $sortie) : null,
        ];
    }

    /** @return array{id: int, code: string, reserve: bool, retour_prevu: \DateTimeImmutable, en_retard: bool}|null */
    private function pretActif(Objet $objet): ?array
    {
        $ligne = $this->prets->ligneActive($objet->id);
        $pret = null === $ligne ? null : $this->prets->parId($ligne['pret_id']);
        if (null === $pret) {
            return null;
        }

        return ['id' => $pret->id, 'code' => $pret->code(), 'reserve' => StatutPret::Reserve === $pret->statut, 'retour_prevu' => $pret->dateRetourPrevue,
            'debut' => $pret->dateDebut, 'en_retard' => $pret->enRetard(new \DateTimeImmutable('today'))];
    }

    /** @return array<string, mixed>|null étape, actions possibles, proposition de don, lieux d'un nouveau dépôt */
    private function contexteConfie(Objet $objet): ?array
    {
        if (!$objet->estConfie() || null === $objet->etapeConfie) {
            return null;
        }
        $lieux = [];
        if (EtapeConfie::Rendu === $objet->etapeConfie) {
            foreach ($this->lieux->tous() as $lieu) {
                if ($lieu->actif) {
                    $lieux[] = ['valeur' => (string) $lieu->id, 'libelle' => $lieu->nom];
                }
            }
        }

        return [
            'etape' => $objet->etapeConfie->value,
            'etapes' => array_map(static fn (EtapeConfie $e): string => $e->value, EtapeConfie::cases()),
            'rang' => (int) array_search($objet->etapeConfie, EtapeConfie::cases(), true),
            'actions' => array_map(static fn (ActionConfie $a): string => $a->value, $objet->etapeConfie->actions()),
            'don_possible' => $objet->etapeConfie->donPossible(),
            'don_propose_le' => $objet->donProposeLe,
            'don_propose_par' => null === $objet->donProposePar ? null : $this->utilisateurs->parId($objet->donProposePar)?->nomAffiche,
            'lieux_depot' => $lieux,
        ];
    }

    /**
     * @param array<string, string> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaire(Request $requete, Famille $famille, ?Objet $objet, array $valeurs, array $erreurs, int $statut = 200, bool $conflit = false, bool $photoPerdue = false): Response
    {
        $categories = [];
        foreach ($this->categories->deLaFamille($famille->id) as $categorie) {
            if ($categorie->actif || $categorie->id === $objet?->categorieId) {
                $categories[] = ['valeur' => (string) $categorie->id, 'libelle' => $categorie->libelle];
            }
        }
        $lieux = [];
        foreach ($this->lieux->tous() as $lieu) {
            if ($lieu->actif || $lieu->id === $objet?->lieuId) {
                $lieux[] = ['valeur' => (string) $lieu->id, 'libelle' => $lieu->nom];
            }
        }
        $options = [];
        foreach (array_keys(GestionObjets::LISTES) as $champ) {
            $options[$champ] = array_map(static fn ($v): array => ['valeur' => (string) $v->id, 'libelle' => $v->libelle], $this->gestion->valeursProposees($champ, $objet));
        }

        return $this->vues->reponse('@stock/objets/formulaire.html.twig', [
            'famille' => $famille,
            'objet' => $objet,
            'valeurs' => $valeurs + array_fill_keys(self::CHAMPS, ''),
            'erreurs' => $erreurs,
            'conflit' => $conflit,
            'options' => ['categorie' => $categories, 'lieu' => $lieux] + $options,
            'aujourdhui' => (new \DateTimeImmutable('today'))->format('Y-m-d'),
            'peut_creer_lieu' => null === $objet && $this->peutCreerLieu($requete),
            'types_lieu' => array_map(static fn ($v): array => ['valeur' => (string) $v->id, 'libelle' => $v->libelle], $this->listes->valeursActives(GestionReferentiels::LISTE_TYPES_LIEU)),
            'type_lieu_defaut' => (string) $this->listes->valeurParCode(GestionReferentiels::LISTE_TYPES_LIEU, 'atelier')?->id,
            'photo_perdue' => $photoPerdue,
            'options_tiers' => $this->tiers->choix($objet?->provenanceId),
            'options_proprietaires' => $this->tiers->choix($objet?->proprietaireId),
            'avec_proprietaire' => null === $objet || $objet->estConfie(),
            'taille_max_mo' => $this->photos->tailleMaximumMo(),
            'champs_perso' => $this->champs->saisie($this->champs->objets(), $this->champs->definitionsFamille($famille->id), $objet->champsPerso ?? [], $requete->estEcriture() ? $requete->post('cp', []) : null),
            // Ajout rapide (ADR 0027)
            'familles_actives' => array_values(array_filter($this->familles->toutes(), static fn (Famille $f): bool => $f->actif)),
            'designation_exemple' => $this->traducteur->t('stock.ajout_rapide.designation_exemple', ['famille' => $famille->libelle]),
            'valeur_confie' => (string) $this->listes->valeurParCode('stock.mode_entree', 'confie')?->id,
            'photos_max' => self::PHOTOS_MAX,
        ], $requete, $statut);
    }

    /**
     * @param array<string, string> $valeurs
     * @param array<string, string> $erreurs
     */
    private function pageDeplacer(Request $requete, Objet $objet, array $valeurs, array $erreurs, int $statut = 200): Response
    {
        $lieux = [];
        foreach ($this->lieux->tous() as $lieu) {
            if ($lieu->actif && $lieu->id !== $objet->lieuId) {
                $lieux[] = ['valeur' => (string) $lieu->id, 'libelle' => $lieu->nom];
            }
        }

        return $this->vues->reponse('@stock/objets/deplacer.html.twig', $this->contexteFiche($objet) + [
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
            'options_lieux' => $lieux,
        ], $requete, $statut);
    }

    /** @return array<string, string> */
    private function saisie(Request $requete): array
    {
        $saisie = [];
        foreach (self::CHAMPS as $champ) {
            $saisie[$champ] = self::texte($requete->post($champ));
        }

        return $saisie;
    }

    /** @return array<string, string> */
    private static function valeurs(Objet $o): array
    {
        return [
            'categorie' => (string) $o->categorieId,
            'designation' => $o->designation,
            'marque' => (string) $o->marque,
            'modele' => (string) $o->modele,
            'couleur' => (string) $o->couleur,
            'taille' => (string) $o->taille,
            'numero_serie' => (string) $o->numeroSerie,
            'numero_marquage' => (string) $o->numeroMarquage,
            'etat' => (string) $o->etatId,
            'destination' => (string) $o->destinationId,
            'lieu' => (string) $o->lieuId,
            'date_entree' => $o->dateEntree->format('Y-m-d'),
            'mode_entree' => (string) $o->modeEntreeId,
            'provenance' => (string) $o->provenanceId,
            'proprietaire' => (string) $o->proprietaireId,
            'prix_vente_envisage' => null === $o->prixVenteEnvisage ? '' : str_replace('.', ',', $o->prixVenteEnvisage),
            'commentaire' => (string) $o->commentaire,
            'version' => (string) $o->version,
        ];
    }

    private static function texte(mixed $valeur): string
    {
        return \is_string($valeur) ? $valeur : '';
    }
}
