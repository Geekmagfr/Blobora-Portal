<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Infrastructure;

use PortailAsso\Core\Domain\Tiers\LiensTiersInterface;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;

/**
 * Ce que le Stock rattache à un tiers : objets dont il est la provenance ou le
 * propriétaire, lieux de stockage chez lui. Les phases suivantes ajoutent prêts,
 * interventions et sorties.
 */
final class LiensTiersStock implements LiensTiersInterface
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    public function liens(int $tiersId): array
    {
        $pdo = $this->connexion->pdo();
        $objets = static function (string $colonne) use ($pdo, $tiersId): array {
            $requete = $pdo->prepare("SELECT code, designation, date_entree FROM stock_objets WHERE {$colonne} = :t AND supprime_le IS NULL ORDER BY date_entree DESC, id DESC");
            $requete->execute(['t' => $tiersId]);

            return array_map(static fn (array $o): array => [
                'libelle' => $o['code'].' — '.$o['designation'],
                'url' => '/objets/'.$o['code'],
                'detail' => (new \DateTimeImmutable((string) $o['date_entree']))->format('d/m/Y'),
            ], $requete->fetchAll(\PDO::FETCH_ASSOC));
        };
        $lieux = $pdo->prepare('SELECT id, nom FROM stock_lieux WHERE tiers_id = :t ORDER BY nom');
        $lieux->execute(['t' => $tiersId]);

        return [
            ['titre' => 'stock.tiers.provenance', 'elements' => $objets('provenance_id')],
            ['titre' => 'stock.tiers.proprietaire', 'elements' => $objets('proprietaire_id')],
            ['titre' => 'stock.tiers.lieux', 'elements' => array_map(static fn (array $l): array => ['libelle' => (string) $l['nom'], 'url' => '/stock/lieux/'.$l['id']], $lieux->fetchAll(\PDO::FETCH_ASSOC))],
        ];
    }
}
