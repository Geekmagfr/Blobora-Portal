-- Phase 39 : une tâche réussie peut demander l'attention d'une personne
-- (« À regarder » dans Maintenance), par exemple des fichiers orphelins à supprimer.
ALTER TABLE `taches_executions`
    MODIFY `resultat` ENUM('ok', 'attention', 'erreur') NULL;
