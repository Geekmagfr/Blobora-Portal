---
titre: Mettre à jour le portail et les modules
resume: Mettre à jour d'un clic le portail et les modules officiels, en installer de nouveaux, ce qui est vérifié et sauvegardé, ce qui se passe en cas d'échec, la page de secours et le retour à la version précédente.
ordre: 45
role_min: admin
routes: [core.mises_a_jour, core.mises_a_jour.progression, core.mises_a_jour.retour]
mots_cles: [mise à jour, mettre à jour, nouvelle version, installer un module, disponibles, tout mettre à jour, sauvegarde, retour arrière, revenir à la version précédente, annuler une mise à jour, secours, maintenance, archive, signature]
voir_aussi: [core.administration.modules, core.administration.ajouter-module, core.administration.catalogue-versions, core.administration.maintenance-demo]
---
::: astuce
**Qui est concerné ?** Les **administrateurs** d'un portail installé **à partir de l'archive** (hébergement mutualisé, par FTP). Un portail installé avec **Git** se met à jour sur le serveur, avec `git pull && ./deploy.sh` : le bouton ne lui est pas proposé.
:::

## Ce que fait la mise à jour

Quand le catalogue signé annonce une version plus récente, **Paramètres généraux → Modules** affiche le badge **Mise à jour disponible** et un bouton :

