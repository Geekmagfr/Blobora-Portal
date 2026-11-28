<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration\Noyau;

use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Core\Kernel\Console\Console;
use PortailAsso\Core\Kernel\Module\ModuleInterface;
use PortailAsso\Modules\Aide\Module as ModuleAide;
use PortailAsso\Modules\Stock\Module as ModuleStock;
use PortailAsso\Tests\Support\PortailInstalle;

/**
 * Phase 41 — état des modules (table `modules`, docs/specifications/modules.md §10),
 * journal des activations, icônes dessinées, aide du catalogue des versions.
 */
final class EtatModulesTest extends PortailInstalle
{
    /** @return list<ModuleInterface> */
    protected function modulesInstalles(): array
    {
        return [new ModuleAide()];
    }

    /** @return array<string, mixed>|false */
    private function etat(string $id): array|false
    {
        $requete = $this->pdo->prepare('SELECT * FROM modules WHERE id = ?');
        $requete->execute([$id]);

        return $requete->fetch(\PDO::FETCH_ASSOC);
    }

    private function journal(string $type, string $code): int
    {
        $requete = $this->pdo->prepare("SELECT COUNT(*) FROM journal WHERE entite_type = 'module' AND type_evenement = ? AND entite_code = ?");
        $requete->execute([$type, $code]);

        return (int) $requete->fetchColumn();
    }

    public function testLInstallationNoteLaVersionDesModules(): void
    {
        $aide = $this->etat('aide');
        self::assertIsArray($aide);
        self::assertSame((new ModuleAide())->version(), $aide['version_installee']);
        self::assertNotNull($aide['installe_le']);
        self::assertSame('officiel', $aide['origine']);
    }

    /** Portail en 1.10 mis à jour : la migration core/0014 reprend les modules actifs. */
    public function testRepriseDesModulesActifsALaMiseAJour(): void
    {
        $this->pdo->exec('DROP TABLE modules');
        $this->pdo->exec("DELETE FROM migrations WHERE composant = 'core' AND version = '0014'");
        $sortie = fopen('php://memory', 'w+');
        self::assertIsResource($sortie);
        self::assertSame(0, (new Console($this->navigateur()->kernel(), $sortie, $sortie))->executer(['migrate']));
        self::assertSame(['aide'], $this->pdo->query('SELECT id FROM modules')->fetchAll(\PDO::FETCH_COLUMN));
        self::assertSame((new ModuleAide())->version(), $this->etat('aide')['version_installee'] ?? null);
        self::assertSame(1, $this->journal('module_mis_a_jour', 'aide'));
    }

    public function testActivationDesactivationEtMiseAJourSontNoteesEtJournalisees(): void
    {
        $modules = [new ModuleAide(), new ModuleStock()];
        $admin = $this->navigateur($modules);
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $admin->get('/admin/parametres/modules');
        self::assertSame(303, $admin->post('/admin/parametres/modules', ['modules' => ['aide', 'stock']], true, '/admin/parametres/modules')->statut());

        $stock = $this->etat('stock');
        self::assertIsArray($stock);
        self::assertNotNull($stock['active_le']);
        self::assertSame($this->idDe(self::ADMIN), (int) $stock['modifie_par']);
        self::assertNull($stock['version_installee'], 'connue une fois les migrations passées');
        self::assertSame(1, $this->journal('module_active', 'stock'));
        self::assertSame('["aide","stock"]', (string) $this->pdo->query("SELECT valeur FROM parametres WHERE cle = 'modules.actifs'")->fetchColumn(), 'la liste reste dans les paramètres (retour arrière possible)');

        $sortie = fopen('php://memory', 'w+');
        self::assertIsResource($sortie);
        self::assertSame(0, (new Console($this->navigateur($modules)->kernel(), $sortie, $sortie))->executer(['migrate']));
        rewind($sortie);
        self::assertStringContainsString('Module stock : version ? → '.(new ModuleStock())->version(), (string) stream_get_contents($sortie));
        self::assertSame((new ModuleStock())->version(), $this->etat('stock')['version_installee'] ?? null);
        self::assertSame(1, $this->journal('module_mis_a_jour', 'stock'));
        self::assertSame(0, $this->journal('module_mis_a_jour', 'aide'), 'version inchangée : rien à noter');

        $admin->get('/admin/parametres/modules');
        $admin->post('/admin/parametres/modules', ['modules' => ['aide']], true, '/admin/parametres/modules');
        self::assertNotNull($this->etat('stock')['desactive_le'] ?? null);
        self::assertSame(1, $this->journal('module_desactive', 'stock'));
        self::assertStringContainsString('Module désactivé', $admin->get('/admin/journal')->corps(), 'libellé lisible dans le journal');
    }

    public function testIconesDessineesEtAideDuCatalogue(): void
    {
        $this->creerCompte('bernard', Role::Benevole);
        $admin = $this->navigateur();
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);

        $centre = $admin->get('/aide')->corps();
        self::assertStringContainsString('<svg class="icone-module"', $centre, 'icône du composant dans le centre d\'aide');
        self::assertStringNotContainsString('🏠</span> Bien démarrer', $centre);

        $article = $admin->get('/aide/core/administration/catalogue-versions');
        self::assertSame(200, $article->statut());
        $corps = $article->corps();
        self::assertStringContainsString('data-copier="Copier"', $corps);
        self::assertStringContainsString('<code class="language-apache">', $corps);
        self::assertStringContainsString('&lt;IfFile &quot;${CATALOGUE_CERT}/fullchain.pem&quot;&gt;', $corps, 'hôte virtuel complet, échappé');
        self::assertStringContainsString('sudo apache2ctl configtest', $corps);
        self::assertStringContainsString('php bin/catalogue cles', $corps);

        $benevole = $this->navigateur(ip: '192.0.2.40');
        $benevole->connecter('bernard', self::MOT_DE_PASSE);
        self::assertSame(404, $benevole->get('/aide/core/administration/catalogue-versions')->statut(), 'réservé aux administrateurs');
    }
}
