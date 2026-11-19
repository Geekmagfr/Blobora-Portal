<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration;

use PHPUnit\Framework\TestCase;
use PortailAsso\Core\Install\DonneesInstallation;
use PortailAsso\Core\Install\Etape;
use PortailAsso\Core\Install\Installateur;
use PortailAsso\Core\Install\InstallationException;
use PortailAsso\Core\Install\ResultatEtape;
use PortailAsso\Core\Install\StatutEtape;
use PortailAsso\Core\Kernel\Config;
use PortailAsso\Core\Kernel\Module\ModuleRegistry;
use PortailAsso\Tests\Support\BaseDeTest;
use PortailAsso\Tests\Support\RacineTemporaire;

/** ACCEPTANCE_TESTS 2.4, 2.5, 2.6 — installation, reprise, garde. */
final class InstallateurTest extends TestCase
{
    private const MOT_DE_PASSE = 'une phrase de passe solide';

    private \PDO $pdo;

    private RacineTemporaire $racine;

    protected function setUp(): void
    {
        $this->pdo = BaseDeTest::pdoOuIgnorer($this);
        BaseDeTest::vider($this->pdo);
        $this->racine = new RacineTemporaire();
    }

    protected function tearDown(): void
    {
        if (isset($this->racine)) {
            $this->racine->supprimer();
        }
        if (isset($this->pdo)) {
            BaseDeTest::vider($this->pdo);
        }
    }

    public static function donnees(string $admin = 'eric'): DonneesInstallation
    {
        $saisie = DonneesInstallation::champsDepuisDsn(BaseDeTest::dsn()) + [
            'db_utilisateur' => BaseDeTest::utilisateur(),
            'db_mot_de_passe' => BaseDeTest::motDePasse(),
            'association' => 'Léognan en transition',
            'fuseau' => 'Europe/Paris',
            'admin_identifiant' => $admin,
            'admin_nom' => 'Eric F.',
            'admin_mot_de_passe' => self::MOT_DE_PASSE,
            'admin_confirmation' => self::MOT_DE_PASSE,
            'modules' => [],
        ];
        [$donnees, $erreurs] = DonneesInstallation::valider($saisie, []);
        self::assertSame([], $erreurs);
        self::assertNotNull($donnees);

        return $donnees;
    }

    private function installateur(): Installateur
    {
        return new Installateur($this->racine->chemin, new ModuleRegistry(), null, 'https://portail.example.org');
    }

    /**
     * @param list<ResultatEtape> $resultats
     *
     * @return array<string, string> étape => statut
     */
    private function statuts(array $resultats): array
    {
        $statuts = [];
        foreach ($resultats as $r) {
            $statuts[$r->etape->value] = $r->statut->value;
        }

        return $statuts;
    }

    public function testInstallationComplete(): void
    {
        $vus = [];
        $resultats = $this->installateur()->installer(self::donnees(), static function (ResultatEtape $r) use (&$vus): void {
            $vus[] = $r->etape;
        });

        self::assertTrue(Installateur::reussie($resultats));
        self::assertSame(Etape::ordre(), $vus, 'les étapes sont signalées dans l\'ordre');
        self::assertSame('sans_objet', $this->statuts($resultats)['migrations_modules']);
        self::assertSame('sans_objet', $this->statuts($resultats)['demo']);

        $var = $this->racine->chemin.'/var';
        self::assertFileExists($var.'/config.php');
        self::assertSame('0640', substr(sprintf('%o', fileperms($var.'/config.php')), -4), 'jamais lisible par « les autres »');
        self::assertFileExists($var.'/installed.lock');
        self::assertFileDoesNotExist($var.'/'.Installateur::FICHIER_PROGRESSION);
        foreach (['logs', 'cache', 'uploads'] as $dossier) {
            self::assertDirectoryExists($var.'/'.$dossier);
        }

        $config = Config::charger($var, []);
        self::assertTrue($config->estInstallee());
        self::assertSame(BaseDeTest::dsn(), $config->chaine('db.dsn'));
        self::assertSame(64, \strlen($config->chaine('app.cle')));
        self::assertSame('https://portail.example.org', $config->chaine('app.url'));

        $admin = $this->pdo->query('SELECT identifiant, nom_affiche, role, actif, mot_de_passe_hash FROM utilisateurs')->fetchAll(\PDO::FETCH_ASSOC);
        self::assertCount(1, $admin);
        self::assertSame(['eric', 'Eric F.', 'admin', 1], [$admin[0]['identifiant'], $admin[0]['nom_affiche'], $admin[0]['role'], (int) $admin[0]['actif']]);
        self::assertTrue(password_verify(self::MOT_DE_PASSE, (string) $admin[0]['mot_de_passe_hash']));
        self::assertStringNotContainsString(self::MOT_DE_PASSE, (string) $admin[0]['mot_de_passe_hash']);

        $parametres = $this->pdo->query('SELECT cle, valeur FROM parametres')->fetchAll(\PDO::FETCH_KEY_PAIR);
        self::assertSame('"Léognan en transition"', $parametres['association.nom']);
        self::assertSame('[]', $parametres['modules.actifs']);
    }

