-- stock/0002 — Valeurs par défaut (SPECIFICATION.md §4.1, §5, §6, §10, §11, §12.1).
-- Familles Vélo (VELO) et Accessoire (ACC), catégories, listes de valeurs « stock.* ».
-- Les valeurs « système » (systeme = 1) sont utilisées par la logique du module :
-- renommables, jamais désactivées ni supprimées.

INSERT INTO `stock_familles` (`code`, `libelle`, `prefixe_code`, `pretable`, `ordre`) VALUES
    ('velo', 'Vélo', 'VELO', 1, 10),
    ('accessoire', 'Accessoire', 'ACC', 1, 20);

INSERT INTO `stock_categories` (`famille_id`, `code`, `libelle`, `ordre`)
SELECT f.id, v.code, v.libelle, v.ordre FROM `stock_familles` f JOIN (
    SELECT 'ville' AS code, 'Ville' AS libelle, 10 AS ordre
    UNION ALL SELECT 'vae', 'Vélo à assistance électrique (VAE)', 20
    UNION ALL SELECT 'vtt', 'VTT', 30
    UNION ALL SELECT 'enfant', 'Enfant', 40
    UNION ALL SELECT 'cargo', 'Cargo', 50
    UNION ALL SELECT 'route', 'Route', 60
    UNION ALL SELECT 'pliant', 'Pliant', 70
    UNION ALL SELECT 'randonnee', 'Randonnée', 80
    UNION ALL SELECT 'draisienne', 'Draisienne', 90
    UNION ALL SELECT 'tandem', 'Tandem', 100
    UNION ALL SELECT 'autre', 'Autre', 110
) v WHERE f.code = 'velo';

INSERT INTO `stock_categories` (`famille_id`, `code`, `libelle`, `ordre`)
SELECT f.id, v.code, v.libelle, v.ordre FROM `stock_familles` f JOIN (
    SELECT 'casque' AS code, 'Casque' AS libelle, 10 AS ordre
    UNION ALL SELECT 'antivol', 'Antivol', 20
    UNION ALL SELECT 'eclairage', 'Éclairage', 30
    UNION ALL SELECT 'pompe', 'Pompe', 40
    UNION ALL SELECT 'porte_bagages', 'Porte-bagages', 50
    UNION ALL SELECT 'panier', 'Panier', 60
    UNION ALL SELECT 'sacoche', 'Sacoche', 70
    UNION ALL SELECT 'remorque', 'Remorque', 80
    UNION ALL SELECT 'siege_enfant', 'Siège enfant', 90
    UNION ALL SELECT 'bequille', 'Béquille', 100
    UNION ALL SELECT 'roue', 'Roue', 110
    UNION ALL SELECT 'selle', 'Selle', 120
    UNION ALL SELECT 'pedales', 'Pédales', 130
    UNION ALL SELECT 'materiel_d_atelier', 'Matériel d''atelier', 140
    UNION ALL SELECT 'autre', 'Autre', 150
) v WHERE f.code = 'accessoire';

INSERT INTO `listes` (`code`, `libelle`, `aide`, `composant`, `ordre`) VALUES
    ('stock.etat', 'États physiques', 'État matériel constaté d''un objet ; « Hors service » est utilisé par le portail.', 'stock', 10),
    ('stock.destination', 'Destinations prévues', 'Ce que l''association prévoit de faire d''un objet.', 'stock', 20),
    ('stock.mode_entree', 'Modes d''entrée', 'Comment un objet est arrivé ; « Confié » désigne le vélo d''un adhérent déposé à l''atelier.', 'stock', 30),
    ('stock.type_sortie', 'Types de sortie', 'Motif de la sortie définitive d''un objet.', 'stock', 40),
    ('stock.type_intervention', 'Types d''intervention', NULL, 'stock', 50),
    ('stock.priorite', 'Priorités des interventions', NULL, 'stock', 60),
    ('stock.type_lieu', 'Types de lieu', NULL, 'stock', 70),
    ('stock.categorie_article', 'Catégories d''articles', 'Classement des pièces détachées et consommables suivis en quantité.', 'stock', 80),
    ('stock.unite', 'Unités', 'Unité de compte des articles ; « Pièce » est l''unité par défaut.', 'stock', 90);

