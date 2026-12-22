---
titre: Configurer un planning de garde
resume: Rythmes, passages, calendrier français et compteurs annuels.
ordre: 32
routes: [coparentalite.accueil, coparentalite.enfant, coparentalite.enregistrer, coparentalite.exporter_ics, coparentalite.exporter_pdf, coparentalite.exporter_pmd]
mots_cles: [planning, garde, alternance, vacances]
---

## Règles du planning

Le planning est rattaché à un enfant visible dans votre espace. Les parents rattachés peuvent configurer et consulter les règles; les autres comptes visibles disposent de la consultation selon leurs droits.

## Configurer le rythme

Choisissez le parent qui commence à la date de départ, un rythme proposé ou un motif personnalisé, l’heure et le lieu des passages. Un motif personnalisé est une suite de durées en jours séparées par des virgules; les parents alternent entre les durées. Le fuseau de calcul est `Europe/Paris`.

Les jours équivalents sont calculés à partir des heures d’hébergement, puis divisés par 24. Les nuits sont comptées à part. Les fériés suivent le motif normal; les samedis et dimanches fériés sont signalés dans la liste. Les vacances peuvent suivre le rythme normal, être partagées en deux, alterner par période ou être remplacées par des plages datées saisies manuellement.

## Calendrier français

Choisissez la zone A, B, C ou Corse. Les périodes officielles disponibles sont affichées avec leurs dates; un calendrier non publié n’est pas inventé. Le département permet d’inclure les jours fériés locaux d’Alsace-Moselle.

En mode « moitié », le premier parent choisi reçoit la première moitié de chaque période officielle; si le nombre de jours est impair, cette moitié contient le jour supplémentaire. En mode « périodes alternées », chaque période officielle passe au parent suivant. Les plages personnalisées suivent le format inclusif `AAAA-MM-JJ/AAAA-MM-JJ:a` ou `:b`, séparées par un point-virgule.

## Compteurs

Le rapport est regroupé par année civile. Il présente pour chacun des parents les jours équivalents, les nuits, les jours fériés et la part des fériés tombant le week-end. Un changement de planning augmente sa version et est ajouté au journal du portail.

Depuis la fiche de l’enfant, téléchargez le rapport annuel PDF, la source Portable Markdown ou le calendrier ICS. Le prénom de l’enfant est absent des exports par défaut; un lien séparé permet de l’ajouter au PDF et aux événements ICS. Le PDF contient la répartition des jours et des nuits, le calendrier jour par jour, les jours fériés, les vacances scolaires et leurs sources; il est généré à la demande et n’est pas conservé par le noyau. Le fichier PMD est éditable; le lecteur PMD calcule sa mise en page, sans garantie de pagination identique.
