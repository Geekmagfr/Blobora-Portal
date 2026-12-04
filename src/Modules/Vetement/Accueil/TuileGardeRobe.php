<?php

declare(strict_types=1);

namespace Blobora\Modules\Vetement\Accueil;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Kernel\Module\WidgetInterface;
use Blobora\Modules\Vetement\Infrastructure\VetementDepot;
use Blobora\Modules\Vetement\Permissions;
use Blobora\Modules\Vetement\Service\Foyers;
use Blobora\Modules\Vetement\Service\GestionPrets;

/** Tuile de l'accueil du portail : vêtements, chez moi, ailleurs, prêts en cours. */
final class TuileGardeRobe implements WidgetInterface
{
    public function __construct(private readonly VetementDepot $vetements, private readonly Foyers $foyers)
    {
    }

    public function id(): string
    {
        return 'vetement.resume';
    }

    public function titre(): string
    {
        return 'vetement.espace.libelle';
    }

    public function gabarit(): string
    {
        return '@vetement/accueil/tuile.html.twig';
    }

    public function permission(): string
    {
        return Permissions::CONSULTER;
    }

    public function ordre(): int
    {
        return 15;
    }

    public function donnees(Utilisateur $utilisateur): array
    {
        $chiffres = $this->vetements->chiffres(GestionPrets::aujourdhui());
        $foyer = $this->foyers->de($utilisateur);

        return $chiffres + ['foyer' => $foyer, 'chez_moi' => null === $foyer ? null : ($chiffres['par_foyer'][$foyer] ?? 0)];
    }
}