INSERT INTO `listes_valeurs` (`liste_id`, `code`, `libelle`, `couleur`, `ordre`, `systeme`)
SELECT l.id, v.code, v.libelle, v.couleur, v.ordre, v.systeme FROM `listes` l JOIN (
    SELECT 'neuf' AS code, 'Neuf' AS libelle, CAST('#1b5e20' AS CHAR(7)) AS couleur, 10 AS ordre, 0 AS systeme
    UNION ALL SELECT 'tres_bon', 'Très bon', '#2e7d32', 20, 0
    UNION ALL SELECT 'bon', 'Bon', '#558b2f', 30, 0
    UNION ALL SELECT 'moyen', 'Moyen', '#f9a825', 40, 0
    UNION ALL SELECT 'a_reparer', 'À réparer', '#ef6c00', 50, 0
    UNION ALL SELECT 'pour_pieces', 'Pour pièces', '#6d4c41', 60, 0
    UNION ALL SELECT 'hors_service', 'Hors service', '#c62828', 70, 1
) v WHERE l.code = 'stock.etat';

INSERT INTO `listes_valeurs` (`liste_id`, `code`, `libelle`, `couleur`, `ordre`, `systeme`)
SELECT l.id, v.code, v.libelle, v.couleur, v.ordre, v.systeme FROM `listes` l JOIN (
    SELECT 'pret' AS code, 'Prêt' AS libelle, CAST(NULL AS CHAR(7)) AS couleur, 10 AS ordre, 0 AS systeme
    UNION ALL SELECT 'vente', 'Vente', NULL, 20, 0
    UNION ALL SELECT 'don', 'Don', NULL, 30, 0
    UNION ALL SELECT 'pieces', 'Pièces', NULL, 40, 0
    UNION ALL SELECT 'indeterminee', 'Indéterminée', NULL, 50, 1
) v WHERE l.code = 'stock.destination';

INSERT INTO `listes_valeurs` (`liste_id`, `code`, `libelle`, `couleur`, `ordre`, `systeme`)
SELECT l.id, v.code, v.libelle, v.couleur, v.ordre, v.systeme FROM `listes` l JOIN (
    SELECT 'don' AS code, 'Don' AS libelle, CAST(NULL AS CHAR(7)) AS couleur, 10 AS ordre, 0 AS systeme
    UNION ALL SELECT 'achat', 'Achat', NULL, 20, 0
    UNION ALL SELECT 'recuperation', 'Récupération', NULL, 30, 0
    UNION ALL SELECT 'decheterie', 'Déchèterie', NULL, 40, 0
    UNION ALL SELECT 'confie', 'Confié par son propriétaire', NULL, 50, 1
    UNION ALL SELECT 'transfert_recu', 'Transfert reçu', NULL, 60, 0
) v WHERE l.code = 'stock.mode_entree';

INSERT INTO `listes_valeurs` (`liste_id`, `code`, `libelle`, `couleur`, `ordre`, `systeme`)
SELECT l.id, v.code, v.libelle, v.couleur, v.ordre, v.systeme FROM `listes` l JOIN (
    SELECT 'vendu' AS code, 'Vendu' AS libelle, CAST(NULL AS CHAR(7)) AS couleur, 10 AS ordre, 1 AS systeme
    UNION ALL SELECT 'donne', 'Donné', NULL, 20, 0
    UNION ALL SELECT 'detruit', 'Détruit', NULL, 30, 0
    UNION ALL SELECT 'perdu_vole', 'Perdu ou volé', NULL, 40, 0
    UNION ALL SELECT 'transfere', 'Transféré', NULL, 50, 0
    UNION ALL SELECT 'rendu_proprietaire', 'Rendu au propriétaire', NULL, 60, 1
) v WHERE l.code = 'stock.type_sortie';

