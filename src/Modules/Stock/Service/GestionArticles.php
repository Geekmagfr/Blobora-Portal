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
use PortailAsso\Core\Service\GestionTiers;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Modules\Stock\Domain\Article\Article;
use PortailAsso\Modules\Stock\Domain\Article\EtatArticle;
use PortailAsso\Modules\Stock\Domain\Article\ReglesArticle;
use PortailAsso\Modules\Stock\Domain\Article\SaisieArticle;
use PortailAsso\Modules\Stock\Domain\Article\TypeMouvementArticle;
use PortailAsso\Modules\Stock\Domain\Disponibilite;
use PortailAsso\Modules\Stock\Domain\Intervention\Intervention;
use PortailAsso\Modules\Stock\Domain\Objet;
use PortailAsso\Modules\Stock\Domain\ReglesObjet;
use PortailAsso\Modules\Stock\Infrastructure\ArticleDepot;
use PortailAsso\Modules\Stock\Infrastructure\CiblesChampsStock;
use PortailAsso\Modules\Stock\Infrastructure\LieuDepot;

/**
 * Articles suivis en quantité (SPECIFICATION.md §5, ACCEPTANCE_TESTS phase 12) :
 * fiche, entrées, sorties, ajustements d'inventaire (motif obligatoire),
 * transferts, pièces consommées par une intervention (et retirées si saisies
 * par erreur), pièces récupérées sur un vélo démonté.
 *
 * Chaque mouvement modifie la quantité du lieu sous verrou, dans la même
 * transaction que son journal : une quantité ne devient jamais négative (refus
 * propre, puis CHECK de la base en dernier rempart).
 */
final class GestionArticles
{
    public const TYPE = 'stock.article';

    /** Types de sortie réservés aux objets. */
    private const SORTIES_EXCLUES = ['rendu_proprietaire'];

    public function __construct(
        private readonly ArticleDepot $articles,
        private readonly LieuDepot $lieux,
        private readonly ListeDepot $listes,
        private readonly TiersDepot $tiers,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
        private readonly ChampsPersonnalises $champs,
        private readonly CiblesChampsStock $cibles,
        private readonly SaisieRapide $saisieRapide,
    ) {
    }

    /**
     * Crée un article, avec une quantité initiale facultative (entrée dans un lieu).
     *
     * @param array<string, mixed> $saisie fiche + quantite_initiale, lieu_initial
     *
     * @return array{0: ?int, 1: array<string, string>}
     */
    public function creer(array $saisie, Utilisateur $auteur): array
    {
        // Ajout rapide (ADR 0027) : désignation, catégorie, unité et état ont une valeur par défaut.
        [$saisie, $aCompleter] = $this->saisieRapide->completerArticle($saisie, $auteur);
        [$donnees, $erreurs] = $this->validerFiche($saisie);
        $initiale = null;
        $lieuId = null;
        if ('' !== ReglesArticle::texte($saisie['quantite_initiale'] ?? null)) {
            $initiale = ReglesArticle::quantite($saisie['quantite_initiale']);
            if (null === $initiale) {
                $erreurs['quantite_initiale'] = 'stock.articles.erreurs.quantite';
            }
            $lieuId = $this->lieuActif($saisie['lieu_initial'] ?? null);
            if (null === $lieuId) {
                $erreurs['lieu_initial'] = 'stock.articles.erreurs.lieu';
            }
        }
        if (null === $donnees || [] !== $erreurs) {
            return [null, $erreurs];
        }
        $id = $this->connexion->transaction(function () use ($donnees, $initiale, $lieuId, $auteur, $aCompleter): int {
            $id = $this->articles->creer($donnees, $auteur->id);
            if ($aCompleter) {
                $this->articles->definirACompleter($id, true);
            }
            $this->journal->ecrire($auteur, self::TYPE, 'creation', ['entite_id' => $id, 'entite_code' => Article::codeDe($id), 'contexte' => ['designation' => $donnees->designation]]);
            if (null !== $initiale && null !== $lieuId) {
                $this->appliquer($id, Article::codeDe($id), TypeMouvementArticle::Entree, $lieuId, $initiale, [], $auteur, null);
            }

            return $id;
        });

        return [$id, []];
    }

