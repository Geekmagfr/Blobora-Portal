-- maison_patrimoine/0006 — Sinistres et journal de la maison (MAI-05, SPECIFICATION.md §7).
-- Le suivi d'assurance (dossier, expertise, dépenses, indemnisations) n'est lu et écrit qu'avec
-- `finances` ; le reste à charge est calculé (Domain/BilanSinistre), jamais enregistré. Photos
-- dans la table `photos` du noyau (types maison_patrimoine.sinistre_constat, sinistre_remise,
-- journal_maison).

CREATE TABLE `maison_patrimoine_sinistres` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code` CHAR(10) NOT NULL,
    `type` ENUM('inondation','degat_des_eaux','incendie','tempete','grele','panne','autre') NOT NULL,
    `survenu_le` DATETIME NOT NULL,
    `circonstances` TEXT NOT NULL,
    `etat` ENUM('ouvert','declare','expertise','indemnise','clos') NOT NULL DEFAULT 'ouvert',
    -- Suivi d'assurance : `finances` seulement.
    `numero_dossier` VARCHAR(60) NULL,
    `expertise_le` DATE NULL,
    `expertise` TEXT NULL,
    `cree_par` BIGINT UNSIGNED NULL,
    `supprime_le` DATETIME NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_maison_patrimoine_sinistres_code` (`code`),
    KEY `ix_maison_patrimoine_sinistres_liste` (`supprime_le`, `survenu_le`),
    CONSTRAINT `fk_maison_patrimoine_sinistres_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `maison_patrimoine_sinistres_pieces` (
    `sinistre_id` BIGINT UNSIGNED NOT NULL,
    `piece_id` BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (`sinistre_id`, `piece_id`),
    KEY `ix_maison_patrimoine_sinistres_pieces_piece` (`piece_id`),
    CONSTRAINT `fk_maison_patrimoine_sp_sinistre` FOREIGN KEY (`sinistre_id`) REFERENCES `maison_patrimoine_sinistres` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_maison_patrimoine_sp_piece` FOREIGN KEY (`piece_id`) REFERENCES `maison_patrimoine_pieces` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `maison_patrimoine_sinistres_montants` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `sinistre_id` BIGINT UNSIGNED NOT NULL,
    -- depense : réparation à la charge du foyer ; indemnisation : versée par l'assurance.
    `nature` ENUM('depense','indemnisation') NOT NULL,
    `libelle` VARCHAR(150) NOT NULL,
    `montant` DECIMAL(12,2) NOT NULL,
    `date_montant` DATE NOT NULL,
    -- Indemnisation perçue (1) ou seulement annoncée (0) ; toujours 1 pour une dépense.
    `percue` TINYINT(1) NOT NULL DEFAULT 1,
    `cree_par` BIGINT UNSIGNED NULL,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `ix_maison_patrimoine_sinistres_montants` (`sinistre_id`, `date_montant`),
    CONSTRAINT `fk_maison_patrimoine_sm_sinistre` FOREIGN KEY (`sinistre_id`) REFERENCES `maison_patrimoine_sinistres` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_maison_patrimoine_sm_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Journal de la maison : mémoire familiale, distinct du journal technique du noyau.
CREATE TABLE `maison_patrimoine_journal` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code` CHAR(10) NOT NULL,
    `date_entree` DATE NOT NULL,
    `titre` VARCHAR(150) NOT NULL,
    `texte` TEXT NOT NULL,
    -- Auteur : lui seul modifie l'entrée ; il ou un gestionnaire la met à la corbeille.
    `cree_par` BIGINT UNSIGNED NULL,
    `supprime_le` DATETIME NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_maison_patrimoine_journal_code` (`code`),
    KEY `ix_maison_patrimoine_journal_liste` (`supprime_le`, `date_entree`),
    CONSTRAINT `fk_maison_patrimoine_journal_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
