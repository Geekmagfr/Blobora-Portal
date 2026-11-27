---
titre: Vendre ou sortir un objet
resume: Enregistrer une vente, un don, une destruction, une perte ou un transfert ; la fiche passe en archives.
ordre: 10
role_min: gestionnaire
routes: [stock.sorties.formulaire]
mots_cles: [vente, vendre, don, détruit, perdu, volé, transfert, archive, prix]
---
1. Sur la fiche, touchez **Vendre / Sortir**.
2. Choisissez le type : vendu, donné, détruit, perdu ou volé, transféré.
3. Indiquez la date, l'**acquéreur ou destinataire** (obligatoire pour une vente, un don ou un transfert) et, pour une vente, le **prix** (le prix envisagé est proposé ; 0 pour une vente symbolique).
4. **Enregistrer la sortie** : la fiche est archivée, toujours consultable.

La sortie est refusée tant qu'un prêt ou une réservation est en cours ; les interventions ouvertes sont annulées. Un objet confié ne se vend pas : il se rend à son propriétaire, ou devient un don.

::: si-module caisse
Pour une vente, la case **Encaisser maintenant** (cochée par défaut) enregistre aussi l'encaissement dans la caisse : choisissez le moyen de paiement et la caisse. Sinon, la fiche archivée propose d'encaisser plus tard.
:::

::: attention
**Annuler la sortie** (avec un motif) remet l'objet en stock. Si la vente avait été encaissée, pensez à annuler aussi l'encaissement.
:::
