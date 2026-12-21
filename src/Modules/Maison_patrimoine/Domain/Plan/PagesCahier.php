<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain\Plan;

use Blobora\Modules\Maison_patrimoine\Domain\MiseEnForme;

/**
 * Pages A4 du cahier des charges : page de titre, puis rubriques à la suite. Le texte se
 * coupe d'une page à l'autre ; un titre ne reste jamais seul en bas de page.
 *
 * @phpstan-import-type Bloc from MiseEnForme
 */
final class PagesCahier
{
    private const LARGEUR = 210;

    private const HAUTEUR = 297;

    private const MARGE = 20;

    private const BAS = 24;

    private const CORPS = 3.7;

    private const PHOTO_HAUTEUR = 105;

    private Feuille $page;

    private float $y = 0;

    /** @var list<Feuille> */
    private array $pages = [];

    public function __construct(private readonly string $titre)
    {
        $this->page = $this->nouvelle();
    }

    /**
     * En-tête de la première page.
     *
     * @param array<string, string> $lignes intitulé => valeur
     */
    public function entete(string $surtitre, array $lignes, ?string $description): void
    {
        $this->page->texte(self::MARGE, $this->y, $surtitre, 4, true, 'gauche', Feuille::ROUGE);
        $this->y = $this->page->paragraphe(self::MARGE, $this->y - 10, $this->titre, $this->utile(), 7, true) - 2;
        $colonne = 6 + max([20, ...array_map(static fn (string $intitule): float => Police::largeur($intitule, self::CORPS, true), array_keys($lignes))]);
        foreach ($lignes as $intitule => $valeur) {
            $this->page->texte(self::MARGE, $this->y, $intitule, self::CORPS, true);
            $this->y = $this->page->paragraphe(self::MARGE + $colonne, $this->y, $valeur, $this->utile() - $colonne, self::CORPS) - 1;
        }
        $this->page->ligne(self::MARGE, $this->y, self::LARGEUR - self::MARGE, $this->y, .35);
        $this->y -= 8;
        if (null !== $description) {
            $this->texte($description);
            $this->y -= 3;
        }
    }

    /**
     * @param list<Bloc> $blocs
     * @param array{jpeg: string, legende: string}|null $photo
     * @param float $ensemble hauteur à garder sur une même page, titre compris
     */
    public function rubrique(string $titre, array $blocs, ?array $photo, float $ensemble = 24): void
    {
        $this->place($ensemble);
        $this->y = $this->page->paragraphe(self::MARGE, $this->y, $titre, $this->utile(), 5, true) - 1.5;
        foreach ($blocs as $bloc) {
            match ($bloc['type']) {
                'titre' => $this->sousTitre($bloc['texte']),
                'liste' => $this->liste($bloc['points']),
                'tableau' => $this->tableau($bloc['entete'], $bloc['lignes']),
                default => $this->texte($bloc['texte']),
            };
        }
        if (null !== $photo) {
            $this->photo($photo['jpeg'], $photo['legende']);
        }
        $this->y -= 5;
    }

    /**
     * Pages terminées, numérotées sur le total du document.
     *
     * @param \Closure(int): string $pied texte du pied de page
     *
     * @return list<Feuille>
     */
    public function terminer(\Closure $pied): array
    {
        foreach ($this->pages as $i => $page) {
            $page->ligne(self::MARGE, 16, self::LARGEUR - self::MARGE, 16, .2, Feuille::GRIS);
            $page->texte(self::MARGE, 11, self::raccourcir($this->titre, 3, 120), 3, false, 'gauche', Feuille::GRIS);
            $page->texte(self::LARGEUR - self::MARGE, 11, $pied($i + 1), 3, false, 'droite', Feuille::GRIS);
        }

        return $this->pages;
    }

    private function utile(): float
    {
        return self::LARGEUR - 2 * self::MARGE;
    }

    private function nouvelle(): Feuille
    {
        $this->pages[] = $page = new Feuille($this->titre, self::LARGEUR, self::HAUTEUR);
        $this->y = self::HAUTEUR - self::MARGE - 5;

        return $page;
    }

    /** Passe à la page suivante s'il reste moins que cette hauteur. */
    private function place(float $hauteur): void
    {
        if ($this->y - $hauteur < self::BAS) {
            $this->page = $this->nouvelle();
        }
    }

