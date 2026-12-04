---
titre: Activer et désactiver les modules
resume: La page Modules : une carte par module, son rôle, son auteur, qui y a accès, et l'activation ou la désactivation avec leurs conséquences.
ordre: 35
role_min: admin
routes: [core.parametres.modules, core.modules.activer, core.modules.desactiver, core.modules.details, core.modules.lot]
mots_cles: [modules, extensions, activer, désactiver, dépendance, version, mise à jour, auteur, configurer, documentation, indisponible, environnement, version retirée]
voir_aussi: [core.administration.modules-tiers, core.administration.parametres-modules, core.administration.catalogue-versions]
---
**Administration → Paramètres généraux → Modules** présente une **carte par module**, à la manière de la page Extensions de Paheko.

## Lire une carte

- **L'icône, le nom et une phrase** qui dit à quoi sert le module.
- **Les pastilles** :
  - **Actif** ou **Inactif** ;
  - **Officiel** pour un module livré avec le portail. Un module d'un autre auteur porte **Vérifié par Blobora**, **Vérifié** ou **Non vérifié** : voir l'article sur les modules d'autres auteurs ;
  - **Indisponible** quand le module ne peut pas être activé, avec la raison écrite sur la carte : fichier de description invalide, portail trop ancien, ou module **réservé à d'autres environnements** (voir plus bas) ;
  - **Version retirée** quand le projet a retiré la version installée (version vulnérable ou défectueuse) : mettez-la à jour dès qu'une version plus récente est disponible.
- **Par…** : l'auteur du module, avec un lien vers son site.
- **La version** installée.
- **L'accès**, calculé à partir des droits du module :
  - « [[Contributeur:pluriel]] et plus », « Gestionnaires et administrateurs », « Administration seulement »… ;
  - **Public** quand le module publie des pages visibles sans connexion (catalogue, site WordPress).
- **Nécessite** : les modules dont il a besoin. **Utilisé par** : les modules actifs qui ont besoin de lui.

En haut de la page, la carte du **portail** donne sa version et mène aux **Nouveautés**. Les onglets **Tous**, **Actifs** et **Inactifs** filtrent la liste.

## Mises à jour disponibles

Une fois par jour, le portail lit le **catalogue des versions** du projet, signé pour qu'on ne puisse pas le falsifier. Quand une version plus récente existe :

- la carte du module porte le badge **Mise à jour disponible**, avec les nouveautés ;
- l'onglet **Mises à jour** réunit ces modules, et le portail lui-même s'il est concerné ;
- l'accueil vous le rappelle dans **À faire**.

Une version qui demande un portail plus récent est signalée comme telle : mettez d'abord le portail à jour.

Rien n'est installé tout seul. Le **portail** et les **modules officiels** se mettent à jour d'un clic : bouton **Mettre à jour** sur leur carte, ou **Tout mettre à jour** dans l'onglet **Mises à jour** (voir l'aide **Mettre à jour le portail et les modules**). L'onglet **Disponibles** liste les modules officiels que vous pouvez **installer** depuis le catalogue. Les modules d'autres auteurs se mettent encore à jour en **remplaçant leurs fichiers** (lien **Comment faire**). La carte du portail indique quand la dernière vérification a eu lieu, ou pourquoi elle a échoué.

## Les boutons

| Bouton | Ce qu'il fait |
|---|---|
| **Ouvrir** | mène à l'espace du module (module actif) |
| **Configurer** | mène aux réglages du module ; pour le Stock, à ses référentiels |
| **Documentation** | ouvre l'aide du module. Pour un module **inactif**, seule sa **présentation** s'ouvre, pour vous aider à décider de l'activer ; son aide complète apparaît une fois le module activé |
| **Détails** | ouvre la fiche complète du module, décrite plus bas |
| **Activer** / **Désactiver** | voir ci-dessous |
| **Accepter…** | pour un module d'un autre auteur pas encore accepté : voir l'article dédié |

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
**Les données sont conservées** : réactiver le module les retrouve telles quelles. Prévenez tout de même les [[personne:pluriel]] qui l'utilisent. Un module désactivé disparaît de leur menu, et ses contenus publics disparaissent du site WordPress.
:::

Chaque activation et chaque désactivation est notée dans le **journal**, avec votre nom.

## Modules réservés à certains environnements

Un module peut n'être prévu que pour certains **environnements** du portail (voir l'article « Environnement du portail ») : un outil réservé aux copies d'essai, par exemple, n'a rien à faire sur le portail réel. Ailleurs, il est **Indisponible**, et la carte dit pourquoi : « réservé aux environnements Pré-production, Recette… ; ce portail est en Production ».

- Il n'est **jamais chargé** : aucune page, aucun menu, aucune tâche automatique.
- Il ne peut être ni activé, ni installé depuis **Ajouter un module**.
- S'il était déjà actif (une base de recette restaurée sur le portail réel, par exemple), il le reste, mais n'est pas chargé : **Administration → Maintenance**, section **Environnement**, le signale. Ses données sont conservées, et il revient seul dans un environnement prévu.

La fiche **Détails** indique, dans **Présentation**, les environnements où le module fonctionne (« tous » pour la plupart des modules).

## Les détails d'un module

**Détails** ouvre une fiche en sections, dans une fenêtre au-dessus de la page. Sans JavaScript, la fiche s'ouvre comme une page ordinaire.

Chaque section est un **volet** : touchez son titre pour l'ouvrir ou le replier. Le petit triangle à droite du titre pointe **vers le bas** quand le volet est replié, **vers le haut** quand il est ouvert.

- **Présentation** : description, auteur, licence, environnements où le module fonctionne, niveau de confiance, liens (code source, signaler un problème…).
- **Version** : version installée, dates d'installation, d'activation ou de désactivation, et d'acceptation pour un module d'un autre auteur.
- **Dépendances** : ce dont le module a besoin, et qui a besoin de lui.
- **Ce que le module ajoute** :
  - espace, menus, tuiles et « À faire » de l'accueil, actions rapides ;
  - tâches automatiques, avec leur dernière exécution ;
  - événements, contenus publics, commandes.
- **Droits** : chaque permission du module et les rôles qui l'ont.
- **Données** : préfixe de ses tables, mises à jour de la base appliquées ou en attente, corbeille, champs personnalisés, démonstration.
- **Confidentialité** : services extérieurs contactés (Paheko, Nextcloud…).
- **Notes de version**, tout en bas : le journal propre au module, une ligne par version. Par exemple : **Version 1.5.0 (28/11/2026)** — ce qui a changé. Chaque module évolue à son rythme, indépendamment du portail et des autres modules.

## Agir sur plusieurs modules à la fois

1. Cochez les modules voulus, ou cochez **Tout sélectionner**.
2. Choisissez **Activer** ou **Désactiver**, puis **Appliquer aux modules cochés**.
3. Une seule page de confirmation réunit tout : les modules activés ou désactivés en plus à cause des dépendances, et tout ce qui va disparaître.

Un module d'un autre auteur pas encore accepté est écarté du lot : il s'accepte une première fois seul, avec votre mot de passe.