    /**
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     *
     * @throws OperationRefusee fiche modifiée entre-temps
     */
    public function modifier(Article $article, array $saisie, Utilisateur $auteur): array
    {
        [$saisie] = $this->saisieRapide->completerArticle($saisie, $auteur);
        [$donnees, $erreurs] = $this->validerFiche($saisie, $article);
        if (null === $donnees || [] !== $erreurs) {
            return $erreurs;
        }
        $version = (int) (\is_scalar($saisie['version'] ?? null) ? $saisie['version'] : 0);
        $this->connexion->transaction(function () use ($article, $donnees, $version, $auteur): void {
            if (!$this->articles->modifier($article, $version, $donnees)) {
                throw new OperationRefusee('stock.articles.erreurs.conflit');
            }
            $this->articles->definirACompleter($article->id, false);
            $this->journal->ecrireModifications($auteur, self::TYPE, $article->id, $article->code, [
                'designation' => [$article->designation, $donnees->designation],
                'categorie' => [$this->libelle($article->categorieId), $this->libelle($donnees->categorieId)],
                'marque' => [$article->marque, $donnees->marque],
                'reference' => [$article->reference, $donnees->reference],
                'unite' => [$this->libelle($article->uniteId), $this->libelle($donnees->uniteId)],
                'etat' => [$article->etat->value, $donnees->etat->value],
                'seuil_alerte' => [ReglesArticle::formater($article->seuilAlerte), ReglesArticle::formater($donnees->seuilAlerte)],
                'prix_unitaire' => [$article->prixUnitaire, $donnees->prixUnitaire],
                'commentaire' => [$article->commentaire, $donnees->commentaire],
            ]);
            $this->champs->journaliser($auteur, self::TYPE, $article->id, $article->code, $this->cibles->articles(), $article->champsPerso, $donnees->champsPerso);
        });

        return [];
    }

