-- stock/0012 — Inventaire d'un lieu (phase 17, SPECIFICATION.md §12.3).
-- À l'ouverture, l'inventaire fige la liste des objets attendus dans le lieu
-- (hors objets prêtés, sortis ou dans la corbeille) et les quantités d'articles
-- du lieu. Les bénévoles pointent (scan ou bouton) et comptent ; un gestionnaire
-- clôt en décidant du sort des écarts (décisions du 20/11/2026).
-- Un seul inventaire en cours par lieu : `lieu_en_cours_id` (= lieu_id tant que
-- l'inventaire est en cours, sinon NULL) porte un index UNIQUE.

CREATE TABLE `stock_inventaires` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `lieu_id` BIGINT UNSIGNED NOT NULL,
    `lieu_en_cours_id` BIGINT UNSIGNED NULL,
    `statut` ENUM('en_cours','clos','annule') NOT NULL DEFAULT 'en_cours',
    `commentaire` TEXT NULL,
    `ouvert_par` BIGINT UNSIGNED NOT NULL,
    `ouvert_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `clos_par` BIGINT UNSIGNED NULL,
    `clos_le` DATETIME NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_stock_inventaires_en_cours` (`lieu_en_cours_id`),
    KEY `ix_stock_inventaires_lieu` (`lieu_id`, `ouvert_le`),
    CONSTRAINT `fk_stock_inventaires_lieu` FOREIGN KEY (`lieu_id`) REFERENCES `stock_lieux` (`id`),
    CONSTRAINT `fk_stock_inventaires_ouvert_par` FOREIGN KEY (`ouvert_par`) REFERENCES `utilisateurs` (`id`),
    CONSTRAINT `fk_stock_inventaires_clos_par` FOREIGN KEY (`clos_par`) REFERENCES `utilisateurs` (`id`),
    CONSTRAINT `ck_stock_inventaires_en_cours` CHECK ((`statut` = 'en_cours' AND `lieu_en_cours_id` = `lieu_id`) OR (`statut` <> 'en_cours' AND `lieu_en_cours_id` IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- attendu = 1 : dans le lieu à l'ouverture ; 0 : trouvé là sans y être attendu.
-- decision (à la clôture) : perdu (sortie « Perdu ou volé »), deplace (vers lieu_destination_id),
-- ramene (objet trouvé ici, rangé dans ce lieu), laisse (rien).
CREATE TABLE `stock_inventaires_objets` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `inventaire_id` BIGINT UNSIGNED NOT NULL,
    `objet_id` BIGINT UNSIGNED NOT NULL,
    `attendu` TINYINT(1) NOT NULL,
    `trouve_le` DATETIME NULL,
    `trouve_par` BIGINT UNSIGNED NULL,
    `decision` ENUM('perdu','deplace','ramene','laisse') NULL,
    `lieu_destination_id` BIGINT UNSIGNED NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_stock_inventaires_objets` (`inventaire_id`, `objet_id`),
    KEY `ix_stock_inventaires_objets_objet` (`objet_id`),
    CONSTRAINT `fk_stock_inventaires_objets_inventaire` FOREIGN KEY (`inventaire_id`) REFERENCES `stock_inventaires` (`id`),
    CONSTRAINT `fk_stock_inventaires_objets_objet` FOREIGN KEY (`objet_id`) REFERENCES `stock_objets` (`id`),
    CONSTRAINT `fk_stock_inventaires_objets_trouve_par` FOREIGN KEY (`trouve_par`) REFERENCES `utilisateurs` (`id`),
    CONSTRAINT `fk_stock_inventaires_objets_destination` FOREIGN KEY (`lieu_destination_id`) REFERENCES `stock_lieux` (`id`),
    CONSTRAINT `ck_stock_inventaires_objets_trouve` CHECK (`attendu` = 1 OR `trouve_le` IS NOT NULL),
    CONSTRAINT `ck_stock_inventaires_objets_deplace` CHECK ((`decision` = 'deplace') = (`lieu_destination_id` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Quantités en centièmes, comme stock_articles_quantites : attendue à l'ouverture, comptée par les bénévoles.
CREATE TABLE `stock_inventaires_articles` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `inventaire_id` BIGINT UNSIGNED NOT NULL,
    `article_id` BIGINT UNSIGNED NOT NULL,
    `quantite_attendue` DECIMAL(12,2) NOT NULL,
    `quantite_comptee` DECIMAL(12,2) NULL,
    `compte_par` BIGINT UNSIGNED NULL,
    `compte_le` DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_stock_inventaires_articles` (`inventaire_id`, `article_id`),
    CONSTRAINT `fk_stock_inventaires_articles_inventaire` FOREIGN KEY (`inventaire_id`) REFERENCES `stock_inventaires` (`id`),
    CONSTRAINT `fk_stock_inventaires_articles_article` FOREIGN KEY (`article_id`) REFERENCES `stock_articles` (`id`),
    CONSTRAINT `fk_stock_inventaires_articles_compte_par` FOREIGN KEY (`compte_par`) REFERENCES `utilisateurs` (`id`),
    CONSTRAINT `ck_stock_inventaires_articles_comptee` CHECK (`quantite_comptee` IS NULL OR `quantite_comptee` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
