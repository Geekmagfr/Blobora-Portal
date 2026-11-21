-- core/0009 — Fichiers orphelins (phase 21, SPECIFICATION.md §16, ARCHITECTURE.md §11).
-- Un orphelin est soit un fichier présent dans var/uploads sans ligne `fichiers`
-- (fichier_uuid NULL), soit une ligne `fichiers` que plus rien ne référence
-- (fichier_uuid renseigné ; chemin = son chemin). Il n'est supprimé qu'après un
-- délai de grâce de 7 jours, par un administrateur (décision du 21/11/2026).
CREATE TABLE `fichiers_orphelins` (
    `chemin` VARCHAR(255) NOT NULL COMMENT 'relatif à var/uploads',
    `fichier_uuid` CHAR(36) NULL,
    `taille_octets` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `detecte_le` DATETIME NOT NULL,
    `supprime_le` DATETIME NULL,
    PRIMARY KEY (`chemin`),
    KEY `ix_fichiers_orphelins_detecte` (`supprime_le`, `detecte_le`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