    /**
     * Mouvement saisi sur la fiche : entrée, sortie, ajustement (quantité comptée), transfert.
     *
     * @param array<string, mixed> $saisie lieu, quantite (comptée pour un ajustement), destination, tiers, type_sortie, prix_total, motif
     *
     * @return array<string, string> erreurs
     *
     * @throws OperationRefusee stock insuffisant
     */
    public function mouvement(Article $article, TypeMouvementArticle $type, array $saisie, Utilisateur $auteur): array
    {
        if ($article->supprime || TypeMouvementArticle::Consommation === $type) {
            throw new OperationRefusee('stock.articles.erreurs.action');
        }
        $erreurs = [];
        $lieuId = TypeMouvementArticle::Entree === $type ? $this->lieuActif($saisie['lieu'] ?? null) : $this->lieuExistant($saisie['lieu'] ?? null);
        if (null === $lieuId) {
            $erreurs['lieu'] = 'stock.articles.erreurs.lieu';
        }
        $quantite = ReglesArticle::quantite($saisie['quantite'] ?? null, TypeMouvementArticle::Ajustement === $type);
        if (null === $quantite) {
            $erreurs['quantite'] = 'stock.articles.erreurs.quantite';
        }
        $motif = ReglesArticle::texte($saisie['motif'] ?? null);
        if (TypeMouvementArticle::Ajustement === $type && '' === $motif) {
            $erreurs['motif'] = 'stock.articles.erreurs.motif';
        } elseif (mb_strlen($motif) > ReglesArticle::LONGUEUR_TEXTE) {
            $erreurs['motif'] = 'stock.articles.erreurs.trop_long';
        }
        $liens = ['motif' => '' === $motif ? null : $motif];
        if (TypeMouvementArticle::Transfert === $type) {
            $liens['destination'] = $this->lieuActif($saisie['destination'] ?? null);
            if (null === $liens['destination'] || $liens['destination'] === $lieuId) {
                $erreurs['destination'] = 'stock.articles.erreurs.destination';
            }
        }
        if (TypeMouvementArticle::Sortie === $type) {
            $sortie = $this->valeur('stock.type_sortie', $saisie['type_sortie'] ?? null);
            if (null === $sortie || \in_array($sortie->code, self::SORTIES_EXCLUES, true)) {
                $erreurs['type_sortie'] = 'stock.articles.erreurs.type_sortie';
            } else {
                $liens['type_sortie'] = $sortie->id;
            }
        }
        if (\in_array($type, [TypeMouvementArticle::Entree, TypeMouvementArticle::Sortie], true)) {
            $tiersId = (int) (\is_scalar($saisie['tiers'] ?? null) ? $saisie['tiers'] : 0);
            if (0 !== $tiersId) {
                $tiers = $this->tiers->parId($tiersId);
                if (null === $tiers || $tiers->estAnonymise()) {
                    $erreurs['tiers'] = 'stock.articles.erreurs.tiers';
                } else {
                    $liens['tiers'] = $tiersId;
                }
            }
            if ('' !== ReglesArticle::texte($saisie['prix_total'] ?? null)) {
                $liens['prix_total'] = ReglesObjet::prix(ReglesArticle::texte($saisie['prix_total']));
                if (null === $liens['prix_total']) {
                    $erreurs['prix_total'] = 'stock.articles.erreurs.prix';
                }
            }
        }
        if ([] !== $erreurs || null === $lieuId || null === $quantite) {
            return $erreurs;
        }
        $this->connexion->transaction(function () use ($article, $type, $lieuId, $quantite, $liens, $auteur): void {
            $this->appliquer($article->id, $article->code, $type, $lieuId, $quantite, $liens, $auteur, null);
        });

        return [];
    }

    /**
     * Pièce consommée par une intervention ouverte : le stock baisse dans la même transaction.
     *
     * @param array<string, mixed> $saisie piece (« article:lieu »), quantite
     *
     * @return array<string, string> erreurs
     *
     * @throws OperationRefusee intervention fermée, stock insuffisant
     */
    public function consommer(Intervention $intervention, array $saisie, Utilisateur $auteur): array
    {
        if (!$intervention->statut->estOuverte()) {
            throw new OperationRefusee('stock.interventions.erreurs.action');
        }
        $erreurs = [];
        [$articleId, $lieuId] = array_map('intval', explode(':', \is_string($saisie['piece'] ?? null) ? $saisie['piece'].':' : ':', 3)) + [0, 0];
        $article = 0 === $articleId ? null : $this->articles->parId($articleId);
        if (null === $article || $article->supprime || null === $this->lieuExistant((string) $lieuId)) {
            $erreurs['piece'] = 'stock.articles.erreurs.piece';
        }
        $quantite = ReglesArticle::quantite($saisie['quantite'] ?? null);
        if (null === $quantite) {
            $erreurs['quantite_piece'] = 'stock.articles.erreurs.quantite';
        }
        if ([] !== $erreurs || null === $article || null === $quantite) {
            return $erreurs;
        }
        $this->connexion->transaction(function () use ($intervention, $article, $lieuId, $quantite, $auteur): void {
            $mouvement = $this->appliquer($article->id, $article->code, TypeMouvementArticle::Consommation, $lieuId, $quantite, ['intervention' => $intervention->id], $auteur, $intervention);
            $this->articles->consommer($intervention->id, $article->id, $lieuId, $quantite, $mouvement);
            $this->journal->ecrire($auteur, GestionInterventions::TYPE, 'piece_ajoutee', [
                'entite_id' => $intervention->id,
                'entite_code' => $intervention->code(),
                'contexte' => ['article' => $article->code, 'designation' => $article->designation, 'quantite' => ReglesArticle::formater($quantite), 'lieu' => $this->lieux->parId($lieuId)?->nom],
            ]);
        });

        return [];
    }

