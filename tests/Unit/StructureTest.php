<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit;

use PHPUnit\Framework\TestCase;

/** ACCEPTANCE_TESTS 1.3, 1.4 — arborescence et protection des dossiers hors racine web. */
final class StructureTest extends TestCase
{
    private string $racine;

    protected function setUp(): void
    {
        $this->racine = \dirname(__DIR__, 2);
    }

    public function testArborescenceAttendue(): void
    {
        foreach (['public/index.php', 'src/Core', 'src/Modules', 'migrations/core', 'templates/core', 'translations/fr', 'tests', 'var', 'bin/console', 'deploy.sh', 'docker-compose.yml'] as $chemin) {
            self::assertFileExists($this->racine.'/'.$chemin, $chemin);
        }
    }

    public function testPublicNeContientQueLePointDEntreeEtLesRessources(): void
    {
        $contenu = array_values(array_diff(scandir($this->racine.'/public') ?: [], ['.', '..']));
        sort($contenu);

        self::assertSame(['.htaccess', '.user.ini', 'assets', 'index.php'], $contenu, '.user.ini : limites d\'envoi pour PHP-FPM, jamais servi (fichiers cachés refusés par .htaccess)');
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->racine.'/public/assets', \FilesystemIterator::SKIP_DOTS)) as $fichier) {
            /** @var \SplFileInfo $fichier */
            self::assertNotSame('php', $fichier->getExtension(), 'aucun PHP dans assets : '.$fichier->getPathname());
        }
    }

    public function testChaqueDossierHorsPublicInterditLAccesWeb(): void
    {
        $exclus = ['.', '..', 'public', 'vendor', '.git', '.github', '.phpunit.cache'];
        foreach (scandir($this->racine) ?: [] as $element) {
            if (in_array($element, $exclus, true) || !is_dir($this->racine.'/'.$element)) {
                continue;
            }
            $htaccess = $this->racine.'/'.$element.'/.htaccess';
            self::assertFileExists($htaccess, 'dossier non protégé : '.$element);
            self::assertStringContainsString('Require all denied', (string) file_get_contents($htaccess), $element);
        }
    }

    public function testLaRacineRenvoieVersPublic(): void
    {
        $htaccess = (string) file_get_contents($this->racine.'/.htaccess');

        self::assertStringContainsString('RewriteRule ^(.*)$ public/$1', $htaccess);
        self::assertStringContainsString('Require all denied', $htaccess);
    }

    /**
     * Fichiers cachés interdits, sauf /.well-known/ (découverte OpenID Connect) :
     * Apache rapporte « .well-known » comme nom de fichier quand le chemin n'existe pas
     * sur le disque ; un filtre « ^\. » répondait alors 403 à Nextcloud (constaté sur le VPS).
     */
    public function testFichiersCachesInterditsSaufWellKnown(): void
    {
        foreach (['/.htaccess', '/public/.htaccess'] as $fichier) {
            $htaccess = (string) file_get_contents($this->racine.$fichier);
            self::assertSame(1, preg_match('/<FilesMatch "([^"]+)">\s*Require all denied/', $htaccess, $m), $fichier);
            foreach (['.htaccess', '.env', '.git', '.user.ini', '.well-knownx'] as $cache) {
                self::assertSame(1, preg_match('/'.$m[1].'/', $cache), $fichier.' doit interdire '.$cache);
            }
            self::assertSame(0, preg_match('/'.$m[1].'/', '.well-known'), $fichier.' doit laisser passer .well-known');
        }
    }

    public function testLeDepotNeContientNiSecretNiDonnees(): void
    {
        $gitignore = (string) file_get_contents($this->racine.'/.gitignore');
        foreach (['/vendor/', '/var/*', '.env'] as $motif) {
            self::assertStringContainsString($motif, $gitignore);
        }
        self::assertFileDoesNotExist($this->racine.'/var/config.php.dist');
    }

    public function testToutLeCodeEstEnTypageStrict(): void
    {
        $iterateur = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->racine.'/src', \FilesystemIterator::SKIP_DOTS));
        foreach ($iterateur as $fichier) {
            /** @var \SplFileInfo $fichier */
            if ('php' === $fichier->getExtension()) {
                self::assertStringContainsString('declare(strict_types=1);', (string) file_get_contents($fichier->getPathname()), $fichier->getPathname());
            }
        }
    }
}
