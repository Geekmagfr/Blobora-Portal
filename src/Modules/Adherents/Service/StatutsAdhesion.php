<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Adherents\Service;

use PortailAsso\Core\Domain\Adhesion\AdhesionsInterface;
use PortailAsso\Modules\Adherents\Domain\Periode;
use PortailAsso\Modules\Adherents\Infrastructure\AdhesionDepot;

/** Statut d'adhésion pour les autres modules (alerte du prêt, §4.6). */
final class StatutsAdhesion implements AdhesionsInterface
{
    public function __construct(private readonly AdhesionDepot $adhesions, private readonly ReglagesAdherents $reglages)
    {
    }

    public function disponible(): bool
    {
        return true;
    }

    public function statuts(array $tiersIds): array
    {
        $fins = $this->adhesions->derniersFins($tiersIds);
        $aujourdhui = new \DateTimeImmutable('today');
        $seuil = $this->reglages->seuilJours();
        $statuts = [];
        foreach ($tiersIds as $id) {
            $fin = $fins[$id] ?? null;
            $code = Periode::statut(null === $fin ? null : new \DateTimeImmutable($fin), $aujourdhui, $seuil);
            $statuts[$id] = ['code' => $code, 'a_jour' => \in_array($code, [self::A_JOUR, self::EXPIRE_BIENTOT], true), 'fin' => $fin];
        }

        return $statuts;
    }

    public function adresseAdherer(int $tiersId, string $retour): string
    {
        return '/adherents/adherer?'.http_build_query(['tiers' => $tiersId, 'retour' => $retour]);
    }
}
