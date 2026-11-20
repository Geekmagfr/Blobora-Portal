-- stock/0010 — Champs personnalisés des objets et des articles (phase 14,
-- SPECIFICATION.md §4.5, §7.1 ; ARCHITECTURE.md §7).
--
-- Cibles déclarées par le module : « stock.objet » (portée : famille, catégorie
-- facultative) et « stock.article » (tous les articles). Les valeurs sont dans
-- `champs_perso` ({"code": valeur}). Un champ filtrable dispose d'une colonne
-- virtuelle indexée `cp_<code>` : créée ici pour les champs fournis, puis par la
-- cible quand l'administrateur rend un champ filtrable (ADR 0018).

ALTER TABLE `stock_articles` ADD COLUMN `champs_perso` JSON NULL AFTER `commentaire`;

-- Champs système de la fiche objet : déclarés pour leur visibilité en consultation
-- publique (phase 18). Les champs jamais publics (numéro de série, prix d'achat,
-- lieu, commentaire, tiers) ne sont pas déclarés : ils ne peuvent pas le devenir.
INSERT INTO `champs_definitions` (`cible`, `code`, `libelle`, `type`, `public`, `ordre`, `systeme`) VALUES
    ('stock.objet', 'designation', 'Désignation', 'texte', 1, 1, 1),
    ('stock.objet', 'marque', 'Marque', 'texte', 1, 2, 1),
    ('stock.objet', 'modele', 'Modèle', 'texte', 1, 3, 1),
    ('stock.objet', 'couleur', 'Couleur', 'texte', 1, 4, 1),
    ('stock.objet', 'taille', 'Taille', 'texte', 1, 5, 1),
    ('stock.objet', 'etat', 'État', 'liste', 1, 6, 1),
    ('stock.objet', 'prix_vente_envisage', 'Prix de vente envisagé', 'montant', 1, 7, 1);

-- Champs suggérés (§4.5), modifiables, désactivables ou supprimables par l'administrateur.
INSERT INTO `champs_definitions` (`cible`, `famille_id`, `categorie_id`, `code`, `libelle`, `aide`, `type`, `options`, `filtrable`, `public`, `ordre`)
SELECT 'stock.objet', f.id, NULL, v.code, v.libelle, v.aide, v.type, v.options, v.filtrable, v.public, v.ordre
FROM `stock_familles` f JOIN (
    SELECT 'taille_roues' AS code, 'Taille de roues' AS libelle, CAST(NULL AS CHAR(255)) AS aide, 'liste' AS type,
        '{"valeurs": ["12\\"", "14\\"", "16\\"", "20\\"", "24\\"", "26\\"", "27,5\\"", "28\\" / 700C", "29\\""]}' AS options, 1 AS filtrable, 1 AS public, 110 AS ordre
    UNION ALL SELECT 'nb_vitesses', 'Nombre de vitesses', NULL, 'nombre', '{"min": 1, "max": 40}', 1, 1, 120
    UNION ALL SELECT 'transmission', 'Transmission', NULL, 'liste', '{"valeurs": ["Dérailleur", "Moyeu à vitesses intégrées", "Mono-vitesse", "Courroie"]}', 0, 1, 130
    UNION ALL SELECT 'freins', 'Freins', NULL, 'liste', '{"valeurs": ["Patins", "Disque mécanique", "Disque hydraulique", "Tambour ou rouleau", "Rétropédalage"]}', 0, 1, 140
    UNION ALL SELECT 'kilometrage', 'Kilométrage', 'Indiqué par le compteur, s''il y en a un.', 'nombre', '{"min": 0, "unite": "km"}', 0, 0, 190
    UNION ALL SELECT 'poids', 'Poids', NULL, 'nombre', '{"min": 0, "max": 100, "unite": "kg"}', 0, 1, 200
) v WHERE f.code = 'velo';

