<?php

declare(strict_types=1);

namespace Blobora\Tests\Support;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Install\DonneesInstallation;
use Blobora\Core\Install\Installateur;
use Blobora\Core\Kernel\Module\ModuleInterface;
use Blobora\Core\Kernel\Module\ModuleRegistry;
use PHPUnit\Framework\TestCase;

/**
 * Base des tests d'intégration de la phase 3 : portail installé sur la base de
 * test, administrateur « eric », comptes supplémentaires créés à la demande.
 */
abstract class PortailInstalle extends TestCase
{
    public const ADMIN = 'eric';

    public const MOT_DE_PASSE = 'une phrase de passe solide';

    protected \PDO $pdo;

    protected RacineTemporaire $racine;

    protected function setUp(): void
    {
        $this->pdo = BaseDeTest::pdoOuIgnorer($this);
        BaseDeTest::vider($this->pdo);
        $this->racine = new RacineTemporaire(copierMigrations: true);
        $saisie = DonneesInstallation::champsDepuisDsn(BaseDeTest::dsn()) + [
            'db_utilisateur' => BaseDeTest::utilisateur(),
            'db_mot_de_passe' => BaseDeTest::motDePasse(),
            'nom_portail' => 'Léognan en transition',
            'fuseau' => 'Europe/Paris',
            'environnement' => 'production',
            'admin_identifiant' => self::ADMIN,
            'admin_nom' => 'Eric',
            'admin_mot_de_passe' => self::MOT_DE_PASSE,
            'admin_confirmation' => self::MOT_DE_PASSE,
            'modules' => array_map(static fn (ModuleInterface $m): string => $m->id(), $this->modulesInstalles()),
        ];
        [$donnees] = DonneesInstallation::valider($saisie, $saisie['modules']);
        self::assertNotNull($donnees);
        self::assertTrue(Installateur::reussie((new Installateur($this->racine->chemin, new ModuleRegistry($this->modulesInstalles())))->installer($donnees)));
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

    /**
     * Modules installés et activés avec le portail (aucun par défaut).
     *
     * @return list<ModuleInterface>
     */
    protected function modulesInstalles(): array
    {
        return [];
    }

    /** @param list<ModuleInterface>|null $modules null : les modules installés */
    protected function navigateur(?array $modules = null, string $ip = '192.0.2.10'): Navigateur
    {
        return new Navigateur($this->racine->chemin, $modules ?? $this->modulesInstalles(), $ip);
    }

    /** Compte créé directement en base (mot de passe définitif, non provisoire). */
    protected function creerCompte(string $identifiant, Role $role, bool $actif = true): int
    {
        $this->pdo->prepare('INSERT INTO utilisateurs (identifiant, nom_affiche, mot_de_passe_hash, role, actif) VALUES (?, ?, ?, ?, ?)')
            ->execute([$identifiant, ucfirst($identifiant), password_hash(self::MOT_DE_PASSE, PASSWORD_DEFAULT), $role->value, $actif ? 1 : 0]);

        return (int) $this->pdo->lastInsertId();
    }

    protected function idDe(string $identifiant): int
    {
        $requete = $this->pdo->prepare('SELECT id FROM utilisateurs WHERE identifiant = ?');
        $requete->execute([$identifiant]);

        return (int) $requete->fetchColumn();
    }
}
