---
titre: Consultation publique, maintenance et démonstration
resume: Ouvrir le catalogue au public, vérifier la cohérence des données, essayer le portail avec des données fictives.
ordre: 70
role_min: admin
routes: [core.public, core.entretien, core.demo]
mots_cles: [catalogue, public, wordpress, orphelins, sauvegarde, démo, tâches, cron]
---
## Consultation publique

Désactivée par défaut. Une fois activée, le catalogue public montre les objets **disponibles** dont la destination est publiée (Prêt et Vente par défaut), avec leurs photos et les seuls champs marqués « visible en public ». Jamais de tiers, de lieu ni de commentaire interne. Le site WordPress de l'association peut l'afficher avec l'extension *portail-asso-wp*.

## Maintenance

Versions, espace disque, **contrôles de cohérence** (photos introuvables, disponibilités, quantités) avec un bouton **Réparer**, et **fichiers orphelins** à supprimer après 7 jours. Pensez aussi à la sauvegarde régulière décrite dans la documentation d'installation.

Les administrateurs y trouvent aussi les **sauvegardes de mise à jour** : celles que le portail fait avant chaque mise à jour depuis l'interface, gardées 7 jours. Vous pouvez télécharger la base de données de chacune (mot de passe redemandé, téléchargement journalisé) ou la supprimer. Voir l'aide **Mettre à jour le portail et les modules**.

## Tâches automatiques

Le portail fait seul un peu de ménage : sessions et tentatives de connexion anciennes, corbeille, vérifications quotidiennes, notifications, et les tâches des modules actifs. Chaque tâche a sa carte, avec son dernier compte rendu :

- **OK** : tout s'est bien passé.
- **À regarder** : la tâche a réussi, mais une personne doit agir (par exemple, des fichiers qui ne servent plus attendent leur suppression).
- **Erreur** : la tâche a échoué. Elle sera relancée au prochain passage.

**Lancer toutes les tâches maintenant** les exécute tout de suite. Le bloc **Pour l'hébergeur** donne la ligne à ajouter au cron du serveur. Sur un hébergement sans cron, il permet aussi de générer une **adresse secrète** à appeler depuis un service externe. Sans l'un ni l'autre, les tâches tournent à la connexion d'un gestionnaire si rien n'a tourné depuis 24 heures.

## Démonstration

Charge un jeu de données fictives complet, avec quatre comptes de démo, **seulement sur un portail sans données réelles**. Une bannière le signale sur toutes les pages. La suppression n'efface que les données de démonstration.
