-- core/0019 — Modules disponibles au téléchargement (phase 51, docs/specifications/mises-a-jour.md §11.1).
-- Le catalogue officiel mémorise aussi les modules officiels pas encore installés, avec de quoi les
-- présenter (nom, description) et les installer (dépendances).
ALTER TABLE `catalogue_versions`
    ADD COLUMN `officiel` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'module officiel du projet' AFTER `php`,
    ADD COLUMN `nom` VARCHAR(100) NULL AFTER `officiel`,
    ADD COLUMN `description` VARCHAR(300) NULL AFTER `nom`,
    ADD COLUMN `dependances` JSON NULL COMMENT 'modules exigés : {"caisse": ">=1.7"}' AFTER `description`;
