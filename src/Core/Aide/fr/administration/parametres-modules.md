---
titre: Paramètres et modules
resume: Nom et logo de l'association, sessions, exports, conservation des données, et activation des modules.
ordre: 30
role_min: admin
routes: [core.parametres]
mots_cles: [modules, activer, logo, session, cron, tâches]
---
## Paramètres de l'association

Nom, logo, durée de session, séparateur des exports CSV, durée de rétention de la corbeille et de conservation des tiers. Chaque modification est notée dans le journal.

## Activer ou désactiver un module

Dans **Modules**, cochez les modules à utiliser : Stock, Caisse, Adhérents (qui demande la Caisse), Messagerie, Aide… Après l'activation, le portail applique la mise à jour de la base si besoin.

Désactiver un module masque ses écrans, ses menus **et son aide**, sans toucher aux données : en le réactivant, tout revient.

## Tâches planifiées

Les purges et vérifications quotidiennes tournent seules, par un cron du serveur ou à la connexion d'un gestionnaire. **Exécuter maintenant** les lance tout de suite.
