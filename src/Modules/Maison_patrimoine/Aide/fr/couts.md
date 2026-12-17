---
titre: Suivre les coûts des travaux
resume: Budget, devis, factures, avoirs, paiements et aides.
ordre: 60
role_min: gestionnaire
routes: [maison_patrimoine.couts, maison_patrimoine.couts.nouvelle, maison_patrimoine.couts.edition]
mots_cles: [coût, budget, devis, facture, avoir, paiement, aide, reste à payer, export, CSV]
voir_aussi: [maison_patrimoine.qui-voit-quoi, maison_patrimoine.chantiers]
---
Cette partie n'est visible que des **gestionnaires** et des **administrateurs**.

## Les lignes

| Nature | Effet |
|---|---|
| Devis | Compte dans le coût attendu s'il est **retenu** |
| Facture | Remplace le devis auquel elle est rattachée, à hauteur de son montant |
| Avoir | Vient en déduction des factures |
| Paiement | Somme versée |
| Aide | Vient en déduction du coût si elle est **perçue** |

Tous les montants sont TTC et positifs. Rattachez factures, avoirs et paiements à leur **devis retenu** pour ne rien compter deux fois. Quand plus aucune facture n'est attendue, cochez **Devis soldé**.

## Les totaux

- **Coût attendu** : ce qui est facturé, plus ce qui reste à facturer sur les devis retenus.
- **Reste à payer** : les factures moins les paiements. S'il est négatif, il devient **Trop-perçu par l'artisan**.
- **Coût net** : le coût attendu moins les aides perçues. Les aides demandées ou accordées sont montrées à part.
- **Écart au budget** : seulement si un budget est indiqué.

## Toute la maison

**Coûts des travaux** additionne les chantiers engagés ; les chantiers envisagés sont comptés à part. Filtrez par état, type de travaux ou année, puis **Exporter en CSV** si besoin.

Cette version n'enregistre pas les fichiers des devis et des factures : notez leur **référence**.
