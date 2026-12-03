-- core/0018 — Mise à jour depuis l'interface (phase 50, docs/specifications/mises-a-jour.md §4.4, §16, ADR 0040).

-- Champs d'installation lus dans le catalogue signé (1.18) : une version n'est installable que
-- si son adresse, son empreinte et sa taille sont connues.
ALTER TABLE `catalogue_versions`
    ADD COLUMN `sha256` CHAR(64) NULL COMMENT 'empreinte de l\'archive' AFTER `archive`,
    ADD COLUMN `taille` INT UNSIGNED NULL COMMENT 'taille de l\'archive, en octets' AFTER `sha256`,
    ADD COLUMN `php` VARCHAR(30) NULL COMMENT 'version de PHP exigée' AFTER `taille`;

-- Historique des opérations de mise à jour. L'état d'une opération EN COURS vit dans
-- var/mises-a-jour/<uuid>/etat.json (la base peut être restaurée pendant l'opération) ;
-- une ligne est écrite ici quand l'opération se termine, réussie ou non.
CREATE TABLE `mises_a_jour` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `uuid` CHAR(36) NOT NULL,
    `type` VARCHAR(20) NOT NULL COMMENT 'mise_a_jour, installation, televersement, retour',
    `statut` VARCHAR(20) NOT NULL COMMENT 'terminee, echouee, annulee, revenue',
    `plan` JSON NOT NULL COMMENT 'composants, versions avant et après',
    `lancee_par` BIGINT UNSIGNED NULL,
    `lancee_le` DATETIME NOT NULL,
    `terminee_le` DATETIME NOT NULL,
    `sauvegarde` VARCHAR(255) NULL COMMENT 'dossier de la sauvegarde, NULL une fois supprimée',
    `retour_possible_jusqu_au` DATETIME NULL,
    `erreur` TEXT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_mises_a_jour_uuid` (`uuid`),
    KEY `ix_mises_a_jour_terminee` (`terminee_le`),
    CONSTRAINT `fk_mises_a_jour_utilisateur` FOREIGN KEY (`lancee_par`) REFERENCES `utilisateurs` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
