# Mises à jour depuis l'interface (jalon 9)

Statut : **validée le 03/12/2026** (phase 48, PR #59). Réalisé : phase 49 (modules autonomes, §4) ; phase 50 (mise à jour du portail, §5 à §9.1, §13, §14, §16) ; phase 51 (modules, plan combiné, Disponibles, assistant, §10, §11) ; phase 52 (retour à la version précédente, sauvegardes dans Maintenance, §9) ; phase 53 (modules d'autres auteurs, Ajouter un module, §11.3, §12) : jalon complet ; voir les précisions du §18. Décisions fonctionnelles prises le 03/12/2026 (§2). ADR associées : 0040 (moteur de mise à jour) et 0041 (modules officiels publiés séparément).

Ce document complète `docs/specifications/modules.md` (§8 : détection des versions, phase 47) et remplace, pour la mise à jour, le texte de `SPECIFICATION.md §22.2`.

---

## 1. Constats (1.17.0)

- Le portail **sait** qu'une version existe : catalogue signé Ed25519, lu une fois par jour, onglet **Mises à jour** (phase 47). Il ne sait pas l'**installer**.
- Mettre à jour demande aujourd'hui de remplacer les fichiers à la main (FTP ou `./deploy.sh`), puis d'appliquer les migrations depuis l'écran `/mise-a-jour` (phase 3). Sur un hébergement mutualisé, c'est long et risqué : un fichier oublié, une copie interrompue, et le portail ne démarre plus.
- L'archive de distribution contient le noyau **et** tous les modules officiels. Corriger le Stock oblige à publier tout le portail.
- Les fichiers d'un module sont dispersés : `src/Modules/<Nom>/`, `templates/modules/<id>/`, `translations/<id>/`, `migrations/<id>/`. On ne peut pas remplacer un module seul.
- Les classes des modules officiels sont dans la *classmap* de Composer (`--classmap-authoritative`) : un module remplacé à part ne serait plus chargé correctement.

## 2. Décisions

| Sujet | Décision (03/12/2026) |
|---|---|
| Déclenchement | **Jamais automatique.** Seul un administrateur lance une mise à jour, d'un clic. Pas d'option de mise à jour nocturne dans ce jalon. |
| Retour arrière | **Automatique en cas d'échec** pendant l'opération, **et** bouton **Revenir à la version précédente** pendant **7 jours** après une mise à jour réussie, qui avertit que tout ce qui a été saisi depuis sera perdu. |
| Modules officiels | **Publiés séparément** : l'archive du portail ne contient plus que le noyau ; chaque module officiel a sa propre archive, sa propre version, et s'installe ou se met à jour à part (ADR 0041). |
| Première installation | **Archive du noyau seul**, puis l'assistant **télécharge les modules choisis**. Sans accès réseau sortant, l'administrateur téléverse les archives des modules (§11.3). |
| Compatibilité | Si la nouvelle version du portail n'accepte plus un module actif, le bouton propose de **tout mettre à jour ensemble** (portail + modules concernés) en une seule opération. S'il n'existe pas de version compatible d'un module actif, la mise à jour du portail est **bloquée et expliquée**. |
| Modules tiers | **Mise à jour** depuis le catalogue signé de l'auteur, et **téléversement** d'une archive `.zip`. Seule une archive **signée par un auteur de confiance** (ou par le projet) s'installe ; une archive non signée est refusée. |

Décisions techniques prises dans cette spécification (sans impact fonctionnel, documentées dans les ADR 0040 et 0041) : l'intégrité d'une archive est garantie par son empreinte SHA-256 inscrite dans le catalogue signé et par un `signature.json` signé dans l'archive (§4.3) ; l'opération se découpe en étapes courtes (§7) ; un fichier de secours autonome permet le retour arrière même si le nouveau code ne démarre pas (§8).

## 3. Vocabulaire

| Terme | Sens |
|---|---|
| **Composant** | le noyau (`core`) ou un module (`stock`, `caisse`, un module tiers…) |
| **Archive** | fichier `.zip` d'une version d'un composant : `blobora-1.18.0.zip`, `blobora-stock-1.11.0.zip` |
| **Opération** | une mise à jour lancée par l'administrateur : un ou plusieurs composants, une sauvegarde, un journal, un seul retour arrière |
| **Plan** | la liste calculée des composants à installer ou remplacer, avec leurs versions avant et après |
| **Zone de préparation** | `var/mises-a-jour/<opération>/` : archives téléchargées, fichiers extraits, état de l'opération |
| **Sauvegarde de mise à jour** | `var/sauvegardes/<opération>/` : base de données et code remplacé, gardés 7 jours |

Dans l'interface, on écrit « portail » pour le noyau, et le nom du module pour un module (« Stock »).

## 4. Archives et publication

### 4.1. Une archive par composant

| Archive | Contenu | Où elle va |
|---|---|---|
| `blobora-X.Y.Z.zip` | noyau : `public/`, `src/Core/`, `bin/`, `migrations/core/`, `templates/core/`, `translations/core/`, `vendor/`, fichiers de la racine (`composer.json`, `LICENSE`, `README.md`, `.htaccess`…), `extensions/` vide (avec sa protection), `var/` réduit à sa protection | racine du portail, **sauf** `src/Modules/`, `extensions/<id>/`, `var/`, `public/assets/modules/` |
| `blobora-<id>-X.Y.Z.zip` | un module officiel : un seul dossier `<Nom>/` (§4.2) | `src/Modules/<Nom>/` |
| archive d'un module tiers | un seul dossier `<id>/` | `extensions/<id>/` |

- L'archive du noyau **ne contient aucun module**. Une nouvelle installation n'a donc aucun module tant que l'assistant ne les a pas ajoutés (§11).
- Les modules ne livrent **pas de dépendances Composer** : `vendor/` appartient au noyau. Un module qui a besoin d'une nouvelle bibliothèque demande une version du noyau qui la contient (contrainte `noyau` de son manifeste).
- Le plugin WordPress garde son archive à part, inchangée.

### 4.2. Chaque module dans un seul dossier (prérequis, phase 49)

Un module officiel regroupe **tout** dans `src/Modules/<Nom>/`, comme un module tiers dans `extensions/<id>/` :

```
src/Modules/Stock/
├── module.json  versions.json  icone.svg  signature.json
├── Module.php  Permissions.php  Domain/  Http/  Service/ …
├── migrations/      (était migrations/stock/)
├── templates/       (était templates/modules/stock/)
├── translations/    (était translations/stock/)
├── Aide/fr/
└── assets/          (copiés dans public/assets/modules/stock/ à l'installation)
```

- Les classes des modules (officiels et tiers) sont chargées par le **chargeur PSR-4 du noyau** (celui des modules tiers, phase 43), plus par Composer : `Blobora\Modules\` sort de `composer.json`, et la *classmap* ne contient que le noyau et `vendor/`.
- Le `Migrateur`, Twig et le traducteur lisent les dossiers du module à partir de son emplacement déclaré par le registre. Les séquences de migrations et les tables restent les mêmes : aucune donnée ne bouge.
- Les ressources publiques d'un module (`assets/`) sont copiées dans `public/assets/modules/<id>/` à l'installation et à chaque mise à jour du module, puis supprimées quand le module est retiré (`public/` doit rester la seule racine web). *Phase 49 : aucun module officiel n'a de ressource publique (le script de l'aide, `public/assets/js/aide.js`, appartient au noyau) ; la copie sera réalisée avec l'installation des modules (phase 51).*

### 4.3. Intégrité : empreinte dans le catalogue et `signature.json`

Une archive est acceptée seulement si **les deux** contrôles réussissent :

1. **Empreinte** : son SHA-256 et sa taille sont inscrits dans le catalogue, et le catalogue est signé (phase 47). Une archive téléchargée dont l'empreinte diffère est rejetée **avant extraction**.
2. **`signature.json`** à la racine de l'archive (format de la phase 43, `SignatureModule`) : empreinte de chaque fichier, signée par la clé du projet (noyau et modules officiels) ou par la clé de l'auteur (module tiers). Il est vérifié **après extraction dans la zone de préparation, avant toute copie** : aucun fichier en trop, aucun fichier modifié, aucun manquant.

Le second contrôle permet le téléversement d'une archive sans réseau (§11.3, §12.2) et un futur contrôle d'intégrité des fichiers installés dans Maintenance.

### 4.4. Catalogue : champs ajoutés

Le format reste `"format": 1` ; les champs suivants sont ajoutés à chaque entrée de `composants` (un portail 1.17 les ignore) :

| Champ | Exemple | Rôle |
|---|---|---|
| `archive` | `https://github.com/Geekmagfr/Blobora-Portal/releases/download/v1.18.0/blobora-stock-1.11.0.zip` | adresse de téléchargement (HTTPS) |
| `sha256` | `9f86d0…` | empreinte de l'archive |
| `taille` | `1834221` | taille en octets (refus au-delà, téléchargement borné) |
| `php` | `>=8.2` | version de PHP exigée |
| `extensions_php` | `["sodium","zip"]` | extensions PHP exigées en plus de celles du noyau |
| `officiel` | `true` | module officiel (proposé dans l'assistant et l'onglet **Disponibles**) |
| `nom`, `description` | | présentation d'un module pas encore installé |

Une entrée sans `archive` ou sans `sha256` est **annoncée** (badge, comme en phase 47) mais **pas installable** : la carte garde « Mise à jour possible en remplaçant les fichiers ».

### 4.5. Publication par le mainteneur

Le principe de la phase 47 ne change pas : la CI produit, le **poste du mainteneur signe**, la clé privée ne quitte jamais le poste.

1. **CI** (étiquette `vX.Y.Z` pour le noyau, `<id>-vX.Y.Z` pour un module) : construit **toutes** les archives (noyau + chaque module à sa version courante), les vérifie (`bin/verifier-archive`), produit un `catalogue.json` **non signé** qui les décrit toutes (adresses dans cette *Release*, empreintes, tailles), et joint le tout à la *Release*. Reconstruire tout à chaque étiquette garantit que la *Release* la plus récente porte un catalogue complet et cohérent (adresse de secours `…/releases/latest/download/`). *Précision de la phase 49.*
2. **Poste** : les fichiers de la *Release* sont téléchargés (`gh release download`), puis `php bin/catalogue publier DOSSIER` ajoute dans chaque archive son `signature.json` signé, recalcule empreintes et tailles, met à jour le catalogue (nouvelles dates) et le signe. La phrase secrète n'est demandée qu'une fois. Le mainteneur renvoie ensuite archives, catalogue et signature vers la *Release* (`gh release upload`) et le catalogue vers le serveur maître (`scp`) : l'outil ne fait lui-même aucune requête réseau.
3. Contrôle de publication (bloquant) : la dernière version de chaque module officiel est compatible avec la dernière version du noyau, sinon `publier` refuse et dit quel module republier.
4. **Renouvellement mensuel** : `php bin/catalogue renouveler catalogue.json` repousse les dates du catalogue publié sans toucher aux composants, puis le signe.

Le catalogue publié liste toujours **le noyau et tous les modules officiels**, chacun à sa dernière version.

## 5. Ce qu'une opération remplace, et ce qu'elle ne touche jamais

| Emplacement | Mise à jour du portail | Mise à jour d'un module |
|---|---|---|
| `src/Core/`, `vendor/`, `bin/`, `public/` (hors `assets/modules/`), `templates/core/`, `translations/core/`, `migrations/core/`, racine | remplacé | — |
| `src/Modules/<Nom>/` ou `extensions/<id>/` | — | remplacé (ce module seulement) |
| `public/assets/modules/<id>/` | — | recopié depuis le module |
| `var/` (configuration, photos, cache, journaux) | **jamais** (le cache Twig et les caches de traduction sont vidés) | **jamais** (idem) |
| base de données | migrations du noyau | migrations du module |

Le **remplacement est complet** : un fichier présent dans l'ancienne version et absent de la nouvelle disparaît. Il n'y a jamais de mélange de deux versions dans un même dossier.

## 6. Contrôles avant toute écriture

L'écran de confirmation affiche le résultat de ces contrôles. Un contrôle bloquant rouge désactive le bouton **Lancer la mise à jour** et dit quoi faire.

| Contrôle | Bloquant | Message (exemple) |
|---|---|---|
| Installation par Git (dossier `.git` à la racine) | oui | « Ce portail est installé avec Git : mettez-le à jour avec `git pull && ./deploy.sh`. » |
| Installation désactivée par la configuration (§13) | oui | « Les mises à jour depuis l'interface sont désactivées sur ce serveur. » |
| Une autre opération est en cours (`var/mises-a-jour/verrou`) | oui | « Une mise à jour est déjà en cours, lancée par … à … » |
| Version de PHP et extensions exigées | oui | « Le portail 1.20 demande PHP 8.3 ; ce serveur a PHP 8.2. » |
| Extension `zip` (ou `ZipArchive`) disponible | oui | |
| Droits d'écriture sur chaque dossier et fichier à remplacer, et sur `var/` | oui | « Le serveur web ne peut pas écrire dans `src/Core/` : … » (avec la liste) |
| Espace disque libre ≥ 3 × la taille des archives + taille estimée de la base | oui | |
| Temps d'exécution : `max_execution_time` ≥ 30 s ou modifiable | non | avertissement : l'opération sera plus découpée |
| Compatibilité des versions (§10) | oui | « Caisse n'a pas encore de version compatible avec le portail 2.0. » |
| Migrations en attente avant l'opération | oui | « Appliquez d'abord les migrations en attente. » |
| Sauvegarde hors du serveur récente | non | rappel : « Avez-vous une sauvegarde hors du serveur ? » (lien vers l'aide Sauvegarde) |

## 7. Déroulé d'une opération

L'opération est découpée en **étapes courtes** : chaque étape est une requête HTTP qui dure moins de 20 secondes, enchaînée par la page de progression (htmx). Cela tient dans les limites des hébergements mutualisés (`max_execution_time` de 30 s). L'**état** de l'opération vit dans un fichier, `var/mises-a-jour/<opération>/etat.json`, et pas en base, puisque la base peut être restaurée.

| # | Étape | Ce qu'elle fait | Écrit dans le portail ? |
|---|---|---|---|
| 1 | **Préparer** | prend le verrou ; télécharge chaque archive (URL du catalogue signé, HTTPS, taille bornée, reprise possible) ; vérifie taille et SHA-256 ; extrait dans la zone de préparation avec les garde-fous du §12.3 ; vérifie `signature.json` ; vérifie que le manifeste extrait porte l'identifiant et la version attendus | non (seulement `var/mises-a-jour/`) |
| 2 | **Mettre en maintenance** | crée `var/maintenance.json` : toutes les pages répondent « Mise à jour en cours » (503), sauf la page de progression de l'administrateur qui conduit l'opération ; `/sante` reste disponible | oui (fichier de maintenance) |
| 3 | **Sauvegarder** | export SQL de toute la base par lots (une table ou une tranche de lignes par requête), compressé, dans `var/sauvegardes/<opération>/base.sql.gz` ; copie du fichier de secours (§8) | non |
| 4 | **Remplacer** | pour chaque dossier à remplacer : renomme l'ancien vers `var/sauvegardes/<opération>/code/`, puis renomme le nouveau depuis la zone de préparation (renommages, presque instantanés quand `var/` est sur le même disque ; sinon copie fichier par fichier, plus lente) ; vide `var/cache/` ; `opcache_reset()` | oui (code) |
| 5 | **Migrer** | nouvelle requête, donc **nouveau code chargé** : applique les migrations en attente (noyau, puis modules dans l'ordre des dépendances), synchronise les versions dans `modules`, recopie les ressources publiques des modules | oui (base) |
| 6 | **Vérifier** | charge le registre des modules, rend une page de test, contrôle que les versions installées sont celles du plan | non |
| 7 | **Terminer** | supprime `var/maintenance.json`, libère le verrou, journalise, nettoie la zone de préparation, affiche le résumé et le bouton **Revenir à la version précédente** | oui |

Règles :

- Une seule opération à la fois, pour tout le portail.
- L'administrateur qui conduit l'opération **ne doit pas fermer la page**. S'il la ferme, ou si une étape est interrompue (délai dépassé, coupure), l'opération **reste suspendue** en maintenance ; en revenant sur `/mise-a-jour`, l'administrateur voit **Reprendre** (étape suivante) ou **Annuler** (retour arrière, §8). Un autre administrateur peut reprendre ou annuler après réauthentification.
- Échec à l'étape 1 : rien n'a été modifié, on nettoie et on explique.
- Échec à partir de l'étape 4 : **retour arrière automatique** (§8), puis explication et journal.
- Le téléchargement (étape 1) est la seule requête réseau du portail lancée depuis une requête d'utilisateur. C'est une exception assumée : il s'agit d'une action explicite de l'administrateur, et l'URL vient d'un catalogue signé.

## 8. Retour arrière automatique et fichier de secours

Le retour arrière remet **le code** (renommage inverse depuis `var/sauvegardes/<opération>/code/`) puis, si l'étape 5 a commencé, **la base** (import de `base.sql.gz`, par lots). Il se termine par la sortie de maintenance et une ligne de journal « mise à jour annulée ».

Problème : si le nouveau code est cassé au point de ne plus démarrer, il ne peut pas lancer lui-même son retour arrière. D'où un **fichier de secours autonome** (ADR 0040) :

- `src/Core/MiseAJour/Secours.php` : un seul fichier, sans dépendance (ni Composer, ni Twig, ni conteneur), qui sait restaurer le code et la base et afficher une page minimale.
- À l'étape 3, il est **copié depuis la version en place** (connue pour fonctionner) vers `var/mises-a-jour/<opération>/secours.php`.
- `public/index.php` commence, dans **toutes les versions**, par une garde : si `var/mises-a-jour/en-cours.json` existe et que la requête porte le jeton de l'opération, il passe la main à ce `secours.php` au lieu de démarrer le portail. Cette garde fait partie du contrat de `public/index.php` et elle est testée.
- Le jeton est aléatoire, créé à l'étape 1, gardé dans `etat.json` et dans un cookie `HttpOnly`, `Secure`, `SameSite=Strict` du navigateur de l'administrateur ; il ne sert que pendant l'opération. Le secours redemande l'identifiant et le mot de passe d'un administrateur (vérifiés directement en base, comme l'écran `/mise-a-jour` actuel).
- La page de progression appelle le secours d'elle-même si l'étape 5 ou 6 répond par une erreur 500 ou ne répond pas.
- En dernier recours (navigateur fermé et jeton perdu), l'aide **Mises à jour** décrit la restauration à la main par FTP et phpMyAdmin à partir de `var/sauvegardes/<opération>/` ; la page de maintenance affiche le numéro de l'opération pour retrouver ce dossier.

## 9. Sauvegarde de mise à jour et retour à la version précédente

### 9.1. Sauvegarde

- Contenu : **base de données entière** et **code remplacé**. Les photos et fichiers (`var/uploads/`) ne sont pas copiés : une mise à jour ne les modifie jamais. La configuration (`var/config.php`) non plus.
- Gardée **7 jours**, puis supprimée par la tâche quotidienne de maintenance. Au plus **3** sauvegardes de mise à jour à la fois (la plus ancienne part la première).
- Listée dans **Maintenance → Sauvegardes de mise à jour** : date, versions avant et après, taille. L'administrateur peut **télécharger** la base (réauthentification, journalisé) ou supprimer une sauvegarde.
- Elle **ne remplace pas** la sauvegarde régulière hors du serveur (`INSTALLATION.md §9`), que l'écran de confirmation rappelle.
- Le dossier `var/sauvegardes/` est protégé comme le reste de `var/` (hors racine web, `.htaccess` « Deny »), et ses fichiers sont créés en lecture pour le seul compte du serveur web quand c'est possible (`0600`).

### 9.2. Revenir à la version précédente

- Bouton dans l'onglet **Mises à jour**, visible **7 jours** après une opération réussie, tant que sa sauvegarde existe et **qu'aucune autre opération n'a eu lieu depuis**. Un seul niveau de retour : on ne remonte pas plusieurs versions.
- Confirmation explicite, avec réauthentification et case à cocher, qui dit **ce qui sera perdu** : « Tout ce qui a été saisi depuis le 03/12 à 16 h 40 sera perdu : 37 opérations enregistrées dans le journal, 4 prêts, 12 photos… » (décompte tiré du journal).
- Déroulé : même mécanisme que l'opération (étapes, maintenance, fichier de secours), dans l'autre sens : le code sauvegardé remplace le code actuel, la base sauvegardée remplace la base actuelle.
- **Journal conservé** : les lignes de journal écrites depuis la mise à jour sont exportées avant la restauration puis réinsérées après, suivies d'une ligne « retour à la version précédente » (le journal est en ajout seul, il ne perd jamais une ligne). Les données métier, elles, reviennent à leur état d'avant.
- Les fichiers téléversés depuis la mise à jour restent sur le disque ; devenus orphelins, ils sont traités par le contrôle des orphelins existant (délai de grâce de 7 jours).

## 10. Plan d'une opération et compatibilité

Le plan est calculé à partir du catalogue vérifié, des manifestes installés et des contraintes `noyau`.

- **Mettre à jour le portail** : pour chaque module **actif**, si sa version installée n'accepte pas la nouvelle version du portail, le plan ajoute la dernière version de ce module si elle l'accepte. S'il n'y en a pas, l'opération est **bloquée** : « Le portail 2.0 n'est pas encore pris en charge par Caisse 1.4. Attendez une nouvelle version de Caisse, ou désactivez Caisse pour continuer (ses données sont conservées). »
- Un module **inactif** incompatible ne bloque pas : il est mis à jour dans la même opération si une version compatible existe, sinon il reste installé, marqué **Incompatible**, et ne peut pas être activé.
- **Mettre à jour un module** dont la dernière version demande un portail plus récent : le plan ajoute la mise à jour du portail (et, par la règle précédente, des autres modules actifs qui en auraient besoin). L'écran le dit avant de lancer.
- **Tout mettre à jour** : un seul plan, une seule opération, une seule sauvegarde, un seul retour arrière.
- Le plan est affiché avant confirmation : composant, version actuelle → nouvelle, résumé des nouveautés (catalogue et `versions.json`), mention « ajouté pour compatibilité » le cas échéant.
- Ordre d'application : noyau d'abord, puis modules dans l'ordre de leurs dépendances (`dependances` du manifeste).
- Une version **plus ancienne** que celle installée n'est jamais installée (pas de rétrogradation, hors §9.2).

## 11. Installer un module officiel

### 11.1. Depuis Paramètres → Modules

- Nouvel onglet **Disponibles** : les modules officiels du catalogue qui ne sont pas installés, avec icône, nom, description, version, compatibilité.
- Bouton **Installer** : opération du §7 avec un plan d'un seul composant (dépendances ajoutées : installer Adhérents ajoute Caisse si besoin). Les étapes de maintenance, sauvegarde et migration s'appliquent ; les migrations d'un module inactif ne s'appliquent qu'à son activation, comme aujourd'hui.
- À la fin, le module est **installé et inactif** ; l'écran propose **Activer** (flux de la phase 42).

### 11.2. Dans l'assistant d'installation

- Nouvelle étape **Modules**, après le compte administrateur : l'assistant lit le catalogue officiel (mêmes adresses et même vérification de signature que la tâche quotidienne, clé publique de `noyau.json`), puis propose les modules officiels compatibles, à cocher, avec leur description. Aucun n'est coché par défaut.
- Les modules cochés sont téléchargés, vérifiés (§4.3), installés et activés à la fin de l'installation, avec leurs migrations et, si l'option est cochée, leurs données de démonstration.
- Cette étape n'est pas bloquante : sans module, le portail fonctionne (noyau seul).

### 11.3. Sans accès réseau sortant

Si le catalogue est injoignable (hébergeur qui bloque les connexions sortantes, vérification désactivée) :

- l'assistant le dit et passe l'étape : « Les modules n'ont pas pu être téléchargés. Vous pourrez les ajouter plus tard depuis Paramètres → Modules → Ajouter un module. » ;
- l'administrateur télécharge lui-même `blobora-<id>-X.Y.Z.zip` depuis la page *Releases* du dépôt, puis le **téléverse** (§12.2). L'archive porte `signature.json` signé par la clé du projet, ce qui suffit à la vérifier sans catalogue.

## 12. Modules tiers

### 12.1. Mise à jour depuis le catalogue de l'auteur

- Possible si le module déclare un `catalogue` dans son manifeste, que ce catalogue est signé par la clé approuvée de l'auteur (**Auteurs de confiance**), et que son entrée porte `archive` et `sha256`.
- L'archive doit porter un `signature.json` signé par **la même clé**. Un catalogue tiers ne peut annoncer **que son propre module** (règle de la phase 47).
- L'acceptation d'un module tiers vaut pour une version (phase 43) : l'écran de confirmation inclut donc la réauthentification et la case « Je comprends que ce module aura accès à toutes les données du portail » pour la **nouvelle** version. Après l'opération, le module reste actif.

### 12.2. Téléverser une archive (« Ajouter un module »)

- Bouton **Ajouter un module** dans Paramètres → Modules : formulaire de téléversement d'un `.zip` (20 Mo au plus).
- L'archive est acceptée si `signature.json` est valide pour la **clé du projet** (module officiel) ou pour une **clé d'auteur de confiance** (module tiers). **Toute archive non signée, ou signée par une clé inconnue, est refusée**, avec un message qui dit comment approuver l'auteur si l'administrateur lui fait confiance (Auteurs de confiance, empreinte à comparer).
- Destination : `src/Modules/<Nom>/` pour un module officiel (identifiant réservé + clé du projet), `extensions/<id>/` sinon. Un module tiers ne peut jamais utiliser un identifiant réservé.
- Si le module est déjà installé : c'est une **mise à jour** (version strictement plus récente exigée), avec l'opération complète (§7, sauvegarde, retour arrière). Sinon c'est une **installation** : le module arrive inactif.
- Désactivé si `'modules' => ['tiers' => false]` pour les modules tiers (phase 43).

### 12.3. Garde-fous sur toute archive

Appliqués avant l'extraction ou pendant, pour toute archive téléchargée ou téléversée :

- type vérifié par `finfo` (`application/zip`) ; taille compressée bornée (catalogue ou 20 Mo pour un téléversement) ;
- **un seul dossier racine**, dont le nom est l'identifiant attendu (`blobora-X.Y.Z/` pour le noyau, `<Nom>/` ou `<id>/` pour un module) ;
- refus de tout chemin absolu, de tout `..`, de tout lien symbolique, de tout nom de fichier avec caractère de contrôle ;
- taille décompressée bornée (10 × la taille compressée, et 200 Mo au plus) et nombre de fichiers borné (20 000), contre les « bombes zip » ;
- aucun fichier exécuté, inclus ou interprété avant la vérification complète de `signature.json` ;
- extraction uniquement dans la zone de préparation (`var/mises-a-jour/`), jamais directement à sa place.

## 13. Configuration

| Réglage `var/config.php` | Variable d'environnement | Défaut | Effet |
|---|---|---|---|
| `'mises_a_jour' => ['installer' => false]` | `PORTAIL_MISES_A_JOUR_INSTALLER=false` | `true` (sauf installation par Git, toujours désactivée) | retire les boutons **Mettre à jour**, **Installer**, **Ajouter un module** et **Revenir à la version précédente** ; l'onglet **Mises à jour** rappelle la procédure manuelle (équivalent de `ENABLE_UPGRADES` de Paheko) |
| `'mises_a_jour' => ['verifier' => false]` | `PORTAIL_MISES_A_JOUR_VERIFIER=false` | `true` (phase 47) | plus de catalogue : seules les installations par téléversement restent possibles |
| `'modules' => ['tiers' => false]` | | `true` (phase 43) | aucun module tiers, même par téléversement |

Un hébergeur prudent peut ainsi interdire toute écriture de code depuis le web.

## 14. Droits, journal et sécurité

- Permission **`core.mises_a_jour.installer`** (nouvelle), réservée au rôle **Administrateur**, vérifiée par `Policy` à chaque étape, pas seulement au lancement.
- **Réauthentification** (mot de passe) avant de lancer une opération, un retour à la version précédente, un téléversement ou le téléchargement d'une sauvegarde.
- CSRF sur chaque étape ; chaque étape vérifie que l'opération en cours est bien celle de la requête (identifiant + jeton).
- Journal (dans la même transaction que l'écriture en base quand il y en a une ; sinon ligne écrite à la fin de l'étape) : `core.mise_a_jour.lancee`, `.terminee`, `.echouee`, `.annulee`, `.retour_version_precedente`, `core.module.installe`, `core.module.televerse`, `core.sauvegarde.telechargee`, `core.sauvegarde.supprimee`. Chaque ligne porte le plan (composants, versions avant et après).
- Les URL de téléchargement viennent **uniquement** d'un catalogue dont la signature a été vérifiée ; HTTPS seulement, 3 redirections au plus, délai et taille bornés (`ClientHttp::telecharger`, étendu aux gros fichiers par écriture en flux sur disque).
- Aucun secret dans les journaux ; le jeton de secours n'est jamais journalisé.
- Liste `SECURITY.md` complétée par une section « Mises à jour et archives » reprenant le §12.3.

## 15. Interface

### 15.1. Onglet Mises à jour (Paramètres → Modules)

- Chaque ligne (portail ou module) porte **Mettre à jour** ; en tête de l'onglet, **Tout mettre à jour** quand il y a plus d'une ligne.
- Un composant non installable (pas d'archive dans le catalogue, installation par Git, installation désactivée) garde le texte de la phase 47 et un lien vers l'aide.
- Après une opération réussie : encadré « Mise à jour vers 1.20.0 terminée le … » avec **Revenir à la version précédente** (jusqu'à …).

### 15.2. Confirmation

- Plan (§10) ; résultat des contrôles (§6) ; durée indicative ; avertissement « Le portail sera indisponible pour tous pendant l'opération, quelques minutes en général » ; rappel de sauvegarde hors serveur ; champ mot de passe ; bouton **Lancer la mise à jour** (icône + libellé).

### 15.3. Progression

- Liste des étapes du §7 avec leur état (à venir, en cours, faite, en échec), barre de progression, message « Ne fermez pas cette page ».
- Fin : résumé (versions installées, durée, nouveautés), bouton **Retour aux modules**. Échec : ce qui s'est passé, confirmation que le portail est revenu à l'état d'avant, numéro de l'opération, lien vers l'aide.
- Accessible (annonces `aria-live` de l'avancement), lisible sur téléphone.

### 15.4. Aide

- Nouvel article **Mettre à jour le portail et les modules** (`src/Core/Aide/fr/administration/mises-a-jour.md`) : contrôles, déroulé, retour arrière, restauration manuelle en dernier recours.
- Article **Ajouter un module** (téléversement, auteurs de confiance) et mise à jour des articles Modules, Modules tiers, Installation et Catalogue des versions (publication avec `bin/catalogue publier`).

## 16. Données

### 16.1. Table `mises_a_jour` (noyau)

| Colonne | Type | Rôle |
|---|---|---|
| `id` | entier | |
| `uuid` | `CHAR(36)` | identifiant de l'opération (nom des dossiers `var/…/<opération>/`) |
| `type` | enum `mise_a_jour`, `installation`, `televersement`, `retour` | |
| `statut` | enum `terminee`, `echouee`, `annulee`, `revenue` | état final (l'état en cours vit dans `etat.json`) |
| `plan` | JSON | composants, versions avant et après |
| `lancee_par` | FK `utilisateurs` | |
| `lancee_le`, `terminee_le` | `DATETIME` | |
| `sauvegarde` | `VARCHAR(255)` NULL | dossier de la sauvegarde, `NULL` une fois supprimée |
| `retour_possible_jusqu_au` | `DATETIME` NULL | 7 jours après la fin |
| `erreur` | `TEXT` NULL | message compréhensible, sans secret |

La ligne est écrite à la fin de l'opération (étape 7) ou du retour arrière. Comme le journal, les lignes postérieures à une sauvegarde sont **réinsérées** après un retour à la version précédente.

### 16.2. Fichiers

| Chemin | Rôle | Durée de vie |
|---|---|---|
| `var/mises-a-jour/verrou` | une seule opération à la fois | pendant l'opération |
| `var/mises-a-jour/en-cours.json` | lu par la garde de `public/index.php` | pendant l'opération |
| `var/mises-a-jour/<opération>/` | archives, extraction, `etat.json`, `secours.php` | supprimé à la fin (gardé en cas d'échec pour diagnostic, 7 jours) |
| `var/maintenance.json` | mode maintenance | pendant l'opération |
| `var/sauvegardes/<opération>/` | `base.sql.gz`, `code/` | 7 jours, 3 au plus |

## 17. Tests et critères d'acceptation

- **Unitaires** : calcul du plan et compatibilité (§10) ; garde-fous d'archive (§12.3) avec archives piégées (chemin `..`, lien symbolique, bombe zip, deux dossiers racine, signature absente, fichier ajouté, empreinte fausse) ; machine à états de l'opération.
- **Intégration** : opération complète sur une copie du portail (archive construite par les tests, clé de test) ; échec simulé à chaque étape 4 à 6 → portail identique à l'état d'avant (code, base, versions) ; reprise après interruption ; retour à la version précédente avec réinsertion du journal ; téléversement accepté (clé de confiance) et refusé (clé inconnue, non signé) ; garde de `public/index.php`.
- **Acceptation manuelle (Eric)** : mise à jour réelle 1.x → 1.y sur un **hébergement mutualisé sans shell**, avec un module mis à jour dans la même opération, puis retour à la version précédente ; installation neuve avec téléchargement des modules ; installation neuve sans réseau sortant avec téléversement.

## 18. Découpage en phases

| Phase | Branche | Contenu | Critère de sortie | Version |
|---|---|---|---|---|
| 48 | `phase-48-specification-mises-a-jour` | Ce document, ADR 0040 et 0041, `ROADMAP.md`, `SPECIFICATION.md §22.2` | Validé par Eric | doc |
| 49 | `phase-49-modules-autonomes` | Chaque module officiel regroupé dans son dossier (§4.2) ; chargeur PSR-4 du noyau pour tous les modules ; copie des ressources publiques ; une archive par composant, avec `signature.json` ; champs ajoutés au catalogue (§4.4) ; `bin/catalogue publier` ; CI des tags `<id>-vX.Y.Z` | Les 5 modules fonctionnent depuis leur seul dossier ; aucune donnée ne bouge ; `publier` produit des archives vérifiables | 1.18.0 |
| 50 | `phase-50-mise-a-jour-noyau` | Moteur d'opération (§7), contrôles (§6), maintenance, sauvegarde, retour arrière automatique, fichier de secours et garde de `public/index.php` (§8), table `mises_a_jour`, mise à jour du **portail seul**, aide | Mise à jour réelle 1.18 → 1.19 sur un mutualisé sans shell ; échec simulé → retour à l'état d'avant | 1.20.0 |
| 51 | `phase-51-mise-a-jour-modules` | Mise à jour d'un module, plan combiné et compatibilité (§10), **Tout mettre à jour**, onglet **Disponibles** et installation d'un module officiel (§11.1), étape Modules de l'assistant (§11.2) | Un module mis à jour seul ; portail + module incompatible mis à jour ensemble ; installation neuve avec modules téléchargés | 1.21.0 |
| 52 | `phase-52-retour-version-precedente` | Bouton **Revenir à la version précédente** (§9.2), réinsertion du journal, sauvegardes listées, téléchargées et purgées dans Maintenance (§9.1) | Retour arrière réel après une mise à jour réussie, journal intact | 1.22.0 |
| 53 | `phase-53-modules-tiers-televersement` | Mise à jour d'un module tiers depuis le catalogue de son auteur (§12.1) ; **Ajouter un module** par téléversement, officiel ou tiers (§11.3, §12.2) | Archive signée par un auteur de confiance installée ; archive non signée ou d'un inconnu refusée | 1.23.0 |

**Précisions de la phase 50** (réalisation) :

- L'avancement est une route `POST /mise-a-jour/operation` qui répond toujours en **JSON**, sans gabarit : après le remplacement du code, la requête ne charge plus rien de l'ancienne version. Elle est autorisée par le jeton de l'opération (cookie `blobora_maj`) et l'en-tête `X-Blobora-Mise-A-Jour`, pas par la session, et passe la maintenance. La page de progression (`/admin/parametres/modules/mise-a-jour/<uuid>`) passe aussi la maintenance pour le navigateur qui porte ce cookie.
- La version installée est lue dans `src/Core/noyau.json` (remplacé avec le code), pas dans la classe en mémoire.
- Un contrôle de plus : le site doit être servi depuis `public/` du portail (la variante où le contenu de `public/` est ailleurs se met à jour par FTP).
- La page de secours sait **annuler** ; la **reprise** se fait en rouvrant la page de progression depuis le navigateur de l'opération. Sans ce navigateur, on annule.
- Une opération terminée par la page de secours (le portail n'y tourne pas) est reportée dans l'historique et le journal par la tâche quotidienne `core.mises_a_jour.historique`, qui supprime aussi les sauvegardes de plus de 7 jours. Le passage de la 1.18 à la 1.19 se fait encore à la main : la 1.18 n'a pas ce bouton.

**Précisions de la phase 51** (réalisation) :

- Le catalogue porte aussi `dependances` (objet `{"caisse": ">=1.7"}`, tiré du `module.json`) : le plan installe les dépendances manquantes. Les contraintes de version **entre modules** ne sont pas encore résolues par le plan, seulement leur présence ; l'activation les vérifie comme avant.
- Le plan est calculé par une règle pure (`Domain/MiseAJour/PlanMiseAJour`) : à l'écran de confirmation d'après le cache, puis **recalculé au lancement** d'après le catalogue relu et vérifié.
- La préparation traite **un composant par requête** (portail d'abord).
- L'assistant ne lit le catalogue que lorsque la personne touche **Voir les modules disponibles** (pas à chaque affichage : sans accès sortant, l'attente serait à chaque fois). Les modules cochés sont activés avec le portail ; leurs données de démonstration suivent l'option habituelle.
- Sans catalogue (§11.3), le téléversement d'une archive viendra en phase 53 ; d'ici là, l'archive se décompresse dans `src/Modules/` par FTP.

**Précisions de la phase 52** (réalisation) :

- Le retour est une opération de type `retour` du même moteur, dont les étapes sont dans un autre ordre : vérifier la sauvegarde, maintenance, **sauvegarder la base actuelle**, **restaurer** la base d'avant (par tranches), **réinsérer** le journal, **remettre le code**. Toutes les écritures en base ont lieu avant la remise du code, qui termine l'opération dans la même requête : après elle, aucune requête ne passe plus par le code qui conduit le retour, et l'ancienne version n'a rien à en connaître.
- La remise du code met de côté, dans la sauvegarde du retour, le code actuel **et** ce que la mise à jour avait ajouté (fichier ou module installé) : en cas d'échec, la page de secours remet la base sauvegardée au début du retour, puis ce code. Un retour échoué n'empêche pas d'en relancer un tant que la sauvegarde de la mise à jour est intacte.
- Pour cela, chaque opération note dans `etat.json` les entrées remplacées (`remplacees`), les repères du journal au moment de la sauvegarde (`reperes` : lignes à réinsérer) et à la fin (`reperes_fin` : début des saisies, pour le décompte de ce qui sera perdu). Le retour n'est donc proposé que pour les opérations faites à partir de la 1.22.0.
- Une ligne réinsérée dont l'auteur a été créé après la sauvegarde (compte absent de la base restaurée) perd son auteur ; l'identifiant est gardé dans `contexte.utilisateur_absent`.
- La sauvegarde de la mise à jour défaite est supprimée à la fin du retour (son code est revenu en place) ; celle du retour (état d'avant le retour) reste 7 jours dans Maintenance.
- Événements du journal : `retour_version_precedente`, `retour_version_precedente_echoue`, `sauvegarde_telechargee`, `sauvegarde_supprimee` (type `mise_a_jour`) ; l'opération défaite passe en statut `revenue`.

**Précisions de la phase 53** (réalisation) :

- Un module d'un autre auteur se met à jour **seul** (une opération pour lui), seulement s'il est chargé (accepté) et si sa nouvelle version accepte le portail installé ; sinon l'écran demande de mettre d'abord le portail à jour. « Tout mettre à jour » ne couvre que le portail et les modules officiels.
- Sa nouvelle version est **acceptée à la fin de l'étape de remplacement** (après la sauvegarde, la base est alors marquée modifiée) : la requête suivante charge le module dans sa nouvelle version, avec ses migrations. Un retour arrière ou un retour à la version précédente remet l'acceptation d'avant avec la base.
- **Ajouter un module** : l'archive est gardée dans `var/mises-a-jour/televersements/` (liée au compte qui l'a envoyée, effacée après un jour), extraite dans un dossier d'analyse puis effacée, et revérifiée au lancement. La **forme** de l'archive dit sa nature : `<Nom>/Module.php` (officiel, clé du projet exigée, même pour un module plus récent que le portail) ou `<id>/src/Module.php` (autre auteur, clé approuvée exigée, identifiant réservé refusé).
- L'archive téléversée est **déposée dans l'opération** (`composants/<id>/archive.zip`) : l'étape de préparation la vérifie comme une archive téléchargée (empreinte, extraction prudente, `signature.json`, clé attendue), sans requête réseau. Type d'opération : `televersement`.
- Un nouveau module d'un autre auteur arrive **non accepté** (flux d'acceptation de la phase 43) ; un module déjà accepté le reste dans sa nouvelle version (case cochée à la confirmation).

## 19. Hors périmètre

- Mises à jour automatiques, même des correctifs (décision du 03/12/2026).
- Retour à une version plus ancienne que la précédente ; rétrogradation d'un seul module.
- Dépendances Composer propres à un module.
- Mise à jour de PHP, de MariaDB ou de la configuration du serveur.
- Désinstallation complète d'un module (suppression de ses tables et données).
- Place de marché ou annuaire de modules tiers.
- Sauvegarde complète planifiée (photos comprises) depuis l'interface : sujet à part, éventuellement après ce jalon.

## 20. Questions ouvertes

Aucune question fonctionnelle. Points pratiques à prévoir avant la phase 50 :

- un **hébergement mutualisé de test** sans shell (avec FTP et phpMyAdmin) pour l'acceptation manuelle ;
- le déblocage de la **CI GitHub** (facturation), dont dépendent la construction des archives et le catalogue non signé.
