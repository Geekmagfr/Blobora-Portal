<?php

declare(strict_types=1);

namespace Blobora\Modules\Caisse\Paheko;

use Blobora\Core\Domain\Evenements\DestinationInterface;
use Blobora\Core\Domain\Evenements\EvenementDiffuse;
use Blobora\Modules\Caisse\Module;

/** Destination de la boîte d'envoi (ADR 0024) : les écritures de la caisse partent vers Paheko. */
final class DestinationPaheko implements DestinationInterface
{
    public const ID = 'caisse.paheko';

    public function __construct(private readonly PasserellePaheko $passerelle)
    {
    }

    public function id(): string
    {
        return self::ID;
    }

    public function cibles(string $evenement): array
    {
        return Module::EVENEMENT_ECRITURE === $evenement && $this->passerelle->active() ? ['paheko'] : [];
    }

    public function envoyer(EvenementDiffuse $evenement, string $cible, string $message): ?string
    {
        $piece = $evenement->donnees['code'] ?? '';

        return '' === $piece ? 'pièce absente' : $this->passerelle->envoyerPiece($piece);
    }
}
