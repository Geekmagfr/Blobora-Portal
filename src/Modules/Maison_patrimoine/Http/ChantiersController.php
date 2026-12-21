<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Http;

use Blobora\Core\Domain\Champ\DefinitionChamp;
use Blobora\Core\Domain\Champ\TypeChamp;
use Blobora\Core\Domain\Journal\Evenement;
use Blobora\Core\Domain\Securite\PermissionsNoyau;
use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Infrastructure\Persistence\JournalLecteur;
use Blobora\Core\Infrastructure\Persistence\ListeDepot;
use Blobora\Core\Infrastructure\Persistence\TiersDepot;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\ChampsPersonnalises;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Maison_patrimoine\Domain\EtatChantier;
use Blobora\Modules\Maison_patrimoine\Domain\ModeleChantier;
use Blobora\Modules\Maison_patrimoine\Domain\Moment;
use Blobora\Modules\Maison_patrimoine\Domain\Montant;
use Blobora\Modules\Maison_patrimoine\Domain\Rattachement;
use Blobora\Modules\Maison_patrimoine\Infrastructure\CahierDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\ChantierDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\CibleChampsChantier;
use Blobora\Modules\Maison_patrimoine\Infrastructure\EquipementDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\FiltresChantiers;
use Blobora\Modules\Maison_patrimoine\Infrastructure\JalonDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\PieceDepot;
use Blobora\Modules\Maison_patrimoine\Service\ConflitDeVersion;
use Blobora\Modules\Maison_patrimoine\Service\GestionChantiers;
use Blobora\Modules\Maison_patrimoine\Service\GestionCouts;
use Blobora\Modules\Maison_patrimoine\Service\GestionInterventions;
use Blobora\Modules\Maison_patrimoine\Service\GestionJalons;
use Blobora\Modules\Maison_patrimoine\Service\GestionPhotos;
use Blobora\Modules\Maison_patrimoine\Service\ImpressionCahier;
use Blobora\Modules\Maison_patrimoine\Service\PresentationCouts;
use Blobora\Modules\Maison_patrimoine\Service\Saisie;

/** Liste, fiche, formulaire et état des chantiers (SPECIFICATION §4.2). */
final class ChantiersController extends ControleurMaison
{
    private const COOKIE_AFFICHAGE = 'maison_patrimoine_affichage';

    public function __construct(
        Policy $policy,
        ChantierDepot $chantiers,
        private readonly Vues $vues,
        private readonly GestionChantiers $gestion,
        private readonly GestionPhotos $gestionPhotos,
        private readonly GestionCouts $couts,
        private readonly GestionInterventions $interventions,
        private readonly EquipementDepot $equipements,
        private readonly JalonDepot $jalons,
        private readonly PieceDepot $pieces,
        private readonly CahierDepot $cahiers,
        private readonly ListeDepot $listes,
        private readonly TiersDepot $tiers,
        private readonly PhotoService $photos,
        private readonly JournalLecteur $journal,
        private readonly ChampsPersonnalises $champs,
        private readonly CibleChampsChantier $cible,
    ) {
        parent::__construct($policy, $chantiers);
    }

