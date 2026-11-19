-- core/0002 — Comptes utilisateurs (DATABASE.md §12).
-- Créée en phase 2 pour l'administrateur de l'installation ; la connexion,
-- les sessions et la gestion des comptes arrivent en phase 3.

CREATE TABLE `utilisateurs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `identifiant` VARCHAR(50) NOT NULL,
    `email` VARCHAR(255) NULL,
    `nom_affiche` VARCHAR(100) NOT NULL,
    `mot_de_passe_hash` VARCHAR(255) NOT NULL,
    `role` ENUM('lecteur', 'benevole', 'gestionnaire', 'admin') NOT NULL DEFAULT 'lecteur',
    `actif` TINYINT(1) NOT NULL DEFAULT 1,
    `doit_changer_mdp` TINYINT(1) NOT NULL DEFAULT 0,
    `derniere_connexion_le` DATETIME NULL,
    `anonymise_le` DATETIME NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_utilisateurs_identifiant` (`identifiant`),
    UNIQUE KEY `uq_utilisateurs_email` (`email`),
    KEY `ix_utilisateurs_role_actif` (`role`, `actif`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `parametres`
    ADD CONSTRAINT `fk_parametres_modifie_par` FOREIGN KEY (`modifie_par`) REFERENCES `utilisateurs` (`id`) ON DELETE SET NULL;
