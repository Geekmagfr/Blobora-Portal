<?php

declare(strict_types=1);

namespace Blobora\Modules\Git\Infrastructure;

use Blobora\Modules\Git\Domain\CodeErreurGit;
use Blobora\Modules\Git\Domain\ErreurGit;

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
     * @throws ErreurGit si le dépôt a changé depuis le chargement de la configuration (code du contrat)
     */
    public function resoudre(string $id): string
    {
        $cheminConfigure = $this->configuration->cheminDepot($id);
        if (is_link($cheminConfigure)) {
            throw new ErreurGit(CodeErreurGit::LienSymboliqueRefuse);
        }
        $chemin = realpath($cheminConfigure);
        if (false === $chemin || !is_dir($chemin)) {
            throw new ErreurGit(CodeErreurGit::DepotNonGit);
        }
        foreach ($this->configuration->racinesAutorisees() as $racine) {
            if ($chemin === $racine || str_starts_with($chemin, rtrim($racine, '/').'/')) {
                if (self::contientLienDepuis($chemin, $racine)) {
                    throw new ErreurGit(CodeErreurGit::LienSymboliqueRefuse);
                }
                if (!is_dir($chemin.'/.git') || is_link($chemin.'/.git')) {
                    throw new ErreurGit(CodeErreurGit::DepotNonGit);
                }

                return $chemin;
            }
        }

        throw new ErreurGit(CodeErreurGit::CheminNonAutorise);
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
