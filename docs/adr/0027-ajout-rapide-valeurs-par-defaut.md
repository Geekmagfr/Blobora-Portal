# ADR 0027 — Ajout rapide : aucun champ obligatoire, des valeurs par défaut honnêtes, des fiches « à compléter »

- **Statut :** accepté (proposition d'Eric et maquettes du 26/11/2026), mis en œuvre en phase 29
- **Date :** 26 novembre 2026

## Contexte

L'ajout d'un objet demandait 7 champs obligatoires et une vingtaine de champs facultatifs dépliés, avec quatre écrans à faire défiler sur un téléphone. À l'atelier ou lors d'une collecte, un bénévole veut surtout photographier, nommer et ranger. Eric propose qu'aucun champ ne soit plus obligatoire, avec des valeurs par défaut, et une désignation générée si elle reste vide. Même demande pour les pièces.

Le risque : une valeur par défaut qui ment (« Bon » pour un vélo que personne n'a regardé) fausse silencieusement les prêts, les statistiques ou le catalogue public.

## Options

1. Garder les champs obligatoires et seulement préremplir.
2. Aucun champ obligatoire. Les valeurs par défaut sont « optimistes » (Bon, Vente…).
3. **Aucun champ obligatoire. Les valeurs par défaut disent qu'on ne sait pas encore, et la fiche est marquée « à compléter ».**

## Décision

Option 3 (`SaisieRapide`, module Stock). Les valeurs par défaut sont aussi affichées dans le formulaire, pour qu'on les voie avant d'enregistrer.

**Objets**

| Champ laissé vide | Valeur par défaut |
|---|---|
| Catégorie | « Autre » de la famille |
| État | « À vérifier » (nouvelle valeur système) |
| Destination | « Indéterminée » : l'objet n'est donc ni au catalogue public, ni proposé à la vente |
| Mode d'entrée | « Don » |
| Date d'entrée | Aujourd'hui |
| Lieu | Celui du dernier objet enregistré par ce bénévole, sinon le premier atelier actif |
| Désignation | Construite avec la famille, la catégorie, la marque, le modèle et la couleur (« Vélo VTT Rockrider noir »), sinon « Vélo à décrire » |

La désignation n'utilise jamais le code : il est déjà affiché partout à côté d'elle.

**Pièces**

| Champ laissé vide | Valeur par défaut |
|---|---|
| Catégorie | « Autre » |
| Unité | « Pièce » |
| État | « Neuf » |
| Quantité | 1, au lieu habituel (proposée dans le formulaire) |
| Désignation | Catégorie, marque et référence, sinon « Pièce à décrire » |

**Une seule exigence reste :** un objet confié doit avoir son propriétaire, pour savoir à qui le rendre et garder la règle « confié ≠ prêtable ni vendable ».

**Marquage « à compléter » :** colonne `a_completer`, posée quand une valeur par défaut « je ne sais pas » est utilisée (état « À vérifier », catégorie « Autre » non choisie, désignation « à décrire »). La première correction l'efface, sauf si l'objet reste « À vérifier ».

**Où cela se voit :**
- l'« À faire » de l'accueil ;
- le filtre « À compléter seulement » des listes, avec une pastille sur chaque ligne ;
- un bandeau sur la fiche, avec un lien « Compléter la fiche ».

**Formulaire de création :**
- les photos d'abord (plusieurs à la fois) ;
- le type et la catégorie en puces à toucher (vrais boutons radio) ;
- un bloc « Déjà rempli pour vous » ;
- « Plus de détails » replié (déplié en correction ou en cas d'erreur) ;
- « Enregistrer + un autre ».

Sans script, tout fonctionne. Avec script : aperçu de la désignation, champ « Propriétaire » montré seulement en mode « Confié », aperçu des photos, boutons − / + de la quantité.

## Conséquences

- Saisir un vélo prend quelques secondes ; la qualité des données est rattrapée ensuite, de façon visible et comptée.
- Les valeurs « Autre », « Don », « Indéterminée » peuvent être désactivées ou renommées par un gestionnaire ; à défaut, la première valeur active de la liste est prise.
- `stock/0013` ajoute la valeur système `stock.etat/a_verifier` et les colonnes `a_completer` (objets, pièces).
- Décision d'Eric du 26/11/2026 : **une fiche « à compléter » ne se prête pas**. Elle n'est pas proposée au prêt et un code saisi est refusé. La disponibilité calculée ne change pas : la fiche reste « disponible » dans les listes, mais le prêt attend qu'elle soit complétée.
