<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Http;

use PortailAsso\Core\Infrastructure\Export\Csv;
use PortailAsso\Core\Infrastructure\Persistence\ParametreDepot;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Traducteur;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Modules\Stock\Service\Statistiques;

/** Statistiques simples (/statistiques, gestionnaire ; décision du 21/11/2026). */
final class StatistiquesController
{
    public function __construct(
        private readonly Vues $vues,
        private readonly Statistiques $statistiques,
        private readonly ParametreDepot $parametres,
        private readonly Traducteur $traducteur,
    ) {
    }

    public function page(Request $requete): Response
    {
        $annees = $this->statistiques->annees();
        $annee = $this->annee($requete, $annees);

        return $this->vues->reponse('@stock/statistiques/page.html.twig', [
            'annee' => $annee,
            'annees' => $annees,
            'stats' => $this->statistiques->annee($annee),
        ], $requete);
    }

    public function csv(Request $requete): Response
    {
        $annee = $this->annee($requete, $this->statistiques->annees());
        $stats = $this->statistiques->annee($annee);
        $csv = Csv::depuisReglage((string) $this->parametres->lire(Csv::PARAMETRE, 'point_virgule'));
        $t = fn (string $cle): string => $this->traducteur->t('stock.statistiques.colonnes.'.$cle);
        $contenu = "\u{FEFF}".$csv->ligne([$t('mois'), $t('entrees'), $t('sorties'), $t('vendus'), $t('donnes'), $t('autres'), $t('montant'), $t('reemploi'), $t('prets'), $t('interventions'), $t('consommations')]);
        foreach ([...$stats['mois'], $stats['total']] as $l) {
            $contenu .= $csv->ligne([
                0 === $l['mois'] ? $this->traducteur->t('stock.statistiques.total') : sprintf('%04d-%02d', $annee, $l['mois']),
                (string) $l['entrees'], (string) $l['sorties'], (string) $l['vendus'], (string) $l['donnes'], (string) $l['autres_sorties'],
                $csv->montant($l['montant']), null === $l['reemploi'] ? '' : $csv->montant(number_format($l['reemploi'], 1, '.', '')),
                (string) $l['prets'], (string) $l['interventions'], (string) $l['consommations'],
            ]);
        }

        return (new Response($contenu, 200))
            ->avecEntete('Content-Type', 'text/csv; charset=utf-8')
            ->avecEntete('Content-Disposition', 'attachment; filename="statistiques-'.$annee.'.csv"')
            ->avecEntete('Cache-Control', 'private, no-store');
    }

    /** @param list<int> $annees */
    private function annee(Request $requete, array $annees): int
    {
        $demandee = (int) $requete->query('annee', (string) $annees[0]);

        return \in_array($demandee, $annees, true) ? $demandee : $annees[0];
    }
}
