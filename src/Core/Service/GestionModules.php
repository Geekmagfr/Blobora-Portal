<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service;

use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\EtatModulesDepot;
use PortailAsso\Core\Infrastructure\Persistence\Migrateur;
use PortailAsso\Core\Infrastructure\Persistence\ParametreDepot;
use PortailAsso\Core\Kernel\Module\ModuleRegistry;
use Psr\Log\NullLogger;

/**
 * Activation des modules (paramètre `modules.actifs`, journalisé par ParametreDepot),
 * et état de chaque module dans la table `modules` (dates, auteur ; une ligne de journal
 * « module activé » ou « module désactivé » par module), dans une seule transaction.
 * Activer un module qui a des migrations met le portail en maintenance jusqu'à la
 * mise à jour (écran /mise-a-jour ou bin/console migrate). Désactiver un module
 * retire son menu et ses routes ; ses tables et ses données restent en place.
 */
final class GestionModules
{
    public function __construct(
        private readonly ModuleRegistry $modules,
        private readonly ParametreDepot $parametres,
        private readonly EtatModulesDepot $etats,
        private readonly Connexion $connexion,
    ) {
    }

    /**
     * @param list<string> $ids modules à laisser actifs
     *
     * @return list<string> modules nouvellement activés
     *
     * @throws OperationRefusee module inconnu ou dépendance manquante
     */
    public function definirActifs(array $ids, ?Utilisateur $auteur): array
    {
        $disponibles = $this->modules->disponibles();
        $ids = array_values(array_unique($ids));
        foreach ($ids as $id) {
            if (!isset($disponibles[$id])) {
                throw new OperationRefusee('core.modules.erreurs.inconnu');
            }
            foreach (array_keys($disponibles[$id]->dependances()) as $dependance) {
                if ('core' !== $dependance && !\in_array($dependance, $ids, true)) {
                    throw new OperationRefusee('core.modules.erreurs.dependance');
                }
            }
        }
        sort($ids);
        $nouveaux = array_values(array_diff($ids, $this->modules->idsActifs()));
        $retires = array_values(array_diff($this->modules->idsActifs(), $ids));
        $this->connexion->transaction(function () use ($ids, $nouveaux, $retires, $auteur): void {
            $this->parametres->ecrire('modules.actifs', $ids, $auteur);
            $this->etats->enregistrerChangements($nouveaux, $retires, $auteur);
        });

        return $nouveaux;
    }

    /**
     * Vrai si l'un de ces modules a des migrations **pas encore appliquées** : un module
     * réactivé dont les tables existent déjà ne repasse pas par l'écran Mettre à jour.
     *
     * @param list<string> $ids
     */
    public function ontDesMigrations(array $ids): bool
    {
        $dossiers = [];
        foreach ($ids as $id) {
            $dossier = $this->modules->module($id)->dossierMigrations();
            if (null !== $dossier) {
                $dossiers[$id] = $dossier;
            }
        }

        return [] !== $dossiers && [] !== (new Migrateur($this->connexion, $dossiers, new NullLogger()))->enAttente();
    }
}
