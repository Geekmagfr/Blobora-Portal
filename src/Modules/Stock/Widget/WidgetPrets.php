<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Widget;

use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Kernel\Module\WidgetInterface;
use PortailAsso\Modules\Stock\Infrastructure\PretDepot;
use PortailAsso\Modules\Stock\Permissions;

/**
 * Prêts sur le tableau de bord (SPECIFICATION.md §19) : en cours, en retard,
 * réservations à remettre, et la liste des retards. Réservé à qui peut voir les
 * prêts : les noms des emprunteurs sont des données personnelles.
 */
final class WidgetPrets implements WidgetInterface
{
    private const NOMBRE = 5;

    public function __construct(private readonly PretDepot $prets)
    {
    }

    public function id(): string
    {
        return 'stock.prets';
    }

    public function titre(): string
    {
        return 'stock.widgets.prets.titre';
    }

    public function gabarit(): string
    {
        return '@stock/widgets/prets.html.twig';
    }

    public function permission(): string
    {
        return Permissions::PRET_CONSULTER;
    }

    public function ordre(): int
    {
        return 15;
    }

    public function donnees(Utilisateur $utilisateur): array
    {
        $jour = new \DateTimeImmutable('today');
        [$retards] = $this->prets->rechercher(['filtre' => 'en_retard'], 1, $jour);
        [$aRemettre] = $this->prets->rechercher(['filtre' => 'a_remettre'], 1, $jour);

        return [
            'compteurs' => $this->prets->compteurs($jour),
            'retards' => \array_slice($retards, 0, self::NOMBRE),
            'a_remettre' => \array_slice($aRemettre, 0, self::NOMBRE),
            'aujourdhui' => $jour,
        ];
    }
}
