<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Service;

use Blobora\Modules\Maison_patrimoine\Domain\Dates;
use Blobora\Modules\Maison_patrimoine\Domain\Echeance;

/** Lecture prudente d'un formulaire : textes nettoyés, dates et identifiants vérifiés, erreurs par champ. */
final class Saisie
{
    /** @var array<string, string> champ => clé de traduction */
    public array $erreurs = [];

    /** @param array<string, mixed> $valeurs */
    public function __construct(private readonly array $valeurs)
    {
    }

    public static function aujourdhui(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('today');
    }

    public function brut(string $champ): string
    {
        return \is_scalar($this->valeurs[$champ] ?? null) ? trim(str_replace("\r\n", "\n", (string) $this->valeurs[$champ])) : '';
    }

    /** Texte sur une ligne, ou null s'il est vide. */
    public function ligne(string $champ, int $max, bool $requis = false): ?string
    {
        $texte = trim(preg_replace('/\s+/u', ' ', $this->brut($champ)) ?? '');

        return $this->mesurer($champ, $texte, $max, $requis);
    }

    public function texte(string $champ, int $max, bool $requis = false): ?string
    {
        return $this->mesurer($champ, $this->brut($champ), $max, $requis);
    }

    /** Date AAAA-MM-JJ ; une date réelle n'est jamais dans le futur. */
    public function date(string $champ, bool $reelle = false): ?string
    {
        try {
            $date = Dates::lire($this->brut($champ));
        } catch (\InvalidArgumentException) {
            $this->erreurs[$champ] = 'maison_patrimoine.erreurs.date';

            return null;
        }
        if ($reelle && null !== $date && $date > self::aujourdhui()->format('Y-m-d')) {
            $this->erreurs[$champ] = 'maison_patrimoine.erreurs.date_future';

            return null;
        }

        return $date;
    }

    public function id(string $champ): ?int
    {
        return 1 === preg_match('/^[1-9]\d{0,17}$/', $this->brut($champ)) ? (int) $this->brut($champ) : null;
    }

    /** Nombre de mois, de 1 à Echeance::MOIS_MAX. */
    public function mois(string $champ): ?int
    {
        $mois = 1 === preg_match('/^\d{1,3}$/', $this->brut($champ)) ? (int) $this->brut($champ) : 0;
        if ($mois < 1 || $mois > Echeance::MOIS_MAX) {
            $this->erreurs[$champ] = 'maison_patrimoine.erreurs.mois';

            return null;
        }

        return $mois;
    }

    /** @return list<int> */
    public function ids(string $champ): array
    {
        $ids = [];
        foreach (\is_array($this->valeurs[$champ] ?? null) ? $this->valeurs[$champ] : [] as $v) {
            if (\is_string($v) && 1 === preg_match('/^[1-9]\d{0,17}$/', $v)) {
                $ids[(int) $v] = (int) $v;
            }
        }

        return array_values($ids);
    }

    public function coche(string $champ): bool
    {
        return \in_array($this->valeurs[$champ] ?? null, ['1', 'on'], true);
    }

    public function version(): int
    {
        return (int) $this->brut('version');
    }

    public function valeur(string $champ): mixed
    {
        return $this->valeurs[$champ] ?? null;
    }

    private function mesurer(string $champ, string $texte, int $max, bool $requis): ?string
    {
        if ('' === $texte) {
            if ($requis) {
                $this->erreurs[$champ] = 'maison_patrimoine.erreurs.requis';
            }

            return null;
        }
        if (mb_strlen($texte) > $max) {
            $this->erreurs[$champ] = 'maison_patrimoine.erreurs.trop_long';
        }

        return $texte;
    }
}