    public function liste(Request $requete): Response
    {
        $filtres = FiltresChantiers::lire($requete->query(...));
        $definitions = $this->champs->filtrables($this->cible);
        [$where, $parametres] = FiltresChantiers::conditions($filtres, Saisie::aujourdhui()->format('Y-m-d'));
        [$whereChamps, $parametresChamps, $retenues] = FiltresChantiers::champs($this->cible, $definitions, $requete->query('cp'));
        $resultat = $this->chantiers->rechercher([[...$where, ...$whereChamps], $parametres + $parametresChamps], max(1, (int) $requete->query('page', '1')));
        $affichage = $requete->query('affichage');
        $affichage = \in_array($affichage, ['cartes', 'tableau'], true) ? $affichage : $requete->cookie(self::COOKIE_AFFICHAGE);
        $affichage = 'tableau' === $affichage ? 'tableau' : 'cartes';
        $ids = array_map(static fn (array $c): int => (int) $c['id'], $resultat['elements']);
        $actifs = array_filter($filtres, static fn (string $v): bool => '' !== $v) + ([] === $retenues ? [] : ['cp' => $retenues]);
        $reponse = $this->vues->reponse('@maison_patrimoine/chantiers/liste.html.twig', [
            'filtres' => $filtres,
            'filtres_actifs' => \count($actifs) - ([] === $retenues ? 0 : 1) + \count($retenues),
            'parametres' => http_build_query($actifs),
            'chantiers' => $resultat['elements'],
            'total' => $resultat['total'],
            'page' => $resultat['page'],
            'pages' => $resultat['pages'],
            'avancements' => array_map(GestionJalons::avancement(...), $this->jalons->desChantiers($ids)),
            'principales' => $this->photos->principales(GestionChantiers::TYPE, $ids),
            'types' => $this->listes->valeursActives(GestionChantiers::LISTE_TYPES),
            'pieces' => $this->pieces->toutes(true),
            'annees' => $this->chantiers->annees(),
            'etats' => array_column(EtatChantier::cases(), 'value'),
            'champs_filtres' => $definitions,
            'cp' => $retenues,
            'affichage' => $affichage,
        ], $requete);

        return null === $requete->query('affichage') ? $reponse : $reponse->avecCookie(self::COOKIE_AFFICHAGE, $affichage, ['max-age' => 31_536_000, 'path' => '/maison-patrimoine']);
    }

    public function nouveau(Request $requete): Response
    {
        return $this->formulaire($requete, null, [], [], 200);
    }

