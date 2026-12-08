-- securite/0001 — Inventaire SBOM, identités machine et crédits publics.
-- Historique append-only : aucune suppression en cascade des analyses ou observations.

CREATE TABLE `securite_projets` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `slug` VARCHAR(128) NOT NULL,
    `nom` VARCHAR(190) NOT NULL,
    `depot_canonique` VARCHAR(2048) NOT NULL,
    `actif` TINYINT(1) NOT NULL DEFAULT 1,
    `references_autorisees` JSON NOT NULL,
    `types_rapports` JSON NOT NULL,
    `politique_fraicheur` JSON NOT NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_securite_projets_slug` (`slug`),
    KEY `ix_securite_projets_actif` (`actif`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `securite_jetons` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `projet_id` BIGINT UNSIGNED NOT NULL,
    `identifiant_public` VARCHAR(64) NOT NULL,
    `empreinte_sha256` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `libelle` VARCHAR(190) NOT NULL,
    `portees` JSON NOT NULL,
    `references_autorisees` JSON NULL,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `expire_le` DATETIME NULL,
    `revoque_le` DATETIME NULL,
    `derniere_utilisation_le` DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_securite_jetons_identifiant` (`identifiant_public`),
    KEY `ix_securite_jetons_projet` (`projet_id`, `revoque_le`, `expire_le`),
    CONSTRAINT `fk_securite_jetons_projet` FOREIGN KEY (`projet_id`) REFERENCES `securite_projets` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `securite_analyses` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `projet_id` BIGINT UNSIGNED NOT NULL,
    `report_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `type_rapport` VARCHAR(32) NOT NULL,
    `depot` VARCHAR(2048) NOT NULL,
    `reference_git` VARCHAR(512) NOT NULL,
    `commit_sha` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `digest_artefact` VARCHAR(71) CHARACTER SET ascii COLLATE ascii_bin NULL,
    `producteur_nom` VARCHAR(128) NOT NULL,
    `producteur_version` VARCHAR(64) NOT NULL,
    `format_payload` VARCHAR(32) NOT NULL,
    `version_payload` VARCHAR(16) NOT NULL,
    `generee_le` DATETIME NOT NULL,
    `recue_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `digest_corps_sha256` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `portee_incluse` JSON NOT NULL,
    `portee_exclue` JSON NOT NULL,
    `completude` VARCHAR(16) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_securite_analyses_idempotence` (`projet_id`, `report_id`, `producteur_nom`),
    KEY `ix_securite_analyses_reference_date` (`projet_id`, `reference_git`(128), `generee_le`),
    KEY `ix_securite_analyses_commit` (`projet_id`, `commit_sha`),
    KEY `ix_securite_analyses_digest` (`digest_corps_sha256`),
    CONSTRAINT `fk_securite_analyses_projet` FOREIGN KEY (`projet_id`) REFERENCES `securite_projets` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `securite_sbom_composants` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `analyse_id` BIGINT UNSIGNED NOT NULL,
    `bom_ref` VARCHAR(512) NOT NULL,
    `purl` VARCHAR(2048) NULL,
    `nom` VARCHAR(512) NOT NULL,
    `groupe` VARCHAR(512) NULL,
    `version_composant` VARCHAR(255) NULL,
    `type_composant` VARCHAR(64) NOT NULL,
    `editeur` VARCHAR(255) NULL,
    `auteur` VARCHAR(255) NULL,
    `description` TEXT NULL,
    `portee` VARCHAR(24) NOT NULL DEFAULT 'unknown',
    `nature_dependance` VARCHAR(16) NOT NULL DEFAULT 'unknown',
    `licences` JSON NOT NULL,
    `empreintes` JSON NOT NULL,
    `references_externes` JSON NOT NULL,
    `provenance` JSON NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_securite_composants_ref` (`analyse_id`, `bom_ref`(191)),
    UNIQUE KEY `uq_securite_composants_analyse_id` (`analyse_id`, `id`),
    KEY `ix_securite_composants_purl` (`purl`(191)),
    KEY `ix_securite_composants_nom_version` (`nom`(128), `version_composant`(64)),
    CONSTRAINT `fk_securite_composants_analyse` FOREIGN KEY (`analyse_id`) REFERENCES `securite_analyses` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `securite_sbom_relations` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `analyse_id` BIGINT UNSIGNED NOT NULL,
    `composant_source_id` BIGINT UNSIGNED NOT NULL,
    `composant_cible_id` BIGINT UNSIGNED NULL,
    `reference_cible` VARCHAR(512) NOT NULL,
    `type_relation` VARCHAR(64) NOT NULL,
    PRIMARY KEY (`id`),
    KEY `ix_securite_relations_source` (`analyse_id`, `composant_source_id`),
    KEY `ix_securite_relations_cible` (`analyse_id`, `composant_cible_id`),
    CONSTRAINT `fk_securite_relations_source` FOREIGN KEY (`analyse_id`, `composant_source_id`) REFERENCES `securite_sbom_composants` (`analyse_id`, `id`),
    CONSTRAINT `fk_securite_relations_cible` FOREIGN KEY (`analyse_id`, `composant_cible_id`) REFERENCES `securite_sbom_composants` (`analyse_id`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `securite_consommateurs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `analyse_id` BIGINT UNSIGNED NOT NULL,
    `composant_id` BIGINT UNSIGNED NOT NULL,
    `module_id` VARCHAR(128) NOT NULL,
    `origine_lien` VARCHAR(16) NOT NULL,
    `preuve` JSON NULL,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_securite_consommateurs_lien` (`analyse_id`, `composant_id`, `module_id`, `origine_lien`),
    KEY `ix_securite_consommateurs_module` (`module_id`),
    CONSTRAINT `fk_securite_consommateurs_composant` FOREIGN KEY (`analyse_id`, `composant_id`) REFERENCES `securite_sbom_composants` (`analyse_id`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `securite_credits_publics` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `cle_composant` VARCHAR(512) NOT NULL,
    `purl` VARCHAR(2048) NULL,
    `nom_public` VARCHAR(190) NOT NULL,
    `auteur_public` VARCHAR(255) NULL,
    `licence_publique` VARCHAR(255) NULL,
    `url_officielle` VARCHAR(2048) NULL,
    `usage_public` TEXT NOT NULL,
    `publie` TINYINT(1) NOT NULL DEFAULT 0,
    `approuve_par` BIGINT UNSIGNED NULL,
    `approuve_le` DATETIME NULL,
    `ordre` INT NOT NULL DEFAULT 0,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_securite_credits_cle` (`cle_composant`(191)),
    KEY `ix_securite_credits_publication` (`publie`, `ordre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
