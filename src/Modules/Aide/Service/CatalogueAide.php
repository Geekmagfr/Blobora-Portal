<?php

declare(strict_types=1);

namespace Blobora\Modules\Aide\Service;

use Blobora\Core\Domain\Aide\SourcesAide;
use Blobora\Core\Kernel\Vocabulaire;
use Blobora\Modules\Aide\Domain\Catalogue;
use Psr\Log\LoggerInterface;

/**
 * Catalogue compilé, gardé dans var/cache/aide/. Il n'est recompilé que si les
 * fichiers d'aide ont changé (mise à jour du portail) ou sur demande
 * (`bin/console aide:compiler`) : une requête ordinaire ne fait que le relire.
 */
final class CatalogueAide
{
    private ?Catalogue $catalogue = null;

    public function __construct(
        private readonly SourcesAide $sources,
        private readonly Compilateur $compilateur,
        private readonly string $langue,
        private readonly string $dossierCache,
        private readonly LoggerInterface $logger,
        private readonly ?\Closure $vocabulaire = null,
    ) {
    }

    /** Vocabulaire en vigueur : son changement fait recompiler l'aide (§17 bis). */
    private function vocabulaire(): Vocabulaire
    {
        $v = null === $this->vocabulaire ? null : ($this->vocabulaire)();

        return $v instanceof Vocabulaire ? $v : Vocabulaire::parDefaut();
    }

    public function catalogue(): Catalogue
    {
        if (null !== $this->catalogue) {
            return $this->catalogue;
        }
        $signature = $this->signature();
        $cache = $this->lireCache();
        if (null !== $cache && $cache->signature === $signature) {
            return $this->catalogue = $cache;
        }

        return $this->compiler();
    }

    /** Recompile toute l'aide (noyau et tous les modules, actifs ou non) et l'enregistre. */
    public function compiler(): Catalogue
    {
        $catalogue = $this->compilateur->compiler($this->sources->disponibles(), $this->langue, $this->vocabulaire());
        foreach ($catalogue->erreurs as $erreur) {
            $this->logger->warning('Aide en ligne : {erreur}', ['erreur' => $erreur]);
        }
        $this->ecrireCache($catalogue);

        return $this->catalogue = $catalogue;
    }

    private function signature(): string
    {
        return Compilateur::signature($this->sources->disponibles(), $this->langue, $this->vocabulaire());
    }

    private function fichierCache(): string
    {
        return $this->dossierCache.'/catalogue-'.$this->langue.'.json';
    }

    private function lireCache(): ?Catalogue
    {
        $fichier = $this->fichierCache();
        if (!is_file($fichier)) {
            return null;
        }
        $donnees = json_decode((string) file_get_contents($fichier), true);
        if (!\is_array($donnees)) {
            return null;
        }
        try {
            /** @var array<string, mixed> $donnees */
            return Catalogue::depuisTableau($donnees);
        } catch (\Throwable) {
            return null;
        }
    }

    private function ecrireCache(Catalogue $catalogue): void
    {
        if (!is_dir($this->dossierCache) && !@mkdir($this->dossierCache, 0o750, true) && !is_dir($this->dossierCache)) {
            $this->logger->warning('Aide en ligne : dossier de cache {dossier} impossible à créer', ['dossier' => $this->dossierCache]);

            return;
        }
        $temporaire = $this->fichierCache().'.'.bin2hex(random_bytes(4)).'.tmp';
        if (false === @file_put_contents($temporaire, json_encode($catalogue->versTableau(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR))) {
            return;
        }
        @rename($temporaire, $this->fichierCache());
    }
}
