<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Maintenance;

use PortailAsso\Core\Domain\Maintenance\ControleInterface;
use PortailAsso\Core\Domain\Maintenance\Ecarts;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\JournalWriter;
use PortailAsso\Modules\Stock\Domain\Article\ReglesArticle;
use PortailAsso\Modules\Stock\Infrastructure\ArticleDepot;
use PortailAsso\Modules\Stock\Service\GestionArticles;

/**
 * Quantités de pièces par lieu comparées à la somme de leurs mouvements
 * (DATABASE.md : quantité dérivée, recalculable). Un cache : corrigé chaque
 * jour ; une quantité calculée négative (mouvements incohérents) est laissée
 * pour examen et reste signalée.
 */
final class ControleQuantites implements ControleInterface
{
    public function __construct(
        private readonly ArticleDepot $articles,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    public function code(): string
    {
        return 'stock.quantites';
    }

    public function libelle(): string
    {
        return 'stock.maintenance.quantites';
    }

    public function aide(): string
    {
        return 'stock.maintenance.quantites_aide';
    }

    public function automatique(): bool
    {
        return true;
    }

    public function verifier(): Ecarts
    {
        return Ecarts::depuis(array_map(
            static fn (array $e): string => sprintf('%s — %s : enregistrée %s, d\'après les mouvements %s', $e['code'], $e['lieu'], ReglesArticle::formater($e['enregistree']), ReglesArticle::formater($e['calculee'])),
            $this->articles->ecarts(),
        ));
    }

    public function reparer(?Utilisateur $auteur): int
    {
        return $this->connexion->transaction(function () use ($auteur): int {
            $corriges = 0;
            foreach ($this->articles->ecarts() as $e) {
                if (ReglesArticle::centiemes($e['calculee']) < 0) {
                    continue;
                }
                $this->articles->corrigerQuantite($e['article_id'], $e['lieu_id'], $e['calculee']);
                $this->journal->ecrire($auteur, GestionArticles::TYPE, 'recalcul', [
                    'entite_id' => $e['article_id'], 'entite_code' => $e['code'], 'champ' => 'quantite',
                    'ancienne' => ReglesArticle::formater($e['enregistree']), 'nouvelle' => ReglesArticle::formater($e['calculee']), 'contexte' => ['lieu' => $e['lieu']],
                ]);
                ++$corriges;
            }

            return $corriges;
        });
    }
}
