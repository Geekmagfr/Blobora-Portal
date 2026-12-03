-- stock/0009 — Sorties définitives et ventes (phase 13, SPECIFICATION.md §11.2, §19).
-- La sortie est un mouvement `sortie` (type de sortie, tiers destinataire, prix
-- réel d'une vente dans la colonne `prix` existante, date effective) ; `stock_objets.sortie_id` le désigne tant
-- que l'objet est sorti. Une sortie peut être annulée par un gestionnaire
-- (mouvement `annulation_sortie`, décision du 20/11/2026).

ALTER TABLE `stock_mouvements_objets`
    MODIFY `type` ENUM('entree','changement_lieu','sortie','retour_proprietaire','depot_confie','annulation_sortie') NOT NULL,
    ADD COLUMN `date_effet` DATE NULL COMMENT 'date de la sortie (peut précéder sa saisie)' AFTER `date`,
    ADD CONSTRAINT `ck_stock_mouvements_objets_prix` CHECK (`prix` IS NULL OR `prix` >= 0),
    ADD CONSTRAINT `ck_stock_mouvements_objets_sortie` CHECK (`type` <> 'sortie' OR (`type_sortie_id` IS NOT NULL AND `date_effet` IS NOT NULL));

ALTER TABLE `stock_objets`
    ADD CONSTRAINT `fk_stock_objets_sortie` FOREIGN KEY (`sortie_id`) REFERENCES `stock_mouvements_objets` (`id`),
    ADD CONSTRAINT `ck_stock_objets_sortie_association` CHECK (`sortie_id` IS NULL OR `detention` = 'association');
