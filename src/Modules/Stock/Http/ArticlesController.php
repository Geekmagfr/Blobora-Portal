<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Http;

use PortailAsso\Core\Http\Controller\ControleurAbstrait;
use PortailAsso\Core\Infrastructure\Persistence\JournalLecteur;
use PortailAsso\Core\Infrastructure\Persistence\ListeDepot;
use PortailAsso\Core\Infrastructure\Persistence\TiersDepot;
use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Modules\Stock\Domain\Article\Article;
use PortailAsso\Modules\Stock\Domain\Article\EtatArticle;
use PortailAsso\Modules\Stock\Domain\Article\ReglesArticle;
use PortailAsso\Modules\Stock\Domain\Article\TypeMouvementArticle;
use PortailAsso\Modules\Stock\Domain\Disponibilite;
use PortailAsso\Modules\Stock\Domain\Objet;
use PortailAsso\Modules\Stock\Infrastructure\ArticleDepot;
use PortailAsso\Modules\Stock\Infrastructure\InterventionDepot;
use PortailAsso\Modules\Stock\Infrastructure\LieuDepot;
use PortailAsso\Modules\Stock\Infrastructure\ObjetDepot;
use PortailAsso\Modules\Stock\Service\ChampsStock;
use PortailAsso\Modules\Stock\Service\Corbeille\CorbeilleArticles;
use PortailAsso\Modules\Stock\Service\GestionArticles;
use PortailAsso\Modules\Stock\Service\SaisieRapide;

/**
 * Articles (SPECIFICATION.md §5) : liste avec « à recommander », fiche avec
 * quantités par lieu et mouvements, création, correction ; pièces consommées
 * sur une intervention ; pièces récupérées sur un vélo démonté.
 */
final class ArticlesController extends ControleurAbstrait
{
    private const CHAMPS = ['designation', 'categorie', 'marque', 'reference', 'unite', 'etat', 'seuil_alerte', 'prix_unitaire', 'commentaire', 'quantite_initiale', 'lieu_initial', 'version'];

    public function __construct(
        private readonly Vues $vues,
        private readonly GestionArticles $gestion,
        private readonly ArticleDepot $articles,
        private readonly LieuDepot $lieux,
        private readonly ListeDepot $listes,
        private readonly TiersDepot $tiers,
        private readonly ObjetDepot $objets,
        private readonly InterventionDepot $interventions,
        private readonly JournalLecteur $journal,
        private readonly ChampsStock $champs,
        private readonly CorbeilleArticles $corbeille,
        private readonly SaisieRapide $saisieRapide,
    ) {
    }

