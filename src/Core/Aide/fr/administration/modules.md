---
titre: Activer et désactiver les modules
resume: La page Modules : une carte par module, son rôle, son auteur, qui y a accès, et l'activation ou la désactivation avec leurs conséquences.
ordre: 35
role_min: admin
routes: [core.parametres.modules, core.modules.activer, core.modules.desactiver]
mots_cles: [modules, extensions, activer, désactiver, dépendance, version, auteur, configurer, documentation]
voir_aussi: [core.administration.parametres-modules, core.administration.catalogue-versions]
---
**Administration → Paramètres généraux → Modules** présente une **carte par module**, à la manière de la page Extensions de Paheko.

## Lire une carte

- **L'icône, le nom et une phrase** qui dit à quoi sert le module.
- **Les pastilles** :
  - **Actif** ou **Inactif** ;
  - **Officiel** pour un module livré avec le portail ;
  - **Indisponible** quand le module ne peut pas être activé, avec la raison écrite sur la carte : fichier de description invalide, portail trop ancien…
- **Par…** : l'auteur du module, avec un lien vers son site.
- **La version** installée.
- **L'accès**, calculé à partir des droits du module :
  - « Bénévoles et plus », « Gestionnaires et administrateurs », « Administration seulement »… ;
  - **Public** quand le module publie des pages visibles sans connexion (catalogue, site WordPress).
- **Nécessite** : les modules dont il a besoin. **Utilisé par** : les modules actifs qui ont besoin de lui.

En haut de la page, la carte du **portail** donne sa version et mène aux **Nouveautés**. Les onglets **Tous**, **Actifs** et **Inactifs** filtrent la liste.

## Les boutons

| Bouton | Ce qu'il fait |
|---|---|
| **Ouvrir** | mène à l'espace du module (module actif) |
| **Configurer** | mène aux réglages du module ; pour le Stock, à ses référentiels |
| **Documentation** | ouvre l'aide du module. Pour un module **inactif**, seule sa **présentation** s'ouvre, pour vous aider à décider de l'activer ; son aide complète apparaît une fois le module activé |
| **Activer** / **Désactiver** | voir ci-dessous |

## Activer un module

**Activer** ouvre une page de confirmation.

- Si le module a besoin d'autres modules inactifs, la page les nomme : ils sont **activés en même temps**. Par exemple, activer **Adhérents** active aussi la **Caisse**.
- Si le module ajoute des tables à la base, la confirmation mène à l'écran **Mettre à jour**, qui redemande votre mot de passe. Le portail est indisponible pendant ces quelques secondes.

## Désactiver un module

**Désactiver** montre d'abord **tout ce qui va disparaître** :

- les modules qui en dépendent, désactivés avec lui : désactiver la **Caisse** désactive aussi **Adhérents** ;
- les espaces et leurs menus, les tuiles et les « À faire » de l'accueil, les actions rapides ;
- les tâches automatiques, les contenus publics, les messages envoyés automatiquement ;
- leurs articles dans l'aide.

::: attention
**Les données sont conservées** : réactiver le module les retrouve telles quelles. Prévenez tout de même les bénévoles. Un module désactivé disparaît de leur menu, et ses contenus publics disparaissent du site WordPress.
:::

Chaque activation et chaque désactivation est notée dans le **journal**, avec votre nom.
