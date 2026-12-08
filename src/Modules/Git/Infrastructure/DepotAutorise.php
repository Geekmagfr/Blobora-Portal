<?php

declare(strict_types=1);

namespace Blobora\Modules\Git\Infrastructure;

/** Résout uniquement les identifiants déclarés dans la configuration de confiance. */
final class DepotAutorise
{
    public function __construct(private readonly ConfigurationGit $configuration)
    {
    }

    /**
     * Retourne le chemin canonique d'un dépôt Git explicitement déclaré.
     *
     * @throws \InvalidArgumentException pour tout identifiant inconnu
     * @throws \RuntimeException si le dépôt a changé depuis le chargement de la configuration
     */
    public function resoudre(string $id): string
    {
        $cheminConfigure = $this->configuration->cheminDepot($id);
        if (is_link($cheminConfigure)) {
            throw new \RuntimeException('Le dépôt configuré n’est plus accessible de manière sûre.');
        }
        $chemin = realpath($cheminConfigure);
        if (false === $chemin || !is_dir($chemin)) {
            throw new \RuntimeException('Le dépôt configuré n’est plus accessible.');
        }
        foreach ($this->configuration->racinesAutorisees() as $racine) {
            if ($chemin === $racine || str_starts_with($chemin, rtrim($racine, '/').'/')) {
                if (self::contientLienDepuis($chemin, $racine)) {
                    throw new \RuntimeException('Le dépôt configuré contient un lien symbolique sous une racine autorisée.');
                }
                if (!is_dir($chemin.'/.git') || is_link($chemin.'/.git')) {
                    throw new \RuntimeException('Le chemin déclaré ne correspond pas à un dépôt Git standard.');
                }

                return $chemin;
            }
        }

        throw new \RuntimeException('Le dépôt configuré sort des racines autorisées.');
    }

    private static function contientLienDepuis(string $chemin, string $racine): bool
    {
        if ($chemin === $racine) {
            return false;
        }
        $prefixe = rtrim($racine, '/') ?: '/';
        $relatif = ltrim(substr($chemin, \strlen($prefixe)), '/');
        $courant = $prefixe;
        foreach (explode('/', $relatif) as $segment) {
            if ('' === $segment) {
                continue;
            }
            $courant = '/' === $courant ? $courant.$segment : $courant.'/'.$segment;
            if (is_link($courant)) {
                return true;
            }
        }

        return false;
    }
}
