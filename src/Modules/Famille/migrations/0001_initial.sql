-- famille/0001 — Module Famille (FAM-01, modules/famille/SPECIFICATION.md §3, ADR 0056).
-- Référentiel commun des enfants, fourni aux autres modules par le contrat du noyau
-- EnfantsInterface. Les autres modules gardent l'identifiant d'un enfant sans clé
-- étrangère (ils ne lisent jamais ces tables) ; références vers le noyau par clé étrangère.

CREATE TABLE `famille_enfants` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `prenom` VARCHAR(60) NOT NULL,
    `date_naissance` DATE NULL,
    `couleur` CHAR(7) NOT NULL,
    `ordre` INT NOT NULL DEFAULT 0,
    `actif` TINYINT(1) NOT NULL DEFAULT 1,
    -- Compte que l'enfant utilise lui-même : un au plus par enfant, un enfant au plus par compte.
    `compte_id` BIGINT UNSIGNED NULL,
    `cree_par` BIGINT UNSIGNED NULL,
    `supprime_le` DATETIME NULL DEFAULT NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_famille_enfants_compte` (`compte_id`),
    KEY `ix_famille_enfants_liste` (`supprime_le`, `actif`, `ordre`, `prenom`),
    CONSTRAINT `fk_famille_enfants_compte` FOREIGN KEY (`compte_id`) REFERENCES `utilisateurs` (`id`),
    CONSTRAINT `fk_famille_enfants_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Comptes rattachés à un enfant (parents, beaux-parents, grands-parents) : 0 à n par enfant.
CREATE TABLE `famille_rattachements` (
    `enfant_id` BIGINT UNSIGNED NOT NULL,
    `utilisateur_id` BIGINT UNSIGNED NOT NULL,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`enfant_id`, `utilisateur_id`),
    KEY `ix_famille_rattachements_utilisateur` (`utilisateur_id`),
    CONSTRAINT `fk_famille_rattachements_enfant` FOREIGN KEY (`enfant_id`) REFERENCES `famille_enfants` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_famille_rattachements_utilisateur` FOREIGN KEY (`utilisateur_id`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