    /**
     * Retire une pièce saisie par erreur sur une intervention ouverte : le stock remonte
     * (mouvement de consommation positif), la ligne reste, marquée retirée.
     *
     * @throws OperationRefusee
     */
    public function retirerPiece(Intervention $intervention, int $pieceId, Utilisateur $auteur): void
    {
        if (!$intervention->statut->estOuverte()) {
            throw new OperationRefusee('stock.interventions.erreurs.action');
        }
        $piece = null;
        foreach ($this->articles->pieces($intervention->id) as $p) {
            if ($p['id'] === $pieceId && !$p['retiree']) {
                $piece = $p;
            }
        }
        if (null === $piece) {
            throw new OperationRefusee('stock.articles.erreurs.piece_retiree');
        }
        $this->connexion->transaction(function () use ($intervention, $piece, $auteur): void {
            $mouvement = $this->appliquer($piece['article_id'], $piece['code'], TypeMouvementArticle::Consommation, $piece['lieu_id'], $piece['quantite'],
                ['intervention' => $intervention->id, 'motif' => 'Retrait : pièce saisie par erreur sur '.$intervention->code()], $auteur, $intervention, retrait: true);
            if (!$this->articles->retirerPiece($piece['id'], $mouvement)) {
                throw new OperationRefusee('stock.articles.erreurs.piece_retiree');
            }
            $this->journal->ecrire($auteur, GestionInterventions::TYPE, 'piece_retiree', [
                'entite_id' => $intervention->id,
                'entite_code' => $intervention->code(),
                'contexte' => ['article' => $piece['code'], 'quantite' => ReglesArticle::formater($piece['quantite'])],
            ]);
        });
    }

    /**
     * Pièce récupérée sur un vélo de l'association (démontage) : article existant, ou créé
     * sur place à l'état « récupération » (décision du 20/11/2026) ; entrée liée à l'objet.
     *
     * @param array<string, mixed> $saisie article (id ou « nouveau » + champs de fiche), lieu, quantite, motif
     *
     * @return array{0: ?int, 1: array<string, string>} article, erreurs
     *
     * @throws OperationRefusee objet confié, sorti ou dans la corbeille
     */
    public function recuperer(Objet $objet, array $saisie, Utilisateur $auteur): array
    {
        if ($objet->estConfie() || $objet->supprime || Disponibilite::Sorti === $objet->disponibilite) {
            throw new OperationRefusee('stock.articles.erreurs.recuperation_impossible');
        }
        $erreurs = [];
        $nouveau = 'nouveau' === ($saisie['article'] ?? null);
        $article = null;
        $donnees = null;
        if ($nouveau) {
            [$donnees, $erreursFiche] = $this->validerFiche(['etat' => EtatArticle::Recuperation->value] + $saisie, null, false);
            $erreurs += $erreursFiche;
        } else {
            $article = $this->articles->parId((int) (\is_scalar($saisie['article'] ?? null) ? $saisie['article'] : 0));
            if (null === $article || $article->supprime) {
                $erreurs['article'] = 'stock.articles.erreurs.article';
            }
        }
        $lieuId = $this->lieuActif($saisie['lieu'] ?? null);
        if (null === $lieuId) {
            $erreurs['lieu'] = 'stock.articles.erreurs.lieu';
        }
        $quantite = ReglesArticle::quantite($saisie['quantite'] ?? null);
        if (null === $quantite) {
            $erreurs['quantite'] = 'stock.articles.erreurs.quantite';
        }
        $motif = ReglesArticle::texte($saisie['motif'] ?? null);
        if (mb_strlen($motif) > ReglesArticle::LONGUEUR_TEXTE) {
            $erreurs['motif'] = 'stock.articles.erreurs.trop_long';
        }
        if ([] !== $erreurs || null === $lieuId || null === $quantite || (null === $article && null === $donnees)) {
            return [null, $erreurs];
        }
        $id = $this->connexion->transaction(function () use ($objet, $article, $donnees, $lieuId, $quantite, $motif, $auteur): int {
            if (null === $article && null !== $donnees) {
                $id = $this->articles->creer($donnees, $auteur->id);
                $code = Article::codeDe($id);
                $this->journal->ecrire($auteur, self::TYPE, 'creation', ['entite_id' => $id, 'entite_code' => $code, 'contexte' => ['designation' => $donnees->designation, 'objet_source' => $objet->code]]);
            } elseif (null !== $article) {
                $id = $article->id;
                $code = $article->code;
            } else {
                throw new \LogicException('Article ou fiche attendu.');
            }
            $this->appliquer($id, $code, TypeMouvementArticle::Entree, $lieuId, $quantite, ['objet' => $objet->id, 'objet_code' => $objet->code, 'motif' => '' === $motif ? null : $motif], $auteur, null);
            $this->journal->ecrire($auteur, GestionObjets::TYPE, 'piece_recuperee', [
                'entite_id' => $objet->id,
                'entite_code' => $objet->code,
                'commentaire' => '' === $motif ? null : $motif,
                'contexte' => ['article' => $code, 'quantite' => ReglesArticle::formater($quantite)],
            ]);

            return $id;
        });

        return [$id, []];
    }

