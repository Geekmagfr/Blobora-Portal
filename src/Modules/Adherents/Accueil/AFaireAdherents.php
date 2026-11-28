<?php

declare(strict_types=1);

namespace Blobora\Modules\Adherents\Accueil;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Kernel\Module\AFaireInterface;
use Blobora\Core\Kernel\Module\ElementAFaire;
use Blobora\Core\Kernel\Module\Urgence;
use Blobora\Modules\Adherents\Infrastructure\AdhesionDepot;
use Blobora\Modules\Adherents\Permissions;
use Blobora\Modules\Adherents\Service\ReglagesAdherents;

/** « À renouveler » pour les gestionnaires : adhésions qui expirent bientôt ou depuis moins de 3 mois. */
final class AFaireAdherents implements AFaireInterface
{
    public function __construct(private readonly AdhesionDepot $adhesions, private readonly ReglagesAdherents $reglages)
    {
    }

    public function id(): string
    {
        return 'adherents.a_renouveler';
    }

    public function permission(): string
    {
        return Permissions::EXPORTER;
    }

    public function elements(Utilisateur $utilisateur): array
    {
        $nombre = $this->adhesions->rechercher(['statut' => 'a_renouveler'], new \DateTimeImmutable('today'), $this->reglages->seuilJours(), 1, 1)[1];

        return 0 === $nombre ? [] : [new ElementAFaire(Urgence::Information, 'adherents.a_faire.etiquette', 'adherents.a_faire.a_renouveler', ['nombre' => $nombre],
            '/adherents?statut=a_renouveler', 'adherents.a_faire.action')];
    }
}
