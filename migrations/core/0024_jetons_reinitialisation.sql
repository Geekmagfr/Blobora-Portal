-- core/0024 — Mot de passe oublié : liens à usage unique envoyés par courriel (CORE-43, ADR 0044,
-- docs/specifications/mot-de-passe-oublie.md §7).
--
-- jetons_reinitialisation : seule l'empreinte SHA-256 du jeton est conservée, jamais le jeton.
-- Un seul jeton actif par compte et par nature : en créer un annule les précédents. Usage unique par
-- UPDATE conditionnel (utilise_le). Les lignes de plus de 30 jours sont effacées par la tâche
-- planifiée core.jetons.purger, adresse IP comprise (donnée personnelle, PRIVACY.md).
-- La nature « invitation » est prévue pour CORE-44.

CREATE TABLE `jetons_reinitialisation` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `utilisateur_id` BIGINT UNSIGNED NOT NULL,
    `nature` ENUM('reinitialisation','invitation') NOT NULL,
    `jeton_hash` CHAR(64) NOT NULL,
    `cree_le` DATETIME NOT NULL,
    `expire_le` DATETIME NOT NULL,
    `utilise_le` DATETIME NULL,
    `annule_le` DATETIME NULL,
    `ip` VARBINARY(16) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_jetons_reinitialisation_hash` (`jeton_hash`),
    KEY `ix_jetons_reinitialisation_compte` (`utilisateur_id`, `nature`, `cree_le`),
    CONSTRAINT `fk_jetons_reinitialisation_utilisateur` FOREIGN KEY (`utilisateur_id`) REFERENCES `utilisateurs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Les demandes de lien sont comptées à part : elles ne bloquent jamais la connexion.
ALTER TABLE `tentatives_connexion`
    ADD COLUMN `nature` ENUM('connexion','reinitialisation') NOT NULL DEFAULT 'connexion' AFTER `reussie`,
    ADD KEY `ix_tentatives_nature_ip` (`nature`, `ip`, `le`);
