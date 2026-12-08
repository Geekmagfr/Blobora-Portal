# Gestion du catalogue — modules réservés à certains environnements, publication et revue

État : **validée par Eric le 04/12/2026** (décisions §2 et précisions §12, PR #76). Composants : **noyau** (§3, §5, §6) et nouveau module officiel **non distribué** `catalogue_blobora`, affiché « Gestion du catalogue » (§4). ADR : **0045** (modules réservés à certains environnements), **0046** (contresignature des modules d'autres auteurs), **0047** (publication du catalogue depuis le portail).

Dépend de l'environnement du portail (`docs/specifications/environnements.md`, phases 58 et 59, fusionnées le 04/12/2026, version 1.25.0) et des mises à jour depuis l'interface (`docs/specifications/mises-a-jour.md`, jalon 9).

---

## 1. Constats

- La publication du catalogue se fait **à la main, en ligne de commande**, sur le poste du mainteneur (`mises-a-jour.md` §4.5) : `gh release download`, `php bin/catalogue publier`, `gh release upload`, `scp`. Chaque étape oubliée laisse un catalogue incohérent entre `blobora.geekmag.fr` et GitHub.
- Le catalogue **expire 30 jours** après sa signature. Sans `php bin/catalogue renouveler` dans ce délai, tous les portails le refusent et ne voient plus aucune mise à jour, y compris de sécurité. Rien ne le rappelle au mainteneur.
- Un auteur qui envoie son module au mainteneur n'a qu'une voie : chaque administrateur doit approuver lui-même sa clé (Auteurs de confiance). Le mainteneur n'a aucun moyen d'attester qu'il a **relu** un module, et la clé du projet ne doit pas servir à cela : elle ferait passer le module pour officiel.
- Un outil de mainteneur n'a rien à faire sur un portail réel. La spécification Environnements protège des **effets** (courriel, Paheko, Talk…), mais aucune règle ne permet de réserver **un module entier** à certains environnements.

## 2. Décisions

| Sujet | Décision | Date |
|---|---|---|
| Règle commune | Un module peut déclarer dans `module.json` les **environnements** où il fonctionne (champ `environnements`). Le **noyau** applique la règle ; le module ne teste jamais l'environnement lui-même (§3) | 04/12 (Eric) |
| Hors de ses environnements | Le module est **Indisponible** : jamais chargé, installation refusée, données conservées, avertissement dans Maintenance s'il était actif (§3.3) | 04/12 |
| Modules existants | Aucun n'est restreint. Le champ est facultatif : absent, le module fonctionne partout | 04/12 |
| Nouveau module | Identifiant réservé **`catalogue_blobora`**, nom affiché **« Gestion du catalogue »**, disponible dans **tous les environnements sauf la production** | 04/12 (Eric) |
| Distribution | Module officiel **non distribué** : absent des archives construites par la CI et du catalogue publié. Il n'existe que dans une installation par Git (poste de développement, VPS de recette) | 04/12 |
| Clé du projet | **Ne signe jamais** l'archive d'un autre auteur : la séparation entre officiel et autres auteurs est gardée | 04/12 (Eric) |
| Clé de revue | Clé **distincte**, dont la clé publique est **livrée dans `noyau.json`** ; nouveau niveau de confiance **« Vérifié par Blobora »** (§6) | 04/12 (Eric) |
| Contresignature | L'archive revue porte **deux signatures** : celle de l'auteur (origine) et celle de la revue (§6.2) | 04/12 (Eric) |
| Publication | **Automatique dès la V1** : dépôt sur GitHub Releases et sur `blobora.geekmag.fr`, puis vérification (§4.4) | 04/12 (Eric) |
| Garde | Nouvel effet du noyau **`PUBLICATION_CATALOGUE`**, réel hors production, utilisé seulement par ce module. Paheko, Talk et les webhooks restent retenus (§5) | 04/12 (Eric) |
| Clés et accès | **Saisis à chaque usage par défaut.** Leur mémorisation est une **option à cocher**, élément par élément, dans les Paramètres du module. Jamais en base (§4.2) | 04/12 (Eric) |
| Choix pas encore fait | Message d'information sur la page de gestion, avec un lien vers les Paramètres, tant que l'administrateur n'a pas choisi | 04/12 (Eric) |
| Usage automatique | Une phrase secrète mémorisée ne sert **automatiquement** qu'au **renouvellement** et à sa publication. Publier une version, contresigner ou retirer une version demandent toujours le mot de passe du portail | 04/12 |
| Renouvellement | Tâche quotidienne, à partir de **10 jours** avant l'expiration (§4.5) | 04/12 |
| Rappel | **« À faire » sur l'accueil** seulement, pas de courriel | 04/12 (Eric) |
| Accès SFTP et GitHub | Clé SSH dédiée (plutôt qu'un mot de passe), empreinte de l'hôte vérifiée ; jeton GitHub limité au dépôt `Blobora-Portal` | 04/12 (Eric) |
| Clé SSH générée par le portail | Bouton **Générer une clé SSH dédiée** : Ed25519 **sans phrase, gardée** (générer vaut accord) ; clé publique affichée avec la ligne `restrict …` pour `authorized_keys` ; clé privée **téléchargeable une seule fois**, à ranger dans un coffre-fort de mots de passe (KeePass) ; bouton **Tester la connexion** (liste le dossier, n'écrit rien). Même conseil KeePass pour les clés de signature, irremplaçables | 05/12 (Eric) |

---

## 3. Règle commune : un module réservé à certains environnements

### 3.1. Déclaration dans `module.json`

Champ facultatif `environnements` : la liste des environnements où le module fonctionne.

```json
"environnements": ["preproduction", "recette", "qualification", "developpement"]
```

- **Absent** : le module fonctionne dans tous les environnements. C'est le cas de tous les modules existants.
- Les valeurs sont les identifiants sans accent de l'enum `Environnement` (`environnements.md` §4). Une liste vide, une valeur inconnue ou accentuée est une erreur du manifeste : le module est **indisponible** et `modules:verifier` échoue.
- Le champ dit **où le module a le droit d'exister**, pas ce qu'il a le droit de faire. Les effets restent sous la garde (`environnements.md` §5) : un module autorisé en recette y voit quand même ses courriels redirigés.

### 3.2. Application par le noyau

- Le registre des modules calcule, à partir du manifeste et de `GardeEnvironnement::environnement()`, si le module est **disponible dans cet environnement**. Le manifeste se lit sans exécuter le code du module : un module refusé n'est donc jamais chargé.
- Un module non disponible n'enregistre **rien** : ni routes, ni services, ni espace, ni menu, ni tuiles, ni « À faire », ni actions rapides, ni tâches planifiées, ni écouteurs d'événements, ni publications, ni commandes `bin/console`, ni aide (sauf sa page de présentation pour un administrateur, comme un module inactif, `modules.md` §5.6).
- **Dépendances** : un module qui dépend d'un module non disponible est lui-même non disponible, avec la raison « dépend de X, réservé à … ».
- **Portail non déclaré** (`environnements.md` §3.1) : il est considéré comme production, donc un module réservé hors production y est indisponible. Clé absente et `app.env = dev` : l'environnement vaut `developpement`, le module est disponible.

### 3.3. Comportement selon la situation

| Situation | Comportement |
|---|---|
| Module présent, **inactif** | Carte avec le badge **Indisponible** et la raison : « Réservé aux environnements Pré-production, Recette, Qualification et Développement. Ce portail est en Production. » **Activer** est désactivé ; **Documentation** et **Détails** restent lisibles. |
| Module **actif** dans `parametres.modules.actifs`, environnement non autorisé (par exemple une base de recette restaurée sur la production) | Le module **n'est pas chargé**. Il reste marqué actif : il revient seul s'il retrouve un environnement autorisé. Ses données sont conservées. Maintenance affiche l'avertissement « Le module X est actif mais n'est pas chargé : il est réservé à … » ; la carte porte **Indisponible**. |
| Activation, y compris par lot | Refusée avec la raison ; dans un lot, le module est écarté et les autres sont traités (`modules.md` §7.4). |
| Installation depuis **Disponibles** ou **Ajouter un module** | Refusée **avant toute écriture**, au contrôle (`mises-a-jour.md` §6) : « Ce module est réservé aux environnements … ; ce portail est en Production. » |
| Mise à jour d'un module installé mais non disponible | Possible (le code est remplacé, rien n'est chargé), pour qu'un portail ne garde pas une version vulnérable sur le disque. |
| Dépôt par FTP ou Git | Le module apparaît **Indisponible**, jamais chargé. |

### 3.4. Interdits

- Un module **ne teste jamais** `Environnement` ni `ModeExecution` pour décider s'il fonctionne : il le déclare. Le guide `DEVELOPPER_UN_MODULE.md` gagne cette règle dans sa section « Environnements ».
- Le champ ne remplace pas la garde : on ne réserve pas un module « hors production » pour éviter de traiter un effet.
- Le champ ne sert pas à masquer une fonction d'un module : la règle porte sur le module entier. Une commande seule qui doit être refusée en production (comme le chargement des données d'essai du Stock, `environnements.md` §4 bis) garde son propre contrôle.

### 3.5. Affichage

- **Panneau Détails**, section Présentation : ligne « Environnements : tous », ou la liste des environnements autorisés.
- **Maintenance**, section Environnement : liste des modules non chargés à cause de l'environnement.
- **Aide** : l'article « Environnement du portail » explique le badge Indisponible et sa raison ; l'article « Modules » renvoie vers lui.

### 3.6. Composants existants

| Composant | Changement |
|---|---|
| Noyau | Lecture et validation du champ, disponibilité calculée par le registre, contrôle à l'installation et au téléversement, avertissement de Maintenance, panneau Détails, `modules:verifier`, guide |
| Stock, Caisse, Adhérents, Messagerie, Aide, Vestiaire des enfants | **Aucun** : champ absent, ils fonctionnent partout. Le chargement des données d'essai du Stock garde son contrôle propre |

---

## 4. Le module « Gestion du catalogue » (`catalogue_blobora`)

### 4.1. Identité

```json
{
  "id": "catalogue_blobora",
  "version": "1.0.0",
  "nom": "catalogue_blobora.module.nom",
  "description": "catalogue_blobora.module.description",
  "icone": "icone.svg",
  "auteur": { "nom": "Eric Fourchon", "url": "https://geekmag.fr" },
  "licence": "AGPL-3.0-or-later",
  "noyau": ">=1.27 <2",
  "contrat": 1,
  "environnements": ["preproduction", "recette", "qualification", "developpement"],
  "distribue": false,
  "effets": ["publication_catalogue"],
  "services_externes": ["GitHub", "blobora.geekmag.fr"]
}
```

- `noyau` : 1.27, version du noyau requise pour le champ `composants` et le client HTTP d'envoi.
- Emplacement : `src/Modules/Catalogue_blobora/`. Tables préfixées `catalogue_blobora_`, permissions `catalogue_blobora.*`.
- `catalogue_blobora` rejoint `Manifeste::IDENTIFIANTS_RESERVES`.
- **`distribue: false`** (nouveau champ du manifeste, réservé aux modules officiels) : `bin/construire-archive` ne construit pas son archive et `bin/catalogue publier` ne l'inscrit pas au catalogue. `modules:verifier` refuse ce champ sur un module d'un autre auteur.
- Conséquence : le module n'existe que dans une installation par Git. Sur le VPS de recette, il est disponible mais ne fait rien tant que rien n'y est configuré.
- **Accès** : réservé au rôle **Administrateur**. Permissions `catalogue_blobora.consulter`, `catalogue_blobora.publier` (publier, renouveler, retirer une version), `catalogue_blobora.reviser` (revue et contresignature), `catalogue_blobora.cles` (clés et accès).
- **Menu** : Administration → **Gestion du catalogue**. Pages : Tableau de bord, Publier une version, Versions publiées, Compatibilité, Revue de modules, Auteurs revus, Clés, et la page de réglages `catalogue_blobora.reglages` (bouton **Configurer** de la page Modules).

### 4.2. Clés et accès : saisis par défaut, mémorisés en option

**Éléments gérés**

| Élément | Nature | Sans mémorisation |
|---|---|---|
| Clé du projet | fichier chiffré produit par `bin/catalogue cles` (clé publique : `cle_publique` de `noyau.json`) | phrase secrète demandée à chaque signature |
| Clé de revue | fichier chiffré, même format (clé publique : `cle_revue` de `noyau.json`, §6.1) | phrase secrète demandée à chaque contresignature |
| Accès SFTP à `blobora.geekmag.fr` | hôte, port, utilisateur, dossier distant, **empreinte de l'hôte**, clé SSH privée dédiée (avec ou sans phrase) | phrase de la clé SSH, ou la clé elle-même si elle n'a pas de phrase, demandée à chaque publication |
| Accès GitHub | dépôt (`Geekmagfr/Blobora-Portal`) et jeton à droits limités (« Contents: write » sur ce dépôt seulement) | jeton demandé à chaque publication |

**Règle de stockage**

- Un fichier **chiffré**, inutilisable sans sa phrase (clé du projet, clé de revue, clé SSH avec phrase), est **gardé** une fois importé.
- Un secret **utilisable seul** (phrase secrète, jeton GitHub, clé SSH sans phrase) n'est gardé **que si l'option est cochée** pour cet élément : « Mémoriser et utiliser automatiquement ». Option décochée par défaut.
- Tout est rangé dans **`var/cles/catalogue_blobora/`**, droits `600`, dossier protégé comme le reste de `var/`. Les secrets mémorisés sont chiffrés avec la clé de chiffrement du portail, comme le mot de passe SMTP (ADR 0042) : cela protège d'une fuite de fichier isolé, pas d'un accès complet au serveur. L'écran le dit : « Toute personne qui peut lire les fichiers de ce portail pourra signer et publier à votre place. »
- **Jamais en base**, jamais dans les sauvegardes de mise à jour (qui ne contiennent que la base et le code), jamais dans les journaux. Les réglages sans secret (hôte, utilisateur, dossier, dépôt, choix faits) vont dans `parametres`.
- Chaque élément a un bouton **Oublier** (efface le fichier ou le secret). Modifier ces réglages demande une **réauthentification** ; chaque changement est journalisé, sans le secret.
- Une clé du projet importée dont la clé publique ne correspond pas à `cle_publique` de `noyau.json` est **refusée** (même règle pour la clé de revue avec `cle_revue`).
- L'empreinte de l'hôte SFTP est enregistrée à la configuration (affichée pour comparaison) ; une empreinte différente à la connexion arrête la publication.

**Ce que permet une phrase mémorisée**

| Action | Phrase mémorisée utilisée sans la demander ? | Mot de passe du portail |
|---|---|---|
| Renouvellement automatique (tâche) et sa publication | oui | — |
| Renouveler depuis l'écran | oui | non |
| Publier une version | oui | **oui** |
| Retirer une version | oui | **oui** |
| Contresigner un module | oui (clé de revue) | **oui**, et revue validée (§4.6) |

**Message d'information** en tête du Tableau de bord tant que le choix n'est pas fait (paramètre `catalogue_blobora.stockage_choisi`) :

> **Choisissez comment ce portail garde vos clés**
>
> Par défaut, rien n'est mémorisé : les phrases secrètes et les accès sont demandés à chaque publication, et le catalogue doit être renouvelé à la main avant son expiration.
>
> Pour que le renouvellement mensuel soit automatique, mémorisez la phrase secrète de la clé du projet et les accès de publication dans les **Paramètres** de la Gestion du catalogue.

Bouton **Choisir dans les Paramètres**. Enregistrer les Paramètres une fois, même sans rien cocher, compte comme un choix et retire le message.

### 4.3. Tableau de bord

- **Catalogue en ligne**, pour chaque adresse de `noyau.json` (`blobora.geekmag.fr`, puis GitHub) : lu, signature vérifiée avec la clé du projet, numéro de séquence, date de publication, **date d'expiration et compte à rebours** (vert, orange à J-10, rouge à J-3 et après).
- **Cohérence** : alerte si les deux copies n'ont pas la même séquence ou la même empreinte.
- **Composants publiés** : noyau et chaque module officiel, version, date, compatibilité.
- **Dernières opérations** et leur état ; **Reprendre** pour une opération interrompue.
- La lecture du catalogue est une simple lecture, pas un effet. Elle est faite par la tâche quotidienne (§4.5) et par le bouton **Actualiser** (demande explicite d'un administrateur, comme dans Maintenance).

### 4.4. Publier une version

Remplace la suite `gh release download` → `bin/catalogue publier` → `gh release upload` → `scp` (`mises-a-jour.md` §4.5). L'outil en ligne de commande `bin/catalogue` reste disponible et partage le même code (services extraits du script).

Déroulé, en étapes courtes enchaînées par la page de progression (même principe que les mises à jour, `mises-a-jour.md` §7) :

| # | Étape | Détail |
|---|---|---|
| 1 | **Récupérer** | Choix de l'étiquette (`vX.Y.Z` ou `<id>-vX.Y.Z`) ; téléchargement des fichiers de la *Release* par l'API GitHub (lecture). Repli : téléversement des fichiers à la main. |
| 2 | **Contrôler** | `verifier-archive` sur chaque archive ; règle bloquante de compatibilité (`mises-a-jour.md` §4.5, point 3) ; aucun module `distribue: false` ; séquence supérieure à celle en ligne. Récapitulatif affiché. |
| 3 | **Confirmer** | Récapitulatif (composants, versions, nouveautés) ; mot de passe du portail ; phrase secrète de la clé du projet si elle n'est pas mémorisée. |
| 4 | **Signer** | `signature.json` dans chaque archive, empreintes et tailles, catalogue et sa signature. Rien ne quitte le poste. |
| 5 | **Déposer sur GitHub** | Remplacement des fichiers de la *Release* (archives, `catalogue.json`, `catalogue.json.sig`). Effet `PUBLICATION_CATALOGUE`. |
| 6 | **Déposer sur `blobora.geekmag.fr`** | SFTP : fichiers envoyés sous un nom temporaire, puis renommés (signature d'abord, catalogue ensuite). Effet `PUBLICATION_CATALOGUE`. |
| 7 | **Vérifier** | Relecture des deux adresses comme le ferait un portail : signature, séquence, empreintes des archives annoncées. |

- Chaque étape est journalisée ; l'état de l'opération est dans `catalogue_blobora_operations` (§7). Une opération interrompue se **reprend** à l'étape suivante ; les étapes 5 et 6 sont rejouables sans effet de bord.
- Si l'effet `PUBLICATION_CATALOGUE` n'est pas réel (surcharge), les étapes 5 et 6 sont sautées : les fichiers signés sont proposés au **téléchargement**, avec les commandes `gh release upload` et `scp` prêtes à copier.
- Une seule opération à la fois (verrou).

### 4.5. Renouveler

- **Bouton Renouveler** (Tableau de bord) : part du catalogue **en ligne** (relu et vérifié, jamais d'une copie locale), repousse `publie_le` et `expire_le`, augmente la séquence, signe, dépose et vérifie (étapes 4 à 7 de §4.4).
- **Tâche planifiée** `catalogue_blobora.renouvellement`, quotidienne, de type réseau (`TacheReseauInterface`) : elle ne tourne que par le cron ou l'adresse secrète des tâches, jamais à la connexion d'une personne.
  - Elle lit le catalogue en ligne. À partir de **J-10** avant l'expiration :
    - si la phrase de la clé du projet **et** les accès SFTP et GitHub sont mémorisés : renouvellement, dépôt et vérification automatiques, journalisés ;
    - sinon, ou en cas d'échec : **« À faire »** pour les administrateurs sur l'accueil, avec un lien vers **Renouveler**. Il devient urgent à J-3.
  - Elle réessaie chaque jour tant que le catalogue n'est pas renouvelé ; le poste éteint un jour est rattrapé le suivant.
- **Poste de développement** : le `docker-compose.yml` gagne un service facultatif `planificateur` (profil `planificateur`) qui lance `bin/console taches` toutes les heures ; `INSTALLATION.md` et l'aide l'expliquent. Sans lui, l'« À faire » apparaît, mais rien n'est automatique.

### 4.6. Revue et contresignature d'un module d'un autre auteur

1. **Téléverser** l'archive reçue de l'auteur : 20 Mo au plus, garde-fous de `mises-a-jour.md` §12.3, extraction dans une zone d'analyse, **rien n'est exécuté**.
2. **Origine** : `signature.json` doit être valide pour la clé de l'auteur. Forme `<id>/src/Module.php` exigée ; identifiant réservé refusé ; une archive de forme officielle est refusée (la clé du projet ne contresigne rien, et la revue ne s'applique qu'aux autres auteurs). Si l'auteur est déjà connu (§4.8) avec une **autre clé**, alerte bloquante à lever explicitement.
3. **Rapport de contrôles automatiques**, en trois niveaux (bloquant, à examiner, information) :
   - manifeste et contrôles de `modules:verifier` exécutés sur les fichiers extraits ;
   - différences avec la dernière version revue du même module : fichiers ajoutés, modifiés, retirés, avec affichage des différences ;
   - constructions sensibles : exécution de commandes (`exec`, `shell_exec`, `system`, `passthru`, `proc_open`, `popen`, accents graves), `eval`, `assert` sur une chaîne, inclusion d'un chemin variable, désérialisation (`unserialize`), écriture de fichiers hors de `var/` ;
   - appels réseau (`curl_*`, `fsockopen`, `stream_socket_client`, flux `http(s)://`) comparés aux champs `effets` et `services_externes` du manifeste ;
   - requêtes SQL qui citent une table sans le préfixe du module ;
   - fichiers inattendus : `.phar`, scripts, binaires, fichiers cachés.

   Le rapport est une aide : il ne remplace pas la lecture du code, et l'écran le dit.
4. **Essayer sur ce portail** (facultatif) : installation par le flux **Ajouter un module** existant (phase 53). La clé de l'auteur doit alors être approuvée localement dans Auteurs de confiance ; l'écran y mène.
5. **Décision** :
   - **Contresigner** : trois cases à cocher (« J'ai lu le code ajouté ou modifié », « Les effets et services externes déclarés correspondent au code », « Les droits demandés sont justifiés »), un commentaire de revue, le mot de passe du portail, la phrase de la clé de revue si elle n'est pas mémorisée. Le module ajoute la signature de revue (§6.2) et propose au téléchargement l'**archive contresignée** et le **rapport**. L'auteur la publie ensuite dans son propre catalogue (`mises-a-jour.md` §12.1), dont l'empreinte doit être recalculée.
   - **Refuser** : commentaire obligatoire ; rapport téléchargeable à renvoyer à l'auteur.
   - Les deux décisions sont journalisées et gardées dans `catalogue_blobora_revues` (§7).

### 4.7. Versions publiées et retrait d'une version

- Liste des composants du catalogue en ligne et de leurs versions publiées.
- **Retirer une version** (version vulnérable ou cassée) : motif obligatoire, mot de passe du portail. Le catalogue est republié (étapes 3 à 7 de §4.4) :
  - l'entrée du composant revient à la version précédente publiée, reprise de la *Release* correspondante ;
  - la version retirée est inscrite dans le nouveau champ `versions_retirees` du composant, avec son motif (§6.4).
- Le retrait ne rétrograde aucun portail (`mises-a-jour.md` §10) : il empêche les nouvelles installations et avertit les portails qui ont cette version.

### 4.8. Compatibilité, clés, auteurs, journal

- **Compatibilité** : tableau dernière version du noyau × modules officiels (contrainte `noyau`, ✓ ou ✗), avec la règle bloquante de publication. **Simulation** : pour un portail en version X avec des modules donnés, le plan que proposerait l'onglet Mises à jour, calculé par la règle pure existante (`PlanMiseAJour`) sur le catalogue en ligne ou en préparation.
- **Clés** : générer une paire (clé du projet ou de revue, comme `bin/catalogue cles`), importer une clé existante, afficher l'empreinte, **télécharger le fichier chiffré** pour une sauvegarde hors ligne. Un « À faire » rappelle la sauvegarde hors ligne tant qu'elle n'est pas confirmée.
- **Auteurs revus** : nom, empreinte de la clé, modules revus, dates et verdicts.
- **Journal** du module (via `JournalWriter`, jamais de secret) : `catalogue_publie`, `catalogue_renouvele`, `renouvellement_echoue`, `version_retiree`, `revue_acceptee`, `revue_refusee`, `cle_importee`, `cle_generee`, `secret_memorise`, `secret_oublie`, `reglages_modifies`.

### 4.9. Aide

Composant d'aide `catalogue_blobora`, au vouvoiement : présentation, Paramètres et mémorisation des clés, publier une version, renouveler (et service `planificateur`), revue d'un module, retrait d'une version, sauvegarde des clés.

---

## 5. Noyau : effet `PUBLICATION_CATALOGUE`

- Ajouté à l'enum `Effet` (`environnements.md` §5.1). Il couvre **le dépôt du catalogue et des archives officielles** sur leurs serveurs de publication.
- Politique par défaut :

| Production | Pré-production | Recette, Qualification | Développement |
|---|---|---|---|
| bloqué | réel | réel | réel |

- En production, il est bloqué par principe ; le seul module qui l'emploie y est de toute façon indisponible.
- Hors production, il est **réel** par défaut : c'est l'unique raison d'être de l'effet, et il ne relâche pas les autres protections (Paheko, Talk, webhooks restent retenus). Surchargeable comme les autres effets (`'effets' => ['publication_catalogue' => 'bloque']`).
- Le module consulte `GardeEnvironnement::mode()` avant chaque dépôt (aucun service du noyau ne publie à sa place).
- **Bandeau** (`environnements.md` §7) : quand un module qui déclare cet effet est actif, le bandeau ajoute « Publication du catalogue : réelle ».

## 6. Noyau : clé de revue et contresignature

### 6.1. Clé de revue dans `noyau.json`

```json
"cle_revue": "BASE64…"
```

- Clé publique Ed25519 de la **revue Blobora**, distincte de `cle_publique` (clé du projet). Une mise à jour du noyau peut la changer.
- Elle n'a **aucun** pouvoir sur le catalogue officiel ni sur les modules officiels : elle ne vaut que pour les modules d'autres auteurs.

### 6.2. `signature.json` : deux signatures, format inchangé

L'archive revue garde **exactement** le `signature.json` de l'auteur (format 1) et y ajoute un champ facultatif `revues` :

```json
{
  "format": 1,
  "id": "parrainage",
  "version": "1.2.0",
  "cle_publique": "clé de l'auteur",
  "fichiers": { "…": "…" },
  "signature": "signature de l'auteur",
  "revues": [
    {
      "cle_publique": "clé de revue",
      "revu_le": "2026-12-10",
      "signature": "signature de revue"
    }
  ]
}
```

- La signature de revue porte sur une charge qui reprend celle de l'auteur **et** la clé de l'auteur : `{"format":1,"type":"revue","id","version","fichiers","cle_auteur","revu_le"}`. Elle atteste donc à la fois les fichiers et leur auteur.
- `signature.json` est exclu des empreintes : ajouter `revues` n'invalide pas la signature de l'auteur.
- **Compatibilité** : le lecteur actuel exige `format = 1` et ignore les champs inconnus. Un portail plus ancien vérifie donc l'archive comme avant (signature de l'auteur) et ignore la revue.

### 6.3. Niveau « Vérifié par Blobora »

| Niveau | Condition | Pastilles sur la carte |
|---|---|---|
| Officiel | inchangé | « Officiel » |
| **Vérifié par Blobora** | module d'un autre auteur ; signature de l'auteur valide **et** revue valide pour `cle_revue` du noyau | « Par <auteur> » + « Vérifié par Blobora » |
| Vérifié | inchangé : clé de l'auteur approuvée par l'administrateur | « Par <auteur> » + « Vérifié » |
| Non vérifié | inchangé | « Non vérifié » |

Règles :

- Une archive **Vérifiée par Blobora** s'installe (téléversement, `mises-a-jour.md` §12.2) **sans** que la clé de l'auteur soit approuvée localement. L'acceptation d'un module d'un autre auteur (réauthentification et case « Je comprends… », `modules.md` §4.1) reste **obligatoire** : la revue informe la décision, elle ne la prend pas.
- La revue vaut **pour la version revue**. La clé de l'auteur qu'elle désigne sert aussi à vérifier le **catalogue de l'auteur** pour ce module seulement, afin de proposer ses mises à jour.
- Une nouvelle version **sans revue** proposée par ce catalogue : installable seulement si la clé de l'auteur est approuvée dans Auteurs de confiance ; sinon elle est affichée « En attente de revue Blobora ». L'écran de confirmation dit toujours si la version à installer a été revue.
- Le panneau Détails affiche la date de revue et l'empreinte de la clé de revue.
- Configuration : `'modules' => ['revue_blobora' => false]` dans `var/config.php` fait ignorer la clé de revue (le niveau redevient Vérifié ou Non vérifié) ; `'modules' => ['tiers' => false]` refuse toujours tout module d'un autre auteur.

### 6.4. Catalogue : versions retirées

- Champ facultatif `versions_retirees` sur chaque entrée de `composants` : `[{"version": "1.11.0", "motif": "…"}]`. Le format reste `"format": 1` ; un portail plus ancien l'ignore.
- Un portail dont la version installée d'un composant est retirée l'affiche en avertissement sur la carte, dans Maintenance et dans un « À faire » de l'administrateur : « Stock 1.11.0 a été retiré : … Mettez à jour dès qu'une version plus récente est disponible. »
- Une version retirée n'est jamais proposée à l'installation.

---

## 7. Données

Tables du module (préfixe `catalogue_blobora_`), décrites dans `DATABASE.md` §21. **Aucun secret en base.**

| Table | Contenu |
|---|---|
| `catalogue_blobora_operations` | publication, renouvellement, retrait : type, étiquette, séquence, étape, état (JSON), statut, lancée par (`NULL` pour la tâche), dates, erreur sans secret |
| `catalogue_blobora_revues` | module, version, empreinte de la clé de l'auteur, SHA-256 de l'archive reçue et de l'archive contresignée, verdict, commentaire, rapport (JSON), revu par, date |
| `catalogue_blobora_auteurs` | nom, clé publique (unique), empreinte, première et dernière revue |

Fichiers : `var/cles/catalogue_blobora/` (clés et secrets, `600`), `var/catalogue_blobora/<opération>/` (fichiers récupérés et signés, supprimés 7 jours après la fin de l'opération).

## 8. Sécurité

- Module **jamais chargé en production** (§3), permission vérifiée par `Policy` à chaque route, CSRF sur chaque écriture, réauthentification pour publier, retirer, contresigner et modifier les clés.
- Clé privée et secrets : jamais en base, jamais journalisés, jamais affichés après leur saisie, jamais dans une adresse. Phrase saisie gardée en mémoire le temps de la requête seulement.
- Archives d'autres auteurs : aucun fichier inclus ni exécuté pendant la revue ; extraction avec les garde-fous de `mises-a-jour.md` §12.3.
- SFTP : empreinte d'hôte vérifiée. GitHub : HTTPS, jeton dans un en-tête, jamais dans l'adresse.
- `SECURITY.md` gagne une section « Publication du catalogue et revue ».

## 9. Tests

- **Unitaires** : manifeste avec `environnements` (absent, valide, vide, inconnu, accentué) ; disponibilité par environnement, dépendance non disponible, portail non déclaré, clé absente avec `app.env = dev` ; politique de `PUBLICATION_CATALOGUE` ; charge de revue ; vérification d'un `signature.json` avec et sans `revues`, revue falsifiée, revue d'une autre clé d'auteur ; niveau de confiance ; `versions_retirees` ; détections du rapport de revue sur des archives piégées.
- **Fonctionnels** :
  - en production, le module `catalogue_blobora` déposé par Git est **Indisponible**, n'enregistre aucune route (404), aucune tâche, aucune commande ; actif dans la base, il déclenche l'avertissement de Maintenance ;
  - installation d'un module réservé refusée en production avant toute écriture ;
  - un portail **ancien** (lecteur format 1 actuel) accepte une archive contresignée comme avant ;
  - archive « Vérifiée par Blobora » installée sans clé d'auteur approuvée, acceptation toujours demandée ;
  - publication de bout en bout contre un faux serveur SFTP et un faux GitHub (transports enregistrés en mode `test`) ; empreinte d'hôte différente → arrêt ; interruption à l'étape 6 puis **Reprendre** ;
  - tâche de renouvellement : à J-11 rien ; à J-10 avec secrets mémorisés → renouvelé et vérifié ; sans secrets → « À faire » ;
  - aucun secret dans `journal`, `var/logs`, `parametres`.
- `construire-archive` ne produit pas d'archive pour un module `distribue: false`.

## 10. Découpage en phases

Identifiants depuis la réorganisation du 05/12/2026 (ADR 0048) : phase 63 = **CORE-45**, 64 = **CORE-46**, 65 = **CTL-01**, 66 = **CTL-02** (`noyau/ROADMAP.md`, `modules/catalogue_blobora/ROADMAP.md`). Les deux idées abandonnées de la fin de ce document sont notées CTL-03 et CTL-04 (⊘).

| Phase | Branche | Contenu | Critère de sortie | Version |
|---|---|---|---|---|
| 63 | `phase-63-specification-catalogue` | Ce document, ADR 0045 à 0047, `ROADMAP.md`, `ARCHITECTURE.md §1`, `SPECIFICATION.md §22.7`, `DATABASE.md §21` | Validé par Eric | doc |
| 64 | `phase-64-environnements-et-revue-noyau` | Champ `environnements` (registre, installation, téléversement, Maintenance, Détails, `modules:verifier`), champ `distribue` (`construire-archive`, `publier`), effet `PUBLICATION_CATALOGUE` et mention du bandeau, `cle_revue`, champ `revues` de `signature.json`, niveau « Vérifié par Blobora », option `revue_blobora`, `versions_retirees`, service `planificateur` du `docker-compose.yml`, guide `DEVELOPPER_UN_MODULE.md`, aide | En production, un module réservé est Indisponible et ne charge rien ; archive contresignée acceptée par un portail ancien et marquée « Vérifié par Blobora » par le nouveau ; version retirée signalée | mineure suivante du noyau |
| 65 | `phase-65-module-catalogue` | Module `catalogue_blobora` 1.0.0 : Paramètres (clés, accès, mémorisation, message d'information), Tableau de bord, Publier une version (récupération, contrôles, signature, dépôt GitHub et SFTP, vérification, reprise), Renouveler et tâche quotidienne, « À faire », Clés, journal, aide ; services de signature et de publication extraits de `bin/catalogue` | Sur le poste : publication réelle d'une version et renouvellement automatique à J-10 ; `blobora.geekmag.fr` et GitHub identiques et vérifiés | module 1.0.0 |
| 66 | `phase-66-revue-modules` | Revue de modules (rapport, différences, essai, contresignature, refus), Auteurs revus, Versions publiées et retrait, Compatibilité et simulation | Module d'un autre auteur revu, contresigné, installé « Vérifié par Blobora » sur le VPS ; version retirée signalée sur un portail qui l'a | module 1.1.0 |

**Précisions de la phase 65** (réalisation) :

- Le module est rangé dans `src/Modules/Catalogue_blobora/` (le dossier d'un module porte son identifiant).
- **SFTP** par le client OpenSSH du poste (`sftp`), sans dépendance PHP : clé publique de l'hôte imposée, clé protégée déverrouillée dans un agent éphémère. L'image Docker de développement embarque `openssh-client`.
- **GitHub** : le noyau gagne `ClientHttpInterface::envoyer()` (requête HTTPS quelconque, corps lu dans un fichier), d'où le portail 1.27.0.
- Les secrets ne vivent que le temps d'une requête : la confirmation d'une publication fait les étapes signer → GitHub → SFTP → vérifier dans la même requête ; une interruption se reprend en redonnant les secrets non mémorisés.
- La clé SSH peut être **générée** dans les Paramètres (libsodium, format OpenSSH, sans `ssh-keygen`), ou collée.
- Les clés se collent dans les Paramètres (contenu du fichier), sans téléversement. **Générer une paire** reste à faire avec `php bin/catalogue cles` : une clé neuve n'est pas celle de `noyau.json` et ne peut donc pas être importée.
- La dernière lecture du catalogue en ligne est mémorisée dans `var/catalogue_blobora/derniere-lecture.json`, pour que l'« À faire » de l'accueil n'interroge pas le réseau.
- Tables `catalogue_blobora_auteurs` et `catalogue_blobora_revues` : migration `0002`, en phase 66.

## 11. Hors périmètre

- Signer l'archive d'un autre auteur avec la clé du projet (abandonné le 04/12/2026).
- Rappel par courriel (abandonné le 04/12/2026 : « À faire » seulement).
- Construire les archives : c'est le rôle de la CI.
- Changer la clé du projet ou la clé de revue (procédure de transition à spécifier à part : la clé publique est livrée dans `noyau.json`).
- Révoquer une revue après coup (un champ de révocation dans le catalogue pourra le permettre).
- Un annuaire public des modules revus.
- Une liste d'environnements personnalisés au-delà des 5 valeurs.

## 12. Questions ouvertes

Aucune question fonctionnelle. Décisions d'Eric du 04/12/2026 : clé du projet jamais sur une archive tierce, clé de revue livrée dans `noyau.json`, deux signatures, publication automatique dès la V1, effet `PUBLICATION_CATALOGUE`, clés et accès saisis par défaut et mémorisés en option, module disponible partout sauf en production, rappel par « À faire » seulement.

Précisions validées par Eric le 04/12/2026 dans la PR #76 :

- le fichier de clé **chiffré** est gardé une fois importé ; c'est sa **phrase secrète** qui est demandée à chaque usage tant que l'option « Mémoriser » n'est pas cochée (§4.2) ;
- la double signature passe par un champ `revues` ajouté au format 1 de `signature.json`, lisible par les portails déjà installés (§6.2) ;
- accès SFTP par clé SSH dédiée avec empreinte d'hôte vérifiée, jeton GitHub limité au dépôt (§4.2).
