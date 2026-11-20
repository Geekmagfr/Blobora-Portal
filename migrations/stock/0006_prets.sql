-- stock/0006 — Prêts multi-lignes (phase 10, SPECIFICATION.md §9, DATABASE.md §6).
-- Exclusivité : au plus une ligne active par objet, garantie par la base via
-- UNIQUE(objet_actif_id) (= objet_id tant que la ligne est active, NULL sinon),
-- y compris en cas de saisies concurrentes.
-- Décisions du 20/11/2026 : une réservation passe « en cours » par l'action
-- « Remettre » (état au départ noté à ce moment) ; mode de caution = liste
-- administrable `stock.mode_caution`.

CREATE TABLE `stock_prets` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tiers_id` BIGINT UNSIGNED NOT NULL,
    `statut` ENUM('reserve','en_cours','clos','annule') NOT NULL,
    `date_debut` DATE NOT NULL,
    `date_retour_prevue` DATE NOT NULL,
    `remis_le` DATETIME NULL,
    `date_cloture` DATETIME NULL,
    `caution_montant` DECIMAL(8,2) NULL,
    `caution_mode_id` BIGINT UNSIGNED NULL,
    `caution_rendue_le` DATE NULL,
    `regroupement_id` BIGINT UNSIGNED NULL COMMENT 'clé étrangère ajoutée avec les regroupements (phase 14)',
    `commentaire` TEXT NULL,
    `cree_par` BIGINT UNSIGNED NOT NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_stock_prets_statut_retour` (`statut`, `date_retour_prevue`),
    KEY `idx_stock_prets_tiers` (`tiers_id`),
    CONSTRAINT `fk_stock_prets_tiers` FOREIGN KEY (`tiers_id`) REFERENCES `tiers` (`id`),
    CONSTRAINT `fk_stock_prets_caution_mode` FOREIGN KEY (`caution_mode_id`) REFERENCES `listes_valeurs` (`id`),
    CONSTRAINT `fk_stock_prets_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`),
    CONSTRAINT `ck_stock_prets_dates` CHECK (`date_retour_prevue` >= `date_debut`),
    CONSTRAINT `ck_stock_prets_caution` CHECK (`caution_montant` IS NULL OR `caution_montant` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `stock_prets_lignes` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `pret_id` BIGINT UNSIGNED NOT NULL,
    `objet_id` BIGINT UNSIGNED NOT NULL,
    `etat_depart_id` BIGINT UNSIGNED NULL COMMENT 'noté à la remise',
    `date_retour_effective` DATE NULL,
    `etat_retour_id` BIGINT UNSIGNED NULL,
    `commentaire_retour` TEXT NULL,
    `intervention_creee_id` BIGINT UNSIGNED NULL COMMENT 'clé étrangère ajoutée avec les interventions (phase 11)',
    `objet_actif_id` BIGINT UNSIGNED NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_stock_prets_lignes_objet_actif` (`objet_actif_id`),
    UNIQUE KEY `uq_stock_prets_lignes_pret_objet` (`pret_id`, `objet_id`),
    KEY `idx_stock_prets_lignes_objet` (`objet_id`),
    CONSTRAINT `fk_stock_prets_lignes_pret` FOREIGN KEY (`pret_id`) REFERENCES `stock_prets` (`id`),
    CONSTRAINT `fk_stock_prets_lignes_objet` FOREIGN KEY (`objet_id`) REFERENCES `stock_objets` (`id`),
    CONSTRAINT `fk_stock_prets_lignes_etat_depart` FOREIGN KEY (`etat_depart_id`) REFERENCES `listes_valeurs` (`id`),
    CONSTRAINT `fk_stock_prets_lignes_etat_retour` FOREIGN KEY (`etat_retour_id`) REFERENCES `listes_valeurs` (`id`),
    CONSTRAINT `ck_stock_prets_lignes_actif` CHECK (`objet_actif_id` IS NULL OR `objet_actif_id` = `objet_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `listes` (`code`, `libelle`, `aide`, `composant`, `ordre`) VALUES
    ('stock.mode_caution', 'Modes de caution', 'Forme de la caution demandée à l''emprunteur d''un prêt.', 'stock', 100);

INSERT INTO `listes_valeurs` (`liste_id`, `code`, `libelle`, `couleur`, `ordre`, `systeme`)
SELECT l.id, v.code, v.libelle, NULL, v.ordre, 0 FROM `listes` l JOIN (
    SELECT 'cheque' AS code, 'Chèque' AS libelle, 10 AS ordre
    UNION ALL SELECT 'especes', 'Espèces', 20
    UNION ALL SELECT 'virement', 'Virement', 30
    UNION ALL SELECT 'piece_identite', 'Pièce d''identité', 40
) v WHERE l.code = 'stock.mode_caution';
