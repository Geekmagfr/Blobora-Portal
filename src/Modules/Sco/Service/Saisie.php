<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Service;

use Blobora\Modules\Sco\Domain\Horaire;

/** Lecture prudente d'un formulaire : textes nettoyés, dates, heures et identifiants vérifiés, erreurs par champ. */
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

    /** @return list<string> valeurs d'un champ multiple (`nom[]`), textes non vides et sans doublon */
    public function brutListe(string $champ): array
    {
        $valeurs = \is_array($this->valeurs[$champ] ?? null) ? $this->valeurs[$champ] : [];

        return array_values(array_unique(array_filter(array_map(static fn (mixed $v): string => \is_scalar($v) ? trim((string) $v) : '', $valeurs), static fn (string $v): bool => '' !== $v)));
    }

    /** Texte sur une ligne, ou null s'il est vide. */
    public function ligne(string $champ, int $max, bool $requis = false): ?string
    {
        $texte = trim(preg_replace('/\s+/u', ' ', $this->brut($champ)) ?? '');
        if ('' === $texte) {
            if ($requis) {
                $this->erreurs[$champ] = 'sco.erreurs.requis';
            }

            return null;
        }
        if (mb_strlen($texte) > $max) {
            $this->erreurs[$champ] = 'sco.erreurs.trop_long';
        }

        return $texte;
    }

    /** Texte sur plusieurs lignes (récit…), lignes vides multiples réduites, ou null s'il est vide. */
    public function texte(string $champ, int $max): ?string
    {
        $texte = trim(preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+\n/', "\n", $this->brut($champ)) ?? '') ?? '');
        if ('' === $texte) {
            return null;
        }
        if (mb_strlen($texte) > $max) {
            $this->erreurs[$champ] = 'sco.erreurs.trop_long';
        }

        return $texte;
    }

    /** Date AAAA-MM-JJ, ou null si vide. */
    public function date(string $champ, bool $requis = false): ?string
    {
        $texte = $this->brut($champ);
        if ('' === $texte) {
            if ($requis) {
                $this->erreurs[$champ] = 'sco.erreurs.requis';
            }

            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $texte);
        if (false === $date || $date->format('Y-m-d') !== $texte) {
            $this->erreurs[$champ] = 'sco.erreurs.date';

            return null;
        }

        return $texte;
    }

    /** Heure HH:MM, ou null si vide. */
    public function heure(string $champ, bool $requis = false): ?string
    {
        try {
            $heure = Horaire::lire($this->brut($champ));
        } catch (\InvalidArgumentException) {
            $this->erreurs[$champ] = 'sco.erreurs.heure';

            return null;
        }
        if (null === $heure && $requis) {
            $this->erreurs[$champ] = 'sco.erreurs.requis';
        }

        return $heure;
    }

    public function id(string $champ): ?int
    {
        return 1 === preg_match('/^[1-9]\d{0,17}$/', $this->brut($champ)) ? (int) $this->brut($champ) : null;
    }

    public function coche(string $champ): bool
    {
        return \in_array($this->valeurs[$champ] ?? null, ['1', 'on'], true);
    }

    public function version(): int
    {
        return (int) $this->brut('version');
    }
}
