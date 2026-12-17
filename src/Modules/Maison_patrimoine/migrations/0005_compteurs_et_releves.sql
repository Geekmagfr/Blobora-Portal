-- maison_patrimoine/0005 — Compteurs, relevés et tableau de bord quotidien (MAI-09, SPECIFICATION.md §10.1).
-- Relevés au plus journaliers, tous conservés (décision d'Eric du 18/12/2026). Les consommations par
-- jour, l'autoconsommation et leur valeur en euros sont calculées (Domain/ConsommationJournaliere),
-- jamais enregistrées. Les volumes sont visibles de tous ; leur valeur en euros exige `finances`.

CREATE TABLE `maison_patrimoine_compteurs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code` CHAR(10) NOT NULL,
    `nom` VARCHAR(100) NOT NULL,
    `fluide` ENUM('electricite','gaz','eau','solaire_production','solaire_injection') NOT NULL,
    `unite` ENUM('kwh','m3') NOT NULL,
    -- index : valeur cumulée lue sur le compteur ; consommation : quantité du jour.
    `mode` ENUM('index','consommation') NOT NULL,
    -- Option du tarif qui valorise ce compteur (heures pleines ou creuses : électricité seulement).
    `option_tarifaire` ENUM('base','heures_pleines','heures_creuses') NOT NULL DEFAULT 'base',
    `actif` TINYINT(1) NOT NULL DEFAULT 1,
    `ordre` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `cree_par` BIGINT UNSIGNED NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_maison_patrimoine_compteurs_code` (`code`),
    KEY `ix_maison_patrimoine_compteurs_liste` (`actif`, `ordre`, `nom`),
    CONSTRAINT `fk_maison_patrimoine_compteurs_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `maison_patrimoine_releves` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `compteur_id` BIGINT UNSIGNED NOT NULL,
    `date_releve` DATE NOT NULL,
    `valeur` DECIMAL(15,3) NOT NULL,
    -- Index d'un nouveau compteur : la consommation depuis le relevé précédent est inconnue.
    `changement` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_par` BIGINT UNSIGNED NULL,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_maison_patrimoine_releves_jour` (`compteur_id`, `date_releve`),
    CONSTRAINT `fk_maison_patrimoine_releves_compteur` FOREIGN KEY (`compteur_id`) REFERENCES `maison_patrimoine_compteurs` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_maison_patrimoine_releves_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
