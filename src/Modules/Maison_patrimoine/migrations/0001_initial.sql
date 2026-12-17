-- maison_patrimoine/0001 — Module Maison & Patrimoine (MAI-02, modules/maison_patrimoine/SPECIFICATION.md §3, §4).
-- Pièces, chantiers, jalons, lignes financières, photos et comparaisons Avant / Après.
-- Références vers le noyau (listes, tiers, photos, utilisateurs) par clé étrangère.
-- Photos : table `photos` du noyau (type `maison_patrimoine.chantier`), complétée ici
-- par le moment, la date de prise de vue, la pièce, le jalon et la légende.

CREATE TABLE `maison_patrimoine_pieces` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nom` VARCHAR(80) NOT NULL,
    -- sous_sol, rez_de_chaussee, etage, combles, toiture, exterieur
    `niveau` VARCHAR(16) NOT NULL DEFAULT 'rez_de_chaussee',
    `ordre` INT NOT NULL DEFAULT 0,
    `actif` TINYINT(1) NOT NULL DEFAULT 1,
    `cree_par` BIGINT UNSIGNED NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `ix_maison_patrimoine_pieces_ordre` (`actif`, `ordre`, `nom`),
    CONSTRAINT `fk_maison_patrimoine_pieces_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `maison_patrimoine_chantiers` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code` CHAR(10) NOT NULL,
    `titre` VARCHAR(150) NOT NULL,
    `type_id` BIGINT UNSIGNED NULL,
    `description` TEXT NULL,
    -- envisage, en_cours, termine, abandonne
    `etat` VARCHAR(10) NOT NULL DEFAULT 'envisage',
    `motif_abandon` VARCHAR(500) NULL,
    `debut_prevu` DATE NULL,
    `fin_prevue` DATE NULL,
    `debut_reel` DATE NULL,
    `fin_reelle` DATE NULL,
    -- Budget prévisionnel TTC : jamais envoyé à un compte sans `maison_patrimoine.finances`.
    `budget` DECIMAL(10,2) NULL,
    `champs_perso` JSON NULL,
    `cree_par` BIGINT UNSIGNED NULL,
    `supprime_le` DATETIME NULL DEFAULT NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_maison_patrimoine_chantiers_code` (`code`),
    KEY `ix_maison_patrimoine_chantiers_liste` (`supprime_le`, `etat`, `type_id`),
    CONSTRAINT `fk_maison_patrimoine_chantiers_type` FOREIGN KEY (`type_id`) REFERENCES `listes_valeurs` (`id`),
    CONSTRAINT `fk_maison_patrimoine_chantiers_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `maison_patrimoine_chantiers_pieces` (
    `chantier_id` BIGINT UNSIGNED NOT NULL,
    `piece_id` BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (`chantier_id`, `piece_id`),
    KEY `ix_maison_patrimoine_chantiers_pieces_piece` (`piece_id`),
    CONSTRAINT `fk_maison_patrimoine_cp_chantier` FOREIGN KEY (`chantier_id`) REFERENCES `maison_patrimoine_chantiers` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_maison_patrimoine_cp_piece` FOREIGN KEY (`piece_id`) REFERENCES `maison_patrimoine_pieces` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- L'état d'un jalon (à venir, en cours, en retard, terminé) est calculé par le domaine, jamais enregistré.