    public function creer(Request $requete): Response
    {
        $finances = $this->refuserBudget($requete);
        [$code, $erreurs] = $this->gestion->creer($requete->toutPost(), $this->utilisateur($requete), $finances);
        if (null === $code) {
            return $this->formulaire($requete, null, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, self::adresse($code), 'maison_patrimoine.chantiers.messages.cree');
    }

    public function fiche(Request $requete, string $code): Response
    {
        return $this->afficher($requete, $this->chantier($code));
    }

    public function edition(Request $requete, string $code): Response
    {
        return $this->formulaire($requete, $this->chantier($code), [], [], 200);
    }

    public function enregistrer(Request $requete, string $code): Response
    {
        $c = $this->chantier($code);
        $finances = $this->refuserBudget($requete);
        try {
            $erreurs = $this->gestion->modifier($c, $requete->toutPost(), $this->utilisateur($requete), $finances);
        } catch (ConflitDeVersion) {
            return $this->formulaire($requete, $c, self::saisie($requete), ['general' => ConflitDeVersion::CLE], 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $c, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, self::adresse($code), 'maison_patrimoine.chantiers.messages.enregistre');
    }

    public function etat(Request $requete, string $code): Response
    {
        $c = $this->chantier($code);
        try {
            $erreurs = $this->gestion->changerEtat($c, $requete->toutPost(), $this->utilisateur($requete));
        } catch (ConflitDeVersion) {
            return $this->afficher($requete, $c, ['erreurs_etat' => ['general' => ConflitDeVersion::CLE]], 409);
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, self::adresse($code), $e->cleMessage, 'erreur', $e->parametres);
        }
        if ([] !== $erreurs) {
            return $this->afficher($requete, $c, ['erreurs_etat' => $erreurs, 'valeurs_etat' => self::saisie($requete)], 422);
        }
        $etat = $requete->post('etat');
        $avancement = GestionJalons::avancement($this->jalons->duChantier((int) $c['id']));
        $restants = null === $avancement ? 0 : $avancement['total'] - $avancement['faits'];
        if (EtatChantier::Termine->value === $etat && $restants > 0) {
            // Avertissement, pas un refus (§4.2.2).
            return $this->rediriger($requete, self::adresse($code), 'maison_patrimoine.chantiers.messages.termine_jalons', 'alerte', ['nombre' => $restants]);
        }

        return $this->rediriger($requete, self::adresse($code), 'maison_patrimoine.chantiers.messages.etat');
    }

    public function corbeille(Request $requete, string $code): Response
    {
        $c = $this->chantier($code);
        try {
            $this->gestion->mettreALaCorbeille((int) $c['id'], $this->utilisateur($requete), $this->finances($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, self::adresse($code), $e->cleMessage, 'erreur', $e->parametres);
        }

        return $this->rediriger($requete, '/maison-patrimoine/chantiers', 'maison_patrimoine.chantiers.messages.corbeille');
    }

    /**
     * Fiche du chantier ; les contrôleurs des jalons s'en servent pour réafficher une saisie refusée.
     *
     * @param array<string, mixed> $c
     * @param array<string, mixed> $retour erreurs et saisie à réafficher
     */
    public function afficher(Request $requete, array $c, array $retour = [], int $statut = 200): Response
    {
        $id = (int) $c['id'];
        $finances = $this->finances($requete);
        $r = Rattachement::chantier($c);
        $jalons = GestionJalons::avecEtat($this->jalons->duChantier($id));
        $galerie = $this->gestionPhotos->galerie($id);
        $cahier = $this->cahiers->duChantier($id);
        $filtre = ['moment' => $requete->query('moment'), 'piece_id' => $requete->query('piece'), 'jalon_id' => $requete->query('jalon')];
        $filtre = array_filter($filtre, static fn (mixed $v): bool => \is_string($v) && '' !== $v);
        $valeurs = ChampsPersonnalises::decoder($c['champs_perso']);
        $debuts = array_filter(array_map(static fn (array $j): ?string => $j['debut_reel'] ?? $j['fin_reelle'], $jalons));

        return $this->vues->reponse('@maison_patrimoine/chantiers/fiche.html.twig', $retour + [
            'c' => $c,
            'pieces' => $this->chantiers->pieces($id),
            'jalons' => $jalons,
            'avancement' => GestionJalons::avancement($jalons),
            // Un premier jalon a commencé : passer « En cours » est proposé, jamais imposé (§4.2.2).
            'proposer_en_cours' => EtatChantier::Envisage->value === $c['etat'] && [] !== $debuts,
            'debut_propose' => [] === $debuts ? Saisie::aujourdhui()->format('Y-m-d') : min($debuts),
            'cahier' => null === $cahier ? null : ['plan' => $cahier['plan'], 'remplies' => \count(ImpressionCahier::remplies($this->cahiers->rubriques($id)))],
            'nb_photos' => \count($galerie),
            'photos' => array_values(array_filter($galerie, static fn (array $p): bool => [] === array_filter($filtre, static fn (mixed $v, string $cle): bool => (string) $p[$cle] !== $v, \ARRAY_FILTER_USE_BOTH))),
            'photos_pieces' => array_filter(array_column($galerie, 'piece', 'piece_id')),
            'photos_jalons' => array_filter(array_column($galerie, 'jalon', 'jalon_id')),
            'photos_filtre' => $filtre,
            'photos_max' => GestionPhotos::PAR_CHANTIER,
            'moments' => array_column(Moment::cases(), 'value'),
            'comparaisons' => $this->gestionPhotos->comparaisons($id, $galerie),
            'couts' => $finances ? ['lignes' => $this->couts->lignes($id), 'bilan' => PresentationCouts::bilan($this->couts->bilans([$c])[$id])] : null,
            'r' => $r,
            'equipements' => $this->equipements->duChantier($id),
            'interventions' => $this->interventions->liste($r, $finances, $this->policy->autorise($this->utilisateur($requete), PermissionsNoyau::TIERS_CONSULTER)),
            'finances' => $finances,
            'champs' => $this->champs->affichage($this->cible, $this->champs->pour($this->cible), $valeurs),
            'evenements' => $this->historique($id, $finances),
            'aujourdhui' => Saisie::aujourdhui()->format('Y-m-d'),
            'erreurs_etat' => [], 'valeurs_etat' => [], 'erreurs_jalon' => [], 'valeurs_jalon' => [],
        ], $requete, $statut);
    }

    /** Un budget envoyé sans la permission `finances` est refusé, et non ignoré (§13). */
    private function refuserBudget(Request $requete): bool
    {
        $finances = $this->finances($requete);
        if (!$finances && \array_key_exists('budget', $requete->toutPost())) {
            throw HttpException::interdit();
        }

        return $finances;
    }

    /**
     * Historique du chantier ; budget et lignes financières seulement avec `finances` (§4.7).
     *
     * @return list<Evenement>
     */
    private function historique(int $id, bool $finances): array
    {
        $evenements = $this->journal->historique(GestionChantiers::TYPE, $id);
        if ($finances) {
            $evenements = [...$evenements, ...$this->journal->historique(GestionCouts::TYPE, $id)];
            usort($evenements, static fn (Evenement $a, Evenement $b): int => $b->le <=> $a->le);
        }

        return $evenements;
    }

    /**
     * @param array<string, mixed>|null $c chantier modifié
     * @param array<string, mixed> $saisie saisie réaffichée, vide au premier affichage
     * @param array<string, string> $erreurs
     */
    private function formulaire(Request $requete, ?array $c, array $saisie, array $erreurs, int $statut): Response
    {
        $finances = $this->finances($requete);
        $liees = null === $c ? [] : $this->chantiers->pieces((int) $c['id']);
        $valeurs = $saisie;
        if (null !== $c && [] === $saisie) {
            foreach (['titre', 'type_id', 'description', 'debut_prevu', 'fin_prevue', 'debut_reel', 'fin_reelle', 'version'] as $champ) {
                $valeurs[$champ] = null === $c[$champ] ? '' : (string) $c[$champ];
            }
            $valeurs['pieces'] = array_map(static fn (array $p): string => (string) $p['id'], $liees);
            if ($finances) {
                $valeurs['budget'] = Montant::saisie($this->chantiers->budget((int) $c['id']));
            }
        }
        $types = array_map(static fn ($v): array => ['valeur' => (string) $v->id, 'libelle' => $v->libelle], $this->listes->valeursActives(GestionChantiers::LISTE_TYPES));
        if (null !== $c && null !== $c['type_id'] && !\in_array((string) $c['type_id'], array_column($types, 'valeur'), true)) {
            $types[] = ['valeur' => (string) $c['type_id'], 'libelle' => (string) $c['type']];
        }
        $pieces = array_map(static fn (array $p): array => ['id' => $p['id'], 'nom' => $p['nom']], $this->pieces->toutes());
        foreach ($liees as $p) {
            if (!$p['actif']) {
                $pieces[] = ['id' => $p['id'], 'nom' => $p['nom']];
            }
        }
        $definitions = $this->champs->pour($this->cible);
        $actuelles = null === $c ? [] : ChampsPersonnalises::decoder($c['champs_perso']);

        return $this->vues->reponse('@maison_patrimoine/chantiers/formulaire.html.twig', [
            'c' => $c,
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
            'finances' => $finances,
            'types' => $types,
            'pieces' => $pieces,
            'modeles' => array_map(static fn (ModeleChantier $m): array => ['valeur' => $m->value, 'jalons' => $m->jalons()], ModeleChantier::cases()),
            'champs' => [
                'definitions' => $definitions,
                'valeurs' => $this->champs->pourFormulaire($definitions, $actuelles, [] === $saisie ? null : ($saisie['cp'] ?? [])),
                'categories' => [],
                'options' => ['tiers' => $this->choixTiers($definitions, $actuelles)],
            ],
            'aujourdhui' => Saisie::aujourdhui()->format('Y-m-d'),
        ], $requete, $statut);
    }

    /**
     * Tiers proposés dans les champs personnalisés : rien n'est lu s'il n'y en a pas de ce type.
     *
     * @param list<DefinitionChamp> $definitions
     * @param array<string, mixed> $valeurs
     *
     * @return list<array{valeur: string, libelle: string}>
     */
    private function choixTiers(array $definitions, array $valeurs): array
    {
        $duType = array_filter($definitions, static fn (DefinitionChamp $d): bool => TypeChamp::Tiers === $d->type);
        if ([] === $duType) {
            return [];
        }
        $choix = $this->tiers->choix();
        foreach ($duType as $d) {
            $id = $valeurs[$d->code] ?? null;
            if (\is_int($id) && !\in_array((string) $id, array_column($choix, 'valeur'), true)) {
                $choix[] = ['valeur' => (string) $id, 'libelle' => $this->tiers->nomDe($id) ?? 'T-'.$id];
            }
        }

        return $choix;
    }
}
