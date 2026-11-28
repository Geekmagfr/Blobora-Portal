---
titre: Faire l'inventaire d'un lieu
resume: Pointer les objets présents avec la caméra du téléphone, puis régler les écarts.
ordre: 20
role_min: contributeur
routes: [stock.inventaires, stock.inventaires.fiche, stock.inventaires.cloture]
mots_cles: [inventaire, pointage, scanner, qr code, caméra, écart, perdu]
---
## Pointer

1. **Inventaires**, puis ouvrez l'inventaire d'un lieu : la liste des objets attendus est figée.
2. Pointez chaque objet trouvé : **caméra du téléphone** (scan des QR codes à la chaîne), douchette, saisie du code ou bouton **Trouvé**.
3. Comptez aussi les **pièces** du lieu.

Un objet attendu ailleurs est signalé ; un pointage se corrige.

## Clôturer (gestionnaires)

Pour chaque objet non trouvé : **Perdu ou volé**, **Il est ailleurs** ou **Laisser**. Pour chaque objet venu d'ailleurs : **Le ranger ici** ou **Laisser**. Les quantités de pièces comptées sont ajustées. Tout est enregistré en une fois, et noté dans le journal.

::: attention
Un seul inventaire peut être en cours par lieu.
:::
