-- coffre_jouets/0001 — Module Coffre à jouets (JOU-02, modules/coffre_jouets/SPECIFICATION.md §3).
-- Les enfants viennent du référentiel commun (contrat du noyau EnfantsInterface, ADR 0056) :
-- un coffre garde l'identifiant de son enfant sans clé étrangère (le module ne lit jamais les
-- tables du module Famille). Références vers le noyau (tiers, listes, utilisateurs) par clé étrangère.
-- Photos, visuels et images de notice : table `photos` du noyau (types `coffre_jouets.jouet`,
-- `coffre_jouets.visuel`, `coffre_jouets.notice`).

CREATE TABLE `coffre_jouets_coffres` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nom` VARCHAR(80) NOT NULL,
    -- Enfant du référentiel commun ; NULL pour le coffre « Commun ».
    `enfant_id` BIGINT UNSIGNED NULL,
    `commun` TINYINT(1) NOT NULL DEFAULT 0,
    `couleur` CHAR(7) NOT NULL,
    `ordre` INT NOT NULL DEFAULT 0,
    `actif` TINYINT(1) NOT NULL DEFAULT 1,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `ix_coffre_jouets_coffres_enfant` (`enfant_id`, `actif`),
    KEY `ix_coffre_jouets_coffres_ordre` (`actif`, `ordre`, `nom`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Le coffre « Commun », créé à l'installation, ne s'archive pas.
INSERT INTO `coffre_jouets_coffres` (`nom`, `commun`, `couleur`, `ordre`) VALUES ('Commun', 1, '#4b5563', 0);

CREATE TABLE `coffre_jouets_jouets` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code` CHAR(10) NOT NULL,
    `nom` VARCHAR(150) NOT NULL,
    `coffre_id` BIGINT UNSIGNED NOT NULL,
    `coffre_initial_id` BIGINT UNSIGNED NOT NULL,
    `marque` VARCHAR(80) NULL,
    `modele` VARCHAR(80) NULL,
    `reference` VARCHAR(50) NULL,
    `annee` SMALLINT UNSIGNED NULL,
    `categorie_id` BIGINT UNSIGNED NULL,
    `etat_id` BIGINT UNSIGNED NULL,
    `mode_acquisition` VARCHAR(10) NULL,
    `achat_direct` TINYINT(1) NOT NULL DEFAULT 0,
    `occasion_id` BIGINT UNSIGNED NULL,
    `obtention_date` DATE NULL,
    -- Précision de la date d'obtention : jour, mois ou annee (la date porte alors le 1er du mois ou de l'année).
    `obtention_precision` VARCHAR(5) NULL,
    `prix_acquisition` DECIMAL(10,2) NULL,
    `prix_indicatif` DECIMAL(10,2) NULL,
    `valeur_actuelle` DECIMAL(10,2) NULL,
    `notice_url` VARCHAR(500) NULL,
    `notes` TEXT NULL,
    `a_completer` TINYINT(1) NOT NULL DEFAULT 1,
    -- Répartition entre proches saisie (sinon parts égales recalculées).
    `parts_saisies` TINYINT(1) NOT NULL DEFAULT 0,
    `sortie_type` VARCHAR(8) NULL,
    `sortie_date` DATE NULL,
    `sortie_motif_id` BIGINT UNSIGNED NULL,
    `sortie_tiers_id` BIGINT UNSIGNED NULL,
    `sortie_prix` DECIMAL(10,2) NULL,
    `sortie_commentaire` VARCHAR(500) NULL,
    -- « Proposer au public » (consultation publique minimale, JOU-05).
    `public` TINYINT(1) NOT NULL DEFAULT 0,
    -- Cache du statut calculé par le domaine (en_possession, prete, donne, vendu, archive).
    `statut_cache` VARCHAR(16) NOT NULL DEFAULT 'en_possession',
    `cree_par` BIGINT UNSIGNED NULL,
    `supprime_le` DATETIME NULL DEFAULT NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_coffre_jouets_jouets_code` (`code`),
    KEY `ix_coffre_jouets_jouets_liste` (`supprime_le`, `statut_cache`, `coffre_id`),
    KEY `ix_coffre_jouets_jouets_nom` (`nom`),
    CONSTRAINT `fk_coffre_jouets_jouets_coffre` FOREIGN KEY (`coffre_id`) REFERENCES `coffre_jouets_coffres` (`id`),
    CONSTRAINT `fk_coffre_jouets_jouets_coffre_initial` FOREIGN KEY (`coffre_initial_id`) REFERENCES `coffre_jouets_coffres` (`id`),
    CONSTRAINT `fk_coffre_jouets_jouets_categorie` FOREIGN KEY (`categorie_id`) REFERENCES `listes_valeurs` (`id`),
    CONSTRAINT `fk_coffre_jouets_jouets_etat` FOREIGN KEY (`etat_id`) REFERENCES `listes_valeurs` (`id`),
    CONSTRAINT `fk_coffre_jouets_jouets_occasion` FOREIGN KEY (`occasion_id`) REFERENCES `listes_valeurs` (`id`),
    CONSTRAINT `fk_coffre_jouets_jouets_motif` FOREIGN KEY (`sortie_motif_id`) REFERENCES `listes_valeurs` (`id`),
    CONSTRAINT `fk_coffre_jouets_jouets_sortie_tiers` FOREIGN KEY (`sortie_tiers_id`) REFERENCES `tiers` (`id`),
    CONSTRAINT `fk_coffre_jouets_jouets_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Proches qui ont offert un jouet, avec leur part du prix d'acquisition.
