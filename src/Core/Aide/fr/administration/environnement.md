---
titre: Environnement du portail
resume: Production ou copie d'essai : ce qui change hors production, et comment déclarer ou changer l'environnement.
ordre: 72
role_min: admin
routes: []
mots_cles: [environnement, production, préproduction, pré-production, recette, qualification, développement, essai, copie, bandeau, spécimen, var/config.php]
voir_aussi: [core.administration.maintenance-demo, core.administration.courriels, core.administration.mises-a-jour]
---
Un même portail peut exister en plusieurs exemplaires : le **portail réel**, que vous utilisez au quotidien, et des **copies d'essai** pour vérifier une nouveauté avant de l'installer pour de bon. Chaque exemplaire déclare ce qu'il est : c'est son **environnement**.

| Environnement | À quoi il sert |
|---|---|
| **Production** | le portail réel, utilisé au quotidien |
| **Pré-production** | dernière vérification avant la production, avec une copie des vraies données |
| **Recette** | validation des nouveautés par les utilisateurs |
| **Qualification** | essais techniques |
| **Développement** | poste ou serveur de développement |

## Ce qui change hors production

Sur une copie d'essai, le portail ne joint **jamais** une vraie personne ni une autre application :

- les **courriels** sont redirigés vers l'**adresse de contrôle** du portail, avec le nom de l'environnement dans l'objet (« [Recette] … ») et le destinataire d'origine en tête du message. Sans adresse de contrôle, ils sont seulement enregistrés dans le journal technique ;
- les **envois vers d'autres applications** (écritures dans Paheko, messages dans Nextcloud Talk) sont **retenus** : ils apparaissent dans **Administration → Maintenance**, section **Environnement**, où vous pouvez les abandonner. Ils ne partent jamais depuis une copie d'essai ;
- les **documents officiels** (pièces numérotées, reçus) portent la mention « SPÉCIMEN » ;
- les moteurs de recherche n'indexent aucune page.

Seule exception : la **publication du catalogue des versions** (outil du mainteneur du projet) est réelle hors production, et bloquée en production. Quand un module qui publie le catalogue est actif, le bandeau le rappelle : « Publication du catalogue : réelle ».

Certains modules ne fonctionnent que dans certains environnements : ailleurs, ils sont **Indisponibles** et rien d'eux n'est chargé (voir l'article « Modules »). Maintenance signale ceux qui restent marqués actifs sans être chargés.

Un **bandeau de couleur** rappelle l'environnement en haut de chaque page : **orange** en pré-production, **bleu** en recette et en qualification, **violet** en développement. Le titre de l'onglet et le nom de l'application installée sur le téléphone commencent aussi par le nom de l'environnement. En production, il n'y a ni bandeau ni préfixe.

En général, une copie d'essai est faite en restaurant une sauvegarde de la production : elle garde alors les réglages des courriels, de Paheko et de Talk. Grâce à l'environnement, ces réglages ne servent à rien d'autre qu'à des essais.

## Déclarer l'environnement

- **Nouvelle installation** : l'assistant d'installation vous demande l'environnement.
- **Portail installé avant cette fonction** : l'écran **Mettre à jour le portail** pose la question une seule fois. Si ce portail est celui que vous utilisez au quotidien, choisissez **Production** : rien ne change pour vous. Tant que la question n'a pas de réponse, le portail est considéré comme la production, et l'accueil des administrateurs le rappelle.
- **En ligne de commande** : `bin/console environnement:declarer recette` (ajoutez `--courriel-controle adresse@exemple.org` pour une copie d'essai).

Si l'hébergement ne permet pas au portail de modifier son propre fichier de configuration, il vous donne la ligne à ajouter vous-même.

## Changer l'environnement

L'environnement se règle dans le fichier de configuration du portail, `var/config.php`, **jamais depuis l'administration** : une copie d'essai ne doit pas pouvoir se déclarer production par un simple clic. Modifiez la clé `environnement` :

```php
'environnement' => [
    'nom' => 'recette',
    'courriel_controle' => 'essais@exemple.org',
],
```

Les noms s'écrivent sans accent : `production`, `preproduction`, `recette`, `qualification`, `developpement`. Un nom mal écrit empêche le portail de démarrer, avec un message qui l'explique.

Pour un essai particulier, vous pouvez changer le sort d'un seul effet, par exemple envoyer de vrais courriels en pré-production le temps d'un test :

```php
'environnement' => [
    'nom' => 'preproduction',
    'effets' => ['courriel' => 'reel'],
],
```

Les effets sont `courriel`, `service_externe`, `document_officiel`, `indexation_publique` et `publication_catalogue` ; les valeurs, `reel`, `simule` et `bloque`. Une protection relâchée est rappelée dans le bandeau et signalée dans la page Maintenance.