- **Mettre à jour le portail**, sur la carte du portail ;
- **Mettre à jour**, sur la carte d'un module officiel (Stock, Caisse…) ;
- **Tout mettre à jour**, en tête de l'onglet **Mises à jour**, quand plusieurs versions attendent ;
- **Installer**, dans l'onglet **Disponibles**, pour un module officiel pas encore installé ;
- **Ajouter un module**, pour téléverser l'archive `.zip` signée d'un module (voir l'aide **Ajouter un module**).

Rien ne s'installe tout seul : c'est vous qui lancez l'opération. Un module d'un autre auteur (`extensions/`) se met à jour **seul**, depuis le catalogue signé de son auteur, avec le même déroulé (voir l'aide **Modules d'autres auteurs**).

## Ce qui sera installé : le plan

L'écran de confirmation montre **tout ce qui va changer**, avant de commencer. Le portail calcule ce qu'il faut pour que tout reste compatible :

- un module qui demande une version plus récente du portail **entraîne le portail** (mention « ajouté pour rester compatible ») ;
- une nouvelle version du portail **entraîne les modules actifs** qui ne l'accepteraient plus, dans leur dernière version ;
- installer un module **installe aussi les modules dont il a besoin** (par exemple Caisse pour Adhérents) ;
- si un module **actif** n'a pas encore de version compatible avec le nouveau portail, la mise à jour est **bloquée** et l'écran explique pourquoi ; vous pouvez attendre, ou désactiver ce module (ses données restent) ;
- un module **désactivé** qui ne serait plus compatible ne bloque pas : il reste installé, sans pouvoir être activé.

Tout se fait en **une seule opération** : une sauvegarde, un retour arrière possible. Un module installé arrive **désactivé** : activez-le ensuite depuis la page Modules.

## Avant de commencer : les contrôles

L'écran de confirmation vérifie, **avant de toucher à quoi que ce soit** :

| Contrôle | S'il n'est pas bon |
|---|---|
| Installation par archive, site servi depuis `public/` | Mettez à jour par Git (`./deploy.sh`) ou par FTP. |
| Mises à jour permises par la configuration du serveur | Votre hébergeur ou votre informaticien les a coupées (`'mises_a_jour' => ['installer' => false]` dans `var/config.php`). |
| Aucune autre mise à jour en cours | Terminez-la ou annulez-la (page de secours). |
| Version installable annoncée par le catalogue | Attendez la prochaine vérification quotidienne, ou lancez-la depuis **Maintenance**. |
| Version de PHP et extensions (zip, sodium, zlib) | Demandez à votre hébergeur une version de PHP plus récente. |
| Le serveur web peut remplacer les fichiers | Donnez-lui le droit d'écrire dans les dossiers cités, ou faites la mise à jour par FTP. |
| Espace disque suffisant | Libérez de la place (trois fois la taille de l'archive, plus la taille de la base). |
| Aucune migration de la base en attente | Appliquez-les d'abord (écran **Mise à jour de la base**). |

Un contrôle rouge empêche de lancer la mise à jour et dit quoi faire. Une ligne orange (temps d'exécution court, par exemple) prévient seulement.

## Lancer la mise à jour

1. Lisez les nouveautés affichées sous la version disponible.
2. Vérifiez que vous avez une **sauvegarde récente hors du serveur** : la sauvegarde automatique (ci-dessous) ne la remplace pas.
3. Saisissez votre **mot de passe**, puis touchez **Lancer la mise à jour**.

Le portail **relit le catalogue à l'instant** et vérifie sa signature : il n'installe jamais d'après une ancienne lecture.

::: attention
Pendant la mise à jour, le portail est **indisponible pour tout le monde**, quelques minutes en général. **Ne fermez pas la page de progression** : c'est elle qui conduit l'opération, étape par étape.
:::

## Les étapes

| Étape | Ce qui se passe |
|---|---|
| Télécharger et vérifier l'archive | L'archive est téléchargée depuis l'adresse du catalogue. Son **empreinte** doit être celle du catalogue signé, et **chaque fichier** doit porter la signature du projet. Sinon, elle est refusée et rien ne change. |
| Mettre le portail en maintenance | Les autres personnes voient « Mise à jour en cours ». |
| Sauvegarder la base de données | Toute la base est copiée dans `var/sauvegardes/<opération>/`, par petites tranches. |
| Remplacer le code | Les dossiers du portail, et le dossier de chaque module du plan, sont remplacés **en entier** ; l'ancien code est gardé à côté de la sauvegarde. `var/` (configuration, photos), `extensions/` et les modules hors du plan ne sont jamais touchés. |
| Mettre à jour la base de données | Le nouveau portail applique ses migrations. |
| Vérifier le nouveau portail | Version annoncée, base à jour, modules chargés. |
| Terminer | Le portail sort de maintenance. La mise à jour est notée dans le journal. |

## Si quelque chose échoue

- **Avant le remplacement du code** (téléchargement, empreinte, signature, sauvegarde) : rien n'a changé. Le portail sort de maintenance et l'écran affiche le motif.
- **Pendant le remplacement du code** : l'ancien code est remis aussitôt.
- **Après** (migration, vérification) : la base a pu changer. La page de progression vous emmène sur la **page de secours**, qui remet **la base, puis le code**, comme avant. Ne la fermez pas : elle se recharge toute seule jusqu'à la fin.

Dans tous les cas, le motif est noté dans le journal et dans l'historique des mises à jour, en bas de l'écran de confirmation.

## La page de secours

Si la page de progression a été fermée, ou si le serveur a été coupé pendant l'opération, le portail **reste en maintenance**. La page de maintenance propose alors la **page de secours** (`/mise-a-jour/secours`).

- Elle fonctionne **même si le nouveau code ne démarre pas** : elle vient de la version d'avant.
- Elle reconnaît le navigateur qui a lancé la mise à jour. Depuis un autre navigateur, identifiez-vous avec l'identifiant et le mot de passe d'un **administrateur**.
- Elle permet d'**annuler la mise à jour** : base et code reviennent comme avant.
- Pour **reprendre** au lieu d'annuler, rouvrez la page de progression depuis le navigateur qui a lancé la mise à jour (même adresse) : elle continue là où elle s'était arrêtée.

## Revenir à la version précédente

Une mise à jour s'est bien passée, mais la nouvelle version ne vous convient pas ? Pendant **7 jours**, l'onglet **Mises à jour** de **Paramètres généraux → Modules** affiche « Mise à jour vers … terminée le … » et le bouton **Revenir à la version précédente**.

- Le code **et** la base de données reviennent exactement à leur état d'avant la mise à jour. Un module installé par l'opération est retiré.
- **Tout ce qui a été saisi depuis la mise à jour est perdu** : prêts, fiches, paiements, comptes créés… L'écran de confirmation le dit avec un décompte tiré du journal (« 37 opérations enregistrées depuis le 03/12 à 16 h 40 »). Cochez la case et saisissez votre mot de passe pour confirmer.
- Le **journal**, lui, ne perd rien : les lignes écrites depuis la mise à jour sont remises après le retour, avec la mention de leur auteur quand son compte existe encore. Le journal garde ainsi la trace de ce qui a été défait.
- Les photos téléversées depuis restent sur le disque : devenues orphelines, elles sont proposées à la suppression par la **Maintenance**, après le délai habituel.
- Le retour se déroule comme une mise à jour : portail en maintenance, page de progression à ne pas fermer. La base actuelle est d'abord sauvegardée : si le retour échoue, tout revient comme juste avant lui, et vous pouvez réessayer.

Le bouton disparaît après 7 jours, si la sauvegarde a été supprimée, ou dès qu'une autre opération (mise à jour, installation) a eu lieu : on ne revient que d'**un seul cran**. Il n'est proposé que pour les mises à jour faites à partir de la version 1.22.0 du portail. Après un retour, vous serez peut-être déconnecté : reconnectez-vous.

## La sauvegarde automatique

- Elle contient la **base de données entière** et le **code remplacé**. Les photos et la configuration ne sont pas copiées : une mise à jour ne les modifie jamais.
- Elle est gardée **7 jours**, et au plus 3 à la fois, puis supprimée par la tâche quotidienne.
- Elle est listée dans **Maintenance → Sauvegardes de mise à jour** : date, versions, taille. Vous pouvez y **télécharger la base** (votre mot de passe est redemandé, et le téléchargement est noté dans le journal) ou **supprimer** une sauvegarde (le retour à la version précédente n'est alors plus possible).
- Elle sert au retour arrière automatique et au retour à la version précédente. Elle **ne remplace pas** votre sauvegarde régulière hors du serveur (voir l'aide **Maintenance**).

## Dernier recours : tout remettre à la main

Si même la page de secours ne répond pas, tout se trouve dans `var/sauvegardes/<opération>/` (le numéro d'opération est affiché sur la page de maintenance) :

1. Par FTP, pour chaque dossier ou fichier de `var/sauvegardes/<opération>/code/` : supprimez celui du même nom à la racine du portail, puis remettez celui de la sauvegarde à sa place (`src/Core` va dans `src/`).
2. Dans phpMyAdmin : videz la base (supprimez toutes ses tables), puis **Importer** le fichier `base.sql.gz`.
3. Supprimez `var/maintenance.json`, `var/mises-a-jour/en-cours.json` et `var/mises-a-jour/verrou`.

## Questions fréquentes

**Combien de temps cela prend-il ?** Quelques minutes en général : le téléchargement (une quinzaine de Mo) et la sauvegarde de la base sont les étapes les plus longues.

**Puis-je revenir à la version d'avant après une mise à jour réussie ?** Oui, pendant 7 jours, avec le bouton **Revenir à la version précédente** (voir plus haut). Tout ce qui a été saisi depuis est perdu, sauf le journal.

**Pourquoi le bouton n'apparaît-il pas ?** Il faut le rôle Administrateur, une installation par archive, des mises à jour permises par la configuration, et une version installable annoncée par le catalogue.

**Puis-je installer les modules dès l'installation du portail ?** Oui : dans l'assistant d'installation, section **Modules**, bouton **Voir les modules disponibles**. Les modules cochés sont téléchargés, vérifiés, installés et activés avec le portail. Si le serveur ne joint pas le catalogue, l'assistant le dit : installez le portail sans eux, puis décompressez leur archive dans `src/Modules/` par FTP.
