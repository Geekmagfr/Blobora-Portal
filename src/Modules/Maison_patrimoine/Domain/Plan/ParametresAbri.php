<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain\Plan;

/** Réglages d'un abri à vélos : cotes intérieures, porte, toit, sol, fondations, cuve, maison voisine et engins à ranger. Longueurs en millimètres. */
final class ParametresAbri
{
    /** Réglage => [valeur proposée, minimum, maximum, décimales, groupe du formulaire]. */
    public const NOMBRES = [
        'largeur' => [3000, 2000, 4500, 0, 'dimensions'],
        'profondeur' => [3000, 2000, 4500, 0, 'dimensions'],
        'porte_largeur' => [2000, 900, 2400, 0, 'dimensions'],
        'porte_hauteur' => [2000, 1800, 2200, 0, 'dimensions'],
        'pente' => [10, 5, 15, 1, 'toit'],
        'substrat' => [60, 50, 120, 0, 'toit'],
        'neige' => [100, 45, 250, 0, 'toit'],
        'plancher' => [300, 270, 400, 0, 'sol'],
        'rampe_pente' => [12.5, 10, 15, 1, 'sol'],
        'fondation' => [560, 400, 1000, 0, 'sol'],
        // Cuve 4rain PROMO 4100 L proposée (notice réf. 295205) ; regard compté depuis le bout avant de la cuve.
        'cuve_longueur' => [3250, 1000, 4500, 0, 'cuve'],
        'cuve_largeur' => [1240, 600, 2500, 0, 'cuve'],
        'cuve_hauteur' => [1380, 600, 2500, 0, 'cuve'],
        'cuve_couverture' => [600, 300, 1000, 0, 'cuve'],
        'regard_diametre' => [580, 300, 800, 0, 'cuve'],
        'regard_position' => [578, 150, 4350, 0, 'cuve'],
        'maison_distance' => [3000, 1000, 15000, 0, 'maison'],
        'engin1_longueur' => [2600, 1000, 4000, 0, 'engin1'],
        'engin1_largeur' => [800, 300, 1500, 0, 'engin1'],
        'engin2_longueur' => [2200, 1000, 4000, 0, 'engin2'],
        'engin2_largeur' => [900, 300, 1500, 0, 'engin2'],
    ];

    public const TYPES_ENGINS = ['velomobile', 'triporteur', 'biporteur', 'velo', 'aucun'];

    /** Réglage à choisir => [valeur proposée, valeurs admises, groupe du formulaire]. */
    public const CHOIX = [
        'surete' => ['non', ['non', 'oui'], 'dimensions'],
        'fondations' => ['plots', ['plots', 'cuve'], 'sol'],
        'maison_cote' => ['gauche', ['gauche', 'droite'], 'maison'],
        'engin1' => ['velomobile', self::TYPES_ENGINS, 'engin1'],
        'engin2' => ['triporteur', self::TYPES_ENGINS, 'engin2'],
    ];

    /** Groupes du formulaire, dans l'ordre. */
    public const GROUPES = ['dimensions', 'toit', 'sol', 'cuve', 'maison', 'engin1', 'engin2'];

    /**
     * @param array<string, float> $nombres
     * @param array<string, string> $choix
     */
    private function __construct(private readonly array $nombres, private readonly array $choix)
    {
    }

    public static function parDefaut(): self
    {
        return new self(array_map(static fn (array $n): float => (float) $n[0], self::NOMBRES), array_map(static fn (array $c): string => $c[0], self::CHOIX));
    }

    /**
     * Lit un formulaire ou des réglages enregistrés. Une valeur absente prend celle proposée.
     *
     * @param array<string, mixed> $valeurs
     *
     * @return array{0: self, 1: array<string, 'nombre'|'bornes'|'valeur'>} réglages, erreurs par champ
     */
    public static function lire(array $valeurs): array
    {
        $nombres = $choix = $erreurs = [];
        foreach (self::NOMBRES as $nom => [$defaut, $min, $max, $decimales]) {
            $nombres[$nom] = (float) $defaut;
            if (!isset($valeurs[$nom])) {
                continue;
            }
            $texte = \is_scalar($valeurs[$nom]) ? str_replace([',', ' ', "\u{00A0}", "\u{202F}"], ['.', '', '', ''], trim((string) $valeurs[$nom])) : '';
            if (1 !== preg_match('/^\d{1,5}(\.\d{1,3})?$/D', $texte)) {
                $erreurs[$nom] = 'nombre';
                continue;
            }
            $nombre = round((float) $texte, $decimales);
            if ($nombre < $min || $nombre > $max) {
                $erreurs[$nom] = 'bornes';
                continue;
            }
            $nombres[$nom] = $nombre;
        }
        foreach (self::CHOIX as $nom => [$defaut, $admises]) {
            $choix[$nom] = $defaut;
            if (!isset($valeurs[$nom])) {
                continue;
            }
            if (!\in_array($valeurs[$nom], $admises, true)) {
                $erreurs[$nom] = 'valeur';
                continue;
            }
            $choix[$nom] = $valeurs[$nom];
        }

        return [new self($nombres, $choix), $erreurs];
    }

    public function n(string $nom): float
    {
        return $this->nombres[$nom] ?? throw new \InvalidArgumentException($nom);
    }

    public function choix(string $nom): string
    {
        return $this->choix[$nom] ?? throw new \InvalidArgumentException($nom);
    }

    /** Abri posé sur des pieux au-dessus d'une cuve enterrée. */
    public function surCuve(): bool
    {
        return 'cuve' === $this->choix['fondations'];
    }

    /** Abri renforcé contre le vol. */
    public function renforce(): bool
    {
        return 'oui' === $this->choix['surete'];
    }

    /** Côté de la maison quand on regarde la porte : -1 à gauche, 1 à droite. */
    public function sensMaison(): int
    {
        return 'droite' === $this->choix['maison_cote'] ? 1 : -1;
    }

    /** Clé de traduction d'une valeur à choisir, sous `maison_patrimoine.cahier.`. */
    public static function cleChoix(string $nom, string $valeur): string
    {
        return str_starts_with($nom, 'engin') ? 'engins.'.$valeur : 'plan.choix.'.$nom.'.'.$valeur;
    }

    /** @return list<array{type: string, longueur: float, largeur: float}> engins à ranger */
    public function engins(): array
    {
        $liste = [];
        foreach (['engin1', 'engin2'] as $nom) {
            $type = $this->choix[$nom];
            if ('aucun' !== $type) {
                $liste[] = ['type' => $type, 'longueur' => $this->nombres[$nom.'_longueur'], 'largeur' => $this->nombres[$nom.'_largeur']];
            }
        }

        return $liste;
    }

    /** @return array<string, float|string> pour l'enregistrement et le formulaire */
    public function valeurs(): array
    {
        return $this->nombres + $this->choix;
    }

    /** Nombre écrit à la française, sans zéro inutile. */
    public static function ecrire(float $nombre, int $decimales = 1): string
    {
        $texte = number_format($nombre, $decimales, ',', '');

        return str_contains($texte, ',') ? rtrim(rtrim($texte, '0'), ',') : $texte;
    }
}
