# Environnement du portail — production, pré-production, recette, qualification, développement

État : **validée (phase 57) ; mise à jour à la réalisation de la phase 58 (§4, §4 bis, §5.3)**. Composant : **noyau**. ADR : **0043 « Environnement du portail déclaré par l'installation »**.

---

## 1. Constats

- Un même code Blobora tourne sur plusieurs installations : le VPS de test d'Eric, les portails réels, les postes de développement (`docker compose`). Le noyau ne connaît aujourd'hui qu'un **mode d'exécution technique** (`app.env` : `prod`, `dev`, `test`, §4 bis), que l'installateur écrit toujours à `prod`. Il ne sait pas si un portail est le portail réel ou une copie d'essai.
- Plusieurs fonctions produisent des **effets hors du portail**, qu'on ne peut pas annuler :
  - les courriels du noyau (phase 54, ADR 0042) ;
  - les écritures comptables envoyées à **Paheko** (passerelle de la Caisse, ADR 0033) ;
  - les messages publiés dans **Nextcloud Talk** (événements diffusés, module Messagerie) ;
  - les pièces numérotées de la **Caisse** et, plus tard, les reçus fiscaux du module Dons.
- Le moyen le plus courant de monter une recette réaliste est de **restaurer une sauvegarde de la production**. La copie hérite alors des réglages de Paheko, de Talk et du SMTP : elle peut envoyer de vrais courriels, créer de vraies écritures et publier de vrais messages.
- Rien n'indique à l'écran sur quelle installation on travaille. Saisir une vraie donnée dans l'onglet de la recette (ou l'inverse) est une erreur facile.
- Les modules à venir (familiaux, domotique…) auront eux aussi des actions à réserver à la production. Sans règle commune, chacun inventera la sienne.

## 2. Décisions

| Sujet | Décision | Date |
|---|---|---|
| Valeurs | 5 environnements. Identifiants **sans accent** dans la configuration : `production`, `preproduction`, `recette`, `qualification`, `developpement` ; libellés accentués à l'écran | 04/12 (Eric) |
| Où l'environnement est déclaré | Dans **`var/config.php`** (clé `environnement`), jamais dans la base. Il décrit l'installation, pas les données : une base restaurée ne l'emporte pas avec elle | 04/12 |
| Modification | **Jamais depuis le web**, avec une seule exception : la déclaration initiale d'un portail existant (ligne suivante). Paramètres et Maintenance l'affichent en lecture seule | 04/12 |
| Portail existant dont la configuration n'a pas la clé `environnement` | **L'écran Mettre à jour demande l'environnement une seule fois**, avec un **message d'information explicatif**, et l'écrit dans `var/config.php`. Si le fichier n'est pas modifiable, le portail est **considéré comme production** et Maintenance explique comment ajouter la ligne (§3.1) | 04/12 (Eric) |
| Ce que testent les modules | Un **type d'effet**, pas le nom de l'environnement : `$garde->autorise(Effet::SERVICE_EXTERNE)` (§5) | 04/12 |
| Politiques par défaut | **4 politiques pour 5 noms** : recette et qualification partagent la même (§6) | 04/12 |
| Courriels en pré-production | **Redirigés** vers l'adresse de contrôle | 04/12 (Eric) |
| Réglage fin | Chaque effet peut être surchargé dans `var/config.php`, par installation | 04/12 |
| Repère visuel | Bandeau permanent hors production : **orange** pré-production, **bleu** recette et qualification, **violet** développement ; préfixe dans le titre de l'onglet et dans le nom de l'application installée (§7) | 04/12 (Eric) |
| Détection d'une copie de la production | **Reportée** après la phase 59 (§9) | 04/12 (Eric) |
| Mode démo | **Indépendant** : la démo concerne les données, l'environnement concerne l'installation. Leurs règles ne changent pas | 04/12 |
| API publique | `/api/v1/public/sante` **n'expose pas** l'environnement | 04/12 |
| Mode d'exécution `app.env` existant | **Conservé tel quel et séparé** ; la nouvelle notion s'appelle `EnvironnementPortail` (§4 bis). Révisé à la phase 58 : renommer l'enum existante aurait cassé les versions déjà publiées des modules officiels qui l'utilisent | phase 58 |

---

## 3. Déclaration dans `var/config.php`

