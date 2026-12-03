-- stock/0013 — Ajout rapide (phase 29, SPECIFICATION.md §4.6, ADR 0027).
-- Aucun champ n'est plus obligatoire à l'ajout d'un objet ou d'une pièce : les
-- valeurs manquantes prennent une valeur par défaut. Pour rester honnête, l'état
-- par défaut d'un objet est « À vérifier » (valeur système), et une fiche
-- complétée par défaut porte `a_completer = 1` jusqu'à sa première correction :
-- elle apparaît dans « À compléter » sur l'accueil et dans un filtre des listes.

INSERT INTO `listes_valeurs` (`liste_id`, `code`, `libelle`, `couleur`, `ordre`, `systeme`)
SELECT l.id, 'a_verifier', 'À vérifier', '#616161', 5, 1 FROM `listes` l
WHERE l.code = 'stock.etat'
  AND NOT EXISTS (SELECT 1 FROM `listes_valeurs` v WHERE v.liste_id = l.id AND v.code = 'a_verifier');

ALTER TABLE `stock_objets`
    ADD COLUMN `a_completer` TINYINT(1) NOT NULL DEFAULT 0 AFTER `commentaire`,
    ADD KEY `idx_stock_objets_a_completer` (`a_completer`);

ALTER TABLE `stock_articles`
    ADD COLUMN `a_completer` TINYINT(1) NOT NULL DEFAULT 0 AFTER `commentaire`,
    ADD KEY `idx_stock_articles_a_completer` (`a_completer`);
