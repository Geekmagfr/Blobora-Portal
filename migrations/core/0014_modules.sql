-- core/0014 — État des modules (phase 41, docs/specifications/modules.md §10, ADR 0036).
-- La liste des modules actifs reste dans `parametres` (`modules.actifs`) : une seule
-- source, et un retour à la 1.10 ne perd rien. Cette table garde ce que la liste ne dit
-- pas : version installée, dates, auteur du dernier changement, et plus tard la
-- confiance accordée à un module tiers et la dernière version annoncée par le catalogue.

CREATE TABLE `modules` (
    `id` VARCHAR(30) NOT NULL,
    `origine` ENUM('officiel', 'tiers') NOT NULL DEFAULT 'officiel',
    `version_installee` VARCHAR(20) NULL COMMENT 'version du module lors de la dernière mise à jour appliquée',
    `installe_le` DATETIME NULL,
    `active_le` DATETIME NULL,
    `desactive_le` DATETIME NULL,
    `modifie_par` BIGINT UNSIGNED NULL,
    `tiers_accepte_le` DATETIME NULL COMMENT 'phase 43 : acceptation d''un module tiers',
    `tiers_accepte_par` BIGINT UNSIGNED NULL,
    `version_disponible` VARCHAR(20) NULL COMMENT 'phase 44 : dernière version annoncée par le catalogue',
    `verifie_le` DATETIME NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (`id`),
    CONSTRAINT `fk_modules_modifie_par` FOREIGN KEY (`modifie_par`) REFERENCES `utilisateurs` (`id`),
    CONSTRAINT `fk_modules_tiers_accepte_par` FOREIGN KEY (`tiers_accepte_par`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Reprise : une ligne par module déjà actif. Sa version est renseignée à la fin de la mise à jour.
INSERT INTO `modules` (`id`, `origine`)
SELECT `jt`.`id`, 'officiel'
FROM `parametres` `p`,
     JSON_TABLE(`p`.`valeur`, '$[*]' COLUMNS (`id` VARCHAR(30) PATH '$')) AS `jt`
WHERE `p`.`cle` = 'modules.actifs' AND `jt`.`id` IS NOT NULL;