```php
'environnement' => [
    // production | preproduction | recette | qualification | developpement
    'nom' => 'recette',

    // Facultatif : adresse qui reçoit tous les courriels quand ils sont redirigés (§6).
    'courriel_controle' => 'recette@geekmag.fr',

    // Facultatif : surcharges par effet, uniquement si la politique par défaut ne convient pas.
    // Valeurs : 'reel' | 'simule' | 'bloque'
    'effets' => [
        'courriel' => 'reel', // ex. test de bout en bout ponctuel en pré-production
    ],
],
```

Variables d'environnement équivalentes, comme les autres réglages de `Config` : `PORTAIL_ENVIRONNEMENT` et `PORTAIL_ENVIRONNEMENT_COURRIEL_CONTROLE` (le `docker-compose.yml` de développement fixe `PORTAIL_ENVIRONNEMENT=developpement`).

Règles :

- `nom` est validé à la lecture. Une valeur inconnue (y compris une variante accentuée comme `développement`) **empêche le démarrage** avec un message clair (page d'erreur minimale), plutôt qu'un repli silencieux.
- Une surcharge qui **relâche** une protection hors production (par exemple `service_externe => 'reel'` en recette) est acceptée, mais elle est signalée dans Maintenance et rappelée dans le bandeau (« Paheko : envois réels »).
- En production, une surcharge qui **bloque** un effet est acceptée (par exemple couper Talk pendant un incident) et signalée de la même façon.
- `courriel_controle` absent alors que les courriels doivent être redirigés : les courriels sont **journalisés sans être envoyés** (§6).
- **Nouvelle installation** : l'installateur écrit la clé (étape « Configuration ») avec un choix explicite et sans valeur présélectionnée. `bin/console install` demande `--environnement=…`.

### 3.1. Portail existant : déclaration à la mise à jour

Les portails installés avant cette fonction ont un `var/config.php` **sans la clé `environnement`** (leur `app.env` vaut `prod`, valeur écrite d'office par l'installateur : elle ne dit pas si le portail est réel ou d'essai).

**Moment de la question.** La question est posée par l'écran **Mettre à jour** (déjà protégé par une réauthentification), lors de la mise à jour qui apporte cette fonction. Elle forme une étape « Environnement de ce portail » placée **avant** les migrations. Elle n'est posée **qu'une fois** : dès que la clé existe, l'étape disparaît.

**Message d'information** affiché en tête de l'étape, au vouvoiement comme l'aide :

> **Nouveau : l'environnement de ce portail**
>
> Blobora peut désormais savoir s'il s'agit de votre portail réel (**production**) ou d'une copie servant aux essais (**pré-production, recette, qualification, développement**).
>
> Sur une copie d'essai, le portail ne contacte jamais vos vrais destinataires : les courriels sont redirigés vers une adresse de contrôle, rien n'est envoyé à Paheko ni à Nextcloud Talk, et les reçus portent la mention « SPÉCIMEN ». Un bandeau de couleur rappelle l'environnement sur chaque page.
>
> **Si ce portail est celui que vous utilisez au quotidien, choisissez « Production » : rien ne changera pour vous.**
>
> Ce choix est enregistré dans le fichier de configuration du portail (`var/config.php`). Il ne pourra plus être modifié depuis l'administration ; pour le changer plus tard, il faudra modifier ce fichier (voir l'aide « Environnement du portail »).

(Le message ne parle pas d'« association » : le noyau est neutre, ADR 0039.)

**Formulaire** sous le message :

- les 5 environnements en boutons radio, **aucun présélectionné**, chacun avec une phrase d'explication :
  - Production — le portail réel, utilisé au quotidien ;
  - Pré-production — dernière vérification avant la production, avec une copie des vraies données ;
  - Recette — validation des nouveautés par les utilisateurs ;
  - Qualification — essais techniques ;
  - Développement — poste ou serveur de développement ;
- hors production, un champ facultatif « Adresse de contrôle des courriels », avec l'explication : « Tous les courriels du portail y seront envoyés. Sans adresse, ils sont seulement enregistrés dans le journal technique. » ;
- bouton **Enregistrer et continuer la mise à jour**.

**Écriture du fichier.**

- `var/config.php` est réécrit par **le même générateur que l'installateur**, en conservant toutes les valeurs existantes (vérifié en relisant le fichier écrit et en comparant les valeurs avant de remplacer l'original).
- Une copie de l'original est gardée dans `var/config.php.avant-environnement` (droits `600`). L'écriture est atomique : fichier temporaire, puis renommage ; le fichier garde ses droits.
- Le choix est journalisé (`core.journal.types.environnement_declare`, avec l'auteur).

**Repli si le fichier n'est pas modifiable** (droits de l'hébergement) :

- la mise à jour continue et le portail est **considéré comme production** : son comportement ne change pas ;
- l'écran affiche, puis Maintenance garde tant que la clé manque, l'avertissement : « Le portail n'a pas pu enregistrer son environnement dans `var/config.php`. Il est considéré comme la **production**. S'il s'agit d'une copie d'essai, ajoutez cette ligne au fichier avant de vous en servir : » suivi de la ligne exacte correspondant au choix fait, prête à copier ;
- un « À faire » rappelle l'avertissement aux administrateurs sur l'accueil.

**Mise à jour sans écran web** (`deploy.sh` ou `bin/console migrate`, comme sur le VPS de test) :

- les migrations passent normalement ; le portail est considéré comme production, avec le même avertissement dans Maintenance et le même « À faire » ;
- une commande `bin/console environnement:declarer <nom> [--courriel-controle=…]` écrit la clé avec les mêmes règles d'écriture ; elle refuse de remplacer une clé existante sans `--forcer` ; `deploy.sh` rappelle de la lancer si la clé manque.

**Réalisation (phase 58)** : l'étape est servie par `/mise-a-jour` (formulaire posté vers `/mise-a-jour/environnement`, identifiant et mot de passe d'un administrateur, comme l'écran de mise à jour). Elle est proposée dès que la clé manque, avec ou sans migration en attente ; l'« À faire » et la page Maintenance y mènent. Après une mise à jour depuis l'interface (ADR 0040), c'est l'« À faire » de l'accueil qui amène l'administrateur à cette étape. Le repli ajoute un lien `/mise-a-jour?environnement=plus-tard`, qui passe l'étape pour cette fois.

**Exception à « jamais depuis le web »** : elle se limite à cette déclaration initiale, quand la clé est absente. Une fois la clé présente, aucun écran ne permet de la modifier.

## 4. L'enum `EnvironnementPortail`

`src/Core/Domain/Environnement/EnvironnementPortail.php`, avec `Effet`, `ModeEffet` et `Politique` dans le même dossier :

```php
enum EnvironnementPortail: string
{
    case Production    = 'production';
    case Preproduction = 'preproduction';
    case Recette       = 'recette';
    case Qualification = 'qualification';
    case Developpement = 'developpement';

    public function estProduction(): bool;
    public function estDeveloppement(): bool;
    public function politique(): Politique;   // §6 : PRODUCTION, PREPRODUCTION, TEST, DEVELOPPEMENT
    public function libelle(): string;        // clé de traduction core.environnement.<valeur>
}
```

Libellés français : Production, Pré-production, Recette, Qualification, Développement.

Dans Twig, la fonction `environnement()` donne un tableau pour la mise en page (code, libellé, `production`, `declare`, couleur, préfixe, protections relâchées) ; `null` si le portail n'a pas démarré.

`estProduction()` et `estDeveloppement()` existent pour l'affichage et pour les rares cas sans effet externe. **Ne pas s'en servir pour décider d'un effet** : on passe par la garde (§5).

`GardeEnvironnement::declare()` est faux quand la clé manque sur un portail réel (portail considéré comme production, §3.1) : avertissement de Maintenance, « À faire », étape de l'écran de mise à jour.

## 4 bis. Relation avec le mode d'exécution `app.env`

Le noyau a déjà une enum `Blobora\Core\Kernel\Environnement` (`prod`, `dev`, `test`), lue dans `app.env` (`PORTAIL_APP_ENV`). Elle répond à une **autre question** : comment le code s'exécute, pas à quoi sert le portail. Elle commande aujourd'hui :

- l'affichage des traces d'erreur, `strict_variables` de Twig, le niveau des journaux techniques, le cache des gabarits ;
- en `test` (PHPUnit) : les transports enregistrés `ClientHttpEnregistre` et `TransportEnregistre`, sans réseau, et le traitement des images ;
- hors `prod` : les adresses de retour en HTTP du fournisseur d'identité (`Emetteur`) et un Paheko local en HTTP (`PasserellePaheko`), pour les essais sur un poste.

Décision (révisée à la phase 58) :

- l'enum existante **garde son nom et son code** (`Blobora\Core\Kernel\Environnement`, `Config::environnement()`) : les modules officiels déjà publiés l'utilisent, et une version installée d'un module ne doit pas casser avec un noyau plus récent. Elle est documentée comme « mode d'exécution » et garde **tout** ce qu'elle commande, y compris l'affichage des erreurs, qui n'est donc **pas** un effet de la garde ;
- la notion de cette spécification s'appelle **`EnvironnementPortail`** (§4) ;
- les deux notions restent **indépendantes**, avec trois règles de cohérence :
  - clé `environnement` absente et `app.env` = `dev` : l'environnement vaut `developpement`, considéré comme déclaré (un poste de développement l'est déjà) ;
  - clé absente et `app.env` = `test` : politique de **production**, considérée comme déclarée, pour que les tests existants gardent leur comportement ; les nouveaux tests fixent l'environnement dont ils ont besoin (`PORTAIL_ENVIRONNEMENT`) ;
  - environnement `production` avec `app.env` = `dev` : accepté, mais signalé en avertissement dans Maintenance (« traces d'erreur affichées en production ») ;
- les données d'essai du Stock (`FixturesObjets`), qui refusent aujourd'hui de tourner en mode `prod`, refuseront en **environnement** `production` (phase 59).

## 5. La garde des effets

### 5.1. Types d'effet (enum `Effet`, noyau)

| Effet | Ce qu'il couvre |
|---|---|
| `COURRIEL` | tout courriel envoyé par le service de courriel du noyau |
| `SERVICE_EXTERNE` | toute écriture vers une application tierce : Paheko, Talk, webhooks, futures synchronisations |
| `DOCUMENT_OFFICIEL` | pièce numérotée, reçu, attestation, tout document qui a une valeur comptable, fiscale ou légale |
| `INDEXATION_PUBLIQUE` | pages publiques indexables par les moteurs de recherche |
| `PUBLICATION_CATALOGUE` | dépôt du catalogue officiel et des archives sur leurs serveurs de publication (ajouté en phase 64, `catalogue-blobora.md` §5, ADR 0047) |

La liste n'est **pas fermée** : on ajoute un effet au noyau dès qu'un module en a besoin, avec sa ligne de politique (§6). Un module **ne crée pas** ses propres types d'effet. Ainsi toutes les règles restent visibles au même endroit.

### 5.2. Modes

| Mode | Sens |
|---|---|
| `REEL` | l'effet se produit normalement |
| `SIMULE` | l'effet est remplacé par un équivalent sans conséquence : courriel redirigé, document en filigrane « SPÉCIMEN », envoi externe retenu et visible dans Maintenance |
| `BLOQUE` | l'effet ne se produit pas ; il est journalisé (journal technique) |

### 5.3. Service `GardeEnvironnement`

Classe finale `Blobora\Core\Kernel\GardeEnvironnement`, construite une fois au démarrage par `GardeEnvironnement::depuisConfig()` et injectée par le conteneur :

```php
final class GardeEnvironnement
{
    public function environnement(): Environnement;
    public function mode(Effet $effet): ModeEffet;
    public function autorise(Effet $effet): bool;     // mode === REEL
    public function surcharges(): array;               // pour Maintenance et le bandeau
    public function relachements(): array;             // protections relâchées hors production
    public function courrielControle(): ?string;
    public function declare(): bool;
}
```

- Calculée **une fois par requête** à partir de la politique par défaut et des surcharges de `var/config.php`.
- Les services du noyau qui produisent un effet **l'appliquent eux-mêmes**. Le service de courriel redirige, la boîte d'envoi des événements retient, `Infrastructure/Pdf` ajoute le filigrane. Un module qui passe par ces services n'a donc **rien à faire**.
- Un module ne consulte la garde que pour un effet qu'il produit **lui-même**, sans service du noyau. Exemple : la passerelle Paheko, qui appelle l'API de Paheko directement.
- En mode d'exécution `test`, les transports enregistrés restent en place **après** la garde : un test peut vérifier qu'un courriel a été redirigé en lisant `var/courriels-sortants.jsonl`.

## 6. Politiques par défaut

| Effet | Production | Pré-production | Recette, Qualification | Développement |
|---|---|---|---|---|
| `COURRIEL` | réel | simulé : redirigé vers `courriel_controle` | simulé : redirigé | réel¹ |
| `SERVICE_EXTERNE` | réel | simulé : retenu | simulé : retenu | simulé : retenu |
| `DOCUMENT_OFFICIEL` | réel | simulé : « SPÉCIMEN » | simulé : « SPÉCIMEN » | simulé : « SPÉCIMEN » |
| `INDEXATION_PUBLIQUE` | réel | bloqué (`noindex`) | bloqué | bloqué |
| `PUBLICATION_CATALOGUE` | **bloqué** | réel | réel | réel |

¹ En développement, le `docker-compose.yml` envoie les courriels à **Mailpit** : le courriel « réel » ne quitte pas le poste. Si une installation de développement est configurée avec un vrai SMTP, il faut surcharger `courriel => 'simule'`.

Détails :

- **Courriel redirigé** (pré-production, recette, qualification) : le destinataire devient `courriel_controle`. L'objet est préfixé « [Pré-production] », « [Recette] »… et le corps commence par « Destinataire d'origine : … ». La redirection a lieu à l'envoi depuis la boîte d'envoi (`courriels_sortants`), qui garde le destinataire d'origine. Pour un test de bout en bout ponctuel avec de vrais destinataires, l'installation surcharge `courriel => 'reel'` (§3).
- **Envoi externe retenu** : l'événement entre dans la boîte d'envoi avec l'état `retenu` (nouveau), sans tentative d'envoi. Maintenance liste les envois retenus. Un administrateur peut les **abandonner**, jamais les envoyer depuis un environnement hors production.
- **SPÉCIMEN** : la numérotation continue normalement (la base est séparée de celle de la production) ; le filigrane est sur chaque page du document et dans son nom de fichier.
- **`noindex`** : en-tête `X-Robots-Tag: noindex, nofollow` sur toutes les réponses, et `robots.txt` qui refuse tout. Le plugin WordPress continue de lire l'API publique normalement.

## 7. Repère visuel

Hors production, **sur toutes les pages** (y compris connexion, installation, maintenance et pages publiques) :

| Environnement | Bandeau |
|---|---|
| Pré-production | **orange** — « Pré-production » |
| Recette | **bleu** — « Recette » |
| Qualification | **bleu** — « Qualification » |
| Développement | **violet** — « Développement » |
| Production | aucun bandeau |

- Bandeau **non masquable**, en haut de page, au-dessus de l'en-tête. Il reprend le mécanisme du bandeau du mode démo ; les deux s'empilent si la démo est active.
- Il rappelle les surcharges qui relâchent une protection, par exemple « Courriels : envois réels ».
- Les trois couleurs sont ajoutées comme variables du thème (`--environnement-preproduction`, `--environnement-test`, `--environnement-developpement`), avec un contraste RGAA de 4,5:1 pour le texte en thème clair et sombre ; le texte porte l'information, la couleur n'est qu'un renfort.
- Titre de l'onglet préfixé : « [Recette] Blobora — Accueil ». Le `manifest.webmanifest` de la PWA est servi avec le nom préfixé, pour que les deux applications installées ne se confondent pas sur un téléphone.
- En production : aucun préfixe. Un portail **non déclaré** (§3.1) n'a pas non plus de bandeau, puisqu'il est considéré comme production ; c'est l'avertissement de Maintenance et l'« À faire » qui le signalent.

## 8. Écrans

- **Mettre à jour** : étape « Environnement de ce portail » quand la clé manque (§3.1).
- **Paramètres généraux** : ligne en lecture seule « Environnement : Recette », avec un lien vers l'article d'aide « Environnement du portail » qui explique comment le changer (dans `var/config.php`).
- **Maintenance**, nouvelle section « Environnement » :
  - environnement et politique appliquée, effet par effet ;
  - surcharges, signalées en avertissement quand elles relâchent une protection hors production ;
  - envois externes retenus (§6), avec **Abandonner les envois retenus** (tous à la fois, journalisé) ;
  - avertissement « environnement non déclaré, considéré comme production », avec la ligne à ajouter (§3.1) ;
  - avertissement « traces d'erreur affichées en production » (§4 bis).
- **Accueil** : « À faire » de l'administrateur tant que l'environnement n'est pas déclaré.
- **Page Modules, panneau Détails** : la section Confidentialité indique, pour chaque effet que déclare le module (§10), ce qui se passe dans l'environnement courant (« En recette, ce module n'écrit pas dans Paheko »).
- **À propos** : environnement affiché aux administrateurs seulement.
- **Aide** : nouvel article du noyau « Environnement du portail » (rôle de chaque environnement, ce qui change hors production, modifier `var/config.php`, surcharges, commande `environnement:declarer`).

