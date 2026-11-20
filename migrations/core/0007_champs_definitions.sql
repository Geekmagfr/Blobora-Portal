-- core/0007 — Définitions des champs personnalisés (phase 14, SPECIFICATION.md §7.1).
-- Une définition vise une « cible » déclarée par un module (« stock.objet »,
-- « stock.article ») ; les valeurs vivent dans la colonne JSON `champs_perso` de
-- la table du module, sous la clé `code`. Le noyau ne lit jamais ces tables : il
-- interroge la cible (nombre de valeurs, index des champs filtrables).
--
-- `famille_id` / `categorie_id` restreignent le champ à une partie de la cible ;
-- ils désignent des lignes du module propriétaire de la cible, d'où l'absence de
-- clé étrangère (le noyau ne référence jamais une table de module, ADR 0018) :
-- la cible valide la portée à l'enregistrement.
--
-- Champs système (`systeme = 1`) : champs fixes de la fiche, déclarés ici pour
-- leur visibilité publique ; ni supprimables, ni retypables.
CREATE TABLE `champs_definitions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `cible` VARCHAR(40) NOT NULL,
    `famille_id` BIGINT UNSIGNED NULL,
    `categorie_id` BIGINT UNSIGNED NULL,
    `code` VARCHAR(40) NOT NULL,
    `libelle` VARCHAR(100) NOT NULL,
    `aide` VARCHAR(255) NULL,
    `type` ENUM('texte','texte_long','nombre','montant','date','datetime','booleen','liste','multi','tiers','lieu','url') NOT NULL,
    `options` JSON NULL,
    `obligatoire` TINYINT(1) NOT NULL DEFAULT 0,
    `filtrable` TINYINT(1) NOT NULL DEFAULT 0,
    `public` TINYINT(1) NOT NULL DEFAULT 0,
    `ordre` INT NOT NULL DEFAULT 0,
    `actif` TINYINT(1) NOT NULL DEFAULT 1,
    `systeme` TINYINT(1) NOT NULL DEFAULT 0,
    `nb_valeurs_cache` INT UNSIGNED NOT NULL DEFAULT 0,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_champs_definitions_code` (`cible`, `code`),
    KEY `ix_champs_definitions_ordre` (`cible`, `ordre`),
    CONSTRAINT `ck_champs_definitions_code` CHECK (`code` REGEXP '^[a-z][a-z0-9_]*$'),
    CONSTRAINT `ck_champs_definitions_portee` CHECK (`categorie_id` IS NULL OR `famille_id` IS NOT NULL),
    CONSTRAINT `ck_champs_definitions_filtrable` CHECK (`filtrable` = 0 OR `type` IN ('nombre','montant','date','booleen','liste'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
