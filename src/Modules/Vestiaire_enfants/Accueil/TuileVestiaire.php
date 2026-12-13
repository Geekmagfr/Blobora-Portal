<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Accueil;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Kernel\Module\WidgetInterface;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\VetementDepot;
use Blobora\Modules\Vestiaire_enfants\Permissions;
use Blobora\Modules\Vestiaire_enfants\Service\Foyers;
use Blobora\Modules\Vestiaire_enfants\Service\GestionPrets;
use Blobora\Modules\Vestiaire_enfants\Service\PorteeEnfants;

/** Tuile de l'accueil du portail : vêtements, chez moi, ailleurs, prêts en cours. */
final class TuileVestiaire implements WidgetInterface
{
    public function __construct(private readonly PorteeEnfants $portee, private readonly VetementDepot $vetements, private readonly Foyers $foyers)
    {
    }

    public function id(): string
    {
        return 'vestiaire_enfants.resume';
    }

    public function titre(): string
    {
        return 'vestiaire_enfants.espace.libelle';
    }

    public function gabarit(): string
    {
        return '@vestiaire_enfants/accueil/tuile.html.twig';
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
        // Portée des enfants (VDE-03) : seulement les vêtements des enfants que ce compte voit.
        $this->portee->fixer($utilisateur);
        $chiffres = $this->vetements->chiffres(GestionPrets::aujourdhui());
        $foyer = $this->foyers->de($utilisateur);

        return $chiffres + ['foyer' => $foyer, 'chez_moi' => null === $foyer ? null : ($chiffres['par_foyer'][$foyer] ?? 0)];
    }
}
