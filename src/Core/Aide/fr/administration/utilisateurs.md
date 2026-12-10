---
titre: Gérer les comptes
resume: Créer un compte, inviter la personne ou lui donner un mot de passe provisoire, choisir son rôle, désactiver ou anonymiser.
ordre: 20
role_min: admin
routes: [core.utilisateurs, core.utilisateurs.fiche, core.utilisateurs.nouveau]
mots_cles: [utilisateur, compte, [[contributeur]], rôle, invitation, mot de passe provisoire, mot de passe oublié]
voir_aussi: [core.compte.roles]
---
## Créer un compte

**Administration › Utilisateurs › Nouveau** : identifiant, nom affiché, adresse de courriel (facultative, mais nécessaire pour une invitation et pour « Mot de passe oublié ? »), rôle, puis le **premier mot de passe** :

- **Envoyer une invitation par courriel** (proposé par défaut quand c'est possible) : la personne reçoit son identifiant et un lien valable **7 jours** pour choisir elle-même son mot de passe. Vous ne le connaissez jamais et n'avez rien à lui transmettre. Elle ne peut pas se connecter avant d'avoir ouvert le lien ; ensuite, elle est connectée directement.
- **Mot de passe provisoire** : vous le choisissez et le communiquez vous-même à la personne ; elle devra le changer à sa première connexion. C'est le seul choix pour un compte sans adresse, ou quand l'envoi des courriels est désactivé ou l'adresse du portail inconnue (**Maintenance** indique pourquoi).

## Suivre une invitation

- Dans la liste et sur la fiche, **Invitation envoyée le …** tant que la personne n'a pas choisi son mot de passe, puis **Invitation expirée** au-delà de 7 jours.
- **Renvoyer l'invitation** (sur la fiche) : un nouveau lien de 7 jours part, l'ancien ne fonctionne plus. Pensez-y si la personne n'a rien reçu (indésirables) ou si vous avez corrigé son adresse.
- Attribuer un mot de passe provisoire, désactiver ou supprimer le compte annule l'invitation en cours.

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
