-- maison_patrimoine/0003 — Frais fixes, tarifs et taxes de l'énergie (MAI-06, SPECIFICATION.md §8).
-- Tout ce lot est réservé à la permission `finances`. Valeurs datées : un nouveau montant ou un
-- nouveau tarif s'ajoute, il n'écrase jamais le précédent. Rien de calculé n'est enregistré :
-- échéances, totaux et fin de validité d'un tarif viennent du domaine (Echeancier, GrilleTarifs).

CREATE TABLE `maison_patrimoine_frais` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code` CHAR(10) NOT NULL,
    `libelle` VARCHAR(150) NOT NULL,
    `categorie_id` BIGINT UNSIGNED NOT NULL,
    `tiers_id` BIGINT UNSIGNED NULL,
    `periodicite` ENUM('mensuelle','bimestrielle','trimestrielle','semestrielle','annuelle') NOT NULL,
    `premiere_echeance` DATE NOT NULL,
    -- Résiliation : aucune échéance après cette date.
    `fin` DATE NULL,
    `cree_par` BIGINT UNSIGNED NULL,
    `supprime_le` DATETIME NULL DEFAULT NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_maison_patrimoine_frais_code` (`code`),
    KEY `ix_maison_patrimoine_frais_liste` (`supprime_le`, `libelle`),
    KEY `ix_maison_patrimoine_frais_categorie` (`categorie_id`),
    KEY `ix_maison_patrimoine_frais_tiers` (`tiers_id`),
    CONSTRAINT `fk_maison_patrimoine_frais_categorie` FOREIGN KEY (`categorie_id`) REFERENCES `listes_valeurs` (`id`),
    CONSTRAINT `fk_maison_patrimoine_frais_tiers` FOREIGN KEY (`tiers_id`) REFERENCES `tiers` (`id`),
    CONSTRAINT `fk_maison_patrimoine_frais_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Montants successifs : chacun vaut pour les échéances à partir de sa date d'effet.
CREATE TABLE `maison_patrimoine_frais_montants` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `frais_id` BIGINT UNSIGNED NOT NULL,
    `date_effet` DATE NOT NULL,
    `montant` DECIMAL(10,2) NOT NULL,
    `cree_par` BIGINT UNSIGNED NULL,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_maison_patrimoine_frais_montants_date` (`frais_id`, `date_effet`),
    CONSTRAINT `fk_maison_patrimoine_frais_montants_frais` FOREIGN KEY (`frais_id`) REFERENCES `maison_patrimoine_frais` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_maison_patrimoine_frais_montants_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Un tarif court jusqu'au suivant de même énergie et même option : pas de date de fin enregistrée.
CREATE TABLE `maison_patrimoine_tarifs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `energie` ENUM('electricite','gaz','eau','rachat_solaire') NOT NULL,
    `option_tarifaire` ENUM('base','heures_pleines','heures_creuses') NOT NULL,
    `date_effet` DATE NOT NULL,
    -- Euros TTC par kWh ou par m³, au cent-millième.
    `prix_unitaire` DECIMAL(10,5) NOT NULL,
    `abonnement_mensuel` DECIMAL(10,2) NULL,
    `tiers_id` BIGINT UNSIGNED NULL,
    `cree_par` BIGINT UNSIGNED NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_maison_patrimoine_tarifs_effet` (`energie`, `option_tarifaire`, `date_effet`),
    KEY `ix_maison_patrimoine_tarifs_tiers` (`tiers_id`),
    CONSTRAINT `fk_maison_patrimoine_tarifs_tiers` FOREIGN KEY (`tiers_id`) REFERENCES `tiers` (`id`),
    CONSTRAINT `fk_maison_patrimoine_tarifs_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Détail facultatif du prix TTC, recopié de la facture, pour information.
CREATE TABLE `maison_patrimoine_tarifs_taxes` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tarif_id` BIGINT UNSIGNED NOT NULL,
    `nature` ENUM('accise','cta','tva','acheminement','redevance','autre') NOT NULL,
    -- Part du prix unitaire (€ par kWh ou m³) ou de l'abonnement mensuel (€), au cent-millième.
    `porte_sur` ENUM('prix','abonnement') NOT NULL,
    `montant` DECIMAL(10,5) NOT NULL,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_maison_patrimoine_tarifs_taxes` (`tarif_id`, `nature`, `porte_sur`),
    CONSTRAINT `fk_maison_patrimoine_tarifs_taxes_tarif` FOREIGN KEY (`tarif_id`) REFERENCES `maison_patrimoine_tarifs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Catégories des frais fixes, gérées dans Administration → Listes.
INSERT INTO `listes` (`code`, `libelle`, `aide`, `composant`, `ordre`) VALUES
    ('maison_patrimoine.categorie_frais', 'Catégories de frais fixes', 'Classement des frais fixes de la maison.', 'maison_patrimoine', 20);

INSERT INTO `listes_valeurs` (`liste_id`, `code`, `libelle`, `ordre`)
SELECT l.id, v.code, v.libelle, v.ordre FROM `listes` l JOIN (
    SELECT 'assurance' AS code, 'Assurances' AS libelle, 10 AS ordre
    UNION ALL SELECT 'energie', 'Énergie et eau', 20
    UNION ALL SELECT 'abonnement', 'Abonnements et services', 30
    UNION ALL SELECT 'impots', 'Impôts et taxes', 40
    UNION ALL SELECT 'entretien', 'Contrats d''entretien', 50
    UNION ALL SELECT 'autre', 'Autre', 60
) v WHERE l.code = 'maison_patrimoine.categorie_frais';
