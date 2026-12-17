-- maison_patrimoine/0004 — Crédit immobilier : échéanciers importés et indicateurs (MAI-07, SPECIFICATION.md §9.1, §9.2).
-- Tout ce lot est réservé à la permission `finances`. Un remboursement anticipé ou une renégociation
-- ajoute un échéancier daté : l'ancien reste et sert pour les échéances antérieures. Les indicateurs
-- (payé, encore dû, compte à rebours) sont calculés par le domaine (EcheancierCredit), jamais enregistrés.

CREATE TABLE `maison_patrimoine_credits` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code` CHAR(10) NOT NULL,
    `libelle` VARCHAR(150) NOT NULL,
    -- Établissement prêteur.
    `tiers_id` BIGINT UNSIGNED NULL,
    `capital` DECIMAL(12,2) NOT NULL,
    `date_debut` DATE NOT NULL,
    -- comprise : la colonne assurance de l'échéancier du prêt ; separee : un échéancier d'assurance à part.
    `assurance` ENUM('comprise','separee') NOT NULL DEFAULT 'comprise',
    `cree_par` BIGINT UNSIGNED NULL,
    `supprime_le` DATETIME NULL DEFAULT NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_maison_patrimoine_credits_code` (`code`),
    KEY `ix_maison_patrimoine_credits_liste` (`supprime_le`, `date_debut`),
    KEY `ix_maison_patrimoine_credits_tiers` (`tiers_id`),
    CONSTRAINT `fk_maison_patrimoine_credits_tiers` FOREIGN KEY (`tiers_id`) REFERENCES `tiers` (`id`),
    CONSTRAINT `fk_maison_patrimoine_credits_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Versions successives d'un échéancier : chacune vaut pour les échéances à partir de sa date d'effet.
CREATE TABLE `maison_patrimoine_echeanciers` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `credit_id` BIGINT UNSIGNED NOT NULL,
    `nature` ENUM('pret','assurance') NOT NULL,
    `date_effet` DATE NOT NULL,
    -- Écart de contrôle accepté explicitement à l'import (capital amorti ou capital restant dû).
    `ecart_confirme` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_par` BIGINT UNSIGNED NULL,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_maison_patrimoine_echeanciers_effet` (`credit_id`, `nature`, `date_effet`),
    CONSTRAINT `fk_maison_patrimoine_echeanciers_credit` FOREIGN KEY (`credit_id`) REFERENCES `maison_patrimoine_credits` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_maison_patrimoine_echeanciers_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `maison_patrimoine_echeances` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `echeancier_id` BIGINT UNSIGNED NOT NULL,
    `numero` INT UNSIGNED NULL,
    `date_echeance` DATE NOT NULL,
    `capital` DECIMAL(12,2) NOT NULL DEFAULT 0,
    `interets` DECIMAL(12,2) NOT NULL DEFAULT 0,
    `assurance` DECIMAL(12,2) NOT NULL DEFAULT 0,
    `restant_du` DECIMAL(12,2) NULL,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_maison_patrimoine_echeances_date` (`echeancier_id`, `date_echeance`),
    CONSTRAINT `fk_maison_patrimoine_echeances_echeancier` FOREIGN KEY (`echeancier_id`) REFERENCES `maison_patrimoine_echeanciers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
