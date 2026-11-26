-- core/0012 — Boîte d'envoi des événements diffusés (phase 26, SPECIFICATION.md §17.3, ADR 0024).

CREATE TABLE `evenements_sortants` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `evenement` VARCHAR(100) NOT NULL COMMENT 'code préfixé (stock.objet.confie)',
    `destination` VARCHAR(100) NOT NULL COMMENT 'messagerie.talk…',
    `cible` VARCHAR(255) NOT NULL COMMENT 'conversation…',
    `donnees` TEXT NOT NULL COMMENT 'JSON : code, désignation, lien — jamais de donnée personnelle',
    `statut` ENUM('attente','envoye','abandonne') NOT NULL DEFAULT 'attente',
    `tentatives` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `prochain_essai` DATETIME NOT NULL,
    `derniere_erreur` VARCHAR(255) NULL,
    `cree_le` DATETIME NOT NULL,
    `envoye_le` DATETIME NULL,
    PRIMARY KEY (`id`),
    KEY `ix_evenements_sortants_attente` (`statut`, `prochain_essai`),
    KEY `ix_evenements_sortants_cree` (`cree_le`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
