<?php

declare(strict_types=1);

namespace Blobora\Core\Service;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\EtatModulesDepot;
use Blobora\Core\Infrastructure\Persistence\Migrateur;
use Blobora\Core\Infrastructure\Persistence\ParametreDepot;
use Blobora\Core\Kernel\Module\ModuleRegistry;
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
        private readonly QualitesTiers $qualitesTiers,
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
        // Un module demandé mais réservé à d'autres environnements reste marqué actif (ADR 0045) :
        // il n'est pas chargé ici, mais revient seul dans un environnement prévu.
        $horsEnvironnement = $this->modules->horsEnvironnement();
        foreach ($ids as $index => $id) {
            if (isset($horsEnvironnement[$id])) {
                unset($ids[$index]);
            }
        }
        $ids = array_values($ids);
        foreach ($ids as $id) {
            if (!isset($disponibles[$id])) {
                throw new OperationRefusee('core.modules.erreurs.inconnu');
            }
            if (null !== $this->modules->raisonEnvironnement($this->modules->manifesteDe($id))) {
                throw new OperationRefusee('core.modules.erreurs.environnement');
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
        $demandes = array_values(array_unique([...$ids, ...array_keys($horsEnvironnement)]));
        sort($demandes);
        $this->connexion->transaction(function () use ($demandes, $nouveaux, $retires, $auteur): void {
            $this->parametres->ecrire('modules.actifs', $demandes, $auteur);
            $this->etats->enregistrerChangements($nouveaux, $retires, $auteur);
        });
        // Qualités des tiers des modules activés : créées tout de suite, pour Listes et Paramètres (ADR 0055).
        $this->qualitesTiers->synchroniser($ids);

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
