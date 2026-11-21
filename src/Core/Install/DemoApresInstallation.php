<?php

declare(strict_types=1);

namespace PortailAsso\Core\Install;

use PortailAsso\Core\Infrastructure\Persistence\UtilisateurDepot;
use PortailAsso\Core\Kernel\Config;
use PortailAsso\Core\Kernel\Kernel;
use PortailAsso\Core\Kernel\Module\ModuleRegistry;
use PortailAsso\Core\Service\GestionDemo;
use PortailAsso\Core\Service\OperationRefusee;

/**
 * Chargement de la démo demandé à l'installation (option « charger les données
 * de démonstration ») : fait juste après le verrou, avec un noyau neuf qui lit
 * la configuration et les modules choisis, au nom de l'administrateur installé.
 */
final class DemoApresInstallation
{
    /**
     * @param array<string, string>|null $env environnement de la configuration (tests)
     *
     * @return array{0: list<array{identifiant: string, mot_de_passe: string, role: string}>, 1: ?string} comptes de démo, clé d'erreur éventuelle
     */
    public static function charger(string $racine, ModuleRegistry $disponibles, string $administrateur, ?array $env = null): array
    {
        try {
            $kernel = new Kernel($racine, Config::charger($racine.'/var', $env), new ModuleRegistry(array_values($disponibles->disponibles())));
            $conteneur = $kernel->conteneur();
            $admin = $conteneur->get(UtilisateurDepot::class)->avecEmpreinte($administrateur)[0] ?? null;

            return [$conteneur->get(GestionDemo::class)->charger($admin), null];
        } catch (OperationRefusee $e) {
            return [[], $e->cleMessage];
        } catch (\Throwable $e) {
            error_log('Chargement de la démo après installation : '.$e->getMessage());

            return [[], 'core.demo.erreurs.chargement'];
        }
    }
}
