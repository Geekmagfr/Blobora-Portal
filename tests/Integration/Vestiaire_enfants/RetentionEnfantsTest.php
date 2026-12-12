<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Vestiaire_enfants;

use Blobora\Core\Infrastructure\Persistence\Migrateur;
use Blobora\Core\Infrastructure\Persistence\MigrationException;
use Blobora\Modules\Famille\Module as ModuleFamille;
use Blobora\Modules\Vestiaire_enfants\Module as ModuleVestiaire;
use Blobora\Tests\Integration\Stock\StockInstalle;

/**
 * VDE-04 — migration de rétention `vestiaire_enfants/0004` (docs/specifications/reprise-enfants-vestiaire.md §4) :
 * supprime la structure vide des anciens enfants ; échoue sans rien supprimer si la reprise n'est pas terminée.
 *
 * Chaque test remet la base dans l'état d'un portail en 1.2.0 (anciennes tables présentes,
 * 0004 non appliquée) puis lance le migrateur, comme une mise à jour.
 */
final class RetentionEnfantsTest extends StockInstalle
{
    protected function modulesInstalles(): array
    {
        return [new ModuleFamille(), new ModuleVestiaire()];
    }

    protected function setUp(): void
    {
        parent::setUp();
        // Installation neuve : 0004 a déjà tout supprimé.
        self::assertFalse($this->tableExiste('vestiaire_enfants_enfants'));
        self::assertFalse($this->tableExiste('vestiaire_enfants_enfants_foyers'));
        self::assertFalse($this->colonneExiste('enfant_id'));

        // État d'un portail en 1.2.0 (structure de 0001 à 0003, sans les colonnes inutiles ici).
        $this->pdo->exec('CREATE TABLE vestiaire_enfants_enfants (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            famille_enfant_id BIGINT UNSIGNED NULL, prenom VARCHAR(50) NOT NULL) ENGINE=InnoDB');
        $this->pdo->exec('CREATE TABLE vestiaire_enfants_enfants_foyers (enfant_id BIGINT UNSIGNED NOT NULL, utilisateur_id BIGINT UNSIGNED NOT NULL,
            PRIMARY KEY (enfant_id, utilisateur_id),
            CONSTRAINT fk_vestiaire_enfants_enfants_foyers_enfant FOREIGN KEY (enfant_id) REFERENCES vestiaire_enfants_enfants (id) ON DELETE CASCADE) ENGINE=InnoDB');
        $this->pdo->exec('ALTER TABLE vestiaire_enfants_vetements ADD COLUMN enfant_id BIGINT UNSIGNED NULL AFTER id, ADD KEY ix_vestiaire_enfants_vetements_enfant (enfant_id)');
        $this->pdo->exec("DELETE FROM migrations WHERE composant = 'vestiaire_enfants' AND version = '0004'");
    }

    public function testRepriseTermineeLaStructureVideEstSupprimee(): void
    {
        $faites = $this->migrateur()->appliquer();

        self::assertSame(['vestiaire_enfants/0004'], array_map(static fn ($m): string => $m->composant.'/'.$m->version, $faites));
        self::assertFalse($this->tableExiste('vestiaire_enfants_enfants'));
        self::assertFalse($this->tableExiste('vestiaire_enfants_enfants_foyers'));
        self::assertFalse($this->colonneExiste('enfant_id'));
        self::assertTrue($this->colonneExiste('enfant_ref'), 'la référence au référentiel commun reste');
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM migrations WHERE composant = 'vestiaire_enfants' AND version = '0004'"));
        self::assertSame([], $this->migrateur()->enAttente(), 'plus rien en attente');
    }

    public function testRepriseInacheveeEchecClairSansRienSupprimer(): void
    {
        $this->pdo->exec("INSERT INTO vestiaire_enfants_enfants (prenom) VALUES ('Lina')");

        try {
            $this->migrateur()->appliquer();
            self::fail('La migration aurait dû échouer.');
        } catch (MigrationException $e) {
            self::assertStringContainsString('reprise des enfants', $e->getMessage());
            self::assertStringContainsString('version 1.2.x', $e->getMessage());
        }
        self::assertTrue($this->tableExiste('vestiaire_enfants_enfants'));
        self::assertTrue($this->tableExiste('vestiaire_enfants_enfants_foyers'));
        self::assertTrue($this->colonneExiste('enfant_id'));
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM vestiaire_enfants_enfants'), 'aucun enfant perdu');
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM migrations WHERE composant = 'vestiaire_enfants' AND version = '0004'"), 'toujours en attente');
    }

    public function testVetementEncoreLieAUnAncienEnfantBloqueAussi(): void
    {
        $this->pdo->exec("INSERT INTO vestiaire_enfants_valeurs (liste, libelle) VALUES ('categorie', 'T-shirts')");
        $categorie = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO vestiaire_enfants_vetements (code, enfant_id, categorie_id) VALUES ('AAAAAAAAA1', 7, {$categorie})");

        $this->expectException(MigrationException::class);
        try {
            $this->migrateur()->appliquer();
        } finally {
            self::assertTrue($this->colonneExiste('enfant_id'));
            self::assertSame(7, $this->nombre("SELECT enfant_id FROM vestiaire_enfants_vetements WHERE code = 'AAAAAAAAA1'"));
        }
    }

    private function migrateur(): Migrateur
    {
        return $this->navigateur()->kernel()->conteneur()->get(Migrateur::class);
    }

    private function tableExiste(string $table): bool
    {
        return 1 === $this->nombre('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$table]);
    }

    private function colonneExiste(string $colonne): bool
    {
        return 1 === $this->nombre("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'vestiaire_enfants_vetements' AND column_name = ?", [$colonne]);
    }
}
