<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\MiseAJour;

use Blobora\Core\Infrastructure\MiseAJour\RemplacementNoyau;
use Blobora\Core\MiseAJour\Secours;
use PHPUnit\Framework\TestCase;

/** Remplacement du code et retour arrière (docs/specifications/mises-a-jour.md §5, §8). */
final class RemplacementNoyauTest extends TestCase
{
    private string $dossier;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir().'/remplacement-'.bin2hex(random_bytes(4));
        foreach ([
            'racine/public/index.php' => 'ancien index', 'racine/public/ancien.css' => 'x', 'racine/src/Core/A.php' => 'ancien A',
            'racine/src/Modules/Stock/module.json' => 'stock', 'racine/var/config.php' => 'secrets', 'racine/extensions/tiers/module.json' => 'tiers',
            'racine/README.md' => 'ancien lisez-moi', 'racine/fichier-perso.txt' => 'à garder',
            'nouveau/public/index.php' => 'nouvel index', 'nouveau/src/Core/A.php' => 'nouveau A', 'nouveau/src/Core/B.php' => 'nouveau B',
            'nouveau/src/Modules/README.md' => 'x', 'nouveau/var/.htaccess' => 'deny', 'nouveau/extensions/.htaccess' => 'deny',
            'nouveau/README.md' => 'nouveau lisez-moi', 'nouveau/LICENSE' => 'AGPL',
        ] as $chemin => $contenu) {
            @mkdir(\dirname($this->dossier.'/'.$chemin), 0o777, true);
            file_put_contents($this->dossier.'/'.$chemin, $contenu);
        }
    }

    protected function tearDown(): void
    {
        Secours::supprimer($this->dossier);
    }

    private function lire(string $chemin): ?string
    {
        $fichier = $this->dossier.'/'.$chemin;

        return is_file($fichier) ? (string) file_get_contents($fichier) : null;
    }

    public function testRemplaceToutSaufVarExtensionsEtModules(): void
    {
        $remplacement = new RemplacementNoyau($this->dossier.'/racine');
        $entrees = $remplacement->entrees($this->dossier.'/nouveau');
        self::assertSame(['LICENSE', 'README.md', 'public', 'src/Core'], $entrees);

        $notes = [];
        $etat = $remplacement->remplacer($this->dossier.'/nouveau', $this->dossier.'/sauvegarde/code', $entrees, static function (array $lignes) use (&$notes): void {
            $notes[] = $lignes;
        });

        self::assertSame('nouvel index', $this->lire('racine/public/index.php'));
        self::assertNull($this->lire('racine/public/ancien.css'), 'remplacement complet : pas de fichier de l\'ancienne version');
        self::assertSame('nouveau B', $this->lire('racine/src/Core/B.php'));
        self::assertSame('stock', $this->lire('racine/src/Modules/Stock/module.json'), 'modules jamais touchés');
        self::assertSame('secrets', $this->lire('racine/var/config.php'));
        self::assertSame('tiers', $this->lire('racine/extensions/tiers/module.json'));
        self::assertSame('à garder', $this->lire('racine/fichier-perso.txt'));
        self::assertSame('ancien A', $this->lire('sauvegarde/code/src/Core/A.php'), 'ancien code mis de côté');
        self::assertCount(4, $etat);
        self::assertNotEmpty($notes, 'état noté au fil des déplacements');

        // Retour arrière : tout revient, deux fois de suite sans dommage (reprise après coupure).
        mkdir($this->dossier.'/operation');
        rename($this->dossier.'/sauvegarde', $this->dossier.'/racine/var/sauvegardes-tmp');
        mkdir($this->dossier.'/racine/var/sauvegardes', 0o777, true);
        rename($this->dossier.'/racine/var/sauvegardes-tmp', $this->dossier.'/racine/var/sauvegardes/operation');
        Secours::restaurerCode($this->dossier.'/racine', $this->dossier.'/operation', $etat);
        Secours::restaurerCode($this->dossier.'/racine', $this->dossier.'/operation', $etat);
        self::assertSame('ancien index', $this->lire('racine/public/index.php'));
        self::assertSame('x', $this->lire('racine/public/ancien.css'));
        self::assertSame('ancien A', $this->lire('racine/src/Core/A.php'));
        self::assertNull($this->lire('racine/src/Core/B.php'));
        self::assertNull($this->lire('racine/LICENSE'), 'une entrée nouvelle repart');
        self::assertSame('stock', $this->lire('racine/src/Modules/Stock/module.json'));
    }

    public function testRetourApresUnRemplacementInterrompu(): void
    {
        $racine = $this->dossier.'/racine';
        mkdir($racine.'/var/sauvegardes/operation/code', 0o777, true);
        // Coupure juste après la mise de côté de public/, avant l'installation du nouveau.
        Secours::deplacer($racine.'/public', $racine.'/var/sauvegardes/operation/code/public');
        Secours::restaurerCode($racine, $this->dossier.'/operation', [['chemin' => 'public', 'remplace' => true, 'installe' => false]]);
        self::assertSame('ancien index', $this->lire('racine/public/index.php'));
    }

    public function testSignaleLesDossiersNonModifiables(): void
    {
        if (0 === posix_geteuid()) {
            self::markTestSkipped('root écrit partout.');
        }
        chmod($this->dossier.'/racine/src/Core', 0o555);
        $problemes = (new RemplacementNoyau($this->dossier.'/racine'))->nonModifiables(['src/Core', 'public']);
        chmod($this->dossier.'/racine/src/Core', 0o755);
        self::assertSame(['src/Core/'], $problemes);
    }
}
