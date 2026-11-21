-- core/0011 — Groupes et fin d'accès aux applications connectées (phase 25,
-- SPECIFICATION.md §17.1 et §17.2).

CREATE TABLE `groupes` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nom` VARCHAR(80) NOT NULL,
    `description` VARCHAR(255) NULL,
    `actif` TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'archivé = 0 : plus transmis, membres conservés',
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL,
    `modifie_le` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `ux_groupes_nom` (`nom`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `groupes_membres` (
    `groupe_id` BIGINT UNSIGNED NOT NULL,
    `utilisateur_id` BIGINT UNSIGNED NOT NULL,
    `ajoute_le` DATETIME NOT NULL,
    PRIMARY KEY (`groupe_id`, `utilisateur_id`),
    KEY `ix_groupes_membres_utilisateur` (`utilisateur_id`),
    CONSTRAINT `fk_groupes_membres_groupe` FOREIGN KEY (`groupe_id`) REFERENCES `groupes` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_groupes_membres_utilisateur` FOREIGN KEY (`utilisateur_id`) REFERENCES `utilisateurs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Adresse de déconnexion « back-channel » de l'application (Nextcloud : …/apps/user_oidc/backchannel-logout/<identifiant>).
ALTER TABLE `applications_connectees`
    ADD COLUMN `adresse_deconnexion` VARCHAR(500) NULL AFTER `adresses_retour`;

-- Comptes qui se sont déjà connectés à chaque application : à qui envoyer la déconnexion.
CREATE TABLE `applications_comptes` (
    `application_id` BIGINT UNSIGNED NOT NULL,
    `utilisateur_id` BIGINT UNSIGNED NOT NULL,
    `premiere_connexion` DATETIME NOT NULL,
    `derniere_connexion` DATETIME NOT NULL,
    PRIMARY KEY (`application_id`, `utilisateur_id`),
    KEY `ix_applications_comptes_utilisateur` (`utilisateur_id`),
    CONSTRAINT `fk_applications_comptes_application` FOREIGN KEY (`application_id`) REFERENCES `applications_connectees` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_applications_comptes_utilisateur` FOREIGN KEY (`utilisateur_id`) REFERENCES `utilisateurs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
