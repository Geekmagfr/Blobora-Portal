-- vestiaire_enfants/0003 — Reprise des enfants dans le module Famille (VDE-03,
-- docs/specifications/reprise-enfants-vestiaire.md §3.1, ADR 0057).
-- Schéma seul, sans condition : la migration passe toujours et ne bloque ni la mise
-- à jour ni l'administration. La reprise des données est faite ensuite par la tâche
-- `vestiaire_enfants.reprise_enfants` (contrat ImportEnfantsInterface), qui remplit
-- ces colonnes puis vide les anciennes tables ; leur structure vide sera supprimée par
-- une migration de rétention dans la version suivante du module.

-- Identifiant Famille de l'enfant repris (nul tant qu'il ne l'est pas).
ALTER TABLE `vestiaire_enfants_enfants`
    ADD COLUMN `famille_enfant_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `id`;

-- Enfant du référentiel commun, sans clé étrangère (ADR 0056) ; l'ancien enfant_id
-- devient facultatif et perd sa clé étrangère (sa valeur reste jusqu'au vidage).
ALTER TABLE `vestiaire_enfants_vetements`
    DROP FOREIGN KEY `fk_vestiaire_enfants_vetements_enfant`,
    MODIFY `enfant_id` BIGINT UNSIGNED NULL,
    ADD COLUMN `enfant_ref` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `enfant_id`,
    ADD KEY `ix_vestiaire_enfants_vetements_enfant_ref` (`enfant_ref`);
