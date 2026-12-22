<?php

declare(strict_types=1);

namespace Blobora\Modules\Coparentalite\Domain;

/** Motif déterministe ancré sur une date civile, indépendant des semaines ISO. */
final readonly class MotifGarde
{
    /** @param list<SegmentGarde> $segments */
    public function __construct(
        public \DateTimeImmutable $dateDepart,
        public array $segments,
        public string $zone = 'Europe/Paris',
    ) {
        if ([] === $segments) {
            throw new \InvalidArgumentException('Le motif doit contenir au moins un segment.');
        }
        foreach ($segments as $segment) {
            if (!$segment instanceof SegmentGarde) {
                throw new \InvalidArgumentException('Les segments du motif sont invalides.');
            }
        }
        try {
            new \DateTimeZone($zone);
        } catch (\Exception $e) {
            throw new \InvalidArgumentException('Fuseau horaire invalide.', previous: $e);
        }
    }

    /** @param array<string, mixed> $valeurs */
    public static function depuisTableau(array $valeurs): self
    {
        if (!isset($valeurs['debut'], $valeurs['segments']) || !\is_string($valeurs['debut']) || !\is_array($valeurs['segments'])) {
            throw new \InvalidArgumentException('Configuration du planning incomplète.');
        }
        $zone = (string) ($valeurs['fuseau'] ?? 'Europe/Paris');
        $segments = [];
        foreach ($valeurs['segments'] as $segment) {
            if (!\is_array($segment) || !isset($segment['parent'], $segment['jours'])) {
                throw new \InvalidArgumentException('Segment de planning incomplet.');
            }
            $segments[] = new SegmentGarde((string) $segment['parent'], (int) $segment['jours'], (string) ($segment['heure_passage'] ?? '16:45'));
        }

        return new self(new \DateTimeImmutable($valeurs['debut'].' 00:00:00', new \DateTimeZone($zone)), $segments, $zone);
    }

    /** @return array{debut: string, fuseau: string, segments: list<array{parent: string, jours: int, heure_passage: string}>} */
    public function versTableau(): array
    {
        return ['debut' => $this->dateDepart->format('Y-m-d'), 'fuseau' => $this->zone,
            'segments' => array_map(static fn (SegmentGarde $s): array => ['parent' => $s->parent, 'jours' => $s->jours, 'heure_passage' => $s->heurePassage], $this->segments)];
    }

    public function dureeCycle(): int
    {
        return array_sum(array_map(static fn (SegmentGarde $s): int => $s->jours, $this->segments));
    }
}