CREATE TABLE `maison_patrimoine_jalons` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `chantier_id` BIGINT UNSIGNED NOT NULL,
    `libelle` VARCHAR(150) NOT NULL,
    `ordre` INT NOT NULL DEFAULT 0,
    `date_prevue` DATE NULL,
    `debut_reel` DATE NULL,
    `fin_reelle` DATE NULL,
    `commentaire` VARCHAR(500) NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `ix_maison_patrimoine_jalons_chantier` (`chantier_id`, `ordre`, `id`),
    KEY `ix_maison_patrimoine_jalons_prevus` (`fin_reelle`, `date_prevue`),
    CONSTRAINT `fk_maison_patrimoine_jalons_chantier` FOREIGN KEY (`chantier_id`) REFERENCES `maison_patrimoine_chantiers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Devis, factures, avoirs, paiements et aides : réservés à `maison_patrimoine.finances`.
CREATE TABLE `maison_patrimoine_lignes` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `chantier_id` BIGINT UNSIGNED NOT NULL,
    -- devis, facture, avoir, paiement, aide
    `nature` VARCHAR(10) NOT NULL,
    `libelle` VARCHAR(150) NOT NULL,
    `tiers_id` BIGINT UNSIGNED NULL,
    `reference` VARCHAR(80) NULL,
    `date_ligne` DATE NULL,
    -- Toujours strictement positif : c'est la nature qui donne le sens du calcul.
    `montant` DECIMAL(10,2) NOT NULL,
    -- Devis : recu, retenu, refuse ; aide : demandee, accordee, percue, refusee ; sinon NULL.
    `etat` VARCHAR(10) NULL,
    -- Devis : plus aucune facture attendue.
    `solde` TINYINT(1) NOT NULL DEFAULT 0,
    -- Devis retenu auquel se rattache une facture, un avoir ou un paiement.
    `devis_id` BIGINT UNSIGNED NULL,
    `cree_par` BIGINT UNSIGNED NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `ix_maison_patrimoine_lignes_chantier` (`chantier_id`, `nature`, `date_ligne`),
    KEY `ix_maison_patrimoine_lignes_tiers` (`tiers_id`),
    KEY `ix_maison_patrimoine_lignes_devis` (`devis_id`),
    CONSTRAINT `fk_maison_patrimoine_lignes_chantier` FOREIGN KEY (`chantier_id`) REFERENCES `maison_patrimoine_chantiers` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_maison_patrimoine_lignes_tiers` FOREIGN KEY (`tiers_id`) REFERENCES `tiers` (`id`),
    CONSTRAINT `fk_maison_patrimoine_lignes_devis` FOREIGN KEY (`devis_id`) REFERENCES `maison_patrimoine_lignes` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_maison_patrimoine_lignes_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `maison_patrimoine_photos` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `chantier_id` BIGINT UNSIGNED NOT NULL,
    `photo_id` BIGINT UNSIGNED NOT NULL,
    -- avant, pendant, apres
    `moment` VARCHAR(8) NOT NULL DEFAULT 'pendant',
    `prise_le` DATE NOT NULL,
    `piece_id` BIGINT UNSIGNED NULL,
    `jalon_id` BIGINT UNSIGNED NULL,
    `legende` VARCHAR(200) NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_maison_patrimoine_photos_photo` (`photo_id`),
    KEY `ix_maison_patrimoine_photos_chantier` (`chantier_id`, `prise_le`, `id`),
    CONSTRAINT `fk_maison_patrimoine_photos_chantier` FOREIGN KEY (`chantier_id`) REFERENCES `maison_patrimoine_chantiers` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_maison_patrimoine_photos_photo` FOREIGN KEY (`photo_id`) REFERENCES `photos` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_maison_patrimoine_photos_piece` FOREIGN KEY (`piece_id`) REFERENCES `maison_patrimoine_pieces` (`id`),
    CONSTRAINT `fk_maison_patrimoine_photos_jalon` FOREIGN KEY (`jalon_id`) REFERENCES `maison_patrimoine_jalons` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `maison_patrimoine_comparaisons` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `chantier_id` BIGINT UNSIGNED NOT NULL,
    `avant_id` BIGINT UNSIGNED NOT NULL,
    `apres_id` BIGINT UNSIGNED NOT NULL,
    `titre` VARCHAR(150) NULL,
    `ordre` INT NOT NULL DEFAULT 0,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `ix_maison_patrimoine_comparaisons_chantier` (`chantier_id`, `ordre`, `id`),
    CONSTRAINT `fk_maison_patrimoine_comparaisons_chantier` FOREIGN KEY (`chantier_id`) REFERENCES `maison_patrimoine_chantiers` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_maison_patrimoine_comparaisons_avant` FOREIGN KEY (`avant_id`) REFERENCES `maison_patrimoine_photos` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_maison_patrimoine_comparaisons_apres` FOREIGN KEY (`apres_id`) REFERENCES `maison_patrimoine_photos` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Liste de valeurs du module, gérée dans Administration → Listes.
INSERT INTO `listes` (`code`, `libelle`, `aide`, `composant`, `ordre`) VALUES
    ('maison_patrimoine.type_travaux', 'Types de travaux', 'Nature des travaux d''un chantier de la maison.', 'maison_patrimoine', 10);

INSERT INTO `listes_valeurs` (`liste_id`, `code`, `libelle`, `ordre`)
SELECT l.id, v.code, v.libelle, v.ordre FROM `listes` l JOIN (
    SELECT 'chauffage' AS code, 'Chauffage' AS libelle, 10 AS ordre
    UNION ALL SELECT 'isolation', 'Isolation', 20
    UNION ALL SELECT 'domotique', 'Domotique', 30
    UNION ALL SELECT 'solaire', 'Solaire photovoltaïque', 40
    UNION ALL SELECT 'eau_pluie', 'Récupération d''eau de pluie', 50
    UNION ALL SELECT 'electricite', 'Électricité', 60
    UNION ALL SELECT 'plomberie', 'Plomberie', 70
    UNION ALL SELECT 'toiture', 'Toiture', 80
    UNION ALL SELECT 'menuiseries', 'Menuiseries', 90
    UNION ALL SELECT 'maconnerie', 'Maçonnerie', 100
    UNION ALL SELECT 'amenagement', 'Aménagement et décoration', 110
    UNION ALL SELECT 'exterieur', 'Extérieurs et jardin', 120
    UNION ALL SELECT 'autre', 'Autre', 130
) v WHERE l.code = 'maison_patrimoine.type_travaux';
