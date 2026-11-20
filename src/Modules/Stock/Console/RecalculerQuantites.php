<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Console;

use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\JournalWriter;
use PortailAsso\Core\Kernel\Console\CommandeInterface;
use PortailAsso\Modules\Stock\Domain\Article\ReglesArticle;
use PortailAsso\Modules\Stock\Infrastructure\ArticleDepot;
use PortailAsso\Modules\Stock\Service\GestionArticles;

/**
 * `bin/console stock:recalculer-quantites [--corriger]` : recalcule la quantité de
 * chaque article par lieu à partir de ses mouvements (ACCEPTANCE_TESTS 12.x) et
 * affiche les écarts avec la quantité enregistrée. Avec `--corriger`, remplace
 * la quantité enregistrée et journalise chaque correction. Code de sortie 1 s'il
 * reste des écarts non corrigés (utilisable dans une tâche de vérification).
 */
final class RecalculerQuantites implements CommandeInterface
{
    public function __construct(
        private readonly ArticleDepot $articles,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    public function nom(): string
    {
        return 'stock:recalculer-quantites';
    }

    public function description(): string
    {
        return '[--corriger]  Vérifie les quantités d\'articles d\'après leurs mouvements (corrige les écarts avec --corriger)';
    }

    public function executer(array $arguments, \Closure $ecrire): int
    {
        $ecarts = $this->articles->ecarts();
        if ([] === $ecarts) {
            $ecrire('Aucun écart : les quantités enregistrées correspondent aux mouvements.');

            return 0;
        }
        foreach ($ecarts as $e) {
            $ecrire(\sprintf('%s — %s : enregistrée %s, d\'après les mouvements %s', $e['code'], $e['lieu'], ReglesArticle::formater($e['enregistree']), ReglesArticle::formater($e['calculee'])));
        }
        if (!\in_array('--corriger', $arguments, true)) {
            $ecrire(\count($ecarts).' écart(s). Relancez avec --corriger pour reprendre les quantités calculées.');

            return 1;
        }
        $this->connexion->transaction(function () use ($ecarts): void {
            foreach ($ecarts as $e) {
                if (ReglesArticle::centiemes($e['calculee']) < 0) {
                    // Mouvements incohérents (saisie directe en base ?) : à examiner, pas de quantité négative.
                    continue;
                }
                $this->articles->corrigerQuantite($e['article_id'], $e['lieu_id'], $e['calculee']);
                $this->journal->ecrire(null, GestionArticles::TYPE, 'recalcul', [
                    'entite_id' => $e['article_id'],
                    'entite_code' => $e['code'],
                    'champ' => 'quantite',
                    'ancienne' => ReglesArticle::formater($e['enregistree']),
                    'nouvelle' => ReglesArticle::formater($e['calculee']),
                    'contexte' => ['lieu' => $e['lieu']],
                ]);
            }
        });
        $restants = \count($this->articles->ecarts());
        $ecrire(0 === $restants ? 'Écarts corrigés.' : $restants.' écart(s) impossible(s) à corriger (quantité calculée négative) : à examiner.');

        return 0 === $restants ? 0 : 1;
    }
}
