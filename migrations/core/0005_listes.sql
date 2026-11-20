-- core/0005 — Listes de valeurs administrables (phase 5).
-- Une liste appartient à un composant (« core », « stock »…) et porte un code
-- qualifié par ce composant (« core.qualite_tiers », « stock.etat »). Les modules
-- y référencent une valeur par clé étrangère ; le noyau ne connaît pas ces
-- références : chaque module les déclare (Module::referencesListes) pour que la
-- suppression et la fusion d'une valeur restent sûres.
CREATE TABLE `listes` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code` VARCHAR(60) NOT NULL,
    `libelle` VARCHAR(100) NOT NULL,
    `aide` VARCHAR(255) NULL,
    `composant` VARCHAR(30) NOT NULL,
    `systeme` TINYINT(1) NOT NULL DEFAULT 1,
    `ordre` INT NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_listes_code` (`code`),
    KEY `ix_listes_composant` (`composant`, `ordre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `listes_valeurs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `liste_id` BIGINT UNSIGNED NOT NULL,
    `code` VARCHAR(50) NOT NULL,
    `libelle` VARCHAR(100) NOT NULL,
    `couleur` CHAR(7) NULL,
    `ordre` INT NOT NULL DEFAULT 0,
    `actif` TINYINT(1) NOT NULL DEFAULT 1,
    `systeme` TINYINT(1) NOT NULL DEFAULT 0,
    `fusionne_dans_id` BIGINT UNSIGNED NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_listes_valeurs_code` (`liste_id`, `code`),
    KEY `ix_listes_valeurs_ordre` (`liste_id`, `ordre`),
    CONSTRAINT `fk_listes_valeurs_liste` FOREIGN KEY (`liste_id`) REFERENCES `listes` (`id`),
    CONSTRAINT `fk_listes_valeurs_fusion` FOREIGN KEY (`fusionne_dans_id`) REFERENCES `listes_valeurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Qualités des tiers (SPECIFICATION.md §8), utilisées à partir de la phase 8.
INSERT INTO `listes` (`code`, `libelle`, `aide`, `composant`, `ordre`) VALUES
    ('core.qualite_tiers', 'Qualités des tiers', 'Rôles d''une personne ou d''une organisation auprès de l''association (plusieurs possibles).', 'core', 10);

INSERT INTO `listes_valeurs` (`liste_id`, `code`, `libelle`, `ordre`)
SELECT l.id, v.code, v.libelle, v.ordre
FROM `listes` l
JOIN (
    SELECT 'adherent' AS code, 'Adhérent' AS libelle, 10 AS ordre
    UNION ALL SELECT 'benevole', 'Bénévole', 20
    UNION ALL SELECT 'donateur', 'Donateur', 30
    UNION ALL SELECT 'emprunteur', 'Emprunteur', 40
    UNION ALL SELECT 'acquereur', 'Acquéreur', 50
    UNION ALL SELECT 'partenaire', 'Partenaire', 60
    UNION ALL SELECT 'fournisseur', 'Fournisseur', 70
) v
WHERE l.code = 'core.qualite_tiers';
