<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Modules\Git;

use Blobora\Modules\Git\Infrastructure\ConfigurationGit;
use Blobora\Modules\Git\Infrastructure\DepotAutorise;
use PHPUnit\Framework\TestCase;

final class ConfigurationGitTest extends TestCase
{
    private string $racine;

    private string $binaire;

    private string $depot;

    protected function setUp(): void
    {
        $this->racine = sys_get_temp_dir().'/blobora-git-'.bin2hex(random_bytes(6));
        $this->binaire = $this->racine.'/bin/git';
        $this->depot = $this->racine.'/depots/portail';
        mkdir($this->racine.'/bin', 0o700, true);
        mkdir($this->depot.'/.git', 0o700, true);
        file_put_contents($this->binaire, "#!/bin/sh\nexit 0\n");
        chmod($this->binaire, 0o700);
    }

    protected function tearDown(): void
    {
        self::supprimer($this->racine);
    }

    public function testAccepteUnDepotGitDeclareSousUneRacineAutorisee(): void
    {
        $configuration = ConfigurationGit::depuisTableau($this->valeurs());
        $resolu = (new DepotAutorise($configuration))->resoudre('portail');

        self::assertSame(realpath($this->depot), $resolu);
        self::assertSame($this->binaire, $configuration->binaireGit());
        self::assertSame(10, $configuration->execution()['timeout_seconds']);
    }

    public function testRefuseUnIdentifiantDeDepotInconnu(): void
    {
        $configuration = ConfigurationGit::depuisTableau($this->valeurs());

        $this->expectException(\InvalidArgumentException::class);
        (new DepotAutorise($configuration))->resoudre('inconnu');
    }

    public function testRefuseUnDepotSitueHorsDesRacinesAutorisees(): void
    {
        $externe = $this->racine.'/externe';
        mkdir($externe.'/.git', 0o700, true);
        $valeurs = $this->valeurs();
        $valeurs['repositories']['externe'] = ['path' => $externe];

        $this->expectException(\InvalidArgumentException::class);
        ConfigurationGit::depuisTableau($valeurs);
    }

    public function testRefuseUnCheminDeDepotSymbolique(): void
    {
        $cible = $this->racine.'/depots/portail';
        $lien = $this->racine.'/depots/lien';
        symlink($cible, $lien);
        $valeurs = $this->valeurs();
        $valeurs['repositories']['portail'] = ['path' => $lien];

        $this->expectException(\InvalidArgumentException::class);
        ConfigurationGit::depuisTableau($valeurs);
    }

    public function testRefuseUnDossierQuiNestPasUnDepotGit(): void
    {
        $dossier = $this->racine.'/depots/non-git';
        mkdir($dossier, 0o700, true);
        $valeurs = $this->valeurs();
        $valeurs['repositories']['non_git'] = ['path' => $dossier];
        $configuration = ConfigurationGit::depuisTableau($valeurs);

        $this->expectException(\RuntimeException::class);
        (new DepotAutorise($configuration))->resoudre('non_git');
    }

    public function testRefuseUnBinaireGitNonExecutable(): void
    {
        chmod($this->binaire, 0o600);

        $this->expectException(\InvalidArgumentException::class);
        ConfigurationGit::depuisTableau($this->valeurs());
    }

    public function testRefuseUneLimiteHorsBornes(): void
    {
        $valeurs = $this->valeurs();
        $valeurs['execution']['timeout_seconds'] = 0;

        $this->expectException(\InvalidArgumentException::class);
        ConfigurationGit::depuisTableau($valeurs);
    }

    /** @return array<string, mixed> */
    private function valeurs(): array
    {
        return [
            'git_binary' => $this->binaire,
            'allowed_roots' => [$this->racine.'/depots'],
            'repositories' => ['portail' => ['path' => $this->depot]],
            'execution' => [],
        ];
    }

    private static function supprimer(string $chemin): void
    {
        if (!is_dir($chemin) || is_link($chemin)) {
            @unlink($chemin);

            return;
        }
        foreach (new \FilesystemIterator($chemin) as $element) {
            $element->isDir() && !$element->isLink()
                ? self::supprimer($element->getPathname())
                : @unlink($element->getPathname());
        }
        @rmdir($chemin);
    }
}
