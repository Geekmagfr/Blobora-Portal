# Module Messagerie — Spécification

**Projet :** portail-asso · **Statut :** validé (phase 23), livré en phases 24 à 26 · **Date :** 21 novembre 2026

Le module Messagerie **ne fait pas de messagerie lui-même**. Il relie le portail à une messagerie libre existante (au départ **Nextcloud Talk**) : les membres s'y connectent avec leur compte du portail, retrouvent leurs conversations selon leurs rôles et leurs groupes, et le portail y publie des notifications. Il s'appuie sur trois briques du **noyau** décrites dans `SPECIFICATION.md` §17.1 à §17.3 : fournisseur d'identité, groupes, événements diffusés.

## 1. Décisions (21/11/2026)

| Sujet | Décision |
|---|---|
| Développer une messagerie ou intégrer un outil existant | **Intégrer.** Un hébergement mutualisé ne permet ni connexion permanente ni notification sur téléphone ; les outils existants le font mieux. |
| Outil | **Nextcloud Talk**, déjà installé sur le VPS (Nextcloud 35.0.3, Talk 25.0.8). Le module passe par un **adaptateur** : Zulip ou Matrix pourront le remplacer sans toucher au reste. Écartés : Mattermost (OpenID Connect payant), Rocket.Chat (limites de licence changeantes), Zulip Cloud (OpenID Connect payant). |
| Authentification | **Unique, par le portail** (OpenID Connect, le portail est le fournisseur d'identité, `user_oidc` côté Nextcloud). |
| Nextcloud partagé | L'instance sert **aussi à d'autres communautés** : la connexion par le portail est un **bouton supplémentaire**, jamais une redirection imposée ; la connexion locale et les autres comptes restent intacts. |
| Comptes Nextcloud existants (3) | **Non migrés.** Les membres du portail obtiennent un compte Nextcloud distinct, créé à leur première connexion. |
| Qui peut s'y connecter | **Bénévole et plus** par défaut ; réglable par l'administrateur pour chaque application connectée. |
| Groupes | **Un groupe par rôle**, automatique, **plus des groupes libres** créés dans le portail (Bureau, Atelier…). Tous transmis à Nextcloud avec un **préfixe** propre à l'association. |
| Cloisonnement | Les membres de l'association **ne voient pas** les utilisateurs des autres communautés (et inversement) : réglage Nextcloud « partage et autocomplétion limités aux membres des mêmes groupes ». Réglage **global** de l'instance : à valider avec les autres communautés avant de l'activer. |
| Notifications au départ | **Nouveaux objets confiés** à l'atelier (module Stock). Les autres (retards, interventions bloquantes, stock bas) sont déclarées plus tard, sans changement d'architecture. |

## 2. Parcours

### 2.1. Se connecter à Talk
1. Le membre ouvre Nextcloud (navigateur ou application Talk du téléphone) et choisit **« Se connecter avec Léognan en transition »**.
2. S'il n'a pas de session sur le portail, le portail lui demande son identifiant et son mot de passe (écran habituel, mêmes protections).
3. Le portail vérifie que son rôle ouvre l'accès à cette application ; sinon, page claire « Votre compte ne donne pas accès à la messagerie, demandez à un administrateur ».
4. Retour dans Nextcloud, connecté. À la première connexion, Nextcloud crée le compte (nom affiché, adresse e-mail) et l'ajoute à ses groupes.

Pas d'écran de consentement : les applications connectées sont déclarées par l'administrateur, elles font partie de l'association.

### 2.2. Retrouver les conversations
Les conversations Talk de l'association sont créées dans Talk par une personne de l'association et **réservées à un groupe** (« LET — Bénévoles », « LET — Bureau »…), jamais ouvertes à tous les utilisateurs de l'instance. Quand un membre entre ou sort d'un groupe dans le portail, Nextcloud met ses groupes à jour à sa **connexion suivante**.

### 2.3. Quitter l'association
L'administrateur désactive le compte dans le portail. Le portail ferme ses sessions **et demande à Nextcloud de fermer les siennes** (déconnexion « back-channel »). Toute nouvelle connexion est refusée. Le compte Nextcloud lui-même subsiste (ses messages restent lisibles par les autres) ; sa désactivation ou suppression côté Nextcloud reste un geste de l'administrateur Nextcloud, rappelé par le portail. Une synchronisation automatique (SCIM) est une évolution.

### 2.4. Recevoir une notification
Quand un bénévole enregistre un **objet confié** (Stock, §4.3), un message part dans la conversation choisie par l'administrateur, par exemple : « Nouveau vélo confié à l'atelier : VELO-0042 (Peugeot, cadre M) — voir la fiche : https://… ». Le message ne contient **aucune donnée personnelle** du déposant (ni nom, ni coordonnées) : seulement le code, la désignation et le lien vers la fiche, qui reste protégée par les droits du portail.

## 3. Écrans

### 3.1. Paramètres → Messagerie (administrateur)

Toutes les options de la messagerie sont réunies sur cette page (décision du 21/11/2026), même celles qui relèvent du noyau :
- **Préfixe des groupes** transmis à Nextcloud (par exemple « LET — »), avec un aperçu des noms obtenus. Le changer renomme les groupes côté Nextcloud à la connexion suivante de chacun, sans en créer de nouveaux (identifiant stable) : les conversations Talk liées aux groupes sont conservées. Livré en phase 25 sur Paramètres → Groupes, repris sur cette page en phase 26.
- **Rôles autorisés** à se connecter à Nextcloud (Bénévole et plus par défaut) — raccourci vers l'application connectée correspondante (§17.1 du noyau).
- **Groupes libres** : lien vers leur gestion (§17.2 du noyau).
- **Adresse** de Nextcloud et lien « Ouvrir la messagerie » ajouté au menu du portail (nouvel onglet), visible des rôles autorisés.
- **Robot de notifications** : nom, secret partagé, bouton « Tester » (envoie un message d'essai dans une conversation).
- **Diffusions** : pour chaque événement déclaré par les modules (au départ « Objet confié »), activé ou non, et **jeton de la conversation** destinataire.
- Les dernières notifications envoyées, en échec ou en attente, avec « Renvoyer ».
- Aide pas à pas pour l'administrateur Nextcloud (commandes `occ` ci-dessous), affichée avec les valeurs à copier.

### 3.1 bis. Dans le portail réorganisé (phase 27, ADR 0026)

- **Espace « Messagerie »** dans la navigation, marqué « s'ouvre dans Nextcloud » : il mène directement à Talk (Bénévole et plus).
- **Tuile de l'accueil** : bouton « Ouvrir Talk » et les trois dernières notifications publiées (ou « pas encore reliée à Nextcloud Talk »).
- **À faire** des administrateurs de la messagerie : notifications abandonnées après 24 h, avec un lien « Renvoyer » vers les réglages.
- Action rapide « Ouvrir la messagerie » ; les réglages (§3.1) sont une carte de la page **Administration**.

### 3.1 ter. Talk dans le portail (phase 30, ADR 0028)

- **« Messagerie » affiche Talk dans le portail**, dans un cadre qui occupe la page ; l'en-tête, la colonne et la barre du bas du portail restent. Un lien « Ouvrir Talk dans un nouvel onglet » reste visible en secours.
- **Réglages** (Administration → Messagerie → *Affichage dans le portail*) :
  - le choix entre « dans le portail » (par défaut) et « Nextcloud à la place de la page » ;
  - le numéro du fournisseur `user_oidc`, facultatif, pour une connexion sans la page de Nextcloud ;
  - les lignes Apache à ajouter côté Nextcloud, déjà remplies avec l'adresse du portail ;
  - le bouton **Vérifier l'affichage dans le portail**.
- **Prérequis :** Nextcloud et le portail dans le même domaine (`fichiers.lestransitionneurs.fr`, `leognanentransition.lestransitionneurs.fr`).

### 3.2. Côté Nextcloud (fait une fois par l'administrateur, documenté dans `INSTALLATION.md`)
1. Installer l'application **OpenID Connect user backend** (`user_oidc`), déclarer le portail (adresse de découverte, identifiant et secret affichés par le portail), activer la création des comptes et des groupes. **Pas de liste blanche de groupes** : avec les identifiants uniques de `user_oidc`, elle empêcherait de retirer un membre d'un groupe (constaté en phase 25) ; seuls les comptes créés par le portail reçoivent ses groupes.
2. Laisser la connexion locale active (instance partagée).
3. Régler le partage : autocomplétion et partage limités aux membres des mêmes groupes (après accord des autres communautés).
4. Installer le robot avec la commande affichée par le portail (`occ talk:bot:install "<nom>" "<secret>" "<url>" --feature=response`), puis l'activer dans chaque conversation destinataire (`occ talk:bot:setup <numéro> <jeton>`).

Le tout est rejoué automatiquement contre Nextcloud 35, `user_oidc` 8.13 et Talk 25 (`tests/e2e/nextcloud.sh`).

## 4. Comportement

- **Envoi** : le message est enregistré dans la **boîte d'envoi** du noyau dans la même transaction que l'événement (§17.3), envoyé juste après la validation (délai court, quelques secondes au plus), et **réessayé** par la tâche planifiée en cas d'échec (Nextcloud indisponible). Un échec d'envoi n'empêche jamais l'enregistrement de l'objet.
- **Signature** : chaque requête vers Talk est signée avec le secret du robot (en-têtes `X-Nextcloud-Talk-Bot-Random` et `X-Nextcloud-Talk-Bot-Signature`), en HTTPS uniquement.
- **Démo** : aucun message n'est envoyé pour une ligne `is_demo = 1`.
- **Journal** : la configuration (adresse, robot, diffusions) est journalisée ; les envois individuels ne le sont pas (ils figurent dans la boîte d'envoi, purgée après 30 jours).
- **Module désactivé** : plus de lien de menu, plus d'envoi ; la connexion à Nextcloud par le portail relève du noyau (Applications connectées) et reste réglable indépendamment.

## 5. Permissions

| Permission | Rôle par défaut |
|---|---|
| `messagerie.acceder` — voir le lien « Messagerie » | Bénévole et plus |
| `messagerie.configurer` — Paramètres → Messagerie | Administrateur |

L'accès à Nextcloud lui-même est décidé par le noyau (rôles autorisés de l'application connectée, §17.1).

## 6. Données

Table du module : `messagerie_diffusions` (événement, conversation, actif, `version` ; migration `messagerie/0001`). L'adresse de Nextcloud, le nom du robot et son secret sont des paramètres (`messagerie.adresse`, `messagerie.robot_nom`, `messagerie.robot_secret`) : le secret y est **chiffré** avec la clé de l'application (`var/config.php`), n'est jamais réaffiché ni recopié dans le journal. La boîte d'envoi est la table du noyau `evenements_sortants` (`core/0012`). Détail dans `DATABASE.md`.

## 7. Vie privée

Le portail transmet à Nextcloud, pour chaque membre qui s'y connecte : un identifiant opaque, le nom affiché, l'adresse e-mail et les groupes. Rien d'autre (ni tiers, ni rôle détaillé, ni données du Stock). Les messages sont conservés **par Nextcloud**, hors du portail : leur sauvegarde, leur durée de conservation et l'information des membres relèvent de l'instance Nextcloud. `PRIVACY.md` (registre, mention d'information) est complété en phase 26.

## 8. Hors périmètre (évolutions)

Synchronisation des comptes par SCIM · compteur de messages non lus dans le portail · autres notifications (retards, interventions bloquantes, stock bas, cotisations) · adaptateurs Zulip et Matrix · création des conversations depuis le portail · appels vidéo de groupe (demande le serveur dédié de Talk, *High-performance backend*).

## 9. Critères d'acceptation

Voir `ACCEPTANCE_TESTS.md`, jalon 5.