INSERT INTO `listes_valeurs` (`liste_id`, `code`, `libelle`, `couleur`, `ordre`, `systeme`)
SELECT l.id, v.code, v.libelle, v.couleur, v.ordre, v.systeme FROM `listes` l JOIN (
    SELECT 'reparation' AS code, 'Réparation' AS libelle, CAST(NULL AS CHAR(7)) AS couleur, 10 AS ordre, 0 AS systeme
    UNION ALL SELECT 'revision', 'Révision / contrôle', NULL, 20, 0
    UNION ALL SELECT 'remise_en_etat', 'Remise en état pour la vente ou le prêt', NULL, 30, 0
    UNION ALL SELECT 'demontage', 'Démontage pour pièces', NULL, 40, 0
    UNION ALL SELECT 'marquage', 'Marquage / gravure', NULL, 50, 0
    UNION ALL SELECT 'autre', 'Autre', NULL, 60, 0
) v WHERE l.code = 'stock.type_intervention';

INSERT INTO `listes_valeurs` (`liste_id`, `code`, `libelle`, `couleur`, `ordre`, `systeme`)
SELECT l.id, v.code, v.libelle, v.couleur, v.ordre, v.systeme FROM `listes` l JOIN (
    SELECT 'urgent' AS code, 'Urgent' AS libelle, CAST('#c62828' AS CHAR(7)) AS couleur, 10 AS ordre, 0 AS systeme
    UNION ALL SELECT 'important', 'Important', '#ef6c00', 20, 0
    UNION ALL SELECT 'a_prevoir', 'À prévoir', '#1565c0', 30, 0
    UNION ALL SELECT 'faible', 'Faible', '#757575', 40, 0
) v WHERE l.code = 'stock.priorite';

INSERT INTO `listes_valeurs` (`liste_id`, `code`, `libelle`, `couleur`, `ordre`, `systeme`)
SELECT l.id, v.code, v.libelle, v.couleur, v.ordre, v.systeme FROM `listes` l JOIN (
    SELECT 'atelier' AS code, 'Atelier' AS libelle, CAST(NULL AS CHAR(7)) AS couleur, 10 AS ordre, 0 AS systeme
    UNION ALL SELECT 'local', 'Local', NULL, 20, 0
    UNION ALL SELECT 'garage', 'Garage', NULL, 30, 0
    UNION ALL SELECT 'conteneur', 'Conteneur', NULL, 40, 0
    UNION ALL SELECT 'vehicule', 'Véhicule', NULL, 50, 0
    UNION ALL SELECT 'chez_benevole', 'Chez un bénévole', NULL, 60, 0
    UNION ALL SELECT 'chez_partenaire', 'Chez un partenaire', NULL, 70, 0
) v WHERE l.code = 'stock.type_lieu';

INSERT INTO `listes_valeurs` (`liste_id`, `code`, `libelle`, `couleur`, `ordre`, `systeme`)
SELECT l.id, v.code, v.libelle, v.couleur, v.ordre, v.systeme FROM `listes` l JOIN (
    SELECT 'pneus' AS code, 'Pneus' AS libelle, CAST(NULL AS CHAR(7)) AS couleur, 10 AS ordre, 0 AS systeme
    UNION ALL SELECT 'chambres_a_air', 'Chambres à air', NULL, 20, 0
    UNION ALL SELECT 'freinage', 'Freinage', NULL, 30, 0
    UNION ALL SELECT 'transmission', 'Transmission', NULL, 40, 0
    UNION ALL SELECT 'visserie', 'Visserie', NULL, 50, 0
    UNION ALL SELECT 'lubrifiants', 'Lubrifiants', NULL, 60, 0
    UNION ALL SELECT 'consommables_atelier', 'Consommables d''atelier', NULL, 70, 0
    UNION ALL SELECT 'autre', 'Autre', NULL, 80, 0
) v WHERE l.code = 'stock.categorie_article';

INSERT INTO `listes_valeurs` (`liste_id`, `code`, `libelle`, `couleur`, `ordre`, `systeme`)
SELECT l.id, v.code, v.libelle, v.couleur, v.ordre, v.systeme FROM `listes` l JOIN (
    SELECT 'piece' AS code, 'Pièce' AS libelle, CAST(NULL AS CHAR(7)) AS couleur, 10 AS ordre, 1 AS systeme
    UNION ALL SELECT 'metre', 'Mètre', NULL, 20, 0
    UNION ALL SELECT 'litre', 'Litre', NULL, 30, 0
) v WHERE l.code = 'stock.unite';
