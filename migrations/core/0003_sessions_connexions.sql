-- core/0003 — Sessions persistantes et limitation des tentatives de connexion (phase 3).
--
-- Les sessions sont stockées en base (et non dans les fichiers de session PHP,
-- effacés par le serveur après ~24 min d'inactivité) : elles peuvent ainsi durer
-- autant que le réglage « session.duree » le permet, être fermées côté serveur à
-- la déconnexion, et toutes révoquées quand un compte est désactivé.
-- Le cookie contient un jeton aléatoire ; la base n'en garde que l'empreinte SHA-256.

CREATE TABLE `sessions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `jeton_hash` CHAR(64) NOT NULL,
    `utilisateur_id` BIGINT UNSIGNED NOT NULL,
    `jeton_csrf` CHAR(64) NOT NULL,
    `donnees` JSON NULL,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `derniere_activite_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `revoquee_le` DATETIME NULL,
    `agent` VARCHAR(255) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_sessions_jeton` (`jeton_hash`),
    KEY `ix_sessions_utilisateur` (`utilisateur_id`, `revoquee_le`),
    CONSTRAINT `fk_sessions_utilisateur` FOREIGN KEY (`utilisateur_id`) REFERENCES `utilisateurs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `tentatives_connexion` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `identifiant` VARCHAR(50) NOT NULL,
    `ip` VARBINARY(16) NOT NULL,
    `reussie` TINYINT(1) NOT NULL,
    `le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `ix_tentatives_identifiant` (`identifiant`, `le`),
    KEY `ix_tentatives_ip` (`ip`, `le`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `parametres` (`cle`, `valeur`) VALUES ('session.duree', '"illimitee"');
