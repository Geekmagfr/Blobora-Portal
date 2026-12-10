---
titre: Gérer les comptes
resume: Créer un compte, choisir son rôle, donner un mot de passe provisoire, désactiver ou anonymiser.
ordre: 20
role_min: admin
routes: [core.utilisateurs, core.utilisateurs.fiche, core.utilisateurs.nouveau]
mots_cles: [utilisateur, compte, [[contributeur]], rôle, mot de passe provisoire, mot de passe oublié]
voir_aussi: [core.compte.roles]
---
## Créer un compte

**Administration › Utilisateurs › Nouveau** : identifiant, nom affiché, adresse de courriel (facultative, mais nécessaire pour « Mot de passe oublié ? »), rôle et **mot de passe provisoire**. Communiquez-le vous-même à la personne : elle devra le changer à sa première connexion.

## Sur la fiche d'un compte

- **Mot de passe provisoire** : en cas d'oubli ; les appareils de la personne sont déconnectés, un lien « Mot de passe oublié » encore valable est annulé, et une alerte part à son adresse (sans le mot de passe).
- **Déconnecter les appareils** : ferme toutes ses sessions, y compris dans les applications connectées (Nextcloud).
- **Désactiver** : la connexion devient impossible, l'historique reste intact. **Réactiver** pour revenir en arrière.
- **Anonymiser** : supprime le compte en gardant le journal (« Utilisateur supprimé »).

## Mot de passe oublié

Quand l'envoi des courriels est activé, chaque personne dont le compte a une **adresse de courriel** peut recevoir elle-même un lien pour choisir un nouveau mot de passe, depuis la page de connexion. Vous n'avez plus à lui transmettre de mot de passe.

- Dans la liste des comptes, le repère **Sans adresse de courriel** signale les personnes qui ne pourront pas utiliser ce lien : pour elles, le mot de passe provisoire reste le seul recours.
- Le lien est réservé aux comptes actifs ; un compte désactivé ou supprimé ne reçoit rien, et ses liens en cours sont annulés.
- **Maintenance** indique si le lien est proposé sur la page de connexion, et sinon pourquoi.

::: attention
Les administrateurs peuvent aussi recevoir ce lien : la boîte de courriel d'un administrateur donne donc accès à l'administration du portail. Protégez-la bien. L'alerte envoyée à chaque changement de mot de passe permet de repérer un changement fait à votre insu.
:::

::: attention
Le dernier administrateur actif ne peut être ni désactivé ni rétrogradé.
:::