    /**
     * Valeurs proposées pour une liste : actives, plus la valeur actuelle d'une fiche corrigée.
     *
     * @return list<ValeurListe>
     */
    public function valeursProposees(string $liste, ?int $actuelle = null): array
    {
        $definition = $this->listes->liste($liste);
        if (null === $definition) {
            return [];
        }
        $valeurs = array_filter($this->listes->valeurs($definition->id), static fn (ValeurListe $v): bool => !$v->estFusionnee() && ($v->actif || $v->id === $actuelle));
        if ('stock.type_sortie' === $liste) {
            $valeurs = array_filter($valeurs, static fn (ValeurListe $v): bool => !\in_array($v->code, self::SORTIES_EXCLUES, true));
        }

        return array_values($valeurs);
    }

    /**
     * Écrit le mouvement et met à jour la (les) quantité(s) sous verrou ; refuse un stock négatif.
     * `$quantite` est positive : le sens dépend du type (ajustement : quantité comptée).
     *
     * @param array<string, int|string|null> $liens
     *
     * @throws OperationRefusee stock insuffisant
     */
    private function appliquer(int $articleId, string $code, TypeMouvementArticle $type, int $lieuId, string $quantite, array $liens, Utilisateur $auteur, ?Intervention $intervention, bool $retrait = false): int
    {
        $disponible = $this->articles->quantiteVerrouillee($articleId, $lieuId);
        $centiemes = ReglesArticle::centiemes($quantite);
        $effet = match ($type) {
            TypeMouvementArticle::Entree => $centiemes,
            TypeMouvementArticle::Consommation => $retrait ? $centiemes : -$centiemes,
            TypeMouvementArticle::Sortie, TypeMouvementArticle::Transfert => -$centiemes,
            TypeMouvementArticle::Ajustement => $centiemes - ReglesArticle::centiemes($disponible),
        };
        if (TypeMouvementArticle::Ajustement === $type && 0 === $effet) {
            throw new OperationRefusee('stock.articles.erreurs.ajustement_nul');
        }
        if (ReglesArticle::centiemes($disponible) + $effet < 0) {
            throw new OperationRefusee('stock.articles.erreurs.stock_insuffisant');
        }
        $destination = isset($liens['destination']) ? (int) $liens['destination'] : null;
        if (null !== $destination) {
            $this->articles->quantiteVerrouillee($articleId, $destination);
        }
        $enregistre = TypeMouvementArticle::Transfert === $type ? $quantite : ReglesArticle::decimal($effet);
        $mouvement = $this->articles->ajouterMouvement($articleId, $type, $lieuId, $enregistre, $auteur->id, $liens);
        $this->articles->modifierQuantite($articleId, $lieuId, ReglesArticle::decimal($effet));
        if (null !== $destination) {
            $this->articles->modifierQuantite($articleId, $destination, $quantite);
        }
        $lieu = $this->lieux->parId($lieuId)?->nom;
        $this->journal->ecrire($auteur, self::TYPE, $retrait ? 'consommation_retiree' : $type->value, [
            'entite_id' => $articleId,
            'entite_code' => $code,
            'champ' => 'quantite',
            'ancienne' => ReglesArticle::formater($disponible),
            'nouvelle' => ReglesArticle::formater(ReglesArticle::decimal(ReglesArticle::centiemes($disponible) + $effet)),
            'commentaire' => isset($liens['motif']) ? (string) $liens['motif'] : null,
            'contexte' => array_filter([
                'lieu' => $lieu,
                'destination' => null === $destination ? null : $this->lieux->parId($destination)?->nom,
                'intervention' => $intervention?->code(),
                'tiers' => isset($liens['tiers']) ? GestionTiers::code((int) $liens['tiers']) : null,
                'objet_source' => $liens['objet_code'] ?? null,
                'type_sortie' => isset($liens['type_sortie']) ? $this->libelle((int) $liens['type_sortie']) : null,
                'prix_total' => $liens['prix_total'] ?? null,
            ], static fn ($v): bool => null !== $v),
        ]);

        return $mouvement;
    }

