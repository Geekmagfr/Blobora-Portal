<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Http;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Infrastructure\Export\Csv;
use Blobora\Core\Infrastructure\Persistence\ParametreDepot;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Coffre_jouets\Domain\Montant;
use Blobora\Modules\Coffre_jouets\Infrastructure\JouetDepot;
use Blobora\Modules\Coffre_jouets\Infrastructure\PretDepot;
use Blobora\Modules\Coffre_jouets\Permissions;
use Blobora\Modules\Coffre_jouets\Service\GestionJouets;
use Blobora\Modules\Coffre_jouets\Service\TableauDeBord;

/**
 * Tableau de bord et comparateur (SPECIFICATION §4.6). Les routes exigent
 * `coffre_jouets.montants` ; l'export des valeurs exige aussi `coffre_jouets.exporter`.
 */
final class TableauController extends ControleurCoffre
{
    public function __construct(
        Policy $policy,
        PhotoService $photos,
        JouetDepot $jouets,
        private readonly Vues $vues,
        private readonly TableauDeBord $tableau,
        private readonly ParametreDepot $parametres,
        private readonly PretDepot $prets,
    ) {
        parent::__construct($policy, $photos, $jouets);
    }

    public function page(Request $requete): Response
    {
        return $this->rendu($requete);
    }

    private function retards(Request $requete): int
    {
        return $this->policy->autorise($this->utilisateur($requete), Permissions::PRETER) ? $this->prets->nombreEnRetard(GestionJouets::aujourdhui()->format('Y-m-d')) : 0;
    }

    /** Rendu commun à la page dédiée et à l'accueil de l'espace (pour qui voit les montants). */
    public function rendu(Request $requete): Response
    {
        $criteres = TableauDeBord::criteres($requete->query(...));
        $adresse = self::adresse($criteres);

        return $this->vues->reponse('@coffre_jouets/tableau/page.html.twig', $this->tableau->construire($criteres) + [
            'adresse' => $adresse,
            'parametres' => http_build_query($adresse),
            'chemin' => $requete->chemin(),
            'retards' => $this->retards($requete),
        ], $requete);
    }

    public function export(Request $requete): Response
    {
        if (!$this->policy->autorise($this->utilisateur($requete), Permissions::EXPORTER)) {
            return new Response('', 403);
        }
        $graphique = $requete->query('graphique');
        $tableau = \is_string($graphique) && \in_array($graphique, TableauDeBord::GRAPHIQUES, true)
            ? $this->tableau->tableau(TableauDeBord::criteres($requete->query(...)), $graphique) : null;
        if (null === $tableau) {
            return new Response('', 404);
        }
        $csv = Csv::depuisReglage((string) $this->parametres->lire(Csv::PARAMETRE, 'point_virgule'));
        $corps = Csv::BOM.$csv->ligne($tableau['entetes']);
        foreach ($tableau['lignes'] as $ligne) {
            $corps .= $csv->ligne(array_map(static fn (array $cellule): string => 'euro' === $cellule['type']
                ? $csv->montant(($cellule['v'] < 0 ? '-' : '').Montant::versBase(abs((int) $cellule['v'])))
                : (string) $cellule['v'], $ligne));
        }

        return new Response($corps, 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="jouets-'.$graphique.'-'.(new \DateTimeImmutable('today'))->format('Y-m-d').'.csv"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * @param array<string, mixed> $c
     *
     * @return array<string, mixed>
     */
    private static function adresse(array $c): array
    {
        return array_filter([
            'coffre' => $c['coffres'], 'annee' => $c['annees'], 'occasion' => $c['occasions'], 'mode' => $c['modes'],
            'statut' => $c['tous'] ? 'tous' : null, 'mesure' => 'montant' === $c['mesure'] ? null : $c['mesure'], 'empile' => $c['empile'] ? '1' : null,
            'dimension' => 'proche' === $c['dimension'] ? null : $c['dimension'], 'periode' => 'annee' === $c['periode'] ? null : $c['periode'],
            'duel_a' => $c['duel_a'], 'duel_b' => $c['duel_b'],
        ], static fn (mixed $v): bool => null !== $v && [] !== $v);
    }
}