    public function liste(Request $requete): Response
    {
        $q = \is_string($requete->query('q')) ? mb_substr(trim($requete->query('q')), 0, 100) : '';
        $categorie = (int) (\is_string($requete->query('categorie')) ? $requete->query('categorie') : 0);
        $lieu = (int) (\is_string($requete->query('lieu')) ? $requete->query('lieu') : 0);
        $aRecommander = '1' === $requete->query('a_recommander');
        $aCompleter = '1' === $requete->query('a_completer');
        $page = max(1, (int) (\is_string($requete->query('page')) ? $requete->query('page') : 1));
        $cp = $this->champs->filtres($this->champs->articles(), null, $requete->query('cp'), 'a');
        [$lignes, $total] = $this->articles->rechercher(['q' => $q, 'categorie' => $categorie, 'lieu' => $lieu, 'a_recommander' => $aRecommander, 'a_completer' => $aCompleter], $page, $cp['conditions']);

        return $this->vues->reponse('@stock/articles/liste.html.twig', [
            'lignes' => $lignes,
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / ArticleDepot::PAR_PAGE)),
            'filtres' => ['q' => $q, 'categorie' => $categorie, 'lieu' => $lieu, 'a_recommander' => $aRecommander, 'a_completer' => $aCompleter],
            'categories' => $this->gestion->valeursProposees('stock.categorie_article'),
            'lieux' => $this->optionsLieux(false),
            'nombre_a_recommander' => $this->articles->nombreARecommander(),
            'champs_filtres' => $cp['definitions'],
            'cp' => $cp['retenues'],
            'requete_cp' => $cp['requete'],
        ], $requete);
    }

    public function nouveau(Request $requete): Response
    {
        // Ajout rapide (ADR 0027) : quantité 1, lieu habituel, unité « Pièce », état « Neuf » ; la catégorie reste à choisir (« Autre » sinon).
        $valeurs = $this->saisieRapide->valeursArticle($this->utilisateur($requete));
        unset($valeurs['categorie']);

        return $this->formulaire($requete, null, $valeurs, []);
    }

    public function creer(Request $requete): Response
    {
        [$id, $erreurs] = $this->gestion->creer($requete->toutPost(), $this->utilisateur($requete));
        if (null === $id) {
            return $this->formulaire($requete, null, $this->saisie($requete), $erreurs, 422);
        }

        if ('autre' === $requete->post('suite')) {
            return $this->rediriger($requete, '/articles/nouveau', 'stock.ajout_rapide.cree_suivant', 'succes', ['code' => Article::codeDe($id)]);
        }

        return $this->rediriger($requete, '/articles/'.Article::codeDe($id), 'stock.articles.messages.cree');
    }

    public function fiche(Request $requete, string $code): Response
    {
        return $this->afficher($requete, $this->trouver($code));
    }

    public function edition(Request $requete, string $code): Response
    {
        $a = $this->trouver($code);

        return $this->formulaire($requete, $a, [
            'designation' => $a->designation, 'categorie' => (string) $a->categorieId, 'marque' => (string) $a->marque, 'reference' => (string) $a->reference,
            'unite' => (string) $a->uniteId, 'etat' => $a->etat->value, 'seuil_alerte' => ReglesArticle::formater($a->seuilAlerte),
            'prix_unitaire' => null === $a->prixUnitaire ? '' : str_replace('.', ',', $a->prixUnitaire), 'commentaire' => (string) $a->commentaire, 'version' => (string) $a->version,
        ], []);
    }

    public function enregistrer(Request $requete, string $code): Response
    {
        $article = $this->trouver($code);
        try {
            $erreurs = $this->gestion->modifier($article, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->formulaire($requete, $article, $this->saisie($requete), ['general' => $e->cleMessage], 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $article, $this->saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, '/articles/'.$article->code, 'stock.articles.messages.modifie');
    }

    public function mouvement(Request $requete, string $code, string $type): Response
    {
        $article = $this->trouver($code);
        $mouvement = TypeMouvementArticle::tryFrom($type);
        if (null === $mouvement || !\in_array($mouvement, TypeMouvementArticle::manuels(), true)) {
            throw HttpException::introuvable();
        }
        try {
            $erreurs = $this->gestion->mouvement($article, $mouvement, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->afficher($requete, $article, ['general' => $e->cleMessage], 409, $type);
        }
        if ([] !== $erreurs) {
            return $this->afficher($requete, $article, $erreurs, 422, $type);
        }

        return $this->rediriger($requete, '/articles/'.$article->code, 'stock.articles.messages.'.$type);
    }

    /** Pièce consommée par une intervention (formulaire de la fiche d'intervention). */
    public function consommer(Request $requete, string $id): Response
    {
        $intervention = $this->interventions->parId((int) $id) ?? throw HttpException::introuvable();
        try {
            $erreurs = $this->gestion->consommer($intervention, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/interventions/'.$intervention->id.'#pieces', $e->cleMessage, 'erreur');
        }
        if ([] !== $erreurs) {
            return $this->rediriger($requete, '/interventions/'.$intervention->id.'#pieces', (string) reset($erreurs), 'erreur');
        }

        return $this->rediriger($requete, '/interventions/'.$intervention->id.'#pieces', 'stock.articles.messages.piece_ajoutee');
    }

    public function retirerPiece(Request $requete, string $id, string $piece): Response
    {
        $intervention = $this->interventions->parId((int) $id) ?? throw HttpException::introuvable();
        try {
            $this->gestion->retirerPiece($intervention, (int) $piece, $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/interventions/'.$intervention->id.'#pieces', $e->cleMessage, 'erreur');
        }

        return $this->rediriger($requete, '/interventions/'.$intervention->id.'#pieces', 'stock.articles.messages.piece_retiree');
    }

    public function recuperation(Request $requete, string $code): Response
    {
        return $this->formulaireRecuperation($requete, $this->objet($code), ['article' => '', 'quantite' => '1', 'etat' => EtatArticle::Recuperation->value,
            'unite' => (string) $this->listes->valeurParCode('stock.unite', 'piece')?->id], []);
    }

    public function recuperer(Request $requete, string $code): Response
    {
        $objet = $this->objet($code);
        try {
            [$id, $erreurs] = $this->gestion->recuperer($objet, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->formulaireRecuperation($requete, $objet, $requete->toutPost(), ['general' => $e->cleMessage], 409);
        }
        if (null === $id) {
            return $this->formulaireRecuperation($requete, $objet, $requete->toutPost(), $erreurs, 422);
        }

        return $this->rediriger($requete, '/objets/'.$objet->code, 'stock.articles.messages.recuperee');
    }

    /** Mise à la corbeille (bénévole). Restauration : /corbeille. */
    public function corbeille(Request $requete, string $code): Response
    {
        $article = $this->trouver($code);
        try {
            $this->corbeille->mettre($article, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->afficher($requete, $this->trouver($code), ['general' => $e->cleMessage], 409);
        }

        return $this->rediriger($requete, '/articles', 'stock.corbeille.messages.article', 'succes', ['code' => $article->code]);
    }

    /** @param array<string, string> $erreurs */
    private function afficher(Request $requete, Article $article, array $erreurs = [], int $statut = 200, ?string $ouvert = null): Response
    {
        $total = $this->articles->total($article->id);

        return $this->vues->reponse('@stock/articles/fiche.html.twig', [
            'article' => $article,
            'categorie' => $this->listes->valeur($article->categorieId),
            'unite' => $this->listes->valeur($article->uniteId),
            'quantites' => $this->articles->quantites($article->id),
            'total' => $total,
            'a_recommander' => $article->aRecommander($total),
            'mouvements' => $this->articles->mouvements($article->id),
            'lieux' => $this->optionsLieux(true),
            'types_sortie' => array_map(static fn ($v): array => ['valeur' => (string) $v->id, 'libelle' => $v->libelle], $this->gestion->valeursProposees('stock.type_sortie')),
            'options_tiers' => $this->tiers->choix(null),
            'erreurs' => $erreurs,
            'saisie' => $requete->toutPost(),
            'ouvert' => $ouvert,
            'historique' => $this->journal->historique(GestionArticles::TYPE, $article->id, 30),
            'caracteristiques' => $this->champs->consultation($this->champs->articles(), null, null, $article->champsPerso),
        ], $requete, $statut);
    }

    /**
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaire(Request $requete, ?Article $article, array $valeurs, array $erreurs, int $statut = 200): Response
    {
        return $this->vues->reponse('@stock/articles/formulaire.html.twig', [
            'article' => $article,
            'valeurs' => $valeurs + array_fill_keys(self::CHAMPS, ''),
            'erreurs' => $erreurs,
            'champs_perso' => $this->champs->saisie($this->champs->articles(), $this->champs->definitionsArticles(), $article->champsPerso ?? [], $requete->estEcriture() ? $requete->post('cp', []) : null),
        ] + $this->optionsFiche($article), $requete, $statut);
    }

    /**
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaireRecuperation(Request $requete, Objet $objet, array $valeurs, array $erreurs, int $statut = 200): Response
    {
        return $this->vues->reponse('@stock/articles/recuperation.html.twig', [
            'objet' => $objet,
            'valeurs' => $valeurs + array_fill_keys(['article', 'lieu', 'quantite', 'motif', 'designation', 'categorie', 'marque', 'reference', 'unite', 'seuil_alerte', 'prix_unitaire', 'commentaire'], ''),
            'erreurs' => $erreurs,
            'options_articles' => $this->articles->choix(),
            'lieux' => $this->optionsLieux(true),
            'lieu_objet' => $objet->lieuId,
            'possible' => !$objet->estConfie() && !$objet->supprime && Disponibilite::Sorti !== $objet->disponibilite,
        ] + $this->optionsFiche(null), $requete, $statut);
    }

    /** @return array<string, mixed> */
    private function optionsFiche(?Article $article): array
    {
        $options = static fn (array $valeurs): array => array_map(static fn ($v): array => ['valeur' => (string) $v->id, 'libelle' => $v->libelle], $valeurs);

        return [
            'options_categories' => $options($this->gestion->valeursProposees('stock.categorie_article', $article?->categorieId)),
            'options_unites' => $options($this->gestion->valeursProposees('stock.unite', $article?->uniteId)),
            'options_etats' => array_map(static fn (EtatArticle $e): array => ['valeur' => $e->value, 'libelle' => 'stock.articles.etats.'.$e->value], EtatArticle::cases()),
            'lieux' => $this->optionsLieux(true),
        ];
    }

    /** @return list<array{valeur: string, libelle: string}> */
    private function optionsLieux(bool $actifsSeulement): array
    {
        $options = [];
        foreach ($this->lieux->tous() as $lieu) {
            if (!$actifsSeulement || $lieu->actif) {
                $options[] = ['valeur' => (string) $lieu->id, 'libelle' => $lieu->nom];
            }
        }

        return $options;
    }

    /** @return array<string, string> */
    private function saisie(Request $requete): array
    {
        $saisie = [];
        foreach (self::CHAMPS as $champ) {
            $valeur = $requete->post($champ);
            $saisie[$champ] = \is_string($valeur) ? $valeur : '';
        }

        return $saisie;
    }

    private function trouver(string $code): Article
    {
        $article = $this->articles->parCode(mb_strtoupper($code));
        if (null === $article || $article->supprime) {
            throw HttpException::introuvable();
        }

        return $article;
    }

    private function objet(string $code): Objet
    {
        return $this->objets->parCode(mb_strtoupper($code)) ?? throw HttpException::introuvable();
    }
}
