-- sco/0002 — Liens scolaires et renvois KeePass (SCO-04, modules/sco/SPECIFICATION.md §6).
-- Un lien a une adresse https, un renvoi facultatif vers l'entrée du fichier KeePass
-- de la famille (texte libre, jamais un identifiant ni un mot de passe), et peut
-- viser des niveaux et des enfants. Sans niveau ni enfant, il concerne tous les enfants.
-- `enfant_id` n'a pas de clé étrangère : la table des enfants appartient à un autre composant.

CREATE TABLE `sco_liens` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code` CHAR(10) NOT NULL,
    `titre` VARCHAR(100) NOT NULL,
    `adresse` VARCHAR(500) NOT NULL,
    `renvoi` VARCHAR(150) NULL,
    `ordre` INT NOT NULL DEFAULT 0,
    `cree_par` BIGINT UNSIGNED NULL,
    `supprime_le` DATETIME NULL DEFAULT NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_sco_liens_code` (`code`),
    KEY `ix_sco_liens_ordre` (`supprime_le`, `ordre`, `titre`),
    CONSTRAINT `fk_sco_liens_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `sco_liens_niveaux` (
    `lien_id` BIGINT UNSIGNED NOT NULL,
    `niveau_id` BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (`lien_id`, `niveau_id`),
    KEY `ix_sco_liens_niveaux_niveau` (`niveau_id`),
    CONSTRAINT `fk_sco_liens_niveaux_lien` FOREIGN KEY (`lien_id`) REFERENCES `sco_liens` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_sco_liens_niveaux_niveau` FOREIGN KEY (`niveau_id`) REFERENCES `listes_valeurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `sco_liens_enfants` (
    `lien_id` BIGINT UNSIGNED NOT NULL,
    `enfant_id` BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (`lien_id`, `enfant_id`),
    KEY `ix_sco_liens_enfants_enfant` (`enfant_id`),
    CONSTRAINT `fk_sco_liens_enfants_lien` FOREIGN KEY (`lien_id`) REFERENCES `sco_liens` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
