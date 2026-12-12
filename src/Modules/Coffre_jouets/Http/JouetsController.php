<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Http;

use Blobora\Core\Domain\Fichier\FichierRefuse;
use Blobora\Core\Domain\Listes\ValeurListe;
use Blobora\Core\Domain\Securite\PermissionsNoyau;
use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Http\Televersements;
use Blobora\Core\Infrastructure\Export\Csv;
use Blobora\Core\Infrastructure\Persistence\JournalLecteur;
use Blobora\Core\Infrastructure\Persistence\ListeDepot;
use Blobora\Core\Infrastructure\Persistence\ParametreDepot;
use Blobora\Core\Kernel\Environnement;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Coffre_jouets\Domain\DateObtention;
use Blobora\Modules\Coffre_jouets\Domain\Ecart;
use Blobora\Modules\Coffre_jouets\Domain\Montant;
use Blobora\Modules\Coffre_jouets\Domain\ReglesPret;
use Blobora\Modules\Coffre_jouets\Domain\StatutJouet;
use Blobora\Modules\Coffre_jouets\Domain\TypeSortie;
use Blobora\Modules\Coffre_jouets\Infrastructure\CoffreDepot;
use Blobora\Modules\Coffre_jouets\Infrastructure\FiltresJouets;
use Blobora\Modules\Coffre_jouets\Infrastructure\JouetDepot;
use Blobora\Modules\Coffre_jouets\Infrastructure\MouvementDepot;
use Blobora\Modules\Coffre_jouets\Infrastructure\PretDepot;
use Blobora\Modules\Coffre_jouets\Permissions;
use Blobora\Modules\Coffre_jouets\Service\GestionJouets;
use Blobora\Modules\Coffre_jouets\Service\GestionPrets;
use Blobora\Modules\Coffre_jouets\Service\Proches;

/** Jouets (SPECIFICATION §4.2, §4.4) : liste Grille / Liste, fiche, ajout, modification, transfert, sortie, corbeille. */
final class JouetsController extends ControleurCoffre
{
    private const COOKIE_AFFICHAGE = 'coffre_jouets_affichage';

    public function __construct(
        Policy $policy,
        PhotoService $photos,
        JouetDepot $jouets,
        private readonly Vues $vues,
        private readonly CoffreDepot $coffres,
        private readonly MouvementDepot $mouvements,
        private readonly ListeDepot $listes,
        private readonly Proches $proches,
        private readonly GestionJouets $gestion,
        private readonly JournalLecteur $journal,
        private readonly Kernel $kernel,
        private readonly Traducteur $traducteur,
        private readonly ParametreDepot $parametres,
        private readonly PretDepot $prets,
        private readonly GestionPrets $gestionPrets,
    ) {
        parent::__construct($policy, $photos, $jouets);
    }