    private function sousTitre(string $texte): void
    {
        $this->y -= 1.5;
        $this->place(14);
        $this->y = $this->page->paragraphe(self::MARGE, $this->y, $texte, $this->utile(), 4.1, true, Feuille::ROUGE) - .8;
    }

    private function texte(string $texte, float $retrait = 0): void
    {
        foreach (explode("\n", $texte) as $ligne) {
            foreach (Police::couper($ligne, self::CORPS, $this->utile() - $retrait) as $morceau) {
                $this->place(self::CORPS);
                $this->page->texte(self::MARGE + $retrait, $this->y, $morceau, self::CORPS);
                $this->y -= self::CORPS * 1.42;
            }
        }
        $this->y -= 1.8;
    }

    /** @param list<string> $points */
    private function liste(array $points): void
    {
        foreach ($points as $point) {
            $this->place(self::CORPS);
            $this->page->texte(self::MARGE + 1, $this->y, '–', self::CORPS);
            $this->texte($point, 5);
            $this->y += .7;
        }
        $this->y -= 1.5;
    }

    /**
     * @param list<string> $entete
     * @param list<list<string>> $lignes
     */
    private function tableau(array $entete, array $lignes): void
    {
        $corps = 3.3;
        $largeurs = $this->colonnes($entete, $lignes, $corps);
        $this->place(18);
        --$this->y;
        $this->rangee($entete, $largeurs, $corps, true);
        foreach ($lignes as $ligne) {
            $hauteur = max(1, ...array_map(static fn (string $case, float $l): int => \count(Police::couper($case, $corps, $l - 3)), $ligne, $largeurs)) * $corps * 1.38 + 2;
            if ($this->y - $hauteur < self::BAS) {
                $this->page = $this->nouvelle();
                $this->rangee($entete, $largeurs, $corps, true);
            }
            $this->rangee($ligne, $largeurs, $corps, false);
        }
        $this->y -= 3;
    }

    /**
     * @param list<string> $cases
     * @param list<float> $largeurs
     */
    private function rangee(array $cases, array $largeurs, float $corps, bool $entete): void
    {
        $x = self::MARGE;
        $bas = $this->y;
        foreach ($cases as $i => $case) {
            $bas = min($bas, $this->page->paragraphe($x, $this->y, $case, $largeurs[$i] - 3, $corps, $entete));
            $x += $largeurs[$i];
        }
        $filet = $bas + $corps * 1.38 - 1.8;
        $this->page->ligne(self::MARGE, $filet, self::LARGEUR - self::MARGE, $filet, $entete ? .35 : .1, $entete ? Feuille::ENCRE : Feuille::GRIS);
        $this->y = $filet - $corps - 1.2;
    }

    /**
     * Largeurs proportionnelles au texte le plus long de chaque colonne, dans des limites lisibles.
     *
     * @param list<string> $entete
     * @param list<list<string>> $lignes
     *
     * @return list<float>
     */
    private function colonnes(array $entete, array $lignes, float $corps): array
    {
        $poids = [];
        foreach ($entete as $i => $case) {
            $poids[] = max(14, min(90, 3 + max(Police::largeur($case, $corps, true), ...array_map(static fn (array $l): float => Police::largeur($l[$i], $corps), $lignes), ...[0.0])));
        }
        $total = array_sum($poids);

        return array_map(fn (float|int $p): float => $p * $this->utile() / $total, $poids);
    }

    private function photo(string $jpeg, string $legende): void
    {
        $taille = getimagesizefromstring($jpeg);
        if (false === $taille || 0 === $taille[0] || 0 === $taille[1]) {
            return;
        }
        $echelle = min($this->utile() / $taille[0], self::PHOTO_HAUTEUR / $taille[1]);
        [$largeur, $hauteur] = [$taille[0] * $echelle, $taille[1] * $echelle];
        $this->place($hauteur + 8);
        $this->page->image($jpeg, self::MARGE, $this->y - $hauteur + 3, $largeur, $hauteur);
        $this->y -= $hauteur + 2;
        if ('' !== $legende) {
            $this->y = $this->page->paragraphe(self::MARGE, $this->y, $legende, $this->utile(), 3, false, Feuille::GRIS) - 1;
        }
    }

    private static function raccourcir(string $texte, float $corps, float $largeur): string
    {
        if (Police::largeur($texte, $corps) <= $largeur) {
            return $texte;
        }
        while ('' !== $texte && Police::largeur($texte.'…', $corps) > $largeur) {
            $texte = mb_substr($texte, 0, -1);
        }

        return rtrim($texte).'…';
    }
}
