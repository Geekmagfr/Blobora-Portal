-- COP-03 — les décisions sont append-only; seules les propositions et exceptions actives évoluent.
ALTER TABLE `coparentalite_plannings`
    ADD COLUMN `partage_compte_enfant` TINYINT(1) NOT NULL DEFAULT 0 AFTER `vacances_json`;

CREATE TABLE `coparentalite_propositions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `enfant_id` BIGINT UNSIGNED NOT NULL,
    `proposition_parent_id` BIGINT UNSIGNED NULL,
    `propose_par` BIGINT UNSIGNED NOT NULL,
    `destinataire_id` BIGINT UNSIGNED NOT NULL,
    `date_debut` DATE NOT NULL,
    `date_fin` DATE NOT NULL,
    `parent_garde` CHAR(1) NOT NULL,
    `commentaire` VARCHAR(1000) NULL,
    `version_planning` INT UNSIGNED NOT NULL,
    `statut` VARCHAR(24) NOT NULL DEFAULT 'en_attente',
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `ix_coparentalite_proposition_enfant` (`enfant_id`, `cree_le`),
    KEY `ix_coparentalite_proposition_destinataire` (`destinataire_id`, `statut`),
    CONSTRAINT `fk_coparentalite_proposition_parent` FOREIGN KEY (`proposition_parent_id`) REFERENCES `coparentalite_propositions` (`id`),
    CONSTRAINT `fk_coparentalite_propose_par` FOREIGN KEY (`propose_par`) REFERENCES `utilisateurs` (`id`),
    CONSTRAINT `fk_coparentalite_destinataire` FOREIGN KEY (`destinataire_id`) REFERENCES `utilisateurs` (`id`),
    CONSTRAINT `ck_coparentalite_dates_proposition` CHECK (`date_fin` >= `date_debut`),
    CONSTRAINT `ck_coparentalite_parent_proposition` CHECK (`parent_garde` IN ('a', 'b')),
    CONSTRAINT `ck_coparentalite_statut_proposition` CHECK (`statut` IN ('en_attente', 'contre_proposee', 'acceptee', 'refusee', 'obsolete'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `coparentalite_decisions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `proposition_id` BIGINT UNSIGNED NOT NULL,
    `acteur_id` BIGINT UNSIGNED NOT NULL,
    `action` VARCHAR(32) NOT NULL,
    `details_json` JSON NOT NULL,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `ix_coparentalite_decisions_proposition` (`proposition_id`, `cree_le`),
    CONSTRAINT `fk_coparentalite_decision_proposition` FOREIGN KEY (`proposition_id`) REFERENCES `coparentalite_propositions` (`id`),
    CONSTRAINT `fk_coparentalite_decision_acteur` FOREIGN KEY (`acteur_id`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `coparentalite_exceptions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `enfant_id` BIGINT UNSIGNED NOT NULL,
    `jour` DATE NOT NULL,
    `parent_garde` CHAR(1) NOT NULL,
    `proposition_id` BIGINT UNSIGNED NOT NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_coparentalite_exception_jour` (`enfant_id`, `jour`),
    KEY `ix_coparentalite_exceptions_proposition` (`proposition_id`),
    CONSTRAINT `fk_coparentalite_exception_proposition` FOREIGN KEY (`proposition_id`) REFERENCES `coparentalite_propositions` (`id`),
    CONSTRAINT `ck_coparentalite_parent_exception` CHECK (`parent_garde` IN ('a', 'b'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
