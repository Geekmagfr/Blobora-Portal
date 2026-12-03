-- core/0017 — Versions disponibles (phase 47, docs/specifications/modules.md §8, ADR 0037).
-- Résultat de la vérification quotidienne du catalogue signé. Ces tables sont un cache
-- recalculé chaque jour par la tâche « core.modules.versions » : elles ne sont pas
-- journalisées (aucune action d'une personne), et peuvent être vidées sans perte.

-- Une ligne par catalogue lu : « officiel » (noyau et modules du projet) ou l'identifiant
-- d'un module tiers qui publie le sien. « sequence » est le dernier numéro accepté (anti-rejeu).
CREATE TABLE `catalogue_sources` (
    `source` VARCHAR(30) NOT NULL,
    `statut` VARCHAR(20) NOT NULL COMMENT 'ok, injoignable, signature, expire, rejeu, format, cle_absente',
    `adresse` VARCHAR(255) NULL COMMENT 'adresse qui a répondu',
    `sequence` BIGINT UNSIGNED NULL,
    `publie_le` DATETIME NULL,
    `verifie_le` DATETIME NOT NULL,
    `reussi_le` DATETIME NULL COMMENT 'dernière lecture réussie',
    PRIMARY KEY (`source`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dernière version annoncée pour chaque composant (« core » ou identifiant de module).
CREATE TABLE `catalogue_versions` (
    `composant` VARCHAR(30) NOT NULL,
    `source` VARCHAR(30) NOT NULL,
    `version` VARCHAR(20) NOT NULL,
    `noyau` VARCHAR(60) NULL COMMENT 'versions du noyau compatibles',
    `date_version` DATE NULL,
    `nouveautes` VARCHAR(500) NOT NULL DEFAULT '',
    `archive` VARCHAR(255) NULL COMMENT 'utilisée au jalon 9 (installation)',
    `verifie_le` DATETIME NOT NULL,
    PRIMARY KEY (`composant`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
