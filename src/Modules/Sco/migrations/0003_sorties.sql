-- sco/0003 — Sorties scolaires et accompagnement (SCO-08, modules/sco/SPECIFICATION.md §9).
-- Une sortie appartient à l'inscription d'un enfant (décision d'Eric : un enfant par sortie)
-- et disparaît avec elle. Le coût est indicatif : aucun lien avec la Caisse.
-- Le statut d'accompagnement est propre à chaque parent ; seuls les parents rattachés à l'enfant le voient.

CREATE TABLE `sco_sorties` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code` CHAR(10) NOT NULL,
    `inscription_id` BIGINT UNSIGNED NOT NULL,
    `titre` VARCHAR(100) NOT NULL,
    `jour` DATE NOT NULL,
    `depart` TIME NULL,
    `retour` TIME NULL,
    `lieu` VARCHAR(200) NULL,
    `lien` VARCHAR(500) NULL,
    `materiel` VARCHAR(300) NULL,
    `cout` DECIMAL(8,2) NULL,
    `reponse_avant` DATE NULL,
    `commentaire` VARCHAR(500) NULL,
    `cree_par` BIGINT UNSIGNED NULL,
    `supprime_le` DATETIME NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_sco_sorties_code` (`code`),
    KEY `ix_sco_sorties_jour` (`jour`, `inscription_id`),
    CONSTRAINT `fk_sco_sorties_inscription` FOREIGN KEY (`inscription_id`) REFERENCES `sco_inscriptions` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_sco_sorties_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `sco_sorties_accompagnement` (
    `sortie_id` BIGINT UNSIGNED NOT NULL,
    `utilisateur_id` BIGINT UNSIGNED NOT NULL,
    -- disponible, confirme, indisponible
    `statut` VARCHAR(12) NOT NULL,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`sortie_id`, `utilisateur_id`),
    CONSTRAINT `fk_sco_sorties_acc_sortie` FOREIGN KEY (`sortie_id`) REFERENCES `sco_sorties` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_sco_sorties_acc_utilisateur` FOREIGN KEY (`utilisateur_id`) REFERENCES `utilisateurs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
