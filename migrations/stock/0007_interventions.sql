-- stock/0007 — Interventions (phase 11, SPECIFICATION.md §10, DATABASE.md §7).
-- Une intervention ouverte (à faire ou en cours) et bloquante rend l'objet
-- indisponible (« en intervention »). Pour un objet confié, ouvrir une
-- intervention le passe « en cours » et clôturer la dernière le passe « à
-- récupérer » (décision du 20/11/2026). Les pièces consommées
-- (`stock_interventions_articles`) arrivent avec les articles (phase 12).

CREATE TABLE `stock_interventions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `objet_id` BIGINT UNSIGNED NOT NULL,
    `type_id` BIGINT UNSIGNED NOT NULL,
    `description` TEXT NOT NULL,
    `priorite_id` BIGINT UNSIGNED NOT NULL,
    `statut` ENUM('a_faire','en_cours','terminee','annulee') NOT NULL DEFAULT 'a_faire',
    `bloquante` TINYINT(1) NOT NULL DEFAULT 1,
    `demandeur_id` BIGINT UNSIGNED NULL,
    `intervenant_id` BIGINT UNSIGNED NULL,
    `date_prevue` DATE NULL,
    `date_realisation` DATETIME NULL,
    `temps_passe_min` INT UNSIGNED NULL,
    `commentaire_cloture` TEXT NULL,
    `etat_apres_id` BIGINT UNSIGNED NULL,
    `cree_par` BIGINT UNSIGNED NOT NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_stock_interventions_objet_statut` (`objet_id`, `statut`),
    KEY `idx_stock_interventions_atelier` (`statut`, `priorite_id`, `date_prevue`),
    KEY `idx_stock_interventions_demandeur` (`demandeur_id`),
    CONSTRAINT `fk_stock_interventions_objet` FOREIGN KEY (`objet_id`) REFERENCES `stock_objets` (`id`),
    CONSTRAINT `fk_stock_interventions_type` FOREIGN KEY (`type_id`) REFERENCES `listes_valeurs` (`id`),
    CONSTRAINT `fk_stock_interventions_priorite` FOREIGN KEY (`priorite_id`) REFERENCES `listes_valeurs` (`id`),
    CONSTRAINT `fk_stock_interventions_demandeur` FOREIGN KEY (`demandeur_id`) REFERENCES `tiers` (`id`),
    CONSTRAINT `fk_stock_interventions_intervenant` FOREIGN KEY (`intervenant_id`) REFERENCES `utilisateurs` (`id`),
    CONSTRAINT `fk_stock_interventions_etat_apres` FOREIGN KEY (`etat_apres_id`) REFERENCES `listes_valeurs` (`id`),
    CONSTRAINT `fk_stock_interventions_cree_par` FOREIGN KEY (`cree_par`) REFERENCES `utilisateurs` (`id`),
    CONSTRAINT `ck_stock_interventions_realisation` CHECK (`statut` <> 'terminee' OR `date_realisation` IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `stock_prets_lignes`
    ADD CONSTRAINT `fk_stock_prets_lignes_intervention` FOREIGN KEY (`intervention_creee_id`) REFERENCES `stock_interventions` (`id`);