    public function testAucunSecretDansLeLogDInstallation(): void
    {
        $this->installateur()->installer(self::donnees());

        $logs = implode('', $this->racine->logs());
        self::assertNotSame('', $logs);
        self::assertStringNotContainsString(self::MOT_DE_PASSE, $logs);
        if (\strlen(BaseDeTest::motDePasse()) >= 4) {
            self::assertStringNotContainsString(BaseDeTest::motDePasse(), $logs);
        }
    }

    public function testRepriseSansRejouerLesEtapesReussies(): void
    {
        // Un fichier à la place du dossier var/uploads fait échouer l'étape « répertoires ».
        file_put_contents($this->racine->chemin.'/var/uploads', 'obstacle');

        $premier = $this->installateur()->installer(self::donnees());

        self::assertFalse(Installateur::reussie($premier));
        $statuts = $this->statuts($premier);
        self::assertSame('echec', $statuts['repertoires']);
        self::assertSame('non_atteinte', $statuts['controle']);
        self::assertSame('non_atteinte', $statuts['verrou']);
        self::assertFileDoesNotExist($this->racine->chemin.'/var/installed.lock');
        $cle = Config::charger($this->racine->chemin.'/var', [])->chaine('app.cle');

        unlink($this->racine->chemin.'/var/uploads');
        $second = $this->installateur()->installer(self::donnees());

        self::assertTrue(Installateur::reussie($second));
        $statuts = $this->statuts($second);
        foreach (['configuration', 'migrations_noyau', 'administrateur', 'parametres'] as $etape) {
            self::assertSame('deja_faite', $statuts[$etape], $etape);
        }
        self::assertSame('faite', $statuts['repertoires']);
        self::assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM utilisateurs')->fetchColumn(), 'l\'administrateur n\'est pas recréé');
        self::assertSame($cle, Config::charger($this->racine->chemin.'/var', [])->chaine('app.cle'), 'la configuration n\'est pas réécrite');
    }

    public function testRefuseUneBaseDejaInstallee(): void
    {
        $autreRacine = new RacineTemporaire();
        try {
            self::assertTrue(Installateur::reussie((new Installateur($autreRacine->chemin, new ModuleRegistry()))->installer(self::donnees())));
        } finally {
            $autreRacine->supprimer();
        }

        // Nouveaux fichiers (ou installed.lock supprimé), même base : prise de contrôle refusée.
        $resultats = $this->installateur()->installer(self::donnees('pirate'));

        self::assertFalse(Installateur::reussie($resultats));
        self::assertSame('echec', $this->statuts($resultats)['connexion']);
        self::assertSame('core.installation.erreurs.base_deja_utilisee', $resultats[0]->message);
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM utilisateurs WHERE identifiant = 'pirate'")->fetchColumn());
        self::assertFileDoesNotExist($this->racine->chemin.'/var/config.php');
    }

    public function testRefuseSiDejaInstalle(): void
    {
        touch($this->racine->chemin.'/var/'.Config::VERROU);

        $this->expectException(InstallationException::class);
        $this->installateur()->installer(self::donnees());
    }

    public function testTestDeConnexion(): void
    {
        $installateur = $this->installateur();

        self::assertSame([true, 'core.installation.connexion.reussie'], $installateur->testerConnexion(BaseDeTest::dsn(), BaseDeTest::utilisateur(), BaseDeTest::motDePasse()));
        self::assertSame([false, 'core.installation.connexion.identifiants'], $installateur->testerConnexion(BaseDeTest::dsn(), BaseDeTest::utilisateur(), 'mauvais-mot-de-passe'));
        self::assertSame([false, 'core.installation.connexion.serveur'], $installateur->testerConnexion('mysql:host=127.0.0.1;port=1;dbname=x', 'x', 'x'));
        self::assertStringNotContainsString('mauvais-mot-de-passe', implode('', $this->racine->logs()));
    }

    public function testStatutsDEtapeConnus(): void
    {
        self::assertFalse(Installateur::reussie([]));
        self::assertTrue(Installateur::reussie([new ResultatEtape(Etape::Demo, StatutEtape::SansObjet)]));
    }
}