    public function liste(Request $requete): Response
    {
        $montants = $this->montants($requete);
        $filtres = $this->filtres($requete, $montants);
        $affichage = $requete->query('affichage');
        $affichage = \in_array($affichage, ['grille', 'liste'], true) ? $affichage : ($requete->cookie(self::COOKIE_AFFICHAGE) ?? 'grille');
        $affichage = 'liste' === $affichage ? 'liste' : 'grille';
        $tri = \is_string($requete->query('tri')) && isset(JouetDepot::TRIS[$requete->query('tri')]) ? (string) $requete->query('tri') : 'recent';
        if ('prix' === $tri && !$montants) {
            $tri = 'recent';
        }
        $croissant = 'asc' === $requete->query('sens');
        $resultat = $this->jouets->rechercher(FiltresJouets::conditions($filtres), max(1, (int) $requete->query('page', '1')), $tri, $croissant);
        $ids = array_map(static fn (array $j): int => (int) $j['id'], $resultat['elements']);
        $parametres = FiltresJouets::adresse($filtres);
        $reponse = $this->vues->reponse('@coffre_jouets/jouets/liste.html.twig', [
            'filtres' => $filtres,
            'adresse' => $parametres,
            'parametres' => http_build_query($parametres),
            'parametres_tri' => http_build_query($parametres + ['affichage' => $affichage]),
            'filtres_actifs' => FiltresJouets::actifs($filtres),
            'lignes' => $resultat['elements'],
            'total' => $resultat['total'],
            'page' => $resultat['page'],
            'pages' => $resultat['pages'],
            'miniatures' => $this->miniatures($resultat['elements']),
            'proches' => $montants ? $this->jouets->prochesDe($ids) : [],
            'coffres' => $this->coffres->tous(true),
            'coffres_actifs' => $this->coffres->tous(),
            'choix' => [
                'proches' => $this->proches->choix(array_map('intval', array_filter($filtres['proche'], 'ctype_digit'))),
                'occasion' => $this->listes->valeursActives(GestionJouets::LISTES['occasion_id']),
                'categorie' => $this->listes->valeursActives(GestionJouets::LISTES['categorie_id']),
                'etat' => $this->listes->valeursActives(GestionJouets::LISTES['etat_id']),
                'marques' => $this->jouets->marques(),
                'obtentions' => $this->jouets->anneesObtention(),
            ],
            'affichage' => $affichage,
            'tri' => $tri,
            'croissant' => $croissant,
            'montants' => $montants,
            'corbeille' => $this->jouets->nombreDansLaCorbeille(),
        ], $requete);

        return null === $requete->query('affichage') ? $reponse : $reponse->avecCookie(self::COOKIE_AFFICHAGE, $affichage, ['max-age' => 31_536_000, 'path' => '/coffre-jouets']);
    }

