-- core/0008 — Vues enregistrées (phase 16, SPECIFICATION.md §14).
-- Une vue mémorise les filtres d'une liste (chaîne de requête, sans pagination)
-- sous un nom. `cible` désigne la liste, qualifiée par son composant
-- (« stock.objets », « core.tiers »). Une vue partagée est visible de tous ;
-- seuls son auteur et les gestionnaires la suppriment (décision du 20/11/2026).
CREATE TABLE `vues_enregistrees` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `utilisateur_id` BIGINT UNSIGNED NOT NULL,
    `cible` VARCHAR(40) NOT NULL,
    `nom` VARCHAR(80) NOT NULL,
    `filtres` VARCHAR(2000) NOT NULL,
    `partagee` TINYINT(1) NOT NULL DEFAULT 0,
    `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `ix_vues_enregistrees_cible` (`cible`, `partagee`),
    KEY `ix_vues_enregistrees_utilisateur` (`utilisateur_id`, `cible`),
    CONSTRAINT `fk_vues_enregistrees_utilisateur` FOREIGN KEY (`utilisateur_id`) REFERENCES `utilisateurs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
