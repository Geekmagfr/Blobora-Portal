# ADR 0028 — Talk affiché dans le portail, dans un cadre

- **Statut :** accepté (demande d'Eric du 27/11/2026), mis en œuvre en phase 30
- **Date :** 27 novembre 2026

## Contexte

« Messagerie » renvoyait vers Nextcloud : on quittait le portail, sa barre du bas et son en-tête. Dans l'application installée sur le téléphone, on se retrouvait dans un navigateur intégré, sans retour simple. Eric veut que Nextcloud s'ouvre en gardant la barre d'outils du portail.

Contraintes :
- par défaut, Nextcloud refuse d'être affiché dans un autre site (`frame-ancestors 'self'`), et aucun réglage de son interface ne le change ;
- les cookies de session ne passent dans un cadre que si les deux sites sont du même domaine. Ici `fichiers.lestransitionneurs.fr` et `leognanentransition.lestransitionneurs.fr` le sont ;
- l'instance Nextcloud est partagée avec d'autres communautés.

## Options

1. Garder le lien qui quitte le portail.
2. **Afficher Nextcloud dans un cadre (`<iframe>`) de la page Messagerie du portail.**
3. Refaire une interface de messagerie dans le portail sur l'API de Talk : lourd, et sans temps réel sur un hébergement mutualisé.

## Décision

Option 2, avec l'option 1 conservée comme réglage (« Le portail ouvre Nextcloud à la place de la page »).

- **Page `/messagerie`** :
  - l'en-tête, la colonne et la barre du bas du portail restent ;
  - le cadre occupe le reste de l'écran ;
  - un lien de secours « Ouvrir Talk dans un nouvel onglet » reste visible ;
  - l'adresse est `…/index.php/apps/spreed` (marche avec ou sans réécriture d'URL). Avec le numéro du fournisseur `user_oidc`, l'adresse devient `…/index.php/apps/user_oidc/login/<n>?redirectUrl=…` : la connexion par le portail se fait d'elle-même, puisque le membre a déjà une session sur le portail.
- **Sécurité côté portail :**
  - un en-tête interne `X-Portail-Cadre` (origine validée, jamais envoyé) fait ajouter cette **seule** origine à `frame-src` ;
  - il lui délègue caméra, micro, partage d'écran et plein écran par `Permissions-Policy`, pour les appels Talk ;
  - partout ailleurs, `frame-src 'self'` ;
  - le portail reste non encadrable (`frame-ancestors 'none'`, `X-Frame-Options: DENY`).
- **Côté Nextcloud :**
  - deux lignes Apache ajoutent l'origine du portail à `frame-ancestors`, sans toucher au reste ;
  - les autres communautés ne voient aucun changement ;
  - le portail affiche ces lignes déjà remplies et vérifie le résultat en lisant les en-têtes de la page de connexion de Nextcloud (`CadreNextcloud::encadrable`).

## Conséquences

- On reste dans le portail, sur ordinateur comme au téléphone et dans l'application installée.
- Un réglage serveur est nécessaire, une fois, sur le Nextcloud. Sans lui, le cadre reste vide : le lien de secours et la vérification guident l'administrateur.
- Si un jour les domaines diffèrent, les navigateurs bloquent les cookies dans le cadre (Safari d'abord) ; il faut alors revenir au réglage « onglet ».
- Les notifications du navigateur ne sont pas accordées à un cadre d'un autre site. Au téléphone, l'application Nextcloud Talk reste le moyen de recevoir les notifications.
- Recette faite contre un vrai Nextcloud 35 avec `user_oidc` : cadre accepté, connexion automatique par le portail, en ordinateur et en téléphone. L'interface de Talk, non compilée dans la recette, n'a pas pu y être affichée.
