-- core/0022 — Versions retirées du catalogue (phase 64, docs/specifications/catalogue-blobora.md §6.4, ADR 0047).
-- Le catalogue signé peut annoncer, pour chaque composant, les versions retirées (vulnérables ou
-- cassées) et leur motif. Un portail qui a une version retirée l'affiche en avertissement ; une
-- version retirée n'est jamais proposée à l'installation. Cache recalculé chaque jour, comme le reste.

ALTER TABLE `catalogue_versions`
    ADD COLUMN `retirees` JSON NULL AFTER `dependances`;
