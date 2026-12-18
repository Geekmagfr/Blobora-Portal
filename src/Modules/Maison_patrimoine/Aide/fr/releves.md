---
titre: Relever les compteurs
resume: Saisir ou importer les relevés d'eau, d'électricité et de production solaire, et lire la consommation du jour.
ordre: 64
routes: [maison_patrimoine.releves, maison_patrimoine.releves.compteurs.fiche, maison_patrimoine.releves.compteurs.nouveau, maison_patrimoine.releves.compteurs.edition, maison_patrimoine.releves.import]
mots_cles: [compteur, relevé, index, consommation, eau, électricité, gaz, Linky, solaire, production, injection, autoconsommation, kWh, m³, tableau de bord]
voir_aussi: [maison_patrimoine.tarifs, maison_patrimoine.qui-voit-quoi]
---
La page **Relevés** montre, pour chaque mesure, la consommation d'**aujourd'hui**, d'**hier**, du **mois en cours** et de la **même période l'an passé** (du 1er du mois au même jour). Tous les membres voient les volumes ; seuls les gestionnaires et les administrateurs voient leur valeur en euros.

## Les compteurs

Un gestionnaire ajoute chaque compteur avec **Ajouter un compteur** :

- **Mesure** : électricité, gaz, eau, production solaire ou injection sur le réseau ;
- **Unité** : kWh, ou m³ pour l'eau ; le gaz peut se relever en m³ ou en kWh ;
- **Type de relevé** : **Index** (la valeur cumulée affichée par le compteur) ou **Consommation du jour** (la quantité de la journée, par exemple depuis l'application du fournisseur) ;
- **Option tarifaire** : pour l'électricité en heures pleines et creuses, créez un compteur par option.

Une fois qu'un compteur a des relevés, sa mesure, son unité et son type de relevé ne changent plus. Pour ne plus l'utiliser, décochez **Compteur en service** : il est archivé, ses relevés sont gardés.

## Saisir un relevé

Choisissez le compteur, la date et la valeur, puis **Enregistrer le relevé**. Un seul relevé par jour et par compteur ; tous les relevés sont conservés.

Un index ne peut pas être inférieur au relevé précédent. Si le compteur a été remplacé, cochez **Changement de compteur** : le nouvel index repart de sa propre valeur, et la consommation entre l'ancien et le nouveau compteur reste inconnue. Un relevé marqué « Changement de compteur » ne peut pas être retiré tant que des relevés du nouveau compteur le suivent : retirez d'abord ceux-ci.

## Importer des relevés

Sur la fiche d'un compteur, **Importer des relevés** accepte un fichier CSV ou un tableau collé depuis un tableur, avec une colonne de dates et une colonne de valeurs. Un **aperçu** montre ce qui sera enregistré. L'import est **tout ou rien** : une date illisible, un index qui recule ou un jour déjà relevé empêche tout l'enregistrement, et l'aperçu dit quelle ligne corriger.

## Lire le tableau de bord

- Entre deux index, l'écart est **réparti également** sur les jours qui les séparent : un relevé par semaine donne une moyenne par jour.
- Un jour sans relevé n'est jamais compté comme zéro : la case affiche **Pas de relevé**, ou le nombre de jours connus sur la période.
- L'**autoconsommation** est la production moins l'injection, les jours où les deux sont connues.
- La valeur en euros applique le **tarif en vigueur** chaque jour (page Tarifs de l'énergie) ; sans tarif pour un jour compté, elle n'est pas affichée.

La fiche d'un compteur détaille les 31 derniers jours et la liste des relevés. Un [[contributeur]] peut retirer un relevé erroné ; le retrait est noté dans l'historique.
