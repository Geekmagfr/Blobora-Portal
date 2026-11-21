<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Service\Corbeille;

use PortailAsso\Core\Domain\Corbeille\CorbeilleInterface;
use PortailAsso\Core\Domain\Corbeille\ElementCorbeille;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\JournalWriter;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Core\Service\PhotoService;
use PortailAsso\Modules\Stock\Domain\Article\Article;
use PortailAsso\Modules\Stock\Infrastructure\ArticleDepot;
use PortailAsso\Modules\Stock\Service\GestionArticles;

/**
 * Articles dans la corbeille (SPECIFICATION.md §19). Une fiche à la corbeille
 * disparaît des listes, des choix de pièces et du tableau de bord ; ses
 * quantités restent et reviennent avec elle. La suppression définitive retire
 * aussi ses quantités, ses mouvements et les pièces qu'il a fournies aux
 * interventions (décision du 20/11/2026 : tout supprimer) ; le journal reste.
 */
final class CorbeilleArticles implements CorbeilleInterface
{
    public function __construct(
        private readonly ArticleDepot $articles,
        private readonly PhotoService $photos,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    public function type(): string
    {
        return GestionArticles::TYPE;
    }

    public function libelle(): string
    {
        return 'stock.corbeille.articles';
    }

    /**
     * @param array<string, mixed> $saisie version
     *
     * @throws OperationRefusee conflit de version
     */
    public function mettre(Article $article, array $saisie, Utilisateur $auteur): void
    {
        if ($article->supprime) {
            return;
        }
        $version = (int) (\is_scalar($saisie['version'] ?? null) ? $saisie['version'] : 0);
        $this->connexion->transaction(function () use ($article, $version, $auteur): void {
            $requete = $this->connexion->pdo()->prepare('UPDATE stock_articles SET supprime_le = UTC_TIMESTAMP(), version = version + 1 WHERE id = :id AND version = :version AND supprime_le IS NULL');
            $requete->execute(['id' => $article->id, 'version' => $version]);
            if (1 !== $requete->rowCount()) {
                throw new OperationRefusee('stock.articles.erreurs.conflit');
            }
            $this->journal->ecrire($auteur, GestionArticles::TYPE, 'corbeille', ['entite_id' => $article->id, 'entite_code' => $article->code, 'ancienne' => $article->designation]);
        });
    }

    public function elements(): array
    {
        $requete = $this->connexion->pdo()->query('SELECT a.id, a.code, a.designation, a.supprime_le, c.libelle AS categorie FROM stock_articles a JOIN listes_valeurs c ON c.id = a.categorie_id '
            .'WHERE a.supprime_le IS NOT NULL ORDER BY a.supprime_le DESC, a.id DESC');

        return array_map(static fn (array $l): ElementCorbeille => new ElementCorbeille(GestionArticles::TYPE, (int) $l['id'], (string) $l['code'], (string) $l['designation'],
            new \DateTimeImmutable((string) $l['supprime_le'], new \DateTimeZone('UTC')), (string) $l['categorie']), $requete ? $requete->fetchAll(\PDO::FETCH_ASSOC) : []);
    }

    public function expirees(\DateTimeImmutable $avant): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT id FROM stock_articles WHERE supprime_le IS NOT NULL AND supprime_le < :avant ORDER BY id');
        $requete->execute(['avant' => $avant->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')]);

        return array_map('intval', $requete->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function restaurer(int $id, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($id, $auteur): void {
            $article = $this->dansLaCorbeille($id);
            $this->connexion->pdo()->prepare('UPDATE stock_articles SET supprime_le = NULL, version = version + 1 WHERE id = :id')->execute(['id' => $id]);
            $this->journal->ecrire($auteur, GestionArticles::TYPE, 'restauration', ['entite_id' => $id, 'entite_code' => $article->code, 'nouvelle' => $article->designation]);
        });
    }

    public function supprimerDefinitivement(int $id, ?Utilisateur $auteur): void
    {
        $fichiers = $this->connexion->transaction(function () use ($id, $auteur): array {
            $article = $this->dansLaCorbeille($id);
            $pdo = $this->connexion->pdo();
            $fichiers = $this->photos->detacherTout(GestionArticles::TYPE, $id);
            $nombres = [];
            foreach (['pieces' => 'stock_interventions_articles', 'mouvements' => 'stock_mouvements_articles', 'quantites' => 'stock_articles_quantites'] as $cle => $table) {
                $requete = $pdo->prepare("DELETE FROM {$table} WHERE article_id = :id");
                $requete->execute(['id' => $id]);
                $nombres[$cle] = $requete->rowCount();
            }
            $pdo->prepare('DELETE FROM stock_articles WHERE id = :id AND supprime_le IS NOT NULL')->execute(['id' => $id]);
            $this->journal->ecrire($auteur, GestionArticles::TYPE, 'suppression_definitive', [
                'entite_id' => $id,
                'entite_code' => $article->code,
                'ancienne' => $article->designation,
                'contexte' => $nombres + (null === $auteur ? ['purge_automatique' => true] : []),
            ]);

            return $fichiers;
        });
        $this->photos->effacerOrphelins($fichiers);
    }

    private function dansLaCorbeille(int $id): Article
    {
        $article = $this->articles->parId($id);
        if (null === $article || !$article->supprime) {
            throw new OperationRefusee('core.corbeille.erreurs.introuvable');
        }

        return $article;
    }
}
