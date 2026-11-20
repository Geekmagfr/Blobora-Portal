-- core/0004 — Journal des opérations, fichiers et photos, exécutions des tâches (phase 4).

-- Journal : ajout seul. L'application n'émet jamais d'UPDATE ni de DELETE sur
-- cette table (vérifié par un test). En production, ces droits peuvent être
-- retirés à l'utilisateur SQL (voir SECURITY.md §3).
-- L'auteur est référencé par son identifiant de compte, sans copie de son nom :
-- après anonymisation du compte, le journal n'affiche plus que
-- « Utilisateur supprimé #n » (RGPD, décision du 19/11/2026).
CREATE TABLE `journal` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `le` DATETIME(3) NOT NULL,
    `utilisateur_id` BIGINT UNSIGNED NULL,
    `entite_type` VARCHAR(40) NOT NULL,
    `entite_id` BIGINT UNSIGNED NULL,
    `entite_code` VARCHAR(100) NULL,
    `type_evenement` VARCHAR(50) NOT NULL,
    `champ` VARCHAR(100) NULL,
    `ancienne_valeur` TEXT NULL,
    `nouvelle_valeur` TEXT NULL,
    `commentaire` TEXT NULL,
    `contexte` JSON NULL,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `ix_journal_entite` (`entite_type`, `entite_id`, `le`),
    KEY `ix_journal_utilisateur` (`utilisateur_id`, `le`),
    KEY `ix_journal_type` (`type_evenement`, `le`),
    KEY `ix_journal_le` (`le`),
    CONSTRAINT `fk_journal_utilisateur` FOREIGN KEY (`utilisateur_id`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fichiers téléversés (images ré-encodées), stockés dans var/uploads/AAAA/MM/.
CREATE TABLE `fichiers` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `uuid` CHAR(36) NOT NULL,
    `chemin` VARCHAR(255) NOT NULL,
    `chemin_miniature` VARCHAR(255) NULL,
    `type_mime` VARCHAR(100) NOT NULL,
    `taille_octets` INT UNSIGNED NOT NULL,
    `largeur` SMALLINT UNSIGNED NULL,
    `hauteur` SMALLINT UNSIGNED NULL,
    `sha256` CHAR(64) NOT NULL,
    `nb_references` INT UNSIGNED NOT NULL DEFAULT 0,
    `public` TINYINT(1) NOT NULL DEFAULT 0,
    `televerse_par` BIGINT UNSIGNED NULL,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_fichiers_uuid` (`uuid`),
    KEY `ix_fichiers_sha256` (`sha256`),
    CONSTRAINT `fk_fichiers_televerse_par` FOREIGN KEY (`televerse_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Photos rattachées à une entité d'un module (lien polymorphe qualifié : « stock.objet »…).
CREATE TABLE `photos` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `fichier_id` BIGINT UNSIGNED NOT NULL,
    `entite_type` VARCHAR(40) NOT NULL,
    `entite_id` BIGINT UNSIGNED NOT NULL,
    `legende` VARCHAR(255) NULL,
    `ordre` INT NOT NULL DEFAULT 0,
    `principale` TINYINT(1) NOT NULL DEFAULT 0,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `ix_photos_entite` (`entite_type`, `entite_id`, `ordre`),
    CONSTRAINT `fk_photos_fichier` FOREIGN KEY (`fichier_id`) REFERENCES `fichiers` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Trace des tâches planifiées.
CREATE TABLE `taches_executions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nom` VARCHAR(100) NOT NULL,
    `declencheur` VARCHAR(20) NOT NULL,
    `debut_le` DATETIME NOT NULL,
    `fin_le` DATETIME NULL,
    `resultat` ENUM('ok', 'erreur') NULL,
    `rapport` TEXT NULL,
    PRIMARY KEY (`id`),
    KEY `ix_taches_nom` (`nom`, `debut_le`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `parametres` (`cle`, `valeur`) VALUES ('fichiers.taille_max_mo', '10'), ('images.largeur_max', '1600');
