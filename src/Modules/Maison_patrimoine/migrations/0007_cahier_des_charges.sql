-- maison_patrimoine/0007 — Cahier des charges d'un chantier (MAI-13, SPECIFICATION.md §4.8).
-- Les planches ne sont jamais enregistrées : elles se recalculent depuis les réglages.
-- Le numéro 0006 est réservé à MAI-05 (sinistres et journal).

CREATE TABLE `maison_patrimoine_cahiers` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `chantier_id` BIGINT UNSIGNED NOT NULL,
    -- Plan paramétrable joint au cahier : abri, ou aucun.
    `plan` VARCHAR(20) NULL,
    -- Réglages du plan, en JSON ; vérifiés par ParametresAbri à chaque lecture.
    `parametres` TEXT NULL,
    `cree_par` BIGINT UNSIGNED NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_maison_patrimoine_cahiers_chantier` (`chantier_id`),
    CONSTRAINT `fk_maison_patrimoine_cahiers_chantier` FOREIGN KEY (`chantier_id`) REFERENCES `maison_patrimoine_chantiers` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_maison_patrimoine_cahiers_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `maison_patrimoine_rubriques` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `chantier_id` BIGINT UNSIGNED NOT NULL,
    `ordre` INT NOT NULL DEFAULT 0,
    `titre` VARCHAR(150) NOT NULL,
    `contenu` TEXT NULL,
    -- Photo du même chantier ; la rubrique reste si la photo est supprimée.
    `photo_id` BIGINT UNSIGNED NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `ix_maison_patrimoine_rubriques_chantier` (`chantier_id`, `ordre`),
    KEY `ix_maison_patrimoine_rubriques_photo` (`photo_id`),
    CONSTRAINT `fk_maison_patrimoine_rubriques_chantier` FOREIGN KEY (`chantier_id`) REFERENCES `maison_patrimoine_chantiers` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_maison_patrimoine_rubriques_photo` FOREIGN KEY (`photo_id`) REFERENCES `maison_patrimoine_photos` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
