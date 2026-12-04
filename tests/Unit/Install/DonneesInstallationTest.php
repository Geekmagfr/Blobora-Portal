<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Install;

use Blobora\Core\Install\DonneesInstallation;
use PHPUnit\Framework\TestCase;

/** ACCEPTANCE_TESTS 2.4 — validation des saisies de l'assistant. */
final class DonneesInstallationTest extends TestCase
{
    /**
     * @param array<string, mixed> $surcharge
     *
     * @return array<string, mixed>
     */
    private function saisie(array $surcharge = []): array
    {
        return $surcharge + [
            'db_hote' => 'localhost',
            'db_port' => '3306',
            'db_base' => 'portail_asso',
            'db_utilisateur' => 'portail',
            'db_mot_de_passe' => 'secret',
            'nom_portail' => 'Léognan en transition',
            'fuseau' => 'Europe/Paris',
            'environnement' => 'production',
            'admin_identifiant' => 'eric',
            'admin_nom' => '',
            'admin_mot_de_passe' => 'une phrase assez longue',
            'admin_confirmation' => 'une phrase assez longue',
            'modules' => [],
        ];
    }

    public function testSaisieValide(): void
    {
        [$donnees, $erreurs] = DonneesInstallation::valider($this->saisie(['modules' => ['stock']]), ['stock']);

        self::assertSame([], $erreurs);
        self::assertNotNull($donnees);
        self::assertSame('mysql:host=localhost;port=3306;dbname=portail_asso;charset=utf8mb4', $donnees->dsn());
        self::assertSame('eric', $donnees->adminNom, 'le nom affiché vaut l\'identifiant par défaut');
        self::assertSame(['stock'], $donnees->modules);
        self::assertFalse($donnees->demo);
    }

    public function testMotDePasseTropCourt(): void
    {
        [$donnees, $erreurs] = DonneesInstallation::valider($this->saisie(['admin_mot_de_passe' => 'court', 'admin_confirmation' => 'court']), []);

        self::assertNull($donnees);
        self::assertSame('core.installation.erreurs.mot_de_passe_court', $erreurs['admin_mot_de_passe']);
    }

    public function testOnzeCaracteresRefusesDouzeAcceptes(): void
    {
        self::assertNull(DonneesInstallation::valider($this->saisie(['admin_mot_de_passe' => str_repeat('x', 11), 'admin_confirmation' => str_repeat('x', 11)]), [])[0]);
        self::assertNotNull(DonneesInstallation::valider($this->saisie(['admin_mot_de_passe' => str_repeat('x', 12), 'admin_confirmation' => str_repeat('x', 12)]), [])[0]);
    }

    public function testConfirmationDifferente(): void
    {
        [, $erreurs] = DonneesInstallation::valider($this->saisie(['admin_confirmation' => 'une autre phrase longue']), []);

        self::assertSame('core.installation.erreurs.confirmation_differente', $erreurs['admin_confirmation']);
    }

    public function testChampsDeBaseInvalides(): void
    {
        [, $erreurs] = DonneesInstallation::valider($this->saisie([
            'db_hote' => 'localhost;dbname=autre',
            'db_port' => '99999',
            'db_base' => 'base;host=pirate',
            'db_utilisateur' => '',
        ]), []);

        self::assertArrayHasKey('db_hote', $erreurs, 'pas d\'injection dans le DSN par l\'hôte');
        self::assertArrayHasKey('db_port', $erreurs);
        self::assertArrayHasKey('db_base', $erreurs, 'pas d\'injection dans le DSN par le nom de base');
        self::assertArrayHasKey('db_utilisateur', $erreurs);
    }

    public function testAutresChamps(): void
    {
        [, $erreurs] = DonneesInstallation::valider($this->saisie([
            'nom_portail' => '',
            'fuseau' => 'Mars/Olympus',
            'admin_identifiant' => 'a b',
            'modules' => ['inconnu'],
        ]), ['stock']);

        self::assertSame(['nom_portail', 'fuseau', 'admin_identifiant', 'modules'], array_values(array_intersect(['nom_portail', 'fuseau', 'admin_identifiant', 'modules'], array_keys($erreurs))));
    }

    public function testTypesInattendusNeProvoquentPasDErreurPhp(): void
    {
        [$donnees, $erreurs] = DonneesInstallation::valider(['db_hote' => ['x'], 'admin_mot_de_passe' => ['y'], 'modules' => 'stock'], ['stock']);

        self::assertNull($donnees);
        self::assertArrayHasKey('db_hote', $erreurs);
        self::assertArrayHasKey('admin_mot_de_passe', $erreurs);
    }

    public function testChampsDepuisDsn(): void
    {
        self::assertSame(
            ['db_hote' => 'db', 'db_port' => '3307', 'db_base' => 'portail'],
            DonneesInstallation::champsDepuisDsn('mysql:host=db;port=3307;dbname=portail;charset=utf8mb4'),
        );
    }
}
