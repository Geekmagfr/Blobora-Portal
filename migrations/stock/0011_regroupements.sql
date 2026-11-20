-- stock/0011 — Regroupements : ensembles et lots (phase 15, SPECIFICATION.md §13).
-- Un regroupement référence des objets sans dupliquer leurs données. Un objet peut
-- être dans plusieurs lots, mais dans un seul ensemble actif : garanti par la
-- colonne technique `ensemble_objet_id` (= objet_id tant que la ligne appartient à
-- un ensemble actif, sinon NULL) et son index UNIQUE, sur le principe des prêts.
-- `objet_present_id` (= objet_id tant que la ligne n'est pas retirée) empêche
-- d'ajouter deux fois le même objet à un regroupement ; une ligne retirée reste
-- pour l'historique.

CREATE TABLE `stock_regroupements` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `type` ENUM('ensemble','lot') NOT NULL,
    `code` VARCHAR(20) NULL,
    `nom` VARCHAR(100) NOT NULL,
    `description` TEXT NULL,
    `statut` ENUM('actif','clos') NOT NULL DEFAULT 'actif',
    `cree_par` BIGINT UNSIGNED NOT NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `supprime_le` DATETIME NULL,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_stock_regroupements_code` (`code`),
    KEY `ix_stock_regroupements_type` (`type`, `statut`),
    CONSTRAINT `fk_stock_regroupements_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `stock_regroupements_objets` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `regroupement_id` BIGINT UNSIGNED NOT NULL,
    `objet_id` BIGINT UNSIGNED NOT NULL,
    `objet_present_id` BIGINT UNSIGNED NULL,
    `ensemble_objet_id` BIGINT UNSIGNED NULL,
    `ajoute_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `ajoute_par` BIGINT UNSIGNED NOT NULL,
    `retire_le` DATETIME NULL,
    `retire_par` BIGINT UNSIGNED NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_stock_regroupements_objets_present` (`regroupement_id`, `objet_present_id`),
    UNIQUE KEY `uq_stock_regroupements_objets_ensemble` (`ensemble_objet_id`),
    KEY `ix_stock_regroupements_objets_objet` (`objet_id`),
    CONSTRAINT `fk_stock_regroupements_objets_regroupement` FOREIGN KEY (`regroupement_id`) REFERENCES `stock_regroupements` (`id`),
    CONSTRAINT `fk_stock_regroupements_objets_objet` FOREIGN KEY (`objet_id`) REFERENCES `stock_objets` (`id`),
    CONSTRAINT `fk_stock_regroupements_objets_ajoute_par` FOREIGN KEY (`ajoute_par`) REFERENCES `utilisateurs` (`id`),
    CONSTRAINT `fk_stock_regroupements_objets_retire_par` FOREIGN KEY (`retire_par`) REFERENCES `utilisateurs` (`id`),
    CONSTRAINT `ck_stock_regroupements_objets_present` CHECK ((`retire_le` IS NULL AND `objet_present_id` = `objet_id`) OR (`retire_le` IS NOT NULL AND `objet_present_id` IS NULL)),
    CONSTRAINT `ck_stock_regroupements_objets_ensemble` CHECK (`ensemble_objet_id` IS NULL OR (`ensemble_objet_id` = `objet_id` AND `retire_le` IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Prêt fait pour un ensemble (« Prêter l'ensemble ») : colonne prévue dès stock/0006.
ALTER TABLE `stock_prets`
    MODIFY `regroupement_id` BIGINT UNSIGNED NULL,
    ADD CONSTRAINT `fk_stock_prets_regroupement` FOREIGN KEY (`regroupement_id`) REFERENCES `stock_regroupements` (`id`);