    /**
     * Export CSV de la liste filtrée (SPECIFICATION §4.9) : colonnes de la vue Liste ;
     * les montants n'y figurent que pour qui les voit.
     */
    public function export(Request $requete): Response
    {
        $montants = $this->montants($requete);
        $csv = Csv::depuisReglage((string) $this->parametres->lire(Csv::PARAMETRE, 'point_virgule'));
        $colonnes = ['code', 'nom', 'coffre', 'marque', 'modele', 'reference', 'annee', 'categorie', 'etat', 'statut', 'mode', 'occasion', 'origine', 'obtention'];
        if ($montants) {
            $colonnes = [...$colonnes, 'prix_acquisition', 'prix_indicatif', 'valeur_actuelle', 'ecart'];
        }
        $corps = Csv::BOM.$csv->ligne(array_map(fn (string $c): string => $this->traducteur->t('coffre_jouets.export.colonnes.'.$c), $colonnes));
        $lignes = $this->jouets->toutes(FiltresJouets::conditions($this->filtres($requete, $montants)));
        $proches = $this->jouets->prochesDe(array_map(static fn (array $j): int => (int) $j['id'], $lignes));
        foreach ($lignes as $j) {
            $origine = 1 === (int) $j['achat_direct'] ? $this->traducteur->t('coffre_jouets.jouets.achat_direct')
                : implode(', ', array_map(static fn (array $p): string => (string) $p['nom'], $proches[(int) $j['id']] ?? []));
            $ecart = Ecart::calculer(Montant::depuisBase($j['prix_indicatif']), Montant::depuisBase($j['prix_acquisition']));
            $valeurs = [
                'code' => $j['code'], 'nom' => $j['nom'], 'coffre' => $j['coffre_nom'], 'marque' => $j['marque'], 'modele' => $j['modele'],
                'reference' => $j['reference'], 'annee' => null === $j['annee'] ? null : (string) $j['annee'], 'categorie' => $j['categorie'], 'etat' => $j['etat'],
                'statut' => $this->traducteur->t('coffre_jouets.statuts.'.$j['statut_cache']),
                'mode' => null === $j['mode_acquisition'] ? null : $this->traducteur->t('coffre_jouets.jouets.modes.'.$j['mode_acquisition']),
                'occasion' => $j['occasion'], 'origine' => $origine,
                'obtention' => DateObtention::saisie($j['obtention_date'], $j['obtention_precision']),
                'prix_acquisition' => $csv->montant(null === $j['prix_acquisition'] ? null : (string) $j['prix_acquisition']),
                'prix_indicatif' => $csv->montant(null === $j['prix_indicatif'] ? null : (string) $j['prix_indicatif']),
                'valeur_actuelle' => $csv->montant(null === $j['valeur_actuelle'] ? null : (string) $j['valeur_actuelle']),
                'ecart' => null === $ecart ? null : $csv->montant(($ecart['montant'] < 0 ? '-' : '').Montant::versBase(abs($ecart['montant']))),
            ];
            $corps .= $csv->ligne(array_map(static fn (string $c): ?string => null === $valeurs[$c] || '' === $valeurs[$c] ? null : (string) $valeurs[$c], $colonnes));
        }

        return new Response($corps, 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="jouets-'.(new \DateTimeImmutable('today'))->format('Y-m-d').'.csv"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function nouveau(Request $requete): Response
    {
        $coffre = $requete->query('coffre');
        $coffre = \is_string($coffre) && ctype_digit($coffre) ? $coffre : (string) ($this->jouets->dernierCoffreDe($this->utilisateur($requete)->id) ?? $this->coffres->commun());

        return $this->formulaire($requete, null, ['coffre_id' => $coffre], [], []);
    }

    public function creer(Request $requete): Response
    {
        $auteur = $this->utilisateur($requete);
        if (null !== ($refus = $this->refusTiers($requete))) {
            return $this->formulaire($requete, null, $requete->toutPost(), $refus, [], 403);
        }
        [$code, $erreurs, $doublons] = $this->gestion->creer($requete->toutPost(), $auteur);
        if (null === $code) {
            return $this->formulaire($requete, null, $requete->toutPost(), $erreurs, $doublons, 422);
        }
        $message = $this->televerser($requete, $code, ['photos', 'photo'], 'photo', GestionJouets::PHOTOS_CREATION_MAX);
        if (null !== $message) {
            return $this->rediriger($requete, '/coffre-jouets/jouets/'.$code, $message[0], 'erreur', $message[1]);
        }

        return $this->rediriger($requete, '/coffre-jouets/jouets/'.$code, 'coffre_jouets.jouets.messages.cree');
    }

    public function fiche(Request $requete, string $code): Response
    {
        $j = $this->trouver($code);
        $id = (int) $j['id'];
        $montants = $this->montants($requete);
        $statut = StatutJouet::calculer(false, TypeSortie::tryFrom((string) $j['sortie_type']), null !== $j['pret_id']);
        $preter = $this->policy->autorise($this->utilisateur($requete), Permissions::PRETER);
        $aujourdhui = GestionJouets::aujourdhui()->format('Y-m-d');

        return $this->vues->reponse('@coffre_jouets/jouets/fiche.html.twig', [
            'j' => $j,
            'statut' => $statut->value,
            'sorti' => $statut->estSorti(),
            'prete' => null !== $j['pret_id'],
            'obtention' => DateObtention::saisie($j['obtention_date'], $j['obtention_precision']),
            'photos' => $this->photos->photos(GestionJouets::TYPE, $id),
            'visuels' => $this->photos->photos(GestionJouets::TYPE_VISUEL, $id),
            'notices' => $this->photos->photos(GestionJouets::TYPE_NOTICE, $id),
            'medias_max' => GestionJouets::MEDIAS_MAX,
            'taille_max_mo' => $this->photos->tailleMaximumMo(),
            'montants' => $montants,
            'prix' => $montants ? self::prix($j) : [],
            'ecart' => $montants ? Ecart::calculer(Montant::depuisBase($j['prix_indicatif']), Montant::depuisBase($j['prix_acquisition'])) : null,
            'proches' => $this->jouets->proches($id),
            'mouvements' => $this->mouvements->duJouet($id),
            'evenements' => $this->journal->historique(GestionJouets::TYPE, $id),
            'coffres' => array_values(array_filter($this->coffres->tous(), static fn (array $c): bool => $c['id'] !== (int) $j['coffre_id'])),
            'motifs' => $this->listes->valeursActives(GestionJouets::LISTE_MOTIFS),
            'tiers' => $this->proches->tousLesTiers(),
            'types_sortie' => array_map(static fn (TypeSortie $t): string => $t->value, TypeSortie::cases()),
            'destinataire' => null === $j['sortie_tiers_id'] ? null : $this->proches->nom((int) $j['sortie_tiers_id']),
            'aujourdhui' => $aujourdhui,
            // Le Lecteur voit qu'un jouet est prêté, jamais à qui (SPECIFICATION §4.5).
            'pret' => $preter && null !== $j['pret_id'] ? $this->prets->enCoursDuJouet($id) : null,
            'prets' => $preter ? $this->prets->duJouet($id) : [],
            'etats' => $preter ? $this->listes->valeursActives(GestionJouets::LISTES['etat_id']) : [],
            'creer_tiers' => $this->peutCreerTiers($requete),
            'pret_valeurs' => ['date_debut' => $aujourdhui, 'retour_prevu' => ReglesPret::retourPropose($aujourdhui, $this->gestionPrets->duree())],
        ], $requete);
    }

    /** Case « Proposer au public » (SPECIFICATION §4.8), réservée à qui peut modifier ; jamais pour un jouet sorti ou prêté. */
    public function proposer(Request $requete, string $code): Response
    {
        $j = $this->trouver($code);
        try {
            $public = $this->gestion->proposerAuPublic((int) $j['id'], '1' === $requete->post('public'), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/coffre-jouets/jouets/'.$code, $e->cleMessage, 'erreur', $e->parametres);
        }

        return $this->rediriger($requete, '/coffre-jouets/jouets/'.$code, $public ? 'coffre_jouets.public.messages.propose' : 'coffre_jouets.public.messages.retire');
    }

    public function edition(Request $requete, string $code): Response
    {
        $j = $this->trouver($code);
        if (null !== $j['sortie_type']) {
            return $this->rediriger($requete, '/coffre-jouets/jouets/'.$code, 'coffre_jouets.jouets.erreurs.sorti', 'erreur');
        }
        $valeurs = ['version' => (string) $j['version'], 'obtention' => DateObtention::saisie($j['obtention_date'], $j['obtention_precision']),
            'achat_direct' => 1 === (int) $j['achat_direct'] ? '1' : '', 'repartir' => 1 === (int) $j['parts_saisies'] ? '1' : ''];
        foreach (['nom', 'marque', 'modele', 'reference', 'annee', 'categorie_id', 'etat_id', 'occasion_id', 'mode_acquisition', 'notice_url', 'notes', 'coffre_id'] as $champ) {
            $valeurs[$champ] = null === $j[$champ] ? '' : (string) $j[$champ];
        }
        foreach (['prix_acquisition', 'prix_indicatif', 'valeur_actuelle'] as $champ) {
            $valeurs[$champ] = Montant::saisie(Montant::depuisBase($j[$champ]));
        }
        $proches = $this->jouets->proches((int) $j['id']);
        $valeurs['proches'] = array_map(static fn (array $p): string => (string) $p['tiers_id'], $proches);
        $valeurs['parts'] = [];
        foreach ($proches as $p) {
            $valeurs['parts'][(string) $p['tiers_id']] = Montant::saisie($p['part']);
        }

        return $this->formulaire($requete, $j, $valeurs, [], []);
    }

    public function enregistrer(Request $requete, string $code): Response
    {
        $j = $this->trouver($code);
        if (null !== ($refus = $this->refusTiers($requete))) {
            return $this->formulaire($requete, $j, $requete->toutPost(), $refus, [], 403);
        }
        try {
            [$erreurs, $remises, $doublons] = $this->gestion->modifier($j, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->formulaire($requete, $j, $requete->toutPost(), ['general' => $e->cleMessage], [], 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $j, $requete->toutPost(), $erreurs, $doublons, 422);
        }
        $message = $this->televerser($requete, $code, ['photos', 'photo'], 'photo', GestionJouets::MEDIAS_MAX);
        if (null !== $message) {
            return $this->rediriger($requete, '/coffre-jouets/jouets/'.$code, $message[0], 'erreur', $message[1]);
        }

        return $this->rediriger($requete, '/coffre-jouets/jouets/'.$code, $remises ? 'coffre_jouets.jouets.messages.parts_remises' : 'coffre_jouets.jouets.messages.enregistre', $remises ? 'alerte' : 'succes');
    }

    public function transferer(Request $requete, string $code): Response
    {
        $j = $this->trouver($code);
        try {
            $this->gestion->transferer([$j], (int) $requete->post('coffre_id', '0'), self::texte($requete, 'commentaire'), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/coffre-jouets/jouets/'.$code, $e->cleMessage, 'erreur', $e->parametres);
        }

        return $this->rediriger($requete, '/coffre-jouets/jouets/'.$code, 'coffre_jouets.transfert.messages.fait', 'succes', ['nombre' => 1]);
    }

    public function transfererSelection(Request $requete): Response
    {
        $jouets = $this->jouets->parCodes(self::codes($requete));
        try {
            $this->gestion->transferer($jouets, (int) $requete->post('coffre_id', '0'), self::texte($requete, 'commentaire'), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/coffre-jouets/jouets', $e->cleMessage, 'erreur', $e->parametres);
        }

        return $this->rediriger($requete, '/coffre-jouets/jouets', 'coffre_jouets.transfert.messages.fait', 'succes', ['nombre' => \count($jouets)]);
    }

    public function sortir(Request $requete, string $code): Response
    {
        $j = $this->trouver($code);
        try {
            $erreurs = $this->gestion->sortir((int) $j['id'], $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/coffre-jouets/jouets/'.$code, $e->cleMessage, 'erreur', $e->parametres);
        }
        if ([] !== $erreurs) {
            $textes = array_map(fn (string $cle): string => $this->traducteur->t($cle), array_values(array_unique($erreurs)));

            return $this->rediriger($requete, '/coffre-jouets/jouets/'.$code.'#sortie', 'coffre_jouets.sortie.erreurs.saisie', 'erreur', ['erreurs' => implode(' ', $textes)]);
        }

        return $this->rediriger($requete, '/coffre-jouets/jouets/'.$code, 'coffre_jouets.sortie.messages.sorti');
    }

    public function annulerSortie(Request $requete, string $code): Response
    {
        $j = $this->trouver($code);
        try {
            $this->gestion->annulerSortie((int) $j['id'], self::texte($requete, 'motif'), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/coffre-jouets/jouets/'.$code, $e->cleMessage, 'erreur', $e->parametres);
        }

        return $this->rediriger($requete, '/coffre-jouets/jouets/'.$code, 'coffre_jouets.sortie.messages.annulee');
    }

    public function corbeille(Request $requete, string $code): Response
    {
        $j = $this->trouver($code);
        try {
            $this->gestion->mettreALaCorbeille((int) $j['id'], $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/coffre-jouets/jouets/'.$code, $e->cleMessage, 'erreur', $e->parametres);
        }

        return $this->rediriger($requete, '/coffre-jouets/jouets', 'coffre_jouets.jouets.messages.corbeille', 'succes', ['nom' => (string) $j['nom']]);
    }

    /** La création rapide d'un proche suit les droits des tiers du noyau (SPECIFICATION §5). */
    private function peutCreerTiers(Request $requete): bool
    {
        return $this->policy->autorise($this->utilisateur($requete), PermissionsNoyau::TIERS_CREER);
    }

    /** @return array<string, string>|null erreur si un proche est créé sans le droit de créer un tiers */
    private function refusTiers(Request $requete): ?array
    {
        $nom = $requete->post('proche_nom');

        return \is_string($nom) && '' !== trim($nom) && !$this->peutCreerTiers($requete) ? ['proche_nom' => 'coffre_jouets.jouets.erreurs.tiers_interdit'] : null;
    }

    /**
     * Filtres de la liste lus dans l'adresse (JOU-02 : texte, coffres, vue, à compléter).
     *
     * @return array{q: string, coffre: list<int>, vue: string, a_completer: bool}
     */
    /** @return array<string, mixed> */
    private function filtres(Request $requete, bool $montants): array
    {
        return FiltresJouets::lire($requete->query(...), $montants);
    }

    /**
     * Fichiers choisis dans le formulaire, ajoutés après l'enregistrement.
     *
     * @param list<string> $champs
     *
     * @return array{0: string, 1: array<string, scalar>}|null message d'erreur
     */
    private function televerser(Request $requete, string $code, array $champs, string $nature, int $maximum): ?array
    {
        $fichiers = Televersements::choisis($requete->fichiers(), $champs, $maximum);
        if ([] === $fichiers) {
            return null;
        }
        $j = $this->trouver($code);
        try {
            $this->gestion->ajouterMedias($j, $nature, $fichiers, $this->utilisateur($requete), Environnement::Test !== $this->kernel->config()->environnement());
        } catch (FichierRefuse $e) {
            return [$e->cleMessage, $e->parametres];
        } catch (OperationRefusee $e) {
            return [$e->cleMessage, $e->parametres];
        }

        return null;
    }

    /**
     * @param array<string, mixed> $j
     *
     * @return array<string, string> montants affichables
     */
    private static function prix(array $j): array
    {
        $prix = [];
        foreach (['prix_acquisition', 'prix_indicatif', 'valeur_actuelle', 'sortie_prix'] as $champ) {
            $prix[$champ] = Montant::afficher(Montant::depuisBase($j[$champ]));
        }

        return $prix;
    }

    /**
     * @param array<string, mixed>|null $j
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     * @param list<array{id: int, nom: string}> $doublons
     */
    private function formulaire(Request $requete, ?array $j, array $valeurs, array $erreurs, array $doublons, int $statut = 200): Response
    {
        unset($valeurs['_csrf']);
        $proches = array_values(array_map('strval', array_filter(\is_array($valeurs['proches'] ?? null) ? $valeurs['proches'] : [], 'is_string')));
        $parts = \is_array($valeurs['parts'] ?? null) ? array_map(static fn (mixed $x): string => \is_scalar($x) ? (string) $x : '', $valeurs['parts']) : [];
        $simples = array_map(static fn (mixed $x): string => \is_scalar($x) ? (string) $x : '', array_diff_key($valeurs, ['proches' => 1, 'parts' => 1]));
        $listes = [];
        foreach (GestionJouets::LISTES as $champ => $code) {
            $listes[$champ] = array_values(array_filter($this->listes->valeurs($this->listes->liste($code)->id ?? 0),
                static fn (ValeurListe $v): bool => null === $v->fusionneDansId && ($v->actif || (string) $v->id === ($simples[$champ] ?? ''))));
        }
        $detailsOuverts = [] !== array_diff(array_keys($erreurs), ['nom', 'coffre_id', 'prix_acquisition', 'proches', 'origine', 'parts', 'general'])
            || null !== $j;

        return $this->vues->reponse('@coffre_jouets/jouets/formulaire.html.twig', [
            'j' => $j,
            'valeurs' => $simples,
            'proches_choisis' => $proches,
            'parts' => $parts,
            'erreurs' => $erreurs,
            'doublons' => $doublons,
            'coffres' => $this->coffres->tous(),
            'listes' => $listes,
            'proches' => $this->proches->choix(array_map('intval', $proches)),
            'peut_creer_tiers' => $this->peutCreerTiers($requete),
            'details_ouverts' => $detailsOuverts,
            'photos_max' => null === $j ? GestionJouets::PHOTOS_CREATION_MAX : GestionJouets::MEDIAS_MAX,
            'taille_max_mo' => $this->photos->tailleMaximumMo(),
            'annee_max' => (int) GestionJouets::aujourdhui()->format('Y'),
        ], $requete, $statut);
    }
}
