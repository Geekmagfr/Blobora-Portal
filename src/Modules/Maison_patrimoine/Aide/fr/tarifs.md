---
titre: Noter les tarifs de l'énergie
resume: Prix du kWh ou du m³, abonnement et détail des taxes, datés.
ordre: 64
role_min: gestionnaire
routes: [maison_patrimoine.tarifs, maison_patrimoine.tarifs.nouveau, maison_patrimoine.tarifs.edition]
mots_cles: [tarif, prix, kWh, m³, électricité, gaz, eau, rachat solaire, heures creuses, heures pleines, abonnement, accise, CTA, TVA, taxe]
voir_aussi: [maison_patrimoine.frais, maison_patrimoine.qui-voit-quoi]
---
La page **Tarifs de l'énergie** garde l'historique des prix de l'électricité, du gaz, de l'eau et du rachat solaire. Seuls les gestionnaires et les administrateurs la voient.

## Ajouter un tarif

Choisissez l'énergie, l'option, la date d'effet et le prix TTC au kWh, ou au m³ pour l'eau. Le prix accepte cinq décimales, par exemple 0,2516. L'abonnement mensuel et le fournisseur sont facultatifs.

Les heures pleines et les heures creuses n'existent que pour l'électricité. Les autres énergies ont l'option Base.

## Un tarif court jusqu'au suivant

Un tarif vaut de sa date d'effet jusqu'à la veille du tarif suivant de même énergie et même option. Il n'y a jamais de trou ni de chevauchement. Quand le prix change, choisissez **Nouveau prix** : l'ancien tarif reste pour les périodes passées.

**Modifier** sert à corriger une erreur de saisie. Supprimer un tarif prolonge le précédent jusqu'au suivant.

## Le détail des taxes

Le détail est facultatif : accise, CTA, TVA, acheminement, redevances. Recopiez les montants de votre facture, sur le prix ou sur l'abonnement. Le portail ne connaît aucun taux et ne change jamais le prix TTC.