    /**
     * @param array<string, mixed> $saisie
     *
     * @return array{0: ?SaisieArticle, 1: array<string, string>}
     */
    private function validerFiche(array $saisie, ?Article $article = null, bool $avecChamps = true): array
    {
        [$donnees, $erreurs] = ReglesArticle::valider($saisie);
        // Création rapide (récupération sur un vélo) : les champs personnalisés se complètent ensuite sur la fiche.
        if ($avecChamps) {
            $cible = $this->cibles->articles();
            $definitions = $this->champs->pour($cible);
            [$champs, $erreursChamps] = $this->champs->valider($cible, $definitions, $saisie['cp'] ?? null, $article->champsPerso ?? []);
            $erreurs += $erreursChamps;
            $donnees = $donnees?->avecChamps($champs, $this->champs->texteRecherche($definitions, $champs));
        }
        if (null !== $donnees) {
            if (null === $this->valeur('stock.categorie_article', (string) $donnees->categorieId, $article?->categorieId)) {
                $erreurs['categorie'] = 'stock.articles.erreurs.categorie';
            }
            if (null === $this->valeur('stock.unite', (string) $donnees->uniteId, $article?->uniteId)) {
                $erreurs['unite'] = 'stock.articles.erreurs.unite';
            }
        }

        return [[] === $erreurs ? $donnees : null, $erreurs];
    }

    /** Valeur active (ou actuelle) de la liste, non fusionnée. */
    private function valeur(string $liste, mixed $id, ?int $actuelle = null): ?ValeurListe
    {
        $valeur = $this->listes->valeur((int) (\is_scalar($id) ? $id : 0));
        $definition = $this->listes->liste($liste);
        if (null === $valeur || null === $definition || $valeur->listeId !== $definition->id || $valeur->estFusionnee()) {
            return null;
        }

        return $valeur->actif || $valeur->id === $actuelle ? $valeur : null;
    }

    private function lieuActif(mixed $id): ?int
    {
        $lieu = $this->lieux->parId((int) (\is_scalar($id) ? $id : 0));

        return null !== $lieu && $lieu->actif ? $lieu->id : null;
    }

    private function lieuExistant(mixed $id): ?int
    {
        return $this->lieux->parId((int) (\is_scalar($id) ? $id : 0))?->id;
    }

    private function libelle(int $valeurId): ?string
    {
        return $this->listes->valeur($valeurId)?->libelle;
    }
}
