-- core/0015 — Auteurs de confiance des modules tiers (phase 43, docs/specifications/modules.md §4 et §10.2, ADR 0037).
-- Un module d'un autre auteur est « Vérifié » quand ses fichiers sont signés par une clé approuvée ici.
-- Une clé n'est jamais supprimée : on la retire (retire_le), et la ligne reste pour l'historique.

CREATE TABLE `modules_auteurs_confiance` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nom` VARCHAR(120) NOT NULL,
    `cle_publique` VARCHAR(64) NOT NULL COMMENT 'clé publique Ed25519, base64 (32 octets)',
    `empreinte` VARCHAR(40) NOT NULL COMMENT 'empreinte lisible, pour comparer à voix haute',
    `approuve_le` DATETIME NOT NULL,
    `approuve_par` BIGINT UNSIGNED NULL,
    `retire_le` DATETIME NULL,
    `retire_par` BIGINT UNSIGNED NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_modules_auteurs_cle` (`cle_publique`),
    CONSTRAINT `fk_modules_auteurs_approuve_par` FOREIGN KEY (`approuve_par`) REFERENCES `utilisateurs` (`id`),
    CONSTRAINT `fk_modules_auteurs_retire_par` FOREIGN KEY (`retire_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Version acceptée d'un module tiers : une nouvelle version demande une nouvelle acceptation.
ALTER TABLE `modules` ADD COLUMN `tiers_accepte_version` VARCHAR(20) NULL AFTER `tiers_accepte_par`;
