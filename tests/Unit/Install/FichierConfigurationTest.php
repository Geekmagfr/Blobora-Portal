<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Install;

use Blobora\Core\Domain\Environnement\EnvironnementPortail;
use Blobora\Core\Install\FichierConfiguration;
use Blobora\Tests\Support\RacineTemporaire;
use PHPUnit\Framework\TestCase;

/** environnements.md §3.1 — écriture de var/config.php partagée par l'installation, la mise à jour et la console. */
final class FichierConfigurationTest extends TestCase
{
    private RacineTemporaire $racine;

    protected function setUp(): void
    {
        $this->racine = new RacineTemporaire();
    }

    protected function tearDown(): void
    {
        $this->racine->supprimer();
    }

    public function testLigneACopier(): void
    {
        self::assertSame("'environnement' => ['nom' => 'recette'],", FichierConfiguration::ligne(EnvironnementPortail::Recette, null));
        self::assertSame("'environnement' => ['nom' => 'preproduction', 'courriel_controle' => 'essais@exemple.org'],", FichierConfiguration::ligne(EnvironnementPortail::Preproduction, 'essais@exemple.org'));
        // La ligne est du PHP valide, identique à ce que le portail écrirait lui-même.
        self::assertSame(['environnement' => ['nom' => 'recette']], eval('return ['.FichierConfiguration::ligne(EnvironnementPortail::Recette, null).'];'));
    }

    public function testDeclarationConserveToutLeResteEtGardeUneCopie(): void
    {
        $config = ['app' => ['env' => 'prod', 'cle' => "clé'\"spéciale\\", 'url' => 'https://exemple.org'], 'db' => ['dsn' => 'mysql:host=x', 'mot_de_passe' => 'secret'], 'modules' => ['tiers' => false]];
        $this->racine->ecrireConfig($config);
        $dossier = $this->racine->chemin.'/var';

        self::assertTrue(FichierConfiguration::modifiable($dossier));
        self::assertFalse(FichierConfiguration::environnementEcrit($dossier));
        chmod($dossier.'/config.php', 0o640);
        $inode = fileinode($dossier.'/config.php');
        FichierConfiguration::declarerEnvironnement($dossier, EnvironnementPortail::Qualification, 'essais@exemple.org');
        clearstatcache();
        // Même fichier, réécrit sur place : il garde son propriétaire et son groupe (lisible par le serveur web
        // même quand bin/console est lancé avec un autre compte).
        self::assertSame($inode, fileinode($dossier.'/config.php'));
        self::assertSame(0o640, fileperms($dossier.'/config.php') & 0o777);

        $lu = require $dossier.'/config.php';
        self::assertSame(['nom' => 'qualification', 'courriel_controle' => 'essais@exemple.org'], $lu['environnement']);
        unset($lu['environnement']);
        self::assertSame($config, $lu);
        self::assertSame($config, require $dossier.'/'.FichierConfiguration::COPIE_AVANT_ENVIRONNEMENT);
        self::assertTrue(FichierConfiguration::environnementEcrit($dossier));
    }

    public function testRefuseDeRemplacerSansForcer(): void
    {
        $this->racine->ecrireConfig(['app' => ['env' => 'prod'], 'environnement' => ['nom' => 'production', 'effets' => ['courriel' => 'bloque']]]);
        $dossier = $this->racine->chemin.'/var';

        try {
            FichierConfiguration::declarerEnvironnement($dossier, EnvironnementPortail::Recette, null);
            self::fail('déjà déclaré');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('déjà déclaré', $e->getMessage());
        }
        FichierConfiguration::declarerEnvironnement($dossier, EnvironnementPortail::Recette, null, true);

        self::assertSame(['nom' => 'recette', 'effets' => ['courriel' => 'bloque']], (require $dossier.'/config.php')['environnement'], 'les surcharges existantes restent');
    }

    public function testSansConfiguration(): void
    {
        $this->expectException(\RuntimeException::class);

        FichierConfiguration::declarerEnvironnement($this->racine->chemin.'/var', EnvironnementPortail::Recette, null);
    }
}
