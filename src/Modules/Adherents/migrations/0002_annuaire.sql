-- adherents/0002 — Annuaire des membres (phase 34, modules/adherents/SPECIFICATION.md §5).
-- Une ligne = l'accord d'une personne pour figurer dans l'annuaire, et ce qu'elle
-- choisit d'y montrer. Retirer l'accord supprime la ligne et la photo d'annuaire
-- (table `photos` du noyau, entite_type = 'adherents.annuaire').

CREATE TABLE `adherents_annuaire` (
    `tiers_id` BIGINT UNSIGNED NOT NULL,
    `accord_le` DATE NOT NULL,
    `accord_par` ENUM('soi','gestionnaire') NOT NULL COMMENT 'la personne elle-même, ou un gestionnaire qui a recueilli l''accord',
    `accord_moyen` VARCHAR(100) NULL COMMENT 'gestionnaire : formulaire papier, oral devant témoin…',
    `saisi_par` BIGINT UNSIGNED NOT NULL,
    `texte` VARCHAR(140) NULL COMMENT 'ce que je fais dans l''association',
    `nom_abrege` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'nom réduit à l''initiale',
    `montrer_groupes` TINYINT(1) NOT NULL DEFAULT 1,
    `montrer_email` TINYINT(1) NOT NULL DEFAULT 0,
    `montrer_telephone` TINYINT(1) NOT NULL DEFAULT 0,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `modifie_le` DATETIME NOT NULL,
    PRIMARY KEY (`tiers_id`),
    CONSTRAINT `fk_adherents_annuaire_tiers` FOREIGN KEY (`tiers_id`) REFERENCES `tiers` (`id`),
    CONSTRAINT `fk_adherents_annuaire_saisi_par` FOREIGN KEY (`saisi_par`) REFERENCES `utilisateurs` (`id`),
    CONSTRAINT `ck_adherents_annuaire_moyen` CHECK (`accord_par` = 'soi' OR `accord_moyen` IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
