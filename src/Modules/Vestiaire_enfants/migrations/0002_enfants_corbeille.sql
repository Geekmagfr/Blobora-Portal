-- vestiaire_enfants/0002 — Corbeille des enfants (phase 56, modules/vestiaire_enfants/SPECIFICATION.md §4.1).
-- Un enfant sans aucun vêtement peut être mis à la corbeille du portail ; les
-- gestionnaires le restaurent ou le suppriment définitivement (le journal reste).

ALTER TABLE `vestiaire_enfants_enfants`
    ADD COLUMN `supprime_le` DATETIME NULL DEFAULT NULL AFTER `actif`,
    ADD KEY `ix_vestiaire_enfants_enfants_supprime` (`supprime_le`);
