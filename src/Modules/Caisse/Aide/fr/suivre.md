---
titre: Suivre les encaissements et les caisses
resume: Voir ses encaissements, le solde des caisses, et exporter pour la comptabilité.
ordre: 30
routes: [caisse.accueil, caisse.export, caisse.export.comptable]
mots_cles: [liste, solde, export, csv, comptabilité, tableur]
---
- Un **bénévole** voit ses propres encaissements.
- Un **gestionnaire** voit tout : filtres par période, nature, moyen, caisse, personne qui a encaissé, remise en banque, et annulés ou non.

Le **solde d'une caisse** (espèces et chèques encaissés, ni annulés ni remis) est calculé, jamais saisi.

::: gestionnaires
**Exporter (CSV)** produit la liste filtrée ; **Export comptable (CSV)** produit une ligne par écriture (date, pièce, libellé, comptes débité et crédité, montant), à importer dans Paheko ou dans un tableur.
:::
