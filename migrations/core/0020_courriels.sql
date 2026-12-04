-- core/0020 — Boîte d'envoi des courriels (phase 54, SPECIFICATION.md §17.4, ADR 0042).
-- Un module programme un courriel dans la transaction de son écriture métier ; le
-- noyau l'envoie juste après la réponse, puis la tâche planifiée réessaie pendant
-- 24 heures. Les lignes envoyées ou abandonnées sont effacées après 30 jours :
-- elles contiennent l'adresse et le texte du message (PRIVACY.md).

CREATE TABLE `courriels_sortants` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `origine` VARCHAR(100) NOT NULL COMMENT 'code préfixé du composant (vetement.demande.nouvelle…)',
    `destinataire` VARCHAR(190) NOT NULL,
    `sujet` VARCHAR(200) NOT NULL,
    `corps` TEXT NOT NULL COMMENT 'texte brut, jamais de secret',
    `statut` ENUM('attente','envoye','abandonne') NOT NULL DEFAULT 'attente',
    `tentatives` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `prochain_essai` DATETIME NOT NULL,
    `derniere_erreur` VARCHAR(255) NULL,
    `cree_le` DATETIME NOT NULL,
    `envoye_le` DATETIME NULL,
    PRIMARY KEY (`id`),
    KEY `ix_courriels_sortants_attente` (`statut`, `prochain_essai`),
    KEY `ix_courriels_sortants_cree` (`cree_le`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
