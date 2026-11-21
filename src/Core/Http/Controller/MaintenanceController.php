<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Controller;

use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Kernel;
use PortailAsso\Core\Kernel\Module\ModuleRegistry;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\Maintenance\GestionMaintenance;
use PortailAsso\Core\Service\Maintenance\GestionOrphelins;
use PortailAsso\Core\Taches\Planificateur;

/**
 * Écran Maintenance (/admin/maintenance, administrateur) : informations,
 * contrôles de cohérence et réparations, fichiers orphelins, tâches planifiées.
 */
final class MaintenanceController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly GestionMaintenance $maintenance,
        private readonly GestionOrphelins $orphelins,
        private readonly Planificateur $planificateur,
        private readonly Connexion $connexion,
        private readonly ModuleRegistry $modules,
    ) {
    }

    public function page(Request $requete): Response
    {
        $maintenant = self::maintenant();
        $orphelins = $this->orphelins->liste($maintenant);
        $occupation = $this->orphelins->occupation();
        $libre = @disk_free_space(\dirname(__DIR__, 4).'/var');

        return $this->vues->reponse('admin/maintenance.html.twig', [
            'informations' => [
                'portail' => Kernel::VERSION,
                'modules' => array_map(static fn ($m): array => ['libelle' => $m->libelle(), 'version' => $m->version()], $this->modules->actifs()),
                'php' => \PHP_VERSION,
                'base' => $this->connexion->versionServeur(),
                'fichiers' => $occupation['fichiers'],
                'octets' => $occupation['octets'],
                'libre' => false === $libre ? null : (int) $libre,
            ],
            'controles' => $this->maintenance->etat(),
            'orphelins' => $orphelins,
            'orphelins_supprimables' => \count(array_filter($orphelins, static fn (array $o): bool => $o['supprimable'])),
            'delai_grace' => GestionOrphelins::DELAI_GRACE_JOURS,
            'executions' => $this->planificateur->dernieresExecutions(10),
            'taches' => $this->planificateur->taches(),
        ], $requete);
    }

    public function reparer(Request $requete, string $code): Response
    {
        $controle = $this->maintenance->controle($code) ?? throw HttpException::introuvable();
        $nombre = $controle->reparer($this->utilisateur($requete));

        return $this->rediriger($requete, '/admin/maintenance#controles', 'core.entretien.repare', 'succes', ['nombre' => $nombre]);
    }

    public function rechercherOrphelins(Request $requete): Response
    {
        $nombre = $this->orphelins->detecter(self::maintenant());

        return $this->rediriger($requete, '/admin/maintenance#orphelins', 'core.entretien.orphelins.recherches', 'succes', ['nombre' => $nombre]);
    }

    public function purgerOrphelins(Request $requete): Response
    {
        if ('1' !== $requete->post('confirmer')) {
            return $this->rediriger($requete, '/admin/maintenance#orphelins', 'core.entretien.orphelins.confirmer', 'erreur');
        }
        $bilan = $this->orphelins->purger($this->utilisateur($requete), self::maintenant());

        return $this->rediriger($requete, '/admin/maintenance#orphelins', 'core.entretien.orphelins.purges', 'succes', ['nombre' => $bilan['nombre']]);
    }

    private static function maintenant(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
}
