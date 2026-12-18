---
titre: Suivre le crédit immobilier
resume: Importer l'échéancier de la banque et voir ce qui est remboursé et ce qui reste dû.
ordre: 66
role_min: gestionnaire
routes: [maison_patrimoine.credits, maison_patrimoine.credits.nouveau, maison_patrimoine.credits.fiche, maison_patrimoine.credits.edition, maison_patrimoine.credits.import]
mots_cles: [crédit, prêt, emprunt, échéancier, tableau d'amortissement, mensualité, capital restant dû, intérêts, assurance emprunteur, renégociation, remboursement anticipé, CSV]
voir_aussi: [maison_patrimoine.frais, maison_patrimoine.qui-voit-quoi]
---
La page **Crédit immobilier** suit vos prêts à partir du tableau d'amortissement de la banque. Seuls les gestionnaires et les administrateurs la voient.

## Ajouter un crédit

Choisissez **Ajouter un crédit**, puis indiquez le libellé, le capital emprunté et la date de début. L'établissement prêteur est facultatif. Précisez si l'assurance est **comprise** dans l'échéancier du prêt ou **séparée**, avec son propre échéancier.

## Importer l'échéancier

1. Sur la fiche du crédit, choisissez **Importer un échéancier**.
2. Envoyez le fichier CSV de la banque, ou copiez les lignes depuis un tableur et collez-les.
3. L'**aperçu** montre ce qui a été lu. Associez chaque colonne : date, capital, intérêts, assurance, capital restant dû. Choisissez **Actualiser l'aperçu** après un changement.
4. Choisissez **Enregistrer l'échéancier**. Rien n'est enregistré avant.

Les dates doivent être croissantes. Le portail vérifie aussi, à un euro près, que le capital amorti égale le capital emprunté et que le capital restant dû suit ligne à ligne. En cas d'écart, vérifiez les colonnes ; vous pouvez enregistrer malgré l'écart en le confirmant.

Une assurance séparée s'importe de la même façon, en choisissant **Échéancier de l'assurance**. Les deux s'additionnent par date.

## Renégociation ou remboursement anticipé

Importez le nouvel échéancier avec sa **date d'effet**. Il remplace l'ancien à partir de cette date ; l'ancien reste pour les échéances antérieures. Un échéancier importé par erreur se retire avec **Retirer** : le précédent reprend effet.

## Les indicateurs

La fiche donne, à la date du jour, ce qui est déjà remboursé et ce qui reste dû, en capital, intérêts et assurance, le nombre d'échéances payées et restantes, et le temps jusqu'à la dernière échéance. Une échéance est supposée payée dès que sa date est passée.

Ces indicateurs sont une aide de suivi : le décompte de votre banque fait foi.
