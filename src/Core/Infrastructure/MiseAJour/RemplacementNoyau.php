<?php

declare(strict_types=1);

namespace Blobora\Core\Infrastructure\MiseAJour;

use Blobora\Core\MiseAJour\Secours;

/**
 * Remplacement du code du portail (docs/specifications/mises-a-jour.md §5, §7 étape 4, ADR 0040).
 *
 * Remplace, dossier par dossier et fichier par fichier au premier niveau, tout ce que contient la
 * nouvelle archive du noyau, **sauf** `var/` (configuration, photos, journaux), `extensions/` (modules
 * d'autres auteurs) et `src/Modules/` (modules officiels, publiés à part). Chaque entrée remplacée
 * part dans var/sauvegardes/<opération>/code/ : le retour arrière la remet à sa place (Secours).
 * Jamais de mélange de deux versions dans un même dossier.
 */
final class RemplacementNoyau
{
    /** Jamais touchés par une mise à jour du portail. */
    public const PROTEGES = ['var', 'extensions', '.git'];

    public function __construct(private readonly string $racine)
    {
    }

    /**
     * Entrées à remplacer, relatives à la racine : premier niveau de l'archive, et sous-dossiers de
     * src/ sauf Modules.
     *
     * @return list<string>
     */
    public function entrees(string $nouveau): array
    {
        $entrees = [];
        foreach (scandir($nouveau) ?: [] as $nom) {
            if ('.' === $nom || '..' === $nom || \in_array($nom, self::PROTEGES, true)) {
                continue;
            }
            if ('src' === $nom && is_dir($nouveau.'/src')) {
                foreach (scandir($nouveau.'/src') ?: [] as $sous) {
                    if ('.' !== $sous && '..' !== $sous && 'Modules' !== $sous) {
                        $entrees[] = 'src/'.$sous;
                    }
                }
                continue;
            }
            $entrees[] = $nom;
        }
        sort($entrees, \SORT_STRING);

        return $entrees;
    }

    /**
     * Ce qui empêcherait le remplacement : dossiers non modifiables par le serveur web.
     *
     * @param list<string> $entrees
     *
     * @return list<string> chemins relatifs qui posent problème
     */
    public function nonModifiables(array $entrees): array
    {
        $problemes = [];
        foreach (['.', 'src'] as $parent) {
            if (is_dir($this->racine.'/'.$parent) && !is_writable($this->racine.'/'.$parent)) {
                $problemes[] = '.' === $parent ? '(racine du portail)' : $parent.'/';
            }
        }
        foreach ($entrees as $entree) {
            $chemin = $this->racine.'/'.$entree;
            // Déplacer un dossier vers un autre parent demande aussi le droit d'écrire dedans.
            if ((is_dir($chemin) || is_file($chemin)) && !is_writable($chemin)) {
                $problemes[] = $entree.(is_dir($chemin) ? '/' : '');
            }
        }

        return $problemes;
    }

    /**
     * Remplace les entrées. $noter est appelé après chaque déplacement avec l'état des entrées, pour
     * que le retour arrière sache exactement quoi remettre, même après une coupure.
     *
     * @param list<string> $entrees
     * @param callable(list<array{chemin: string, remplace: bool, installe: bool}>): void $noter
     *
     * @return list<array{chemin: string, remplace: bool, installe: bool}>
     */
    public function remplacer(string $nouveau, string $dossierCode, array $entrees, callable $noter): array
    {
        $sources = [];
        foreach ($entrees as $entree) {
            $sources[$entree] = $nouveau.'/'.$entree;
        }

        return $this->remplacerDepuis($sources, $dossierCode, $noter);
    }

    /**
     * Remplace chaque entrée (chemin relatif à la racine) par le fichier ou dossier source donné :
     * entrées du portail et dossiers des modules (src/Modules/<Nom>) dans une même opération.
     * Une source nulle retire seulement l'entrée (retour à la version précédente : ce que la mise à
     * jour avait ajouté), mise de côté comme les autres pour pouvoir revenir en arrière.
     *
     * @param array<string, ?string> $sources chemin relatif => source absolue, ou null pour retirer
     * @param callable(list<array{chemin: string, remplace: bool, installe: bool}>): void $noter
     *
     * @return list<array{chemin: string, remplace: bool, installe: bool}>
     */
    public function remplacerDepuis(array $sources, string $dossierCode, callable $noter): array
    {
        $etat = [];
        foreach ($sources as $entree => $source) {
            $ligne = ['chemin' => $entree, 'remplace' => false, 'installe' => false];
            $actuel = $this->racine.'/'.$entree;
            if (file_exists($actuel) || is_link($actuel)) {
                Secours::deplacer($actuel, $dossierCode.'/'.$entree);
                $ligne['remplace'] = true;
                $noter([...$etat, $ligne]);
            }
            if (null !== $source) {
                Secours::deplacer($source, $actuel);
                $ligne['installe'] = true;
            }
            $etat[] = $ligne;
            $noter($etat);
        }
        if (\function_exists('opcache_reset')) {
            @opcache_reset();
        }

        return $etat;
    }
}
