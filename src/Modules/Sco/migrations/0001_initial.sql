-- sco/0001 — Module Vie scolaire (SCO-02, modules/sco/SPECIFICATION.md §3, §4).
-- Années scolaires, inscriptions des enfants, emploi du temps, devoirs, fournitures
-- ponctuelles, signalements, accès des enfants et rappels de la veille.
-- Les enfants viennent du référentiel commun (contrat EnfantsInterface, ADR 0056) :
-- `enfant_id` n'a pas de clé étrangère, la table appartient à un autre composant.

CREATE TABLE `sco_annees` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `libelle` VARCHAR(20) NOT NULL,
    `debut` DATE NOT NULL,
    `fin` DATE NOT NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `ix_sco_annees_dates` (`debut`, `fin`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Au plus une inscription hors corbeille par enfant et par année (vérifié par le service).
CREATE TABLE `sco_inscriptions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code` CHAR(10) NOT NULL,
    `enfant_id` BIGINT UNSIGNED NOT NULL,
    `annee_id` BIGINT UNSIGNED NOT NULL,
    `niveau_id` BIGINT UNSIGNED NOT NULL,
    `classe` VARCHAR(40) NULL,
    `etablissement_id` BIGINT UNSIGNED NULL,
    `enseignant_id` BIGINT UNSIGNED NULL,
    -- Semaines A et B : la parité d'une date se calcule à partir du lundi `semaine_a`.
    `alternance` TINYINT(1) NOT NULL DEFAULT 0,
    `semaine_a` DATE NULL,
    `cree_par` BIGINT UNSIGNED NULL,
    `supprime_le` DATETIME NULL DEFAULT NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_sco_inscriptions_code` (`code`),
    KEY `ix_sco_inscriptions_enfant` (`enfant_id`, `annee_id`, `supprime_le`),
    KEY `ix_sco_inscriptions_annee` (`annee_id`),
    CONSTRAINT `fk_sco_inscriptions_annee` FOREIGN KEY (`annee_id`) REFERENCES `sco_annees` (`id`),
    CONSTRAINT `fk_sco_inscriptions_niveau` FOREIGN KEY (`niveau_id`) REFERENCES `listes_valeurs` (`id`),
    CONSTRAINT `fk_sco_inscriptions_etablissement` FOREIGN KEY (`etablissement_id`) REFERENCES `tiers` (`id`),
    CONSTRAINT `fk_sco_inscriptions_enseignant` FOREIGN KEY (`enseignant_id`) REFERENCES `tiers` (`id`),
    CONSTRAINT `fk_sco_inscriptions_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Créneau de la semaine type. Jour : 1 = lundi … 6 = samedi. Semaine : toutes, A ou B.
CREATE TABLE `sco_creneaux` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `inscription_id` BIGINT UNSIGNED NOT NULL,
    `jour` TINYINT UNSIGNED NOT NULL,
    `debut` TIME NOT NULL,
    `fin` TIME NOT NULL,
    `matiere_id` BIGINT UNSIGNED NOT NULL,
    `salle` VARCHAR(40) NULL,
    `enseignant_id` BIGINT UNSIGNED NULL,
    `semaine` VARCHAR(6) NOT NULL DEFAULT 'toutes',
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `ix_sco_creneaux_inscription` (`inscription_id`, `jour`, `debut`),
    CONSTRAINT `fk_sco_creneaux_inscription` FOREIGN KEY (`inscription_id`) REFERENCES `sco_inscriptions` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_sco_creneaux_matiere` FOREIGN KEY (`matiere_id`) REFERENCES `listes_valeurs` (`id`),
    CONSTRAINT `fk_sco_creneaux_enseignant` FOREIGN KEY (`enseignant_id`) REFERENCES `tiers` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `sco_devoirs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `inscription_id` BIGINT UNSIGNED NOT NULL,
    `matiere_id` BIGINT UNSIGNED NULL,
    `consigne` VARCHAR(500) NOT NULL,
    `echeance` DATE NOT NULL,
    `fait_le` DATETIME NULL,
    `fait_par` BIGINT UNSIGNED NULL,
    `cree_par` BIGINT UNSIGNED NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `ix_sco_devoirs_echeance` (`inscription_id`, `echeance`),
    CONSTRAINT `fk_sco_devoirs_inscription` FOREIGN KEY (`inscription_id`) REFERENCES `sco_inscriptions` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_sco_devoirs_matiere` FOREIGN KEY (`matiere_id`) REFERENCES `listes_valeurs` (`id`),
    CONSTRAINT `fk_sco_devoirs_fait_par` FOREIGN KEY (`fait_par`) REFERENCES `utilisateurs` (`id`),
    CONSTRAINT `fk_sco_devoirs_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fourniture ponctuelle à apporter un jour donné : valeur de la liste ou libellé libre.
CREATE TABLE `sco_fournitures` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `inscription_id` BIGINT UNSIGNED NOT NULL,
    `jour` DATE NOT NULL,
    `fourniture_id` BIGINT UNSIGNED NULL,
    `libelle` VARCHAR(100) NULL,
    `commentaire` VARCHAR(200) NULL,
    `cree_par` BIGINT UNSIGNED NULL,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `ix_sco_fournitures_jour` (`jour`, `inscription_id`),
    CONSTRAINT `fk_sco_fournitures_inscription` FOREIGN KEY (`inscription_id`) REFERENCES `sco_inscriptions` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_sco_fournitures_valeur` FOREIGN KEY (`fourniture_id`) REFERENCES `listes_valeurs` (`id`),
    CONSTRAINT `fk_sco_fournitures_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Professeur absent, cours annulé, cours déplacé ou pas de cours. Les heures effectives
-- de la journée sont calculées (Domain/JourneeScolaire), jamais enregistrées.
CREATE TABLE `sco_signalements` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `inscription_id` BIGINT UNSIGNED NOT NULL,
    `jour` DATE NOT NULL,
    -- absent, annule, deplace, pas_de_cours
    `type` VARCHAR(12) NOT NULL,
    `debut` TIME NULL,
    `fin` TIME NULL,
    `arrivee` TIME NULL,
    `sortie` TIME NULL,
    `commentaire` VARCHAR(300) NULL,
    `cree_par` BIGINT UNSIGNED NULL,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `ix_sco_signalements_jour` (`jour`, `inscription_id`),
    CONSTRAINT `fk_sco_signalements_inscription` FOREIGN KEY (`inscription_id`) REFERENCES `sco_inscriptions` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_sco_signalements_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ce qu'un compte Lecteur voit de cet enfant au-delà de `sco.consulter` (SPECIFICATION §3.3).
-- Absence de ligne = tout fermé.
CREATE TABLE `sco_acces_enfants` (
    `enfant_id` BIGINT UNSIGNED NOT NULL,
    `liens` TINYINT(1) NOT NULL DEFAULT 0,
    `documents` TINYINT(1) NOT NULL DEFAULT 0,
    `notes` TINYINT(1) NOT NULL DEFAULT 0,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`enfant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Comptes qui ont coupé le rappel de la veille.
CREATE TABLE `sco_rappels_coupes` (
    `utilisateur_id` BIGINT UNSIGNED NOT NULL,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`utilisateur_id`),
    CONSTRAINT `fk_sco_rappels_coupes_utilisateur` FOREIGN KEY (`utilisateur_id`) REFERENCES `utilisateurs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Rappels déjà préparés : jamais deux fois le même jour pour le même compte (Domain/RappelVeille).
CREATE TABLE `sco_rappels_envoyes` (
    `jour` DATE NOT NULL,
    `utilisateur_id` BIGINT UNSIGNED NOT NULL,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`jour`, `utilisateur_id`),
    CONSTRAINT `fk_sco_rappels_envoyes_utilisateur` FOREIGN KEY (`utilisateur_id`) REFERENCES `utilisateurs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Listes de valeurs du module, gérées dans Administration → Listes.
INSERT INTO `listes` (`code`, `libelle`, `aide`, `composant`, `ordre`) VALUES
    ('sco.niveaux', 'Niveaux scolaires', 'Niveaux proposés à l''inscription d''un enfant, dans l''ordre de la scolarité.', 'sco', 10),
    ('sco.matieres', 'Matières', 'Matières de l''emploi du temps et des devoirs ; la couleur sert dans la grille.', 'sco', 20),
    ('sco.fournitures', 'Fournitures ponctuelles', 'Matériel à apporter un jour précis, rappelé la veille.', 'sco', 30);

INSERT INTO `listes_valeurs` (`liste_id`, `code`, `libelle`, `ordre`)
SELECT l.id, v.code, v.libelle, v.ordre FROM `listes` l JOIN (
    SELECT 'tps' AS code, 'Toute petite section' AS libelle, 10 AS ordre
    UNION ALL SELECT 'ps', 'Petite section', 20
    UNION ALL SELECT 'ms', 'Moyenne section', 30
    UNION ALL SELECT 'gs', 'Grande section', 40
    UNION ALL SELECT 'cp', 'CP', 50
    UNION ALL SELECT 'ce1', 'CE1', 60
    UNION ALL SELECT 'ce2', 'CE2', 70
    UNION ALL SELECT 'cm1', 'CM1', 80
    UNION ALL SELECT 'cm2', 'CM2', 90
    UNION ALL SELECT '6e', '6e', 100
    UNION ALL SELECT '5e', '5e', 110
    UNION ALL SELECT '4e', '4e', 120
    UNION ALL SELECT '3e', '3e', 130
    UNION ALL SELECT '2de', '2de', 140
    UNION ALL SELECT '1re', '1re', 150
    UNION ALL SELECT 'terminale', 'Terminale', 160
    UNION ALL SELECT 'superieur', 'Études supérieures', 170
) v WHERE l.code = 'sco.niveaux';

INSERT INTO `listes_valeurs` (`liste_id`, `code`, `libelle`, `couleur`, `ordre`)
SELECT l.id, v.code, v.libelle, v.couleur, v.ordre FROM `listes` l JOIN (
    SELECT 'francais' AS code, 'Français' AS libelle, '#1f6feb' AS couleur, 10 AS ordre
    UNION ALL SELECT 'mathematiques', 'Mathématiques', '#d1242f', 20
    UNION ALL SELECT 'histoire_geo', 'Histoire-géographie', '#9a6700', 30
    UNION ALL SELECT 'anglais', 'Anglais', '#1a7f37', 40
    UNION ALL SELECT 'langue_2', 'Deuxième langue', '#0e8a8a', 50
    UNION ALL SELECT 'sciences', 'Sciences', '#8250df', 60
    UNION ALL SELECT 'technologie', 'Technologie', '#57606a', 70
    UNION ALL SELECT 'eps', 'EPS', '#bf3989', 80
    UNION ALL SELECT 'arts', 'Arts plastiques', '#bc4c00', 90
    UNION ALL SELECT 'musique', 'Éducation musicale', '#6639ba', 100
    UNION ALL SELECT 'emc', 'Enseignement moral et civique', '#4d2d00', 110
) v WHERE l.code = 'sco.matieres';

INSERT INTO `listes_valeurs` (`liste_id`, `code`, `libelle`, `ordre`)
SELECT l.id, v.code, v.libelle, v.ordre FROM `listes` l JOIN (
    SELECT 'compas' AS code, 'Compas' AS libelle, 10 AS ordre
    UNION ALL SELECT 'calculatrice', 'Calculatrice', 20
    UNION ALL SELECT 'blouse', 'Blouse ou tube de peinture', 30
    UNION ALL SELECT 'instrument', 'Instrument de musique', 40
    UNION ALL SELECT 'eps', 'Tenue d''EPS', 50
    UNION ALL SELECT 'piscine', 'Tenue de piscine', 60
    UNION ALL SELECT 'bibliotheque', 'Livre de bibliothèque', 70
) v WHERE l.code = 'sco.fournitures';
