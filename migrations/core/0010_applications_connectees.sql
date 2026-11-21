-- core/0010 — Fournisseur d'identité OpenID Connect (phase 24, SPECIFICATION.md §17.1, ADR 0023).
-- Applications connectées (Nextcloud…), codes d'autorisation et jetons d'accès
-- délivrés par league/oauth2-server, clés de signature des jetons.

CREATE TABLE `applications_connectees` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nom` VARCHAR(100) NOT NULL,
    `client_id` CHAR(32) NOT NULL COMMENT 'identifiant public, aléatoire',
    `secret_hash` VARCHAR(255) NOT NULL COMMENT 'password_hash du secret, montré une seule fois',
    `adresses_retour` TEXT NOT NULL COMMENT 'JSON : liste des adresses de retour autorisées, comparées à l''identique',
    `role_minimal` ENUM('lecteur','benevole','gestionnaire','admin') NOT NULL DEFAULT 'benevole',
    `active` TINYINT(1) NOT NULL DEFAULT 1,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL,
    `modifie_le` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `ux_applications_client` (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `oidc_codes` (
    `identifiant` CHAR(80) NOT NULL,
    `application_id` BIGINT UNSIGNED NOT NULL,
    `utilisateur_id` BIGINT UNSIGNED NOT NULL,
    `nonce` VARCHAR(255) NULL,
    `expire_le` DATETIME NOT NULL,
    `revoque` TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`identifiant`),
    KEY `ix_oidc_codes_expire` (`expire_le`),
    CONSTRAINT `fk_oidc_codes_application` FOREIGN KEY (`application_id`) REFERENCES `applications_connectees` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_oidc_codes_utilisateur` FOREIGN KEY (`utilisateur_id`) REFERENCES `utilisateurs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `oidc_jetons` (
    `identifiant` CHAR(80) NOT NULL,
    `application_id` BIGINT UNSIGNED NOT NULL,
    `utilisateur_id` BIGINT UNSIGNED NOT NULL,
    `expire_le` DATETIME NOT NULL,
    `revoque` TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`identifiant`),
    KEY `ix_oidc_jetons_utilisateur` (`utilisateur_id`, `revoque`),
    KEY `ix_oidc_jetons_expire` (`expire_le`),
    CONSTRAINT `fk_oidc_jetons_application` FOREIGN KEY (`application_id`) REFERENCES `applications_connectees` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_oidc_jetons_utilisateur` FOREIGN KEY (`utilisateur_id`) REFERENCES `utilisateurs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `oidc_cles` (
    `kid` CHAR(16) NOT NULL,
    `cle_publique` TEXT NOT NULL COMMENT 'PEM',
    `cle_privee` TEXT NOT NULL COMMENT 'PEM chiffré (AES-256-GCM, clé dérivée de app.cle)',
    `cree_le` DATETIME NOT NULL,
    `retiree_le` DATETIME NULL COMMENT 'ne signe plus ; reste publiée tant que des jetons peuvent l''utiliser',
    PRIMARY KEY (`kid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
