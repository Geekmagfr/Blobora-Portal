-- adherents/0001 — Tarifs et adhésions (phase 33, modules/adherents/SPECIFICATION.md §4).
-- Une adhésion couvre 12 mois glissants ; payée par un encaissement de la caisse
-- (nature « cotisation »), désigné par son numéro de pièce. Son annulation suit
-- celle de l'encaissement ; les adhésions suivantes sont alors recalculées.

CREATE TABLE `adherents_tarifs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `libelle` VARCHAR(100) NOT NULL,
    `montant_centimes` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 : montant à saisir',
    `actif` TINYINT(1) NOT NULL DEFAULT 1,
    `ordre` SMALLINT NOT NULL DEFAULT 0,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `modifie_le` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `ux_adherents_tarifs_libelle` (`libelle`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `adherents_adhesions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tiers_id` BIGINT UNSIGNED NOT NULL,
    `tarif_id` BIGINT UNSIGNED NOT NULL,
    `montant_centimes` INT UNSIGNED NOT NULL,
    `paye_le` DATE NOT NULL COMMENT 'date de l''encaissement',
    `debut` DATE NOT NULL COMMENT 'paye_le, ou lendemain de la fin de l''adhésion précédente si elle courait encore',
    `fin` DATE NOT NULL COMMENT 'debut + 12 mois - 1 jour',
    `encaissement_numero` VARCHAR(20) NULL COMMENT 'pièce de la caisse (ENC-AAAA-NNNN)',
    `cree_par` BIGINT UNSIGNED NOT NULL,
    `cree_le` DATETIME NOT NULL,
    `annule_le` DATETIME NULL,
    `motif_annulation` VARCHAR(500) NULL,
    PRIMARY KEY (`id`),
    KEY `ix_adherents_adhesions_tiers` (`tiers_id`, `annule_le`, `fin`),
    KEY `ix_adherents_adhesions_fin` (`fin`),
    CONSTRAINT `fk_adherents_adhesions_tiers` FOREIGN KEY (`tiers_id`) REFERENCES `tiers` (`id`),
    CONSTRAINT `fk_adherents_adhesions_tarif` FOREIGN KEY (`tarif_id`) REFERENCES `adherents_tarifs` (`id`),
    CONSTRAINT `fk_adherents_adhesions_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`),
    CONSTRAINT `ck_adherents_adhesions_dates` CHECK (`debut` >= `paye_le` AND `fin` > `debut`),
    CONSTRAINT `ck_adherents_adhesions_annulation` CHECK ((`annule_le` IS NULL) = (`motif_annulation` IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `adherents_tarifs` (`libelle`, `montant_centimes`, `modifie_le`) VALUES ('Adhésion individuelle', 0, UTC_TIMESTAMP());
