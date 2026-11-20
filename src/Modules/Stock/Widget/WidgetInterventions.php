<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Widget;

use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Kernel\Module\WidgetInterface;
use PortailAsso\Modules\Stock\Infrastructure\InterventionDepot;
use PortailAsso\Modules\Stock\Permissions;

/** Interventions ouvertes par priorité et les plus urgentes (SPECIFICATION.md §19). */
final class WidgetInterventions implements WidgetInterface
{
    private const NOMBRE = 5;

    public function __construct(private readonly InterventionDepot $interventions)
    {
    }

    public function id(): string
    {
        return 'stock.interventions';
    }

    public function titre(): string
    {
        return 'stock.widgets.interventions.titre';
    }

    public function gabarit(): string
    {
        return '@stock/widgets/interventions.html.twig';
    }

    public function permission(): string
    {
        return Permissions::INTERVENTION_CONSULTER;
    }

    public function ordre(): int
    {
        return 17;
    }

    public function donnees(Utilisateur $utilisateur): array
    {
        return [
            'par_priorite' => $this->interventions->ouvertesParPriorite(),
            'prochaines' => $this->interventions->atelier(['statut' => 'ouvertes'], self::NOMBRE),
        ];
    }
}
