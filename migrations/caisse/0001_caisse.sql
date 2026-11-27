-- caisse/0001 — Encaissements, caisses, natures, remises en banque (phase 32,
-- modules/adherents/SPECIFICATION.md §3, ADR 0029 et 0030).
-- Encaissements et remises sont en AJOUT SEUL : seules les colonnes d'annulation
-- et de remise changent ; ni `version` ni `supprime_le`. Montants en centimes.

CREATE TABLE `caisse_caisses` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `libelle` VARCHAR(100) NOT NULL,
    `compte` VARCHAR(20) NULL COMMENT 'compte comptable des espèces de cette caisse (530…)',
    `par_defaut` TINYINT(1) NOT NULL DEFAULT 0,
    `actif` TINYINT(1) NOT NULL DEFAULT 1,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `modifie_le` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `ux_caisse_caisses_libelle` (`libelle`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `caisse_natures` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code` VARCHAR(40) NOT NULL,
    `libelle` VARCHAR(100) NOT NULL,
    `compte` VARCHAR(20) NULL COMMENT 'compte de produit (756, 754, 707…)',
    `libre` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '0 : seulement par un parcours (cotisation, vente d''objet)',
    `nom_obligatoire` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'qui paie obligatoire',
    `systeme` TINYINT(1) NOT NULL DEFAULT 0,
    `actif` TINYINT(1) NOT NULL DEFAULT 1,
    `ordre` SMALLINT NOT NULL DEFAULT 0,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (`id`),
    UNIQUE KEY `ux_caisse_natures_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `caisse_sequences` (
    `annee` SMALLINT UNSIGNED NOT NULL,
    `type` CHAR(3) NOT NULL COMMENT 'ENC, REM',
    `dernier` INT UNSIGNED NOT NULL,
    PRIMARY KEY (`annee`, `type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `caisse_remises` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `numero` VARCHAR(20) NOT NULL,
    `date` DATE NOT NULL,
    `caisse_id` BIGINT UNSIGNED NOT NULL,
    `reference` VARCHAR(100) NULL COMMENT 'numéro du bordereau',
    `especes_centimes` INT UNSIGNED NOT NULL DEFAULT 0,
    `cheques_centimes` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'gardés après annulation, pour la contre-écriture',
    `cree_par` BIGINT UNSIGNED NOT NULL,
    `cree_le` DATETIME NOT NULL,
    `annule_le` DATETIME NULL,
    `annule_par` BIGINT UNSIGNED NULL,
    `motif_annulation` VARCHAR(500) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `ux_caisse_remises_numero` (`numero`),
    KEY `ix_caisse_remises_caisse` (`caisse_id`, `date`),
    CONSTRAINT `fk_caisse_remises_caisse` FOREIGN KEY (`caisse_id`) REFERENCES `caisse_caisses` (`id`),
    CONSTRAINT `fk_caisse_remises_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`),
    CONSTRAINT `fk_caisse_remises_annule_par` FOREIGN KEY (`annule_par`) REFERENCES `utilisateurs` (`id`),
    CONSTRAINT `ck_caisse_remises_annulation` CHECK ((`annule_le` IS NULL) = (`motif_annulation` IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `caisse_encaissements` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `numero` VARCHAR(20) NOT NULL COMMENT 'ENC-AAAA-NNNN, sans trou dans l''année',
    `date` DATE NOT NULL,
    `montant_centimes` INT UNSIGNED NOT NULL,
    `nature_id` BIGINT UNSIGNED NOT NULL,
    `moyen` ENUM('especes','cheque','virement','helloasso') NOT NULL,
    `cheque_numero` VARCHAR(30) NULL,
    `cheque_banque` VARCHAR(60) NULL,
    `caisse_id` BIGINT UNSIGNED NULL COMMENT 'espèces et chèques seulement',
    `tiers_id` BIGINT UNSIGNED NULL COMMENT 'qui paie ; NULL pour un don anonyme',
    `commentaire` VARCHAR(500) NULL,
    `entite_type` VARCHAR(50) NULL COMMENT 'lien polymorphe qualifié : stock.sortie…',
    `entite_id` BIGINT UNSIGNED NULL,
    `encaisse_par` BIGINT UNSIGNED NOT NULL,
    `cree_le` DATETIME NOT NULL,
    `remise_id` BIGINT UNSIGNED NULL,
    `annule_le` DATETIME NULL,
    `annule_par` BIGINT UNSIGNED NULL,
    `motif_annulation` VARCHAR(500) NULL,
    `lien_actif` VARCHAR(80) NULL COMMENT '« entite_type:entite_id » tant que non annulé : un seul encaissement actif par fiche liée',
    PRIMARY KEY (`id`),
    UNIQUE KEY `ux_caisse_encaissements_numero` (`numero`),
    UNIQUE KEY `ux_caisse_encaissements_lien_actif` (`lien_actif`),
    KEY `ix_caisse_encaissements_date` (`date`),
    KEY `ix_caisse_encaissements_caisse` (`caisse_id`, `remise_id`),
    KEY `ix_caisse_encaissements_tiers` (`tiers_id`),
    KEY `ix_caisse_encaissements_auteur` (`encaisse_par`, `cree_le`),
    CONSTRAINT `fk_caisse_encaissements_nature` FOREIGN KEY (`nature_id`) REFERENCES `caisse_natures` (`id`),
    CONSTRAINT `fk_caisse_encaissements_caisse` FOREIGN KEY (`caisse_id`) REFERENCES `caisse_caisses` (`id`),
    CONSTRAINT `fk_caisse_encaissements_tiers` FOREIGN KEY (`tiers_id`) REFERENCES `tiers` (`id`),
    CONSTRAINT `fk_caisse_encaissements_encaisse_par` FOREIGN KEY (`encaisse_par`) REFERENCES `utilisateurs` (`id`),
    CONSTRAINT `fk_caisse_encaissements_annule_par` FOREIGN KEY (`annule_par`) REFERENCES `utilisateurs` (`id`),
    CONSTRAINT `fk_caisse_encaissements_remise` FOREIGN KEY (`remise_id`) REFERENCES `caisse_remises` (`id`),
    CONSTRAINT `ck_caisse_encaissements_montant` CHECK (`montant_centimes` > 0),
    CONSTRAINT `ck_caisse_encaissements_caisse` CHECK ((`moyen` IN ('especes','cheque')) = (`caisse_id` IS NOT NULL)),
    CONSTRAINT `ck_caisse_encaissements_remise` CHECK (`remise_id` IS NULL OR `moyen` IN ('especes','cheque')),
    CONSTRAINT `ck_caisse_encaissements_annulation` CHECK ((`annule_le` IS NULL) = (`motif_annulation` IS NULL)),
    CONSTRAINT `ck_caisse_encaissements_lien` CHECK ((`entite_type` IS NULL) = (`entite_id` IS NULL)),
    CONSTRAINT `ck_caisse_encaissements_lien_actif` CHECK (`lien_actif` IS NULL OR (`annule_le` IS NULL AND `lien_actif` = CONCAT(`entite_type`, ':', `entite_id`)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
