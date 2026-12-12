---
titre: Prêter un jouet
resume: Prêter un ou plusieurs jouets, enregistrer le retour, prolonger, suivre les retards et les rappels.
ordre: 42
role_min: contributeur
routes: [coffre_jouets.prets, coffre_jouets.prets.nouveau]
mots_cles: [prêt, prêter, emprunteur, retour, prolonger, retard, rappel, courriel]
voir_aussi: [coffre_jouets.fiche-jouet, coffre_jouets.reglages]
---
## Prêter

Depuis la fiche d'un jouet (section **Prêt**), ou avec **Prêter un jouet** (action rapide, ou **Coffre à jouets → Prêts**) pour en prêter plusieurs à la même personne.

- **Emprunteur** : une personne déjà connue du portail, ou un nouvel emprunteur (prénom et nom), si votre rôle permet de créer des personnes.
- **Prêté le** : aujourd'hui par défaut, jamais une date future (pas de réservation).
- **Retour prévu le** : laissé vide, le portail propose la durée réglée par les gestionnaires (30 jours par défaut).

Un jouet ne peut avoir qu'un prêt en cours. Un jouet sorti, dans la corbeille ou déjà prêté est refusé ; pour plusieurs jouets, c'est tout ou rien : si un seul est refusé, rien n'est prêté.

Un compte Lecteur voit qu'un jouet est prêté, jamais à qui.

## Retour et prolongation

Sur la fiche ou dans la liste des prêts :

- **Enregistrer le retour** : date (aujourd'hui par défaut), état au retour (s'il est indiqué, il devient l'état du jouet), commentaire ;
- **Prolonger** : nouvelle date de retour prévue, notée dans le journal.

## Retards et rappels

Un prêt est **en retard** quand sa date de retour prévue est dépassée. Les retards apparaissent dans l'onglet **En retard**, sur l'accueil du Coffre à jouets et dans « À faire ».

Chaque jour, si l'envoi des courriels est activé, le portail écrit **à la personne qui a enregistré le prêt** la liste de ses prêts en retard, au plus une fois par semaine pour un même prêt. L'emprunteur ne reçoit rien.
