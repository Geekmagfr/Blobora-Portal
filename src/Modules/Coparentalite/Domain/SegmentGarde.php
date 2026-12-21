<?php

declare(strict_types=1);

namespace Blobora\Modules\Coparentalite\Domain;

/** Segment du cycle : parent hébergeant, nombre de jours civils et heure du passage suivant. */
final readonly class SegmentGarde
{
    public function __construct(
        public string $parent,
        public int $jours,
        public string $heurePassage = '16:45',
    ) {
        if (!\in_array($parent, ['a', 'b'], true)) {
            throw new \InvalidArgumentException('Parent de garde inconnu.');
        }
        if ($jours < 1 || $jours > 60) {
            throw new \InvalidArgumentException('La durée d’un segment doit être comprise entre 1 et 60 jours.');
        }
        if (1 !== preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $heurePassage)) {
            throw new \InvalidArgumentException('Heure de passage invalide.');
        }
    }
}
