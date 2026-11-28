<?php

declare(strict_types=1);

namespace PortailAsso\Core\Taches;

use PortailAsso\Core\Infrastructure\Persistence\Connexion;

/**
 * Supprime les sessions fermées depuis plus de 30 jours (ADR 0015), et les
 * codes et jetons du fournisseur d'identité expirés depuis plus d'un jour (ADR 0023).
 */
final class PurgeSessions implements TacheInterface
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    public function nom(): string
    {
        return 'core.purge_sessions';
    }

    public function libelle(): string
    {
        return 'core.taches.noms.purge_sessions';
    }

    public function icone(): string
    {
        return '🔑';
    }

    public function intervalle(): int
    {
        return 86400;
    }

    public function executer(): RapportTache
    {
        $requete = $this->connexion->pdo()->prepare('DELETE FROM sessions WHERE revoquee_le IS NOT NULL AND revoquee_le < UTC_TIMESTAMP() - INTERVAL 30 DAY');
        $requete->execute();
        $sessions = $requete->rowCount();
        $oidc = 0;
        foreach (['oidc_codes', 'oidc_jetons'] as $table) {
            $oidc += (int) $this->connexion->pdo()->exec('DELETE FROM '.$table.' WHERE expire_le < UTC_TIMESTAMP() - INTERVAL 1 DAY');
        }

        if (0 === $sessions + $oidc) {
            return new RapportTache('Aucune session à supprimer.');
        }

        return new RapportTache(trim(RapportTache::nombre($sessions, '', '1 session fermée supprimée.', '%d sessions fermées supprimées.')
            .' '.RapportTache::nombre($oidc, '', '1 accès expiré d\'une application connectée supprimé.', '%d accès expirés d\'applications connectées supprimés.')));
    }
}
