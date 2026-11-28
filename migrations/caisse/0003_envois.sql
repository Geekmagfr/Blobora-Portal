-- caisse/0003 — Envois des écritures vers la comptabilité (Paheko, phase 35,
-- modules/adherents/SPECIFICATION.md §7, ADR 0029 et 0030). Une ligne par écriture
-- (pièce du portail, éventuellement suivie de -ESP, -CHQ, -ANNUL) ; la référence est
-- unique, et Paheko est interrogé avant chaque création : jamais de doublon.

CREATE TABLE `caisse_envois` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `piece` VARCHAR(40) NOT NULL COMMENT 'référence de l''écriture (ENC-2026-0042, REM-2026-0007-ESP, ENC-2026-0042-ANNUL)',
    `source_type` ENUM('encaissement','remise') NOT NULL,
    `source_id` BIGINT UNSIGNED NOT NULL,
    `date_ecriture` DATE NOT NULL,
    `statut` ENUM('attente','envoye','erreur') NOT NULL DEFAULT 'attente',
    `tentatives` INT UNSIGNED NOT NULL DEFAULT 0,
    `derniere_erreur` VARCHAR(255) NULL COMMENT 'message de Paheko, sans secret',
    `externe_id` BIGINT UNSIGNED NULL COMMENT 'numéro de l''écriture dans Paheko',
    `emis_le` DATETIME NOT NULL,
    `envoye_le` DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `ux_caisse_envois_piece` (`piece`),
    KEY `ix_caisse_envois_statut` (`statut`, `emis_le`),
    KEY `ix_caisse_envois_source` (`source_type`, `source_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
