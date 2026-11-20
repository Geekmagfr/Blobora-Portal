-- stock/0005 — Objets confiés par leur propriétaire (phase 9, SPECIFICATION.md §4.3).
-- L'étape du cycle « confié » (déposé → en cours → à récupérer → rendu) est
-- portée par l'objet : jusqu'aux interventions (phase 11), elle avance par des
-- actions manuelles (décision du 20/11/2026). Un bénévole peut proposer que
-- l'objet devienne un don ; un gestionnaire l'accepte ou le refuse.

ALTER TABLE `stock_objets`
    ADD COLUMN `confie_etape` ENUM('depose','en_cours','a_recuperer','rendu') NULL AFTER `proprietaire_id`,
    ADD COLUMN `don_propose_le` DATETIME NULL AFTER `confie_etape`,
    ADD COLUMN `don_propose_par` BIGINT UNSIGNED NULL AFTER `don_propose_le`,
    ADD CONSTRAINT `fk_stock_objets_don_propose_par` FOREIGN KEY (`don_propose_par`) REFERENCES `utilisateurs` (`id`),
    ADD CONSTRAINT `ck_stock_objets_proprietaire` CHECK (`detention` = 'association' OR `proprietaire_id` IS NOT NULL),
    ADD CONSTRAINT `ck_stock_objets_confie_etape` CHECK ((`detention` = 'confie') = (`confie_etape` IS NOT NULL)),
    ADD CONSTRAINT `ck_stock_objets_don_propose` CHECK (`don_propose_le` IS NULL OR `detention` = 'confie');
