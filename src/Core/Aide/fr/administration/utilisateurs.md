---
titre: Gérer les comptes
resume: Créer un compte, choisir son rôle, donner un mot de passe provisoire, désactiver ou anonymiser.
ordre: 20
role_min: admin
routes: [core.utilisateurs, core.utilisateurs.fiche, core.utilisateurs.nouveau]
mots_cles: [utilisateur, compte, [[contributeur]], rôle, mot de passe provisoire]
voir_aussi: [core.compte.roles]
---
## Créer un compte

**Administration › Utilisateurs › Nouveau** : identifiant, nom affiché, rôle et **mot de passe provisoire**. Communiquez-le vous-même à la personne : elle devra le changer à sa première connexion.

## Sur la fiche d'un compte

- **Mot de passe provisoire** : en cas d'oubli ; les appareils de la personne sont déconnectés.
- **Déconnecter les appareils** : ferme toutes ses sessions, y compris dans les applications connectées (Nextcloud).
- **Désactiver** : la connexion devient impossible, l'historique reste intact. **Réactiver** pour revenir en arrière.
- **Anonymiser** : supprime le compte en gardant le journal (« Utilisateur supprimé »).

::: attention
Le dernier administrateur actif ne peut être ni désactivé ni rétrogradé.
:::
