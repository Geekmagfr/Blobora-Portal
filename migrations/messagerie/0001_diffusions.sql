-- messagerie/0001 — Diffusions des événements vers les conversations Talk (phase 26,
-- modules/messagerie/SPECIFICATION.md §3.1). Adresse et robot : paramètres « messagerie.* ».

CREATE TABLE `messagerie_diffusions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `evenement` VARCHAR(100) NOT NULL COMMENT 'code déclaré par un module (stock.objet.confie)',
    `conversation` VARCHAR(30) NOT NULL COMMENT 'jeton de la conversation Talk',
    `actif` TINYINT(1) NOT NULL DEFAULT 1,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `modifie_le` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `ux_messagerie_diffusions_evenement` (`evenement`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
