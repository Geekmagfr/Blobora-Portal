<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Support;

/**
 * Racine de projet jetable pour les tests : liens vers les vrais templates,
 * traductions et migrations, et un dossier var/ propre (logs, cache, config).
 */
final class RacineTemporaire
{
    public readonly string $chemin;

    /** @param bool $copierMigrations copie (au lieu d'un lien) pour pouvoir y ajouter des migrations */
    public function __construct(bool $copierMigrations = false)
    {
        $projet = \dirname(__DIR__, 2);
        $this->chemin = sys_get_temp_dir().'/portail-test-'.bin2hex(random_bytes(6));
        mkdir($this->chemin.'/var', 0o777, true);
        mkdir($this->chemin.'/src/Modules', 0o777, true);
        foreach (['templates', 'translations'] as $dossier) {
            symlink($projet.'/'.$dossier, $this->chemin.'/'.$dossier);
        }
        if ($copierMigrations) {
            mkdir($this->chemin.'/migrations/core', 0o777, true);
            foreach (glob($projet.'/migrations/core/*') ?: [] as $fichier) {
                copy($fichier, $this->chemin.'/migrations/core/'.basename($fichier));
            }
        } else {
            symlink($projet.'/migrations', $this->chemin.'/migrations');
        }
    }

    public function ajouterMigration(string $nom, string $sql): void
    {
        file_put_contents($this->chemin.'/migrations/core/'.$nom, $sql);
    }

    /** @param array<string, mixed> $config */
    public function ecrireConfig(array $config): void
    {
        file_put_contents($this->chemin.'/var/config.php', '<?php return '.var_export($config, true).';');
    }

    /** @return list<string> lignes de tous les logs écrits */
    public function logs(): array
    {
        $lignes = [];
        foreach (glob($this->chemin.'/var/logs/*.log') ?: [] as $fichier) {
            $lignes = [...$lignes, ...(file($fichier) ?: [])];
        }

        return $lignes;
    }

    public function supprimer(): void
    {
        $iterateur = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->chemin, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterateur as $element) {
            /** @var \SplFileInfo $element */
            if ($element->isLink() || $element->isFile()) {
                unlink($element->getPathname());
            } else {
                rmdir($element->getPathname());
            }
        }
        rmdir($this->chemin);
    }
}
