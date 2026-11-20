-- stock/0008 — Articles suivis en quantité (phase 12, SPECIFICATION.md §5, DATABASE.md §5).
-- La quantité par lieu (`stock_articles_quantites`) est dérivée des mouvements
-- et recalculable (`bin/console stock:recalculer-quantites`) ; elle ne peut pas
-- devenir négative (CHECK, et vérification sous verrou par le service).
-- Décisions du 20/11/2026 : le bénévole fait entrées, sorties, ajustements
-- (motif obligatoire) et transferts ; les pièces se consomment à tout moment
-- sur une intervention ouverte (et peuvent être retirées) ; une pièce
-- récupérée sur un vélo démonté peut créer l'article sur place.

CREATE TABLE `stock_articles` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code` VARCHAR(20) NULL COMMENT 'ART-000012, posé juste après l''insertion (dérivé de id)',
    `designation` VARCHAR(200) NOT NULL,
    `categorie_id` BIGINT UNSIGNED NOT NULL,
    `marque` VARCHAR(100) NULL,
    `reference` VARCHAR(100) NULL,
    `unite_id` BIGINT UNSIGNED NOT NULL,
    `etat` ENUM('neuf','recuperation') NOT NULL DEFAULT 'neuf',
    `seuil_alerte` DECIMAL(10,2) NULL,
    `prix_unitaire` DECIMAL(8,2) NULL,
    `commentaire` TEXT NULL,
    `recherche_texte` TEXT NOT NULL,
    `cree_par` BIGINT UNSIGNED NOT NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `supprime_le` DATETIME NULL,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_stock_articles_code` (`code`),
    KEY `idx_stock_articles_categorie` (`categorie_id`),
    CONSTRAINT `fk_stock_articles_categorie` FOREIGN KEY (`categorie_id`) REFERENCES `listes_valeurs` (`id`),
    CONSTRAINT `fk_stock_articles_unite` FOREIGN KEY (`unite_id`) REFERENCES `listes_valeurs` (`id`),
    CONSTRAINT `fk_stock_articles_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`),
    CONSTRAINT `ck_stock_articles_seuil` CHECK (`seuil_alerte` IS NULL OR `seuil_alerte` >= 0),
    CONSTRAINT `ck_stock_articles_prix` CHECK (`prix_unitaire` IS NULL OR `prix_unitaire` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `stock_articles_quantites` (
    `article_id` BIGINT UNSIGNED NOT NULL,
    `lieu_id` BIGINT UNSIGNED NOT NULL,
    `quantite` DECIMAL(10,2) NOT NULL DEFAULT 0,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`article_id`, `lieu_id`),
    KEY `idx_stock_articles_quantites_lieu` (`lieu_id`),
    CONSTRAINT `fk_stock_articles_quantites_article` FOREIGN KEY (`article_id`) REFERENCES `stock_articles` (`id`),
    CONSTRAINT `fk_stock_articles_quantites_lieu` FOREIGN KEY (`lieu_id`) REFERENCES `stock_lieux` (`id`),
    CONSTRAINT `ck_stock_articles_quantites_positive` CHECK (`quantite` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `stock_mouvements_articles` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `article_id` BIGINT UNSIGNED NOT NULL,
    `type` ENUM('entree','consommation','sortie','ajustement','transfert') NOT NULL,
    `date` DATETIME NOT NULL,
    `lieu_id` BIGINT UNSIGNED NOT NULL COMMENT 'lieu concerné (origine pour un transfert)',
    `lieu_destination_id` BIGINT UNSIGNED NULL,
    `quantite` DECIMAL(10,2) NOT NULL COMMENT 'signée, effet sur lieu_id ; transfert : quantité déplacée (positive)',
    `intervention_id` BIGINT UNSIGNED NULL,
    `tiers_id` BIGINT UNSIGNED NULL,
    `objet_source_id` BIGINT UNSIGNED NULL,
    `type_sortie_id` BIGINT UNSIGNED NULL,
    `prix_total` DECIMAL(8,2) NULL,
    `motif` TEXT NULL,
    `cree_par` BIGINT UNSIGNED NOT NULL,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_stock_mouvements_articles_article` (`article_id`, `date`),
    KEY `idx_stock_mouvements_articles_intervention` (`intervention_id`),
    CONSTRAINT `fk_stock_mouvements_articles_article` FOREIGN KEY (`article_id`) REFERENCES `stock_articles` (`id`),
    CONSTRAINT `fk_stock_mouvements_articles_lieu` FOREIGN KEY (`lieu_id`) REFERENCES `stock_lieux` (`id`),
    CONSTRAINT `fk_stock_mouvements_articles_destination` FOREIGN KEY (`lieu_destination_id`) REFERENCES `stock_lieux` (`id`),
    CONSTRAINT `fk_stock_mouvements_articles_intervention` FOREIGN KEY (`intervention_id`) REFERENCES `stock_interventions` (`id`),
    CONSTRAINT `fk_stock_mouvements_articles_tiers` FOREIGN KEY (`tiers_id`) REFERENCES `tiers` (`id`),
    CONSTRAINT `fk_stock_mouvements_articles_objet` FOREIGN KEY (`objet_source_id`) REFERENCES `stock_objets` (`id`),
    CONSTRAINT `fk_stock_mouvements_articles_type_sortie` FOREIGN KEY (`type_sortie_id`) REFERENCES `listes_valeurs` (`id`),
    CONSTRAINT `fk_stock_mouvements_articles_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`),
    CONSTRAINT `ck_stock_mouvements_articles_transfert` CHECK ((`type` = 'transfert') = (`lieu_destination_id` IS NOT NULL)
        AND (`type` <> 'transfert' OR (`quantite` > 0 AND `lieu_destination_id` <> `lieu_id`))),
    CONSTRAINT `ck_stock_mouvements_articles_signe` CHECK ((`type` <> 'entree' OR `quantite` > 0) AND (`type` <> 'sortie' OR `quantite` < 0)),
    CONSTRAINT `ck_stock_mouvements_articles_motif` CHECK (`type` <> 'ajustement' OR `motif` IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `stock_interventions_articles` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `intervention_id` BIGINT UNSIGNED NOT NULL,
    `article_id` BIGINT UNSIGNED NOT NULL,
    `lieu_id` BIGINT UNSIGNED NOT NULL,
    `quantite` DECIMAL(10,2) NOT NULL,
    `mouvement_id` BIGINT UNSIGNED NOT NULL COMMENT 'mouvement de consommation créé',
    `retire_le` DATETIME NULL COMMENT 'pièce retirée (saisie par erreur) : le stock est remonté',
    `mouvement_retrait_id` BIGINT UNSIGNED NULL,
    PRIMARY KEY (`id`),
    KEY `idx_stock_interventions_articles_intervention` (`intervention_id`),
    CONSTRAINT `fk_stock_interventions_articles_intervention` FOREIGN KEY (`intervention_id`) REFERENCES `stock_interventions` (`id`),
    CONSTRAINT `fk_stock_interventions_articles_article` FOREIGN KEY (`article_id`) REFERENCES `stock_articles` (`id`),
    CONSTRAINT `fk_stock_interventions_articles_lieu` FOREIGN KEY (`lieu_id`) REFERENCES `stock_lieux` (`id`),
    CONSTRAINT `fk_stock_interventions_articles_mouvement` FOREIGN KEY (`mouvement_id`) REFERENCES `stock_mouvements_articles` (`id`),
    CONSTRAINT `fk_stock_interventions_articles_retrait` FOREIGN KEY (`mouvement_retrait_id`) REFERENCES `stock_mouvements_articles` (`id`),
    CONSTRAINT `ck_stock_interventions_articles_quantite` CHECK (`quantite` > 0),
    CONSTRAINT `ck_stock_interventions_articles_retrait` CHECK ((`retire_le` IS NULL) = (`mouvement_retrait_id` IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