CREATE TABLE `coffre_jouets_proches` (
    `jouet_id` BIGINT UNSIGNED NOT NULL,
    `tiers_id` BIGINT UNSIGNED NOT NULL,
    `part` DECIMAL(10,2) NULL,
    `ordre` INT NOT NULL DEFAULT 0,
    PRIMARY KEY (`jouet_id`, `tiers_id`),
    KEY `ix_coffre_jouets_proches_tiers` (`tiers_id`),
    CONSTRAINT `fk_coffre_jouets_proches_jouet` FOREIGN KEY (`jouet_id`) REFERENCES `coffre_jouets_jouets` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_coffre_jouets_proches_tiers` FOREIGN KEY (`tiers_id`) REFERENCES `tiers` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `coffre_jouets_mouvements` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `jouet_id` BIGINT UNSIGNED NOT NULL,
    -- creation, transfert, pret, retour, sortie, annulation_sortie
    `type` VARCHAR(20) NOT NULL,
    `coffre_avant_id` BIGINT UNSIGNED NULL,
    `coffre_apres_id` BIGINT UNSIGNED NULL,
    `date` DATE NOT NULL,
    `auteur_id` BIGINT UNSIGNED NULL,
    `commentaire` VARCHAR(500) NULL,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `ix_coffre_jouets_mouvements_jouet` (`jouet_id`, `id`),
    CONSTRAINT `fk_coffre_jouets_mouvements_jouet` FOREIGN KEY (`jouet_id`) REFERENCES `coffre_jouets_jouets` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_coffre_jouets_mouvements_avant` FOREIGN KEY (`coffre_avant_id`) REFERENCES `coffre_jouets_coffres` (`id`),
    CONSTRAINT `fk_coffre_jouets_mouvements_apres` FOREIGN KEY (`coffre_apres_id`) REFERENCES `coffre_jouets_coffres` (`id`),
    CONSTRAINT `fk_coffre_jouets_mouvements_auteur` FOREIGN KEY (`auteur_id`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Prêts (écrans en JOU-05) : un seul prêt en cours par jouet, garanti par l'index unique
-- sur `en_cours` (1 pendant le prêt, NULL une fois rendu).
CREATE TABLE `coffre_jouets_prets` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `jouet_id` BIGINT UNSIGNED NOT NULL,
    `tiers_id` BIGINT UNSIGNED NOT NULL,
    `date_debut` DATE NOT NULL,
    `retour_prevu` DATE NOT NULL,
    `retour_le` DATE NULL,
    `etat_retour_id` BIGINT UNSIGNED NULL,
    `commentaire` VARCHAR(500) NULL,
    `en_cours` TINYINT(1) NULL DEFAULT 1,
    `dernier_rappel` DATE NULL,
    `auteur_id` BIGINT UNSIGNED NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_coffre_jouets_prets_en_cours` (`jouet_id`, `en_cours`),
    KEY `ix_coffre_jouets_prets_retard` (`en_cours`, `retour_prevu`),
    KEY `ix_coffre_jouets_prets_tiers` (`tiers_id`),
    CONSTRAINT `fk_coffre_jouets_prets_jouet` FOREIGN KEY (`jouet_id`) REFERENCES `coffre_jouets_jouets` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_coffre_jouets_prets_tiers` FOREIGN KEY (`tiers_id`) REFERENCES `tiers` (`id`),
    CONSTRAINT `fk_coffre_jouets_prets_etat` FOREIGN KEY (`etat_retour_id`) REFERENCES `listes_valeurs` (`id`),
    CONSTRAINT `fk_coffre_jouets_prets_auteur` FOREIGN KEY (`auteur_id`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Listes de valeurs du module, gérées par les gestionnaires dans Administration → Listes.
INSERT INTO `listes` (`code`, `libelle`, `aide`, `composant`, `ordre`) VALUES
    ('coffre_jouets.occasion', 'Occasions', 'Occasion à laquelle un jouet a été offert ou acheté.', 'coffre_jouets', 10),
    ('coffre_jouets.categorie', 'Catégories de jouets', NULL, 'coffre_jouets', 20),
    ('coffre_jouets.etat', 'États des jouets', 'État constaté d''un jouet ; mis à jour au retour d''un prêt.', 'coffre_jouets', 30),
    ('coffre_jouets.motif_sortie', 'Motifs de sortie', 'Pourquoi un jouet a quitté le coffre (donné, vendu ou archivé).', 'coffre_jouets', 40);

INSERT INTO `listes_valeurs` (`liste_id`, `code`, `libelle`, `ordre`)
SELECT l.id, v.code, v.libelle, v.ordre FROM `listes` l JOIN (
    SELECT 'anniversaire' AS code, 'Anniversaire' AS libelle, 10 AS ordre
    UNION ALL SELECT 'noel', 'Noël', 20
    UNION ALL SELECT 'paques', 'Pâques', 30
    UNION ALL SELECT 'recompense', 'Récompense', 40
    UNION ALL SELECT 'sans_occasion', 'Sans occasion', 50
) v WHERE l.code = 'coffre_jouets.occasion';

INSERT INTO `listes_valeurs` (`liste_id`, `code`, `libelle`, `ordre`)
SELECT l.id, v.code, v.libelle, v.ordre FROM `listes` l JOIN (
    SELECT 'construction' AS code, 'Construction' AS libelle, 10 AS ordre
    UNION ALL SELECT 'societe', 'Société', 20
    UNION ALL SELECT 'figurines', 'Figurines', 30
    UNION ALL SELECT 'eveil', 'Éveil', 40
    UNION ALL SELECT 'plein_air', 'Plein air', 50
    UNION ALL SELECT 'autre', 'Autre', 60
) v WHERE l.code = 'coffre_jouets.categorie';

INSERT INTO `listes_valeurs` (`liste_id`, `code`, `libelle`, `ordre`)
SELECT l.id, v.code, v.libelle, v.ordre FROM `listes` l JOIN (
    SELECT 'neuf' AS code, 'Neuf' AS libelle, 10 AS ordre
    UNION ALL SELECT 'tres_bon', 'Très bon état', 20
    UNION ALL SELECT 'complet', 'Complet', 30
    UNION ALL SELECT 'pieces_manquantes', 'Pièces manquantes', 40
    UNION ALL SELECT 'a_reparer', 'À réparer', 50
) v WHERE l.code = 'coffre_jouets.etat';

INSERT INTO `listes_valeurs` (`liste_id`, `code`, `libelle`, `ordre`)
SELECT l.id, v.code, v.libelle, v.ordre FROM `listes` l JOIN (
    SELECT 'casse' AS code, 'Cassé' AS libelle, 10 AS ordre
    UNION ALL SELECT 'perdu', 'Perdu', 20
    UNION ALL SELECT 'desinteret', 'Désintérêt', 30
    UNION ALL SELECT 'trop_petit', 'Trop petit', 40
    UNION ALL SELECT 'autre', 'Autre', 50
) v WHERE l.code = 'coffre_jouets.motif_sortie';
