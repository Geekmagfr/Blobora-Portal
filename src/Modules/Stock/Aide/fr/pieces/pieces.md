---
titre: Gérer les pièces et les quantités
resume: Créer une pièce, suivre les quantités par lieu, savoir quoi recommander.
ordre: 10
routes: [stock.articles, stock.articles.fiche, stock.articles.nouveau, stock.articles.edition]
mots_cles: [article, pièce, consommable, quantité, seuil, recommander, entrée, sortie, ajustement]
---
Une **pièce** (code `ART-000012`) se suit en quantité, sans fiche par unité. Elle ne se prête pas : un outil à prêter est un objet.

## Ajouter une pièce

Depuis **Ajouter** ou **Pièces › Nouvel article** : seule la désignation se saisit (même elle est facultative). La quantité est de 1, au lieu habituel ; les boutons − / + l'ajustent. **Enregistrer + une autre pièce** enchaîne.

## Faire vivre le stock

Sur la fiche : **entrée** (achat, don, avec fournisseur et prix), **sortie** (vendue, donnée, détruite), **ajustement** après comptage (motif obligatoire) et **transfert** entre lieux. Les quantités acceptent les décimales (1,5 m, 0,25 L) et ne deviennent jamais négatives.

## À recommander

Une pièce sous son **seuil d'alerte** apparaît dans le filtre **À recommander**, sur le tableau de bord et dans « À faire ».
