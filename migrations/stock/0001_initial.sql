-- stock/0001 — Référentiels du module Stock : familles, catégories, lieux (phase 5).
-- Tables préfixées « stock_ » ; références vers le noyau par clé étrangère
-- (listes_valeurs, tiers à partir de la phase 8).

CREATE TABLE `stock_familles` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code` VARCHAR(20) NOT NULL,
    `libelle` VARCHAR(100) NOT NULL,
    `prefixe_code` VARCHAR(10) NOT NULL,
    `prochain_numero` INT UNSIGNED NOT NULL DEFAULT 1,
    `pretable` TINYINT(1) NOT NULL DEFAULT 1,
    `ordre` INT NOT NULL DEFAULT 0,
    `actif` TINYINT(1) NOT NULL DEFAULT 1,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_stock_familles_code` (`code`),
    UNIQUE KEY `uq_stock_familles_prefixe` (`prefixe_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `stock_categories` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `famille_id` BIGINT UNSIGNED NOT NULL,
    `code` VARCHAR(50) NOT NULL,
    `libelle` VARCHAR(100) NOT NULL,
    `ordre` INT NOT NULL DEFAULT 0,
    `actif` TINYINT(1) NOT NULL DEFAULT 1,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_stock_categories_code` (`famille_id`, `code`),
    KEY `ix_stock_categories_ordre` (`famille_id`, `ordre`),
    CONSTRAINT `fk_stock_categories_famille` FOREIGN KEY (`famille_id`) REFERENCES `stock_familles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- tiers_id : clé étrangère vers `tiers` ajoutée par la phase 8 (la table n'existe pas encore).
CREATE TABLE `stock_lieux` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nom` VARCHAR(100) NOT NULL,
    `type_id` BIGINT UNSIGNED NOT NULL,
    `adresse` TEXT NULL,
    `tiers_id` BIGINT UNSIGNED NULL,
    `commentaire` TEXT NULL,
    `ordre` INT NOT NULL DEFAULT 0,
    `actif` TINYINT(1) NOT NULL DEFAULT 1,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_stock_lieux_nom` (`nom`),
    KEY `ix_stock_lieux_type` (`type_id`),
    CONSTRAINT `fk_stock_lieux_type` FOREIGN KEY (`type_id`) REFERENCES `listes_valeurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
