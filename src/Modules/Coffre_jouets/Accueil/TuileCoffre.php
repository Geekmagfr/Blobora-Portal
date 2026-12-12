<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Accueil;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Kernel\Module\WidgetInterface;
use Blobora\Modules\Coffre_jouets\Infrastructure\CoffreDepot;
use Blobora\Modules\Coffre_jouets\Infrastructure\JouetDepot;
use Blobora\Modules\Coffre_jouets\Permissions;

/** Tuile de l'accueil (SPECIFICATION §4.7) : jouets en possession par coffre, derniers ajoutés. */
final class TuileCoffre implements WidgetInterface
{
    public function __construct(
        private readonly CoffreDepot $coffres,
        private readonly JouetDepot $jouets,
    ) {
    }

    public function id(): string
    {
        return 'coffre_jouets.coffres';
    }

    public function titre(): string
    {
        return 'coffre_jouets.espace.libelle';
    }

    public function gabarit(): string
    {
        return '@coffre_jouets/accueil/tuile.html.twig';
    }

    public function permission(): string
    {
        return Permissions::CONSULTER;
    }

    public function ordre(): int
    {
        return 14;
    }

    public function donnees(Utilisateur $utilisateur): array
    {
        return [
            'coffres' => array_map(static fn (array $c): array => ['id' => $c['id'], 'nom' => $c['nom'], 'couleur' => $c['couleur'], 'nombre' => $c['nb_jouets']], $this->coffres->tous()),
            'recents' => array_map(static fn (array $j): array => ['code' => (string) $j['code'], 'nom' => (string) $j['nom'], 'coffre' => (string) $j['coffre_nom']], $this->jouets->recents(4)),
        ];
    }
}
