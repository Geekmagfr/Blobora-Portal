<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Widget;

use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Kernel\Module\WidgetInterface;
use PortailAsso\Modules\Stock\Infrastructure\TableauDeBordDepot;
use PortailAsso\Modules\Stock\Permissions;

/**
 * Widgets du Stock (ACCEPTANCE_TESTS 7.3). Un seul objet décrit les trois blocs
 * pour rester court ; la famille n'est jamais nommée en dur : chaque famille
 * active (Vélo, Accessoire, Trottinette…) a sa ligne dans « Le stock ».
 */
final class WidgetStock implements WidgetInterface
{
    public const DISPONIBILITES = 'stock.disponibilites';

    public const ENTREES = 'stock.dernieres_entrees';

    public const DEPLACEMENTS = 'stock.derniers_deplacements';

    private const NOMBRE = 5;

    private const ORDRES = [self::DISPONIBILITES => 10, self::ENTREES => 20, self::DEPLACEMENTS => 30];

    public function __construct(
        private readonly string $id,
        private readonly TableauDeBordDepot $depot,
    ) {
    }

    /** @return list<self> */
    public static function tous(TableauDeBordDepot $depot): array
    {
        return array_map(static fn (string $id): self => new self($id, $depot), array_keys(self::ORDRES));
    }

    public function id(): string
    {
        return $this->id;
    }

    public function titre(): string
    {
        return 'stock.widgets.'.substr($this->id, \strlen('stock.')).'.titre';
    }

    public function gabarit(): string
    {
        return '@stock/widgets/'.substr($this->id, \strlen('stock.')).'.html.twig';
    }

    public function permission(): string
    {
        return Permissions::OBJET_CONSULTER;
    }

    public function ordre(): int
    {
        return self::ORDRES[$this->id];
    }

    public function donnees(Utilisateur $utilisateur): array
    {
        return match ($this->id) {
            self::DISPONIBILITES => ['familles' => $this->depot->disponibilitesParFamille()],
            self::ENTREES => ['objets' => $this->depot->dernieresEntrees(self::NOMBRE)],
            default => ['mouvements' => $this->depot->derniersDeplacements(self::NOMBRE)],
        };
    }
}
