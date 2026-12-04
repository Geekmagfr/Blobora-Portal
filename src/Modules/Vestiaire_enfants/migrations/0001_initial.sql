-- vestiaire_enfants/0001 — Module Vestiaire des enfants (phase 55, modules/vestiaire_enfants/SPECIFICATION.md §3).
-- Reprise de l'application Garde-Robe. Les parents sont des comptes du portail
-- (`utilisateurs`) : le module ne garde que leur inscription comme foyer et leur couleur.
-- Tables préfixées « vestiaire_enfants_ » ; références vers le noyau par clé étrangère.

CREATE TABLE `vestiaire_enfants_foyers` (
    `utilisateur_id` BIGINT UNSIGNED NOT NULL,
    `couleur` CHAR(7) NOT NULL,
    `actif` TINYINT(1) NOT NULL DEFAULT 1,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`utilisateur_id`),
    CONSTRAINT `fk_vestiaire_enfants_foyers_utilisateur` FOREIGN KEY (`utilisateur_id`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `vestiaire_enfants_enfants` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `prenom` VARCHAR(50) NOT NULL,
    `date_naissance` DATE NULL,
    `actif` TINYINT(1) NOT NULL DEFAULT 1,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `ix_vestiaire_enfants_enfants_actif` (`actif`, `prenom`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `vestiaire_enfants_enfants_foyers` (
    `enfant_id` BIGINT UNSIGNED NOT NULL,
    `utilisateur_id` BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (`enfant_id`, `utilisateur_id`),
    KEY `ix_vestiaire_enfants_enfants_foyers_foyer` (`utilisateur_id`),
    CONSTRAINT `fk_vestiaire_enfants_enfants_foyers_enfant` FOREIGN KEY (`enfant_id`) REFERENCES `vestiaire_enfants_enfants` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_vestiaire_enfants_enfants_foyers_foyer` FOREIGN KEY (`utilisateur_id`) REFERENCES `vestiaire_enfants_foyers` (`utilisateur_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Listes administrées. `grille` : pour une catégorie, la grille de tailles proposée
-- (vetements, pointures, aucune) ; pour une taille, sa grille (vetements, pointures).
-- `portee` = grille pour les tailles, vide sinon : le libellé est unique par liste et par grille.
CREATE TABLE `vestiaire_enfants_valeurs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `liste` ENUM('categorie','taille','age','marque','couleur','etat') NOT NULL,
    `libelle` VARCHAR(80) NOT NULL,
    `grille` VARCHAR(10) NULL,
    `portee` VARCHAR(10) NOT NULL DEFAULT '',
    `ordre` INT NOT NULL DEFAULT 0,
    `actif` TINYINT(1) NOT NULL DEFAULT 1,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_vestiaire_enfants_valeurs_libelle` (`liste`, `portee`, `libelle`),
    KEY `ix_vestiaire_enfants_valeurs_ordre` (`liste`, `actif`, `ordre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Vêtement. `statut` : actif, perdu, archive (« prêté » se déduit d'un prêt actif) ;
-- corbeille du noyau : `supprime_le` (le statut est conservé pour la restauration).
CREATE TABLE `vestiaire_enfants_vetements` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code` CHAR(10) NOT NULL,
    `nom` VARCHAR(80) NULL,
    `enfant_id` BIGINT UNSIGNED NOT NULL,
    `proprietaire_id` BIGINT UNSIGNED NULL,
    `localisation_id` BIGINT UNSIGNED NULL,
    `categorie_id` BIGINT UNSIGNED NOT NULL,
    `taille_id` BIGINT UNSIGNED NULL,
    `age_id` BIGINT UNSIGNED NULL,
    `marque_id` BIGINT UNSIGNED NULL,
    `couleur_id` BIGINT UNSIGNED NULL,
    `etat_id` BIGINT UNSIGNED NULL,
    `description` TEXT NULL,
    `statut` ENUM('actif','perdu','archive') NOT NULL DEFAULT 'actif',
    `perdu_le` DATETIME NULL,
    `perdu_commentaire` VARCHAR(500) NULL,
    `archive_le` DATETIME NULL,
    `archive_motif` VARCHAR(20) NULL,
    `archive_commentaire` VARCHAR(500) NULL,
    `supprime_le` DATETIME NULL,
    `cree_par` BIGINT UNSIGNED NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_vestiaire_enfants_vetements_code` (`code`),
    KEY `ix_vestiaire_enfants_vetements_statut` (`supprime_le`, `statut`, `modifie_le`),
    KEY `ix_vestiaire_enfants_vetements_enfant` (`enfant_id`),
    KEY `ix_vestiaire_enfants_vetements_proprietaire` (`proprietaire_id`),
    KEY `ix_vestiaire_enfants_vetements_localisation` (`localisation_id`),
    CONSTRAINT `fk_vestiaire_enfants_vetements_enfant` FOREIGN KEY (`enfant_id`) REFERENCES `vestiaire_enfants_enfants` (`id`),
    CONSTRAINT `fk_vestiaire_enfants_vetements_proprietaire` FOREIGN KEY (`proprietaire_id`) REFERENCES `vestiaire_enfants_foyers` (`utilisateur_id`),
    CONSTRAINT `fk_vestiaire_enfants_vetements_localisation` FOREIGN KEY (`localisation_id`) REFERENCES `vestiaire_enfants_foyers` (`utilisateur_id`),
    CONSTRAINT `fk_vestiaire_enfants_vetements_categorie` FOREIGN KEY (`categorie_id`) REFERENCES `vestiaire_enfants_valeurs` (`id`),
    CONSTRAINT `fk_vestiaire_enfants_vetements_taille` FOREIGN KEY (`taille_id`) REFERENCES `vestiaire_enfants_valeurs` (`id`),
    CONSTRAINT `fk_vestiaire_enfants_vetements_age` FOREIGN KEY (`age_id`) REFERENCES `vestiaire_enfants_valeurs` (`id`),
    CONSTRAINT `fk_vestiaire_enfants_vetements_marque` FOREIGN KEY (`marque_id`) REFERENCES `vestiaire_enfants_valeurs` (`id`),
    CONSTRAINT `fk_vestiaire_enfants_vetements_couleur` FOREIGN KEY (`couleur_id`) REFERENCES `vestiaire_enfants_valeurs` (`id`),
    CONSTRAINT `fk_vestiaire_enfants_vetements_etat` FOREIGN KEY (`etat_id`) REFERENCES `vestiaire_enfants_valeurs` (`id`),
    CONSTRAINT `fk_vestiaire_enfants_vetements_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Prêt d'un vêtement ; `lot_pret` relie les prêts créés ensemble. `vetement_actif_id`
-- (= vetement_id tant que le prêt est actif) et son index unique : un seul prêt actif
-- par vêtement, garanti par la base même en concurrence.
CREATE TABLE `vestiaire_enfants_prets` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `lot_pret` CHAR(10) NOT NULL,
    `vetement_id` BIGINT UNSIGNED NOT NULL,
    `proprietaire_id` BIGINT UNSIGNED NULL,
    `preteur_id` BIGINT UNSIGNED NULL,
    `emprunteur_id` BIGINT UNSIGNED NOT NULL,
    `prete_le` DATETIME NOT NULL,
    `retour_prevu` DATE NULL,
    `rendu_le` DATETIME NULL,
    `statut` ENUM('actif','rendu','perdu') NOT NULL DEFAULT 'actif',
    `commentaire` VARCHAR(500) NULL,
    `cree_par` BIGINT UNSIGNED NULL,
    `rendu_par` BIGINT UNSIGNED NULL,
    `rappele_le` DATETIME NULL,
    `retour_signale_le` DATETIME NULL,
    `retour_signale_par` BIGINT UNSIGNED NULL,
    `retour_commentaire` VARCHAR(500) NULL,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `vetement_actif_id` BIGINT UNSIGNED AS (IF(`statut` = 'actif', `vetement_id`, NULL)) STORED,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_vestiaire_enfants_prets_un_actif` (`vetement_actif_id`),
    KEY `ix_vestiaire_enfants_prets_vetement` (`vetement_id`),
    KEY `ix_vestiaire_enfants_prets_lot` (`lot_pret`),
    KEY `ix_vestiaire_enfants_prets_statut` (`statut`, `retour_prevu`),
    CONSTRAINT `fk_vestiaire_enfants_prets_vetement` FOREIGN KEY (`vetement_id`) REFERENCES `vestiaire_enfants_vetements` (`id`),
    CONSTRAINT `fk_vestiaire_enfants_prets_proprietaire` FOREIGN KEY (`proprietaire_id`) REFERENCES `vestiaire_enfants_foyers` (`utilisateur_id`),
    CONSTRAINT `fk_vestiaire_enfants_prets_preteur` FOREIGN KEY (`preteur_id`) REFERENCES `vestiaire_enfants_foyers` (`utilisateur_id`),
    CONSTRAINT `fk_vestiaire_enfants_prets_emprunteur` FOREIGN KEY (`emprunteur_id`) REFERENCES `vestiaire_enfants_foyers` (`utilisateur_id`),
    CONSTRAINT `fk_vestiaire_enfants_prets_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`),
    CONSTRAINT `fk_vestiaire_enfants_prets_rendu_par` FOREIGN KEY (`rendu_par`) REFERENCES `utilisateurs` (`id`),
    CONSTRAINT `fk_vestiaire_enfants_prets_signale_par` FOREIGN KEY (`retour_signale_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Déplacements d'un vêtement, avec les foyers d'avant et d'après (lus au moment de
-- l'affichage : le journal du noyau ne copie pas de noms, ADR 0016).
CREATE TABLE `vestiaire_enfants_mouvements` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `vetement_id` BIGINT UNSIGNED NOT NULL,
    `type` VARCHAR(20) NOT NULL COMMENT 'creation, deplacement, pret, retour, demande, retrouve, lot',
    `de_id` BIGINT UNSIGNED NULL,
    `vers_id` BIGINT UNSIGNED NULL,
    `commentaire` VARCHAR(500) NULL,
    `le` DATETIME NOT NULL,
    `cree_par` BIGINT UNSIGNED NULL,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `ix_vestiaire_enfants_mouvements_vetement` (`vetement_id`, `le`),
    CONSTRAINT `fk_vestiaire_enfants_mouvements_vetement` FOREIGN KEY (`vetement_id`) REFERENCES `vestiaire_enfants_vetements` (`id`),
    CONSTRAINT `fk_vestiaire_enfants_mouvements_de` FOREIGN KEY (`de_id`) REFERENCES `vestiaire_enfants_foyers` (`utilisateur_id`),
    CONSTRAINT `fk_vestiaire_enfants_mouvements_vers` FOREIGN KEY (`vers_id`) REFERENCES `vestiaire_enfants_foyers` (`utilisateur_id`),
    CONSTRAINT `fk_vestiaire_enfants_mouvements_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ensembles (association fonctionnelle) et lots (contenant physique). Pas de corbeille : archivage.
CREATE TABLE `vestiaire_enfants_regroupements` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `type` ENUM('ensemble','lot') NOT NULL,
    `code` CHAR(10) NOT NULL,
    `nom` VARCHAR(80) NOT NULL,
    `description` TEXT NULL,
    `statut` ENUM('actif','archive') NOT NULL DEFAULT 'actif',
    `archive_le` DATETIME NULL,
    `cree_par` BIGINT UNSIGNED NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_vestiaire_enfants_regroupements_code` (`code`),
    KEY `ix_vestiaire_enfants_regroupements_type` (`type`, `statut`, `nom`),
    CONSTRAINT `fk_vestiaire_enfants_regroupements_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Contenu. `lot_vetement_id` (= vetement_id dans un lot, NULL dans un ensemble) et son
-- index unique : un vêtement n'est que dans un seul lot à la fois.
CREATE TABLE `vestiaire_enfants_regroupements_vetements` (
    `regroupement_id` BIGINT UNSIGNED NOT NULL,
    `vetement_id` BIGINT UNSIGNED NOT NULL,
    `type` ENUM('ensemble','lot') NOT NULL,
    `ajoute_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `lot_vetement_id` BIGINT UNSIGNED AS (IF(`type` = 'lot', `vetement_id`, NULL)) STORED,
    PRIMARY KEY (`regroupement_id`, `vetement_id`),
    UNIQUE KEY `uq_vestiaire_enfants_regroupements_un_lot` (`lot_vetement_id`),
    KEY `ix_vestiaire_enfants_regroupements_vetements_vetement` (`vetement_id`),
    CONSTRAINT `fk_vestiaire_enfants_rv_regroupement` FOREIGN KEY (`regroupement_id`) REFERENCES `vestiaire_enfants_regroupements` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_vestiaire_enfants_rv_vetement` FOREIGN KEY (`vetement_id`) REFERENCES `vestiaire_enfants_vetements` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Demandes de vêtements entre foyers.
CREATE TABLE `vestiaire_enfants_demandes` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code` CHAR(10) NOT NULL,
    `demandeur_id` BIGINT UNSIGNED NOT NULL,
    `date_souhaitee` DATE NULL,
    `message` VARCHAR(500) NULL,
    `statut` ENUM('attente','acceptee','refusee','apportee','annulee') NOT NULL DEFAULT 'attente',
    `reponse` VARCHAR(500) NULL,
    `repondu_par` BIGINT UNSIGNED NULL,
    `repondu_le` DATETIME NULL,
    `close_le` DATETIME NULL,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_vestiaire_enfants_demandes_code` (`code`),
    KEY `ix_vestiaire_enfants_demandes_statut` (`statut`, `date_souhaitee`),
    KEY `ix_vestiaire_enfants_demandes_demandeur` (`demandeur_id`, `statut`),
    CONSTRAINT `fk_vestiaire_enfants_demandes_demandeur` FOREIGN KEY (`demandeur_id`) REFERENCES `vestiaire_enfants_foyers` (`utilisateur_id`),
    CONSTRAINT `fk_vestiaire_enfants_demandes_repondu_par` FOREIGN KEY (`repondu_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Vêtements demandés, avec le détenteur et le propriétaire au moment de la demande (destinataires).
CREATE TABLE `vestiaire_enfants_demandes_vetements` (
    `demande_id` BIGINT UNSIGNED NOT NULL,
    `vetement_id` BIGINT UNSIGNED NOT NULL,
    `detenteur_id` BIGINT UNSIGNED NULL,
    `proprietaire_id` BIGINT UNSIGNED NULL,
    `apporte_le` DATETIME NULL,
    PRIMARY KEY (`demande_id`, `vetement_id`),
    KEY `ix_vestiaire_enfants_dv_vetement` (`vetement_id`),
    KEY `ix_vestiaire_enfants_dv_detenteur` (`detenteur_id`),
    KEY `ix_vestiaire_enfants_dv_proprietaire` (`proprietaire_id`),
    CONSTRAINT `fk_vestiaire_enfants_dv_demande` FOREIGN KEY (`demande_id`) REFERENCES `vestiaire_enfants_demandes` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_vestiaire_enfants_dv_vetement` FOREIGN KEY (`vetement_id`) REFERENCES `vestiaire_enfants_vetements` (`id`),
    CONSTRAINT `fk_vestiaire_enfants_dv_detenteur` FOREIGN KEY (`detenteur_id`) REFERENCES `vestiaire_enfants_foyers` (`utilisateur_id`),
    CONSTRAINT `fk_vestiaire_enfants_dv_proprietaire` FOREIGN KEY (`proprietaire_id`) REFERENCES `vestiaire_enfants_foyers` (`utilisateur_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
