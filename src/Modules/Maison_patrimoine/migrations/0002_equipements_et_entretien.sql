-- maison_patrimoine/0002 — Équipements, garanties, entretien et interventions (MAI-04, SPECIFICATION.md §6).
-- Rien de calculé n'est enregistré : fin d'une garantie, dernière réalisation et prochaine date
-- d'un entretien viennent du domaine (Echeance, EtatGarantie, EtatEntretien).
-- Photos d'une intervention : table `photos` du noyau (type `maison_patrimoine.intervention`).

CREATE TABLE `maison_patrimoine_equipements` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code` CHAR(10) NOT NULL,
    `nom` VARCHAR(150) NOT NULL,
    `piece_id` BIGINT UNSIGNED NULL,
    -- Chantier d'origine ; l'équipement reste si le chantier est supprimé.
    `chantier_id` BIGINT UNSIGNED NULL,
    `marque` VARCHAR(80) NULL,
    `modele` VARCHAR(80) NULL,
    `numero_serie` VARCHAR(80) NULL,
    `date_pose` DATE NULL,
    `cree_par` BIGINT UNSIGNED NULL,
    `supprime_le` DATETIME NULL DEFAULT NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_maison_patrimoine_equipements_code` (`code`),
    KEY `ix_maison_patrimoine_equipements_liste` (`supprime_le`, `nom`),
    KEY `ix_maison_patrimoine_equipements_piece` (`piece_id`),
    KEY `ix_maison_patrimoine_equipements_chantier` (`chantier_id`),
    CONSTRAINT `fk_maison_patrimoine_equipements_piece` FOREIGN KEY (`piece_id`) REFERENCES `maison_patrimoine_pieces` (`id`),
    CONSTRAINT `fk_maison_patrimoine_equipements_chantier` FOREIGN KEY (`chantier_id`) REFERENCES `maison_patrimoine_chantiers` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_maison_patrimoine_equipements_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `maison_patrimoine_garanties` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `equipement_id` BIGINT UNSIGNED NOT NULL,
    -- constructeur, conformite, commerciale, parfait_achevement, bon_fonctionnement, decennale, autre
    `nature` VARCHAR(20) NOT NULL,
    `debut` DATE NOT NULL,
    `duree_mois` SMALLINT UNSIGNED NOT NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `ix_maison_patrimoine_garanties_equipement` (`equipement_id`),
    CONSTRAINT `fk_maison_patrimoine_garanties_equipement` FOREIGN KEY (`equipement_id`) REFERENCES `maison_patrimoine_equipements` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `maison_patrimoine_entretiens` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `equipement_id` BIGINT UNSIGNED NOT NULL,
    `operation` VARCHAR(150) NOT NULL,
    `frequence_mois` SMALLINT UNSIGNED NOT NULL,
    -- Dernière réalisation connue avant le suivi ; ensuite, la plus récente des interventions rattachées l'emporte.
    `derniere_realisation` DATE NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `ix_maison_patrimoine_entretiens_equipement` (`equipement_id`),
    CONSTRAINT `fk_maison_patrimoine_entretiens_equipement` FOREIGN KEY (`equipement_id`) REFERENCES `maison_patrimoine_equipements` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Une intervention porte sur un équipement ou sur un chantier, jamais les deux.
CREATE TABLE `maison_patrimoine_interventions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `equipement_id` BIGINT UNSIGNED NULL,
    `chantier_id` BIGINT UNSIGNED NULL,
    `entretien_id` BIGINT UNSIGNED NULL,
    `date_intervention` DATE NOT NULL,
    `tiers_id` BIGINT UNSIGNED NULL,
    `description` VARCHAR(2000) NOT NULL,
    -- Coût TTC éventuel : jamais envoyé à un compte sans `maison_patrimoine.finances`.
    `cout` DECIMAL(10,2) NULL,
    `cree_par` BIGINT UNSIGNED NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `ix_maison_patrimoine_interventions_equipement` (`equipement_id`, `date_intervention`),
    KEY `ix_maison_patrimoine_interventions_chantier` (`chantier_id`, `date_intervention`),
    KEY `ix_maison_patrimoine_interventions_entretien` (`entretien_id`, `date_intervention`),
    KEY `ix_maison_patrimoine_interventions_tiers` (`tiers_id`),
    CONSTRAINT `fk_maison_patrimoine_interventions_equipement` FOREIGN KEY (`equipement_id`) REFERENCES `maison_patrimoine_equipements` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_maison_patrimoine_interventions_chantier` FOREIGN KEY (`chantier_id`) REFERENCES `maison_patrimoine_chantiers` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_maison_patrimoine_interventions_entretien` FOREIGN KEY (`entretien_id`) REFERENCES `maison_patrimoine_entretiens` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_maison_patrimoine_interventions_tiers` FOREIGN KEY (`tiers_id`) REFERENCES `tiers` (`id`),
    CONSTRAINT `fk_maison_patrimoine_interventions_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
