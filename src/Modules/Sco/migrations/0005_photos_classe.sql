-- sco/0005 — Photos de classe et identification (SCO-07, modules/sco/SPECIFICATION.md §8).
-- Décisions d'Eric du 21/12/2026 : une photo porte une ou plusieurs inscriptions d'une même année
-- (frères et sœurs dans la même classe) ; elle est visible d'un compte qui voit au moins un de ces enfants
-- et part quand plus aucune inscription ne la porte. Une photo « reste à identifier » tant qu'elle n'a aucun
-- repère ou qu'un repère n'a pas de nom. Les adultes de l'école qui ne sont pas des tiers (ATSEM, AESH…)
-- sont saisis en texte et masqués comme les camarades.
-- L'image est dans la table `photos` du noyau (entite_type 'sco.photo_classe'), servie par le module
-- selon la visibilité des enfants, jamais par /media/{uuid}.

CREATE TABLE `sco_photos_classe` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code` CHAR(10) NOT NULL,
    `annee_id` BIGINT UNSIGNED NOT NULL,
    `titre` VARCHAR(100) NOT NULL,
    `jour` DATE NULL,
    `cree_par` BIGINT UNSIGNED NULL,
    `supprime_le` DATETIME NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_sco_photos_classe_code` (`code`),
    KEY `ix_sco_photos_classe_annee` (`annee_id`),
    CONSTRAINT `fk_sco_photos_classe_annee` FOREIGN KEY (`annee_id`) REFERENCES `sco_annees` (`id`),
    CONSTRAINT `fk_sco_photos_classe_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `sco_photos_classe_inscriptions` (
    `photo_id` BIGINT UNSIGNED NOT NULL,
    `inscription_id` BIGINT UNSIGNED NOT NULL,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`photo_id`, `inscription_id`),
    KEY `ix_sco_photos_classe_inscriptions_inscription` (`inscription_id`),
    CONSTRAINT `fk_sco_pci_photo` FOREIGN KEY (`photo_id`) REFERENCES `sco_photos_classe` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_sco_pci_inscription` FOREIGN KEY (`inscription_id`) REFERENCES `sco_inscriptions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Repère sur un visage : position relative à l'image (0 à 1), indépendante de la taille d'affichage.
-- type NULL : repère posé, pas encore nommé. enfant : enfant du référentiel (enfant_id, sans clé étrangère) ;
-- enseignant : tiers ; camarade et adulte : prénom et nom en texte, sans coordonnées, supprimés avec la photo.
CREATE TABLE `sco_photos_classe_reperes` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `photo_id` BIGINT UNSIGNED NOT NULL,
    `x` DECIMAL(6,5) NOT NULL,
    `y` DECIMAL(6,5) NOT NULL,
    -- enfant, enseignant, camarade, adulte
    `type` VARCHAR(12) NULL,
    `enfant_id` BIGINT UNSIGNED NULL,
    `tiers_id` BIGINT UNSIGNED NULL,
    `prenom` VARCHAR(60) NULL,
    `nom` VARCHAR(60) NULL,
    -- adulte : atsem, aesh, autre
    `role` VARCHAR(10) NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `ix_sco_photos_classe_reperes_photo` (`photo_id`),
    CONSTRAINT `fk_sco_pcr_photo` FOREIGN KEY (`photo_id`) REFERENCES `sco_photos_classe` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_sco_pcr_tiers` FOREIGN KEY (`tiers_id`) REFERENCES `tiers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