INSERT INTO `champs_definitions` (`cible`, `famille_id`, `categorie_id`, `code`, `libelle`, `aide`, `type`, `options`, `filtrable`, `public`, `ordre`)
SELECT 'stock.objet', c.famille_id, c.id, v.code, v.libelle, v.aide, v.type, v.options, v.filtrable, v.public, v.ordre
FROM `stock_categories` c JOIN `stock_familles` f ON f.id = c.famille_id JOIN (
    SELECT 'motorisation' AS code, 'Motorisation' AS libelle, CAST(NULL AS CHAR(255)) AS aide, 'liste' AS type,
        '{"valeurs": ["Moteur dans la roue avant", "Moteur dans la roue arrière", "Moteur au pédalier"]}' AS options, 1 AS filtrable, 1 AS public, 150 AS ordre
    UNION ALL SELECT 'batterie_capacite', 'Capacité de la batterie', 'En wattheures (Wh), souvent inscrite sur la batterie.', 'nombre', '{"min": 0, "max": 5000, "unite": "Wh"}', 0, 1, 160
    UNION ALL SELECT 'batterie_etat', 'État de la batterie', NULL, 'liste', '{"valeurs": ["Bon", "Moyen", "Faible", "Hors service"]}', 1, 1, 170
    UNION ALL SELECT 'chargeur_fourni', 'Chargeur fourni', NULL, 'booleen', NULL, 1, 1, 180
) v WHERE f.code = 'velo' AND c.code = 'vae';

INSERT INTO `champs_definitions` (`cible`, `famille_id`, `categorie_id`, `code`, `libelle`, `aide`, `type`, `options`, `filtrable`, `public`, `ordre`)
SELECT 'stock.objet', f.id, NULL, v.code, v.libelle, v.aide, v.type, NULL, 0, v.public, v.ordre
FROM `stock_familles` f JOIN (
    SELECT 'reference_fabricant' AS code, 'Référence fabricant' AS libelle, CAST(NULL AS CHAR(255)) AS aide, 'texte' AS type, 0 AS public, 210 AS ordre
    UNION ALL SELECT 'compatibilite', 'Compatibilité', 'Vélos ou pièces avec lesquels l''accessoire s''utilise.', 'texte', 1, 220
    UNION ALL SELECT 'dimensions', 'Dimensions', NULL, 'texte', 1, 230
) v WHERE f.code = 'accessoire';

-- Colonnes virtuelles indexées des champs fournis filtrables (même forme que
-- celles que crée la cible : voir CibleChampsStock::expression()).
ALTER TABLE `stock_objets`
    ADD COLUMN `cp_taille_roues` VARCHAR(100) GENERATED ALWAYS AS (JSON_UNQUOTE(JSON_EXTRACT(`champs_perso`, '$.taille_roues'))) VIRTUAL,
    ADD COLUMN `cp_nb_vitesses` DECIMAL(18,4) GENERATED ALWAYS AS (CAST(JSON_UNQUOTE(JSON_EXTRACT(`champs_perso`, '$.nb_vitesses')) AS DECIMAL(18,4))) VIRTUAL,
    ADD COLUMN `cp_motorisation` VARCHAR(100) GENERATED ALWAYS AS (JSON_UNQUOTE(JSON_EXTRACT(`champs_perso`, '$.motorisation'))) VIRTUAL,
    ADD COLUMN `cp_batterie_etat` VARCHAR(100) GENERATED ALWAYS AS (JSON_UNQUOTE(JSON_EXTRACT(`champs_perso`, '$.batterie_etat'))) VIRTUAL,
    ADD COLUMN `cp_chargeur_fourni` TINYINT GENERATED ALWAYS AS (CAST(JSON_UNQUOTE(JSON_EXTRACT(`champs_perso`, '$.chargeur_fourni')) AS SIGNED)) VIRTUAL,
    ADD INDEX `ix_stock_objets_cp_taille_roues` (`cp_taille_roues`),
    ADD INDEX `ix_stock_objets_cp_nb_vitesses` (`cp_nb_vitesses`),
    ADD INDEX `ix_stock_objets_cp_motorisation` (`cp_motorisation`),
    ADD INDEX `ix_stock_objets_cp_batterie_etat` (`cp_batterie_etat`),
    ADD INDEX `ix_stock_objets_cp_chargeur_fourni` (`cp_chargeur_fourni`);