## 9. Détection d'une copie — reportée

**Décision du 04/12 : hors des phases 58 et 59**, à placer plus tard (tâche **CORE-41**, `noyau/ROADMAP.md`). Idée conservée pour cette phase ultérieure :

- le noyau mémorise dans `parametres` l'empreinte de l'installation qui a utilisé la base en dernier (`app.url` et environnement) ;
- si l'environnement courant est `production` et que `app.url` a changé depuis le dernier passage (base de production restaurée sur un autre serveur lui aussi déclaré `production`, ou base de recette restaurée en production), les effets `COURRIEL` et `SERVICE_EXTERNE` sont retenus jusqu'à ce qu'un administrateur confirme dans Maintenance, après réauthentification ; la confirmation est journalisée (`core.journal.types.copie_confirmee`).

## 10. Contrat de module

- Champ facultatif `effets` dans `module.json` : la liste des effets que le module produit, par exemple `["service_externe"]` pour la Messagerie, `["service_externe", "document_officiel"]` pour la Caisse (passerelle Paheko et pièces numérotées).
- Il sert à l'affichage (panneau Détails, §8). Il ne donne aucun droit : la garde s'applique de toute façon.
- `bin/console modules:verifier` contrôle que chaque valeur est un effet connu du noyau.
- Le guide `DEVELOPPER_UN_MODULE.md` gagne une section « Environnements » :
  - passer par les services du noyau (courriel, boîte d'envoi, PDF) pour hériter de la garde sans rien écrire ;
  - sinon, appeler `GardeEnvironnement::mode()` avant l'effet et traiter les trois modes ;
  - ne jamais tester `EnvironnementPortail::Production` (ni le mode d'exécution `app.env`) pour décider d'un effet.
- Pas de changement de `contrat` : `effets` est un champ facultatif du manifeste, et `GardeEnvironnement` un service de plus.

## 11. Mise à niveau des composants existants

| Composant | Effet | Changement |
|---|---|---|
| Noyau — courriels (phase 54) | `COURRIEL` | redirection et journalisation à l'envoi depuis `courriels_sortants` |
| Noyau — événements diffusés | `SERVICE_EXTERNE` | état `retenu` dans la boîte d'envoi, liste dans Maintenance |
| Noyau — pages publiques | `INDEXATION_PUBLIQUE` | `X-Robots-Tag`, `robots.txt` |
| Noyau — mode d'exécution | — | aucun changement (§4 bis) |
| Noyau — mise à jour, installateur, console | — | étape « Environnement de ce portail », générateur de `var/config.php` partagé, `environnement:declarer`, rappel dans `deploy.sh` |
| Messagerie (Talk) | `SERVICE_EXTERNE` | aucun changement de code (elle passe par la boîte d'envoi) ; libellé « Retenue » de la liste des envois (phase 58, module 1.7.1) ; `effets` dans le manifeste (phase 59) |
| Caisse — passerelle Paheko | `SERVICE_EXTERNE` | appel à la garde avant chaque envoi ; un envoi retenu reste « à envoyer » dans `caisse_envois`, sans doublon une fois en production ; le rattrapage quotidien ne réémet rien hors production (il créerait chaque jour de nouveaux envois retenus) |
| Caisse — pièces | `DOCUMENT_OFFICIEL` | mention et filigrane « SPÉCIMEN » sur les pièces et les bordereaux de remise (fonction de gabarit `effet_autorise()`), exports CSV nommés `SPECIMEN-caisse-…` (contenu inchangé, pour rester importable) |
| Stock | — | `FixturesObjets` refuse en environnement `production` (§4 bis) |
| Adhérents, Aide, Vestiaire des enfants | — | rien (courriels du Vestiaire déjà couverts par le service du noyau) |

Chaque composant modifié passe à sa version mineure suivante.

## 12. Journal et traçabilité

- `core.journal.types.environnement_declare` : déclaration initiale depuis l'écran Mettre à jour ou par `environnement:declarer`, avec l'auteur.
- `core.journal.types.environnement_change` : le noyau constate, après la réponse d'une requête qui a lu les paramètres, que l'environnement déclaré diffère du dernier connu de la base (`parametres.environnement.dernier`).
- `core.journal.types.envois_retenus_abandonnes` : un administrateur abandonne les envois retenus (Maintenance).
- Les courriels redirigés et les envois retenus vont au **journal technique** (`var/logs`), pas au journal métier.

## 13. Tests

- Unitaires : politique de chaque environnement × chaque effet ; surcharges ; valeur inconnue ou accentuée refusée ; clé absente → production et `environnementDeclare()` faux ; clé absente et `app.env` = `dev` → développement.
- Fonctionnels :
  - mise à jour d'un portail sans la clé : l'étape s'affiche avec le message d'information, aucun environnement n'est présélectionné, l'enregistrement écrit la clé en conservant toutes les autres valeurs de `var/config.php`, puis l'étape ne réapparaît plus ;
  - même cas avec `var/config.php` en lecture seule : la mise à jour aboutit, le portail se comporte en production, Maintenance affiche la ligne à ajouter et l'accueil l'« À faire » ;
  - `bin/console environnement:declarer recette` écrit la clé ; relancée alors que la clé existe, elle refuse sans `--forcer` ;
  - en pré-production et en recette, un courriel part vers `courriel_controle` avec l'objet préfixé, et le destinataire d'origine n'est jamais contacté (vérifié dans `var/courriels-sortants.jsonl`) ;
  - en recette, un encaissement crée une écriture « à envoyer » qui n'est **jamais** transmise à Paheko (aucune ligne dans `var/http-sortant.jsonl`) ;
  - en recette, un objet confié produit un événement `retenu`, aucune requête vers Talk ;
  - le bandeau est présent, dans la bonne couleur, sur toutes les pages hors production et absent en production ;
  - `/api/v1/public/sante` ne contient pas l'environnement ;
  - les tests existants passent sans modification de comportement (mode `test` sans clé : politique de production).

## 14. Découpage en phases

| Phase | Branche | Contenu | Critère de sortie | Version |
|---|---|---|---|---|
| 57 | `phase-57-specification-environnements` | Ce document, ADR 0043, `ROADMAP.md`, `ARCHITECTURE.md §1`, `SPECIFICATION.md` (§22.6) | Validé par Eric | doc |
| 58 | `phase-58-environnements-noyau` | Clé `environnement` de `var/config.php` et variables `PORTAIL_ENVIRONNEMENT*` ; enum, `GardeEnvironnement` ; installateur, étape de l'écran Mettre à jour avec son message d'information, `environnement:declarer`, rappel dans `deploy.sh` ; bandeau et préfixes ; Paramètres, Maintenance, « À faire » ; courriels redirigés, boîte d'envoi `retenu`, `noindex` ; article d'aide | Mise à jour du VPS : l'environnement est déclaré en recette ; aucun courriel ni message Talk ne sort ; bandeau bleu visible partout. Un portail déclaré « Production » se comporte comme avant | mineure suivante du noyau |
| 59 | `phase-59-environnements-modules` | Champ `effets` des manifestes et `modules:verifier`, panneau Détails, passerelle Paheko, filigrane SPÉCIMEN de la Caisse, `FixturesObjets`, section du guide `DEVELOPPER_UN_MODULE.md` | Encaissement en recette jamais transmis à Paheko ; pièce de caisse en filigrane ; Détails indique le comportement de chaque module | mineure suivante du noyau et des modules touchés |
| plus tard | à placer | Détection d'une copie (§9) | Base de production restaurée sous une autre adresse : courriels et services externes retenus jusqu'à confirmation | — |

## 15. Hors périmètre

- Changer d'environnement depuis l'interface une fois la clé déclarée.
- Une configuration différente par environnement dans un même fichier (le fichier `var/config.php` est propre à chaque installation).
- Un canal de **versions de test** du catalogue pour les environnements hors production : la CI ne publie aujourd'hui que des versions stables.
- Anonymiser automatiquement une base de production restaurée en recette (piste pour une spécification RGPD ultérieure).
- Des environnements personnalisés au-delà des 5 valeurs.

## 16. Questions ouvertes

Aucune question fonctionnelle. Décisions d'Eric du 04/12/2026 : identifiants sans accent ; courriels redirigés en pré-production ; détection de copie reportée ; bandeaux orange, bleu et violet ; portail existant sans la clé → demande unique à l'écran Mettre à jour avec un message d'information explicatif, repli sur « production » si `var/config.php` n'est pas modifiable.

Phase 58 : le mode d'exécution `app.env` garde son nom ; la nouvelle notion s'appelle `EnvironnementPortail` (§4 bis).
