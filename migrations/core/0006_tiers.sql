-- core/0006 — Tiers : personnes et organisations (phase 8, SPECIFICATION.md §8 et §21).
-- Données personnelles : jamais effacées, mais anonymisées (anonymise_le) ; les
-- modules les référencent par clé étrangère, qui reste valable après anonymisation.

CREATE TABLE `tiers` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `type` ENUM('personne','organisation') NOT NULL,
    `nom` VARCHAR(150) NOT NULL,
    `prenom` VARCHAR(100) NULL,
    `email` VARCHAR(255) NULL,
    `telephone` VARCHAR(30) NULL,
    `adresse` TEXT NULL,
    `identifiant_externe` VARCHAR(100) NULL,
    `utilisateur_id` BIGINT UNSIGNED NULL,
    `notes` TEXT NULL,
    `consentement_le` DATETIME NULL,
    `derniere_interaction_le` DATETIME NULL,
    `anonymise_le` DATETIME NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `supprime_le` DATETIME NULL,
    `cree_par` BIGINT UNSIGNED NULL,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_tiers_utilisateur` (`utilisateur_id`),
    KEY `ix_tiers_nom` (`nom`, `prenom`),
    KEY `ix_tiers_email` (`email`),
    KEY `ix_tiers_anonymise` (`anonymise_le`),
    CONSTRAINT `fk_tiers_utilisateur` FOREIGN KEY (`utilisateur_id`) REFERENCES `utilisateurs` (`id`),
    CONSTRAINT `fk_tiers_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`),
    CONSTRAINT `ck_tiers_prenom` CHECK (`type` = 'personne' OR `prenom` IS NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `tiers_qualites` (
    `tiers_id` BIGINT UNSIGNED NOT NULL,
    `qualite_id` BIGINT UNSIGNED NOT NULL,
    `depuis_le` DATE NULL,
    PRIMARY KEY (`tiers_id`, `qualite_id`),
    KEY `ix_tiers_qualites_qualite` (`qualite_id`),
    CONSTRAINT `fk_tiers_qualites_tiers` FOREIGN KEY (`tiers_id`) REFERENCES `tiers` (`id`),
    CONSTRAINT `fk_tiers_qualites_qualite` FOREIGN KEY (`qualite_id`) REFERENCES `listes_valeurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
