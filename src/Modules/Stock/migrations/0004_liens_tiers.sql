-- stock/0004 — Liens du Stock vers les tiers du noyau (phase 8) : tiers rattaché
-- à un lieu (« chez un bénévole / un partenaire »), provenance et propriétaire
-- d'un objet. Les colonnes existaient ; seules les clés étrangères s'ajoutent.
ALTER TABLE `stock_lieux`
    ADD KEY `ix_stock_lieux_tiers` (`tiers_id`),
    ADD CONSTRAINT `fk_stock_lieux_tiers` FOREIGN KEY (`tiers_id`) REFERENCES `tiers` (`id`);

ALTER TABLE `stock_objets`
    ADD KEY `ix_stock_objets_provenance` (`provenance_id`),
    ADD CONSTRAINT `fk_stock_objets_provenance` FOREIGN KEY (`provenance_id`) REFERENCES `tiers` (`id`),
    ADD CONSTRAINT `fk_stock_objets_proprietaire` FOREIGN KEY (`proprietaire_id`) REFERENCES `tiers` (`id`);

ALTER TABLE `stock_mouvements_objets`
    ADD KEY `ix_stock_mouvements_tiers` (`tiers_id`),
    ADD CONSTRAINT `fk_stock_mouvements_tiers` FOREIGN KEY (`tiers_id`) REFERENCES `tiers` (`id`);
