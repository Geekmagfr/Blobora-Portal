-- catalogue_blobora/0001 — Opérations de la Gestion du catalogue (phase 65,
-- docs/specifications/catalogue-blobora.md §7, ADR 0047) : publication d'une version et
-- renouvellement. Aucun secret : clés, phrases et accès vivent dans var/cles/catalogue_blobora/.

CREATE TABLE `catalogue_blobora_operations` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `uuid` CHAR(36) NOT NULL COMMENT 'dossier var/catalogue_blobora/<uuid>/',
    `type` ENUM('publication','renouvellement','retrait') NOT NULL,
    `etiquette` VARCHAR(60) NULL COMMENT 'vX.Y.Z ou <id>-vX.Y.Z pour une publication',
    `sequence` BIGINT NULL COMMENT 'séquence du catalogue signé',
    `etape` VARCHAR(30) NOT NULL COMMENT 'prochaine étape à faire, ou terminee',
    `etat` JSON NOT NULL COMMENT 'composants, contrôles, étapes faites (sans secret)',
    `statut` ENUM('en_cours','terminee','echouee','abandonnee') NOT NULL DEFAULT 'en_cours',
    `lancee_par` BIGINT UNSIGNED NULL COMMENT 'NULL : tâche planifiée',
    `lancee_le` DATETIME NOT NULL,
    `terminee_le` DATETIME NULL,
    `erreur` TEXT NULL COMMENT 'message compréhensible, sans secret',
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (`id`),
    UNIQUE KEY `ux_catalogue_blobora_operations_uuid` (`uuid`),
    KEY `ix_catalogue_blobora_operations_lancee` (`lancee_le`),
    CONSTRAINT `fk_catalogue_blobora_operations_lancee_par` FOREIGN KEY (`lancee_par`) REFERENCES `utilisateurs` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
