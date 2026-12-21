<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/**
 * Mise en forme légère d'une rubrique : paragraphes, listes « - », sous-titres « # » et
 * tableaux « | a | b | ». Rend des blocs de texte brut, échappés ensuite à l'affichage.
 *
 * @phpstan-type Bloc array{type: 'paragraphe'|'titre'|'liste'|'tableau', texte: string, points: list<string>, entete: list<string>, lignes: list<list<string>>}
 */
final class MiseEnForme
{
    public const COLONNES_MAX = 6;

    /** @return list<Bloc> */
    public static function blocs(?string $texte): array
    {
        $blocs = [];
        $dernier = null;
        foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", $texte ?? '')) as $ligne) {
            $ligne = trim($ligne);
            if ('' === $ligne) {
                $dernier = null;
                continue;
            }
            [$type, $contenu] = self::lire($ligne);
            if ('titre' === $type || $type !== $dernier) {
                $blocs[] = ['type' => $type, 'texte' => '', 'points' => [], 'entete' => [], 'lignes' => []];
            }
            $dernier = $type;
            $rang = \count($blocs) - 1;
            if ('liste' === $type) {
                $blocs[$rang]['points'][] = $contenu;
            } elseif ('tableau' === $type) {
                $blocs[$rang]['lignes'][] = self::cases($contenu);
            } else {
                $blocs[$rang]['texte'] = ltrim($blocs[$rang]['texte']."\n".$contenu, "\n");
            }
        }

        return array_map(static fn (array $b): array => 'tableau' === $b['type'] ? self::tableau($b) : $b, $blocs);
    }

    /** @return array{0: 'paragraphe'|'titre'|'liste'|'tableau', 1: string} */
    private static function lire(string $ligne): array
    {
        return match (true) {
            1 === preg_match('/^#{1,4}\s+(.+)$/u', $ligne, $m) => ['titre', $m[1]],
            1 === preg_match('/^[-*•]\s+(.+)$/u', $ligne, $m) => ['liste', $m[1]],
            str_starts_with($ligne, '|') && \strlen($ligne) > 1 => ['tableau', $ligne],
            default => ['paragraphe', $ligne],
        };
    }

    /** @return list<string> */
    private static function cases(string $ligne): array
    {
        return \array_slice(array_map('trim', explode('|', trim($ligne, '| '))), 0, self::COLONNES_MAX);
    }

    /**
     * Première ligne en en-tête, ligne de tirets retirée, colonnes complétées.
     *
     * @param Bloc $bloc
     *
     * @return Bloc
     */
    private static function tableau(array $bloc): array
    {
        $lignes = array_values(array_filter($bloc['lignes'], static fn (array $l): bool => 1 !== preg_match('/^[-: ]+$/D', implode('', $l)) || !str_contains(implode('', $l), '-')));
        $colonnes = max([1, ...array_map(\count(...), $lignes)]);
        $lignes = array_map(static fn (array $l): array => array_values(array_pad($l, $colonnes, '')), $lignes);
        $bloc['entete'] = array_shift($lignes) ?? [''];
        $bloc['lignes'] = $lignes;

        return $bloc;
    }
}
