# ARCHITECTURE.md — Architecture technique

**Projet :** Blobora (noyau + modules ; premier module : Stock) · **Version :** 1.1 — 15 novembre 2026

> Ce document explique *comment* l'application est construite et pourquoi. Le *quoi* est dans `SPECIFICATION.md`, les tables dans `DATABASE.md`.

---

## 1. Décisions structurantes (ADR résumés)

Chaque décision a sa fiche détaillée dans `docs/adr/NNNN-titre.md` (contexte, options, choix, conséquences).

| # | Décision | Pourquoi | Alternative écartée |
|---|---|---|---|
| 0001 | **Application autonome + plugin WordPress d'affichage** | Modèle relationnel riche (prêts, mouvements, journal, quantités) mal adapté aux custom post types ; indépendance du cycle de vie WP ; usage mobile atelier ≠ site vitrine ; outil destiné à des associations sans WordPress | Extension WordPress complète |
| 0002 | **PHP 8.4, Apache, MySQL/MariaDB, sans étape de build obligatoire** | Hébergement mutualisé de l'association ; déploiement par FTP ; continuité avec Garde-Robe ; bénévoles techniques plus faciles à trouver | Node/SPA, Python, SQLite seul |
| 0003 | **Rendu serveur + amélioration progressive (htmx + JS vanilla)** | Simplicité, URL partageables natives, accessibilité, pas de duplication de la logique métier côté client, PWA possible | SPA React/Vue avec API complète |
| 0004 | **Noyau de champs fixe + champs personnalisés en JSON** | La logique métier (disponibilité, prêts, exports) a besoin de colonnes typées ; la souplesse demandée se limite aux caractéristiques descriptives | EAV intégral, schéma 100 % dynamique |
| 0005 | **Disponibilité calculée, jamais stockée comme vérité** | Supprime une classe entière d'incohérences (objet « prêté » sans prêt) ; une colonne dénormalisée peut servir de cache, recalculée à chaque événement | Statut saisi à la main |
| 0006 | **Journal unique en ajout seul** | Un mécanisme, deux vues (historique de fiche, journal admin) ; traçabilité garantie | Historique par table + journal séparé |
| 0007 | **API REST JSON dès le socle, publique en lecture d'abord** | Alimente le plugin WP, les QR codes, l'inventaire, les futures synchronisations ; la partie authentifiée en écriture viendra quand un besoin réel existera | Pas d'API avant la V2 |
| 0008 | **AGPLv3 (application), GPLv2+ (plugin WP)** | Logiciel réseau : l'AGPL couvre l'hébergement en service ; le plugin suit la licence de l'écosystème WordPress ; communication par HTTP, pas de lien de code | GPLv3 partout |
| 0009 | **Migrations SQL versionnées, écran de mise à jour intégré** | Distribution open source : les associations mettront à jour par remplacement de fichiers, sans ligne de commande | Scripts manuels |
| 0010 | **Fichiers et configuration hors racine web** | Masquage public des photos, protection de la configuration, propreté des sauvegardes | Dossier `uploads/` servi par Apache |
| 0011 | **Monolithe modulaire : un noyau + des modules dans une seule application** | Authentification unique sans SSO, une base, une session, une installation ; chaque module reste isolé (tables préfixées, permissions, routes, migrations propres) | Applications séparées reliées par OIDC ; micro-services |
| 0012 | **Rôles globaux, permissions déclarées par module** | Simple pour une association ; un rôle par module reste possible plus tard en ajoutant une table `utilisateurs_roles_modules` | Rôles par module dès le départ |
| 0013 | **Déploiement par Git sur le VPS de test, archive ZIP pour la distribution** | Itérations rapides pendant le développement (`git pull` + `deploy.sh`) ; les associations sans accès shell reçoivent une archive avec `vendor/` construite par la CI | FTP manuel à chaque itération ; `vendor/` commité |
| 0015 | **Sessions stockées en base, pas dans les fichiers de session PHP** | Les fichiers de session sont effacés par le ramasse-miettes de PHP (~24 min sur Debian), incompatible avec « rester connecté » ; la base permet la fermeture côté serveur, la déconnexion de tous les appareils d'un compte et la désactivation immédiate | Sessions PHP natives avec cookie « se souvenir de moi » |
| 0016 | **Journal sans copie des données personnelles** | Le journal est immuable : y recopier nom de l'auteur, e-mail ou identifiant rendrait l'anonymisation (droit à l'effacement) illusoire ; on garde l'identifiant du compte et l'on note qu'un champ personnel a changé, sans ses valeurs | Copie du nom et des valeurs ; réécriture du journal à l'anonymisation |
| 0017 | **Références aux listes déclarées par les modules** | Les listes de valeurs sont au noyau, leurs utilisations dans les tables des modules ; chaque module fournit un objet qui compte et remplace ses références, appelé dans la transaction du noyau (suppression refusée si utilisée, fusion) | Lecture d'`information_schema` ; colonnes interrogées directement par le noyau |
| 0018 | **Champs personnalisés : définitions au noyau, valeurs et index chez le module** | Une administration unique pour toutes les fiches ; chaque module déclare ses cibles, qui comptent les valeurs et entretiennent la colonne virtuelle indexée des champs filtrables (DDL hors transaction, noms issus d'un code contrôlé) ; pas de clé étrangère du noyau vers les familles du module | Le noyau lit et modifie les tables des modules ; une table de définitions par module |
| 0019 | **Corbeille du noyau, fiches gérées par leur module** | Une seule page, une seule rétention et une seule tâche de purge pour tous les modules ; chaque module déclare ses corbeilles (`CorbeilleInterface`) et seul il sait restaurer ou supprimer ses fiches et leurs dépendances | Corbeille par module ; suppressions en cascade par clés étrangères |
| 0020 | **Consultation publique : publications déclarées par les modules, liste blanche, cache sans cookie** | Le module seul sait ce qui est publiable ; une requête qui ne lit que des colonnes autorisées ne peut pas laisser fuir une colonne ajoutée plus tard ; les réponses anonymes sont mises en cache sans cookie | Masquer à l'affichage les colonnes sensibles des requêtes internes (liste noire) ; table de vitrine alimentée à chaque modification |
| 0021 | **Démo chargée par les services des modules, supprimée par chaque composant** | Données de démo aussi cohérentes que le réel ; chaque module garde la maîtrise de ses tables ; « créé par un compte de démo » donne une règle simple pour ce que les visiteurs saisissent | Insertion SQL directe d'un jeu figé ; suppression générique par l'information_schema |
| 0022 | **Contrôles de maintenance déclarés par les modules ; caches corrigés seuls, le reste sur décision** | Un écran unique pour la cohérence ; chaque module connaît ses invariants ; un cache se recalcule sans risque, une donnée (photo, fichier) ne s'efface qu'après décision et délai de grâce | Commandes console seulement ; réparation automatique de tout |
| 0023 | **Le portail, fournisseur d'identité OpenID Connect : `league/oauth2-server` + couche OpenID Connect écrite dans le noyau** | Authentification unique vers Nextcloud et les futures applications, sans serveur de plus (mutualisé) ; le cœur OAuth 2 (code, PKCE, clients) repose sur une bibliothèque éprouvée, la couche OpenID Connect (jeton d'identité, découverte, JWKS, back-channel) reste courte et maîtrisée ; prépare l'API d'écriture authentifiée ; testé contre un vrai Nextcloud | Keycloak/Authentik ; bibliothèque + extension OpenID Connect ; profil entièrement écrit à la main |
| 0024 | **Événements diffusés par une boîte d'envoi du noyau** | Les modules s'ignorent (Stock ne connaît pas Talk) ; écrit dans la transaction métier, envoyé après validation, réessayé par la tâche planifiée ; aucun échec réseau ne bloque une saisie | Appel direct du service distant ; interrogation des tables d'un autre module |
| 0025 | **Messagerie : intégrer Nextcloud Talk par un adaptateur, ne pas la développer** | Talk est déjà installé ; un mutualisé ne permet ni temps réel ni notifications mobiles ; l'adaptateur garde Zulip et Matrix possibles | Messagerie maison ; Zulip ; Matrix ; Mattermost et Rocket.Chat (licences) |
| 0026 | **Navigation par espaces et accueil du portail déclarés par les modules** | Le portail n'est plus l'outil d'un seul module : chaque module déclare son espace, ses réglages (rangés en Administration), ses tuiles, ses « À faire », ses actions rapides et ses sources de recherche ; le noyau assemble selon les droits sans nommer aucun module | Menu à plat groupé ; accueil configurable par l'utilisateur |
| 0027 | **Ajout rapide : aucun champ obligatoire, valeurs par défaut honnêtes, fiches « à compléter »** | Saisir un vélo en quelques secondes au téléphone sans fausser les données : état « À vérifier », destination indéterminée, catégorie « Autre », désignation construite, puis rattrapage visible (À faire, filtre, bandeau) ; seul le propriétaire d'un objet confié reste exigé | Préremplir en gardant les champs obligatoires ; valeurs par défaut optimistes |
| 0028 | **Talk affiché dans le portail, dans un cadre** | Garder l'en-tête et la barre du portail ; seule l'origine de Nextcloud est admise dans le cadre de la seule page Messagerie, qui lui délègue caméra et micro ; deux lignes Apache côté Nextcloud, vérifiées par le portail ; domaine commun requis pour les cookies | Lien qui quitte le portail (gardé en réglage) ; interface de messagerie refaite sur l'API de Talk |
| 0029 | **Comptabilité dans Paheko, adhérents et caisse dans le portail** | Paheko auto-hébergé et séparé tient les comptes ; le portail tient adhérents, annuaire et caisse ; passerelle à sens unique par l'API de Paheko, la boîte d'envoi et un adaptateur `ComptabiliteExterne` | Tout développer dans le portail ; tout mettre dans Paheko ; Galette, Dolibarr, CiviCRM |
| 0030 | **Encaissements en ajout seul** | Annulation avec motif au lieu de modification ; pièces numérotées sans trou par année ; centimes entiers ; envoi sans doublon par référence unique et contre-écritures | Encaissements modifiables ; suppression par la corbeille |
| 0031 | **Encaisser depuis un autre module par un contrat du noyau** | `Core\Domain\Paiement\EncaissementsInterface` (implémentation vide par défaut, remplacée par le module Caisse) : le Stock encaisse une vente dans sa propre transaction sans connaître le module Caisse | Stock qui appelle le module Caisse ; redirection vers la caisse après la vente |
| 0032 | **Adhésions liées à la caisse** | Adhérents dépend de la Caisse ; l'annulation d'une cotisation annule l'adhésion par une liaison déclarée (`ContributeurCaisseInterface`) ; statut d'adhésion pour le Stock par `Core\Domain\Adhesion\AdhesionsInterface` | Adhérents qui lirait les tables de la caisse ; Stock dépendant d'Adhérents |
| 0033 | **Écritures vers Paheko par la boîte d'envoi** | Une ligne `caisse_envois` par écriture et un événement *interne* (jamais proposé à Talk) ; l'écriture est recalculée au moment de l'envoi ; recherche de la référence avant création ; tâche de rattrapage au-delà des 24 h de la boîte d'envoi | Envoi synchrone pendant la requête ; file propre au module |
| 0034 | **Convertisseur Markdown : league/commonmark en mode sûr** | Articles d'aide en Markdown ; HTML écrit échappé, liens dangereux neutralisés ; une seule classe appelle la bibliothèque ; blocs du portail découpés avant conversion | Sous-ensemble Markdown écrit dans le noyau (risque XSS porté par notre code) |
| 0035 | **Aide déclarée par chaque composant, affichée par le module Aide** | Contenu dans `src/Core/Aide/` et `src/Modules/<Nom>/Aide/` (`dossierAide()`) ; contrat `FournisseurAideInterface` vide par défaut ; clé déduite du chemin, routes déclarées dans l'article ; catalogue compilé de tous les modules, filtré à la lecture (module actif, rôle) | Aide stockée en base ; aide centralisée dans un seul module ; table route → clé dans `Module.php` |
| 0036 | **Manifeste déclaratif `module.json`** | Lire un module sans exécuter son code (page Modules, catalogue, archives) ; une seule source pour version et dépendances ; icône SVG unique par module | Méthodes PHP supplémentaires ; en-tête PHPDoc |
| 0037 | **Modules tiers dans `extensions/`, niveaux de confiance, catalogue signé** | PHP sans bac à sable : confiance visible et décidée par l'administrateur ; Ed25519 par `sodium` ; catalogue mixte domaine + GitHub, anti-rejeu | Modules tiers mélangés à `src/` ; catalogue non signé ; GitHub seul |
| 0038 | **Personnaliser, jamais modifier le code** | Éditer du PHP depuis le web = exécution de code, signatures cassées, perte aux mises à jour ; gabarits sûrs au jalon 9 | Éditeur de code dans l'interface |
| 0039 | **Blobora : nom de produit, noyau neutre, vocabulaire adaptable** | « portail-asso » et « Bénévole » enfermaient le produit dans le monde associatif ; un nom générique serait introuvable | Garder portail-asso ; nom générique |
| 0040 | **Mises à jour depuis l'interface : archives authentifiées, opération par étapes, secours autonome** | Mettre à jour d'un clic sur un mutualisé sans shell ; empreinte dans le catalogue signé + `signature.json` ; étapes de moins de 20 s ; sauvegarde de la base et du code, retour arrière automatique et pendant 7 jours ; garde de `public/index.php` vers un secours sans dépendance | Mises à jour automatiques ; copie par-dessus l'ancienne version ; migrations descendantes ; une seule requête |
| 0041 | **Modules officiels publiés séparément** | Corriger un module sans publier le portail ; chaque module regroupé dans `src/Modules/<Nom>/`, chargé par le chargeur PSR-4 du noyau ; `vendor/` reste au noyau | Modules seulement dans l'archive du portail ; archive complète en plus ; tous les modules dans `extensions/` |
| 0042 | **Courriels envoyés par le noyau, par une boîte d'envoi** | Prévenir par courriel (demandes, retours, retards) sans ralentir ni faire échouer l'écriture métier ; `courriels_sortants` écrite dans la transaction, envoi après la réponse puis réessais 24 h ; PHPMailer (SMTP STARTTLS/TLS ou `mail()`) ; mot de passe SMTP chiffré, réglages dans l'interface ou `var/config.php` | Envoi par chaque module ; client SMTP écrit pour le projet ; envoi pendant la transaction |
| 0043 | **Environnement du portail déclaré par l'installation, garde des effets dans le noyau** | Une copie d'essai restaurée depuis la production ne doit envoyer ni courriel, ni écriture Paheko, ni message Talk ; l'environnement (`production`, `preproduction`, `recette`, `qualification`, `developpement`) est dans `var/config.php`, jamais en base ; les modules demandent au noyau si un type d'effet est permis ; demande unique à l'écran de mise à jour pour les portails existants ; `app.env` reste le mode d'exécution technique, inchangé | Environnement en base modifiable par l'administration ; `app.env` étendu ; tests libres du nom de l'environnement dans chaque module |
| 0044 | **Liens à usage unique envoyés par courriel** | Mot de passe oublié et invitations sans passer par l'administrateur ; jeton aléatoire de 256 bits stocké en empreinte, 1 heure (7 jours pour une invitation), usage unique atomique, un seul lien actif ; aucune divulgation de l'existence d'un compte ; lien effacé de la boîte d'envoi après l'envoi ; alerte sans lien à chaque changement de mot de passe | Lien signé sans stockage (HMAC) ; code à 6 chiffres |
| 0045 | **Modules réservés à certains environnements** | Un outil de mainteneur ne doit pas exister sur un portail réel ; champ facultatif `environnements` du manifeste, appliqué par le registre : hors de ces environnements, le module est Indisponible et rien n'est chargé ; un module ne teste jamais l'environnement lui-même | Test dans le code de chaque module ; effet « outil de développement » |
| 0046 | **Contresignature des modules d'autres auteurs par une clé de revue** | Attester qu'un module a été relu sans le faire passer pour officiel ; `cle_revue` dans `noyau.json`, champ `revues` ajouté au `signature.json` format 1 (lisible par les portails déjà installés), niveau « Vérifié par Blobora » ; la clé du projet ne signe jamais une archive d'un autre auteur | Clé du projet ; signature de l'auteur remplacée ; format 2 ; clé de revue approuvée à la main |
| 0047 | **Publication du catalogue depuis un portail hors production** | Module officiel non distribué `catalogue_blobora` (« Gestion du catalogue ») : publication et renouvellement automatiques ; clés et accès dans `var/cles/`, saisis par défaut, mémorisés en option, jamais en base ; nouvel effet `PUBLICATION_CATALOGUE` réel hors production | Module distribué ; programme séparé ; surcharge `service_externe` ; secrets en base |
| 0048 | **Pilotage par composant** | Roadmap maître + `CURRENT_SPRINT.md` + `IDEES.md` ; roadmap du noyau (`noyau/`) et de chaque module (`modules/<id>/`, avec `MODULE.md`) ; identifiants `CORE-xx`, `STK-xx`… ; entre modules : contrat du noyau, ou dépendance déclarée limitée à l'API publique | Fichier unique raccourci ; code déplacé vers `core/` et `modules/` |
| 0049 | **Profils d'application connectée fournis par les modules** | Le fournisseur d'identité reste dans le noyau (sécurité, fin d'accès, clés) ; un module décrit l'application qu'il relie (description, adresses, portées, format des groupes parmi ceux du noyau, back-channel, bloc de configuration) et peut proposer sa création, validée par l'administrateur sur un écran du noyau ; sans profil, comportement actuel | Fournisseur déplacé dans un module ; format des groupes réglé à la main par application |
| 0052 | **Classification et découverte unifiées des applications** (proposé) | Métadonnées générales déclarées dans `module.json`, normalisées par le noyau et partagées entre boutique et Workspace ; compatibilité ascendante, états calculés et prérequis distincts des permissions (ID-34-01) | Classifications indépendantes par interface ; métadonnées uniquement dans le code PHP des modules |
| 0053 | **Rapports de sécurité produits par la CI et ingérés par Portal** (accepté) | Isoler les scanners dans la CI, transmettre des rapports structurés par une identité machine limitée, historiser et exposer les états incomplets sans exécution dans le processus web (SEC-01) | Exécuter les scanners dans Portal ; télécharger des rapports depuis des URL distantes ; import manuel seul |
| 0054 | **Inventaire SBOM normalisé et crédits publics explicitement approuvés** (proposé) | Importer des SBOM versionnées depuis la CI, conserver la provenance par analyse et séparer l'inventaire interne de la projection publique des crédits (SEC-02) | Publier automatiquement les composants détectés ; fusionner les observations sans provenance ; exécuter des scanners dans Portal |
| 0055 | **Qualités des tiers fournies par les modules** (accepté) | Champ `qualites_tiers` du manifeste ; le noyau ne garde que partenaire et fournisseur, crée les qualités déclarées et ne propose que celles des modules actifs ; rien n'est supprimé (CORE-62) | Qualités associatives dans le noyau ; insertion par les migrations des modules |
| 0056 | **Référentiel des enfants fourni par un module, derrière un contrat du noyau** (accepté) | Contrat `EnfantsInterface` en lecture seule avec implémentation neutre, fourni par le module Famille ; visibilité par rattachement ; `LiensEnfantsInterface` bloque la suppression d'un enfant utilisé ; références sans clé étrangère (CORE-64) ; amendée le 12/12/2026 : le Vestiaire dépend de Famille pour l'activation | Enfants tenus par chaque module ; entité neutre du noyau ; tiers de qualité « Enfant » |
| 0057 | **Import des enfants d'un module vers le référentiel commun** (accepté) | Contrat d'écriture étroit `ImportEnfantsInterface` (chercher, créer, rattacher), implémentation neutre qui refuse, remplacée par Famille ; appelé par la reprise automatique du Vestiaire (VDE-03), qui dépend de Famille pour l'activation (ADR 0056 amendée) | Appel direct des services de Famille ; commande du noyau |
| 0058 | **Maquette de référence du Launcher dans Portal** (accepté) | Les évolutions de l’écran se font dans Auto Cloud ; synchronisation Portal → Automotive seulement, une évolution web n’est jamais écrasée par le Launcher Android ; exigences fonctionnelles toujours dans Automotive (Eric, 14/12/2026) | Référence dans Automotive copiée dans Portal (LCH-13) |
| 0059 | **Stockage des uploads isolé par module** (accepté) | Tout nouvel upload sous `var/uploads/<id-module>/` sur le système de fichiers de l'installation ; stockage générique du noyau pour les autres formats ; aucun déplacement des données historiques | Dossiers propres à chaque module, racine web ou volume externe |
| 0060 | **Coffre documentaire chiffré dans le noyau, visionneuse 3D dans le module** (accepté) | Service du noyau qui chiffre, range, sert et journalise les documents sensibles, réutilisable par plusieurs modules (CORE-67) ; la 3D reste dans Maison & Patrimoine tant qu'ID-45 n'est pas lancée (MAI-01) | Coffre et 3D dans le noyau ; coffre et 3D dans le module |
| 0061 | **Hébergement de l'enfant par un contrat du noyau** (accepté) | Contrat `HebergementEnfantsInterface` avec implémentation neutre, remplacée par un futur module de garde alternée ; Vie scolaire n'affiche rien sans fournisseur (CORE-68, SCO-01) | Calendrier d'hébergement dans Vie scolaire ; dépendance envers un module de garde alternée |
| 0062 | **Modèle documentaire commun, PDF dans CORE, PMD après qualification** (accepté le 21/12/2026) | CORE expose un modèle structuré et borné, un adaptateur PDF PHP (`tc-lib-pdf`) et des octets sans stockage; le consommateur choisit le téléchargement et la conservation. Coparentalité pilote; ICS reste au module. PMD est différé jusqu’à qualification de son format et de son intégration (CORE-47). | HTML fourni par les modules; moteurs dans chaque module; service externe de rendu; activation PMD avant qualification |
| 0014 | **Routeur, conteneur et console écrits dans le noyau ; dépendances d'exécution limitées à Twig et psr/log** | Besoins simples et stables ; surface d'attaque et maintenance réduites ; archive de distribution légère. Une bibliothèque n'est ajoutée qu'au moment où une phase en a réellement besoin (images, QR codes, PDF) | Routeur et conteneur tiers, `symfony/console` dès le socle |

---

## 2. Vue d'ensemble

### 2.1. Noyau et modules

```
 ┌──────────────────────────────── Blobora ─────────────────────────────────────┐
 │  NOYAU (Core)                                                                 │
 │  authentification unique · utilisateurs & rôles · tiers · journal · fichiers  │
 │  champs personnalisés (mécanisme) · listes de valeurs · paramètres · corbeille│
 │  installation / mise à jour / migrations · tâches planifiées · démo · API base│
 │  accueil · espaces · administration · recherche · thème · PWA               │
 ├────────────────────┬─────────────────────┬────────────────────────────────────┤
 │  Module Stock      │  Module Adhérents   │  Module Dons            (futurs)   │
 │  objets, articles, │  adhésions,         │  dons, reçus fiscaux               │
 │  prêts, interven-  │  cotisations        │                                    │
 │  tions, mouvements │                     │                                    │
 └────────────────────┴─────────────────────┴────────────────────────────────────┘
```

Un module est un dossier `src/Modules/<Nom>/` qui expose une classe `Module` déclarant : identifiant, version, dépendances (noyau ≥ x.y, autres modules), routes, permissions et matrice rôle → permissions, **espace** et entrées de menu (dans l'espace ou en Administration), widgets du tableau de bord de l'espace, **tuiles, « À faire », actions rapides et sources de recherche de l'accueil** (ADR 0026), migrations (`src/Modules/<Nom>/migrations/` depuis la 1.18 : tout le module tient dans son dossier, ADR 0041), jeu de démo, tâches planifiées, hooks (par ex. « un tiers va être anonymisé »), **événements** qu'il peut émettre et **destinations** qui les diffusent (ADR 0024 : Stock émet « objet confié », Messagerie le publie dans Talk, sans que l'un connaisse l'autre). Le noyau découvre les modules, les active ou désactive (`parametres.modules_actifs`), et refuse d'activer un module dont les dépendances manquent. Un module **ne lit jamais les tables d'un autre module** : il passe par les services exposés (`TiersService`, `JournalWriter`, `FichierService`…).

### 2.2. Flux HTTP

```
 Smartphone / tablette / PC            Site WordPress de l'association
 ┌─────────────────────────┐           ┌──────────────────────────────┐
 │  Navigateur (PWA)       │           │  Plugin portail-asso-wp      │
 │  HTML + htmx + JS léger │           │  shortcode / bloc Gutenberg  │
 └────────────┬────────────┘           └──────────────┬───────────────┘
              │ HTTPS                                 │ HTTPS (GET, cache)
              ▼                                       ▼
 ┌────────────────────────────────────────────────────────────────────┐
 │  Apache + PHP 8.4                          public/index.php        │
 │  ┌──────────────┐  ┌─────────────┐  ┌────────────────────────────┐ │
 │  │ Routeur HTTP │→ │ Contrôleurs │→ │ Services métier (domaine)  │ │
 │  └──────────────┘  └─────────────┘  └─────────────┬──────────────┘ │
 │        │ Middlewares : session, CSRF, permissions │                │
 │        ▼                                          ▼                │
 │  ┌──────────────┐                     ┌────────────────────────┐   │
 │  │ Vues (Twig)  │                     │ Dépôts (PDO)           │   │
 │  └──────────────┘                     └───────────┬────────────┘   │
 └───────────────────────────────────────────────────┼────────────────┘
                                                     ▼
                    ┌─────────────────┐    ┌─────────────────────────┐
                    │ MySQL / MariaDB │    │ var/ (hors racine web)  │
                    │                 │    │  uploads/ cache/ logs/  │
                    └─────────────────┘    │  config.php lock        │
                                           └─────────────────────────┘
```

---

## 3. Pile technique

| Couche | Choix | Remarques |
|---|---|---|
| Serveur | Apache 2.4, `mod_rewrite`, `.htaccess` fourni | Nginx documenté en annexe (`INSTALLATION.md`) |
| Langage | PHP ≥ 8.2, cible **8.4** ; `declare(strict_types=1)` partout | Typage strict, enums natives pour rôles, statuts, types d'événement |
| Base | MySQL ≥ 8.0 ou MariaDB ≥ 10.6, `utf8mb4`, InnoDB, colonnes JSON | Accès exclusivement par **PDO** avec requêtes préparées |
| Dépendances PHP | Composer, dépendances **vendorisées dans l'archive de distribution** (l'utilisateur FTP n'exécute pas Composer) | Exécution : `twig/twig`, `psr/log` (ADR 0014). Ajouts justifiés dans la PR de leur phase : `bacon/bacon-qr-code` (phase 15, QR codes en SVG sans extension graphique, avec sa seule dépendance `dasprid/enum` ; préféré à `endroid/qr-code`, qui l'embarque avec davantage de code), `phpmailer/phpmailer` (phase 54, ADR 0042 : envoi des courriels par SMTP ou `mail()`, LGPL-2.1, sans dépendance), traitement d'image par GD natif (phase 4). Côté navigateur, `jsQR` 1.4.0 (Apache 2.0, phase 17) est livré minifié dans `public/assets/vendor/jsqr/` avec sa licence, pour lire les QR codes à la caméra (inventaire), et `three.js` 0.180.0 (MIT, MAI-14) dans `public/assets/vendor/three/`, chargé à la demande par la maquette 3D de Maison & Patrimoine : aucune ressource tierce chargée à l'exécution. Développement : `phpunit`, `phpstan`, `php-cs-fixer` |
| Vues | Twig, auto-échappement activé | Composants réutilisables : fiche consultation/édition, formulaire d'action rapide, liste filtrable |
| Front | HTML sémantique, CSS moderne (variables, grid, sans framework lourd), **htmx** pour les mises à jour partielles, JS vanilla pour caméra, QR, mode édition | Aucun bundler requis ; un `Makefile` optionnel minifie |
| PWA | `manifest.webmanifest` + service worker **« réseau d'abord »** (cache des ressources statiques uniquement) | Le hors ligne de données est explicitement hors périmètre tant que son comportement n'est pas spécifié |
| Tests | PHPUnit (unitaires + fonctionnels HTTP), base de test MariaDB en Docker, Playwright pour quelques parcours critiques (jalon 4) | Couverture ciblée : permissions, calcul de disponibilité, règles de prêt, migrations |
| Qualité | PHPStan niveau 6+, PHP-CS-Fixer (PSR-12), GitHub Actions (tests, analyse, construction de l'archive de distribution) | Dépôt : `github.com/Geekmagfr/Blobora-Portal` |
| Dev local | `docker compose` (PHP-Apache 8.4, MariaDB, Mailpit) | Reproduit l'hébergement cible |
| VPS de test | Apache + PHP 8.4 natifs, MariaDB ; `git pull` + `deploy.sh` (composer install --no-dev, migrations, cache) | Voir `INSTALLATION.md` §Déploiement par Git |

---

## 4. Organisation du code

```
blobora/
├── public/                     # seule racine web
│   ├── index.php               # point d'entrée unique
│   ├── .htaccess               # réécriture → index.php, blocage dotfiles
│   └── assets/                 # css, js, icônes, manifest, sw.js (+ assets/modules/<nom>/)
├── src/
│   ├── Core/                   # NOYAU
│   │   ├── Kernel/             # bootstrap, conteneur simple, config, routeur, middlewares, ModuleRegistry
│   │   ├── Http/               # contrôleurs noyau (connexion, utilisateurs, tiers, paramètres, installation), Api/, Middleware/
│   │   ├── Domain/             # Tiers, Utilisateur, Securite (Role, Permission, Policy), Journal, Champ, ListeValeurs, Corbeille
│   │   ├── Infrastructure/     # Persistence (PDO), Fichiers (images, EXIF, orphelins), Export CSV, Mail, Cron
│   │   ├── Install/            # assistant d'installation et de mise à jour
│   │   └── Demo/               # orchestration démo (chaque module fournit son propre jeu)
│   └── Modules/
│       └── Stock/              # MODULE STOCK
│           ├── Module.php      # déclaration : routes, permissions, menu, widgets (WidgetInterface), tâches, commandes console (CommandeInterface), références aux listes, migrations, démo
│           ├── Http/           # contrôleurs Objets, Articles, Prets, Interventions, Lieux, Regroupements, Public, Api/
│           ├── Domain/         # Objet, Article, Pret, Intervention, Mouvement, Regroupement, DisponibiliteCalculator
│           ├── Infrastructure/ # dépôts PDO du module
│           └── Demo/           # jeu de données Stock (JeuDemoStock)
├── templates/
│   ├── core/                   # Twig noyau (gabarit, connexion, admin, composants fiche/liste/action)
│   └── modules/stock/
├── migrations/
│   ├── core/                   # 0001_core_initial.sql …
│   └── stock/                  # 0001_stock_initial.sql …   (une séquence par module)
├── translations/               # fr/core.php, fr/stock.php
├── tests/                      # Core/, Modules/Stock/
├── var/                        # HORS racine web ; créé par l'installateur
│   ├── config.php              # identifiants SQL, clés ; chmod 600
│   ├── installed.lock
│   ├── uploads/                # <module>/AAAA/MM/uuid.jpg + miniatures (+ demo/)
│   ├── cache/
│   └── logs/
├── wp-plugin/portail-asso-wp/  # plugin WordPress d'affichage (GPLv2+)
├── modules/<nom>/SPECIFICATION.md   # spécifications des modules futurs
├── docs/adr/
├── bin/console                 # migrations, tâches, démo (développement et VPS)
├── deploy.sh                   # VPS : git pull, composer install --no-dev, migrations, cache
├── docker-compose.yml
├── composer.json
├── .github/workflows/          # tests + analyse statique ; construction de l'archive de distribution
└── *.md                        # documentation (voir SPECIFICATION.md §27)
```

**Règles d'or :** `Domain/` ne connaît ni `$_POST`, ni PDO, ni Twig. Un module ne touche jamais aux tables d'un autre module ni du noyau autrement que par leurs services. Le noyau ne connaît aucun module par son nom : tout passe par les déclarations de `Module.php`. Les règles métier (un seul prêt actif, objet confié non prêtable, type de champ verrouillé…) y vivent et y sont testées unitairement. Les contrôleurs orchestrent ; les dépôts persistent.

Sur les hébergements où la racine web ne peut pas pointer vers `public/`, `INSTALLATION.md` décrit la variante « tout dans la racine » avec un `.htaccess` qui interdit l'accès à `src/`, `var/`, `templates/`, `migrations/`, `vendor/`.

---

## 5. Requête, sécurité et permissions

Pipeline d'une requête : `index.php` → bootstrap (config, PDO, session) → routeur → middlewares (`Maintenance`, `Session`, `Csrf` sur POST/PUT/DELETE, `Auth`, `Demo`) → contrôleur → `Policy::autorise($utilisateur, $action, $ressource)` **obligatoire avant toute écriture** → service métier → réponse HTML (Twig) ou JSON.

- **Rôles** : enum `Role { LECTEUR, BENEVOLE, GESTIONNAIRE, ADMIN }`, globaux et hiérarchiques. **Permissions** : constantes nommées préfixées par leur origine (`core.tiers.anonymiser`, `core.corbeille.purger`, `core.champ.gerer`, `stock.objet.modifier`, `stock.pret.creer`…) ; chaque module déclare sa matrice rôle → permissions, le noyau les agrège, et un test parcourt toutes les routes d'écriture (noyau et modules actifs) pour vérifier qu'un lecteur reçoit 403.
- **Sessions** : cookie `HttpOnly`, `Secure`, `SameSite=Lax`, identifiant régénéré à la connexion, expiration d'inactivité configurable (défaut 12 h, usage atelier).
- **CSRF** : jeton par session, inclus dans chaque formulaire et dans l'en-tête des requêtes htmx.
- **Connexion** : `password_hash` (bcrypt/argon2id selon la plateforme), limitation à 10 tentatives / 15 min par compte et par IP (table `tentatives_connexion`, purgée à 30 jours).
- **En-têtes** : CSP stricte (scripts propres uniquement, pas d'inline sauf nonce), `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy` (caméra autorisée pour la prise de photo).
- **Fichiers** : type détecté par `finfo` et ré-encodage de l'image (ce qui neutralise les charges utiles et supprime l'EXIF) ; nom aléatoire ; servis via `/media/{uuid}` qui applique les droits et le cache.
- **Verrouillage optimiste** : colonne `version` incrémentée à chaque écriture ; `UPDATE … WHERE id = ? AND version = ?` ; 0 ligne affectée → erreur 409 affichée à l'utilisateur.
- **Installateur** : refuse toute requête si `var/installed.lock` existe ; les routes `/install/*` ne sont même pas enregistrées dans ce cas.
- **Journalisation** : `JournalWriter` appelé par les services métier dans la **même transaction** que l'écriture ; les contrôleurs n'écrivent jamais directement dans le journal. Chaque composant nomme ses fiches (`<composant>.journal.entites.*`), ses champs (`….journal.champs.*`) et ses opérations (`….journal.types.*`) ; le noyau ne nomme que les siens, et `LibellesJournal` choisit le libellé (module de la fiche, noyau, autres modules actifs).

Détail et liste de contrôle dans `SECURITY.md`.

---

## 6. Calcul de la disponibilité

Service `DisponibiliteCalculator::pour(Objet $o): Disponibilite` appliquant l'ordre de `SPECIFICATION.md §6`. Résultat **mis en cache** dans la colonne `objets.disponibilite_cache`, recalculée par les services à chaque événement susceptible de la changer (prêt, retour, intervention ouverte/close, sortie, dépôt/restitution, corbeille). Un outil de maintenance recalcule tout et signale les écarts. Les listes et filtres lisent le cache ; la fiche affiche le cache **et** vérifie à la volée (incohérence → avertissement + journal).

---

## 7. Champs personnalisés

- Table `champs_definitions` du noyau (voir `DATABASE.md` §10) ; administration réservée à l'administrateur (`core.champ.gerer`, `/admin/champs`).
- Chaque module déclare ses **cibles** (`ModuleInterface::ciblesChamps()`, `CibleChampsInterface`) : `stock.objet` (portée : famille, catégorie facultative) et `stock.article`. La cible propose les portées, compte les fiches porteuses d'une valeur et entretient l'index (ADR 0018).
- Valeurs stockées dans la colonne JSON `stock_objets.champs_perso` / `stock_articles.champs_perso` sous la forme `{"code_champ": valeur}`, validées par `Domain/Champ/Validateur` selon le type (nombre borné, date ISO, identifiant de tiers ou de lieu existant, URL http(s)…). Le service `ChampsPersonnalises` du noyau sert aux modules : validation, journal (`cp.<code>`, libellé du champ en contexte, tiers noté `T-n`), consultation, formulaire, export.
- Filtrage : champs filtrables (liste, nombre, montant, date, oui/non) par une **colonne virtuelle indexée** `cp_<code>` (`GENERATED ALWAYS AS (CAST(JSON_UNQUOTE(JSON_EXTRACT(champs_perso, '$.code')) AS …)) VIRTUAL`) créée par la cible quand le champ devient filtrable, hors transaction ; à défaut, le filtre lit le JSON. `bin/console stock:indexer-champs` resynchronise. La recherche (`recherche_texte`, recalculée à l'enregistrement) inclut les champs textuels (texte, texte long, liste, sélection multiple, URL).
- Un champ désactivé reste dans le JSON et l'historique ; un champ supprimé (autorisé seulement sans valeurs) disparaît, avec sa colonne virtuelle.
- Rendu : `Domain/Champ/Rendu` et les gabarits `composants/champs_perso_saisie|consultation|filtres.html.twig` garantissent l'uniformité de la saisie et de la consultation. Dans le formulaire d'objet, les champs d'une catégorie ne s'affichent que pour celle-ci (`champs.js`, amélioration progressive ; le serveur ignore un champ qui ne s'applique pas).

---

## 8. Base de données et migrations

- Une séquence de migrations **par composant** : `migrations/core/NNNN_description.sql` et `src/Modules/<Nom>/migrations/NNNN_description.sql` (ADR 0041), accompagnées au besoin d'un `.php` (transformation de données). Table `migrations (composant, version, appliquee_le)`. Les tables d'un module sont préfixées (`stock_objets`, `stock_prets`…) ; celles du noyau ne le sont pas.
- Appliquées par l'installateur, par l'écran **Mettre à jour**, ou par `bin/console migrate` en développement ; chaque migration s'exécute dans une transaction quand le moteur le permet, sinon est écrite pour être rejouable.
- Interdit : `DROP` de colonne ou de table contenant des données sans migration de rétention documentée dans `CHANGELOG.md`.
- Toute évolution de `DATABASE.md` est accompagnée de sa migration, et inversement.

---

## 9. API

Préfixe `/api/v1`. Réponses JSON (`application/json; charset=utf-8`), erreurs au format `{ "erreur": { "code": "...", "message": "..." } }`, pagination `?page=&par_page=` avec en-têtes `X-Total-Count` et liens.

**Public, sans authentification (jalon 4)** — soumis au paramètre « consultation publique » et aux règles de masquage :

| Méthode | Route | Description |
|---|---|---|
| GET | `/api/v1/public/objets` | liste des objets publics ; filtres `famille`, `categorie`, `destination`, `taille` |
| GET | `/api/v1/public/objets/{code}` | fiche publique |
| GET | `/api/v1/public/categories` | catégories pour construire les filtres |
| GET | `/api/v1/public/sante` | version, état (pour le plugin WP) |

Cache : `Cache-Control: public, max-age=300`, `ETag` ; CORS limité aux origines configurées (le domaine WordPress). Détail des réponses : `API.md` ; accès, cache sans cookie et liste blanche : ADR 0020.

**Authentifié (évolution)** : jetons personnels (`Authorization: Bearer`) rattachés à un utilisateur et donc à ses permissions, rotation et révocation par l'administrateur ; routes miroir des ressources (`/api/v1/objets`, `/prets`, …). Spécifié dans `API.md` quand le besoin se présentera ; la structure du code (contrôleurs `Api/` partageant les services métier) le rend direct.

---

### 9.1. Fournisseur d'identité (phase 24)

`IdentiteController` (`/.well-known/openid-configuration`, `/oidc/*`) s'appuie sur `ServeurIdentite`, qui assemble `league/oauth2-server` avec les dépôts du noyau (`Infrastructure/Identite/Oauth`) ; la couche OpenID Connect (`JetonIdentite`, `ClesSignature`, `SujetOpaque`, `ReponseJeton`) et la passerelle PSR-7 (`PasserellePsr7`) sont dans `Service/Identite`. Les secrets en base sont chiffrés par `Infrastructure/Securite/Chiffreur` (clé dérivée de `app.cle` par usage). Détails : `API.md` §2, ADR 0023.

## 10. Plugin WordPress `portail-asso-wp`

- Dossier `wp-plugin/portail-asso-wp/` du dépôt (publiable séparément), licence GPLv2+, aucune dépendance au code du portail.
- Réglages : URL de l'instance Blobora, durée de cache (défaut 5 min), texte de lien ; « Tester la connexion » (`/sante`) et « Vider le cache » (numéro de génération dans la clé des transients : vidage sans requête SQL, compatible avec un cache d'objets persistant).
- Shortcode `[pa_stock liste="vente|pret" famille="velo|accessoire" categorie="…" colonnes="3"]` et bloc Gutenberg équivalent. Les modules futurs pourront ajouter leurs propres shortcodes (`[pa_adhesion]`…).
- Récupération côté serveur (`wp_remote_get`) avec `transients` pour le cache, et copie de secours de 24 h servie si le portail ne répond pas (jamais pour une réponse 401 ou 404) ; rendu d'une grille responsive (photo, désignation, destination, catégorie, taille, prix) ; la fiche s'affiche sur la même page (`?pa_objet=VELO-000123`), avec un lien vers la fiche publique du portail ; filtres Catégorie et Taille facultatifs (`filtres="oui"`), pages numérotées (`?pa_page=`) ; échappement systématique des données reçues, adresses (photos, liens) acceptées seulement si elles pointent vers le portail réglé.
- Bloc sans étape de construction (`assets/js/bloc.js` utilise les bibliothèques de WordPress), aperçu par `ServerSideRender` : même code PHP que le shortcode.
- Compatible PHP 7.4 (vérifié par la CI) ; testé de bout en bout contre un vrai WordPress (`PluginWordpressTest`) ; archive `portail-asso-wp-X.Y.Z.zip` jointe à chaque release, exclue de l'archive du portail.
- Aucune écriture, aucun compte, aucune donnée personnelle.

---

## 11. Fichiers, images, maintenance

- Stockage `var/uploads/<module>/AAAA/MM/{uuid}.{jpg|png|webp}` + `{uuid}_min.jpg` (miniature 320 px) ; table `fichiers` avec hash SHA-256, taille, type, dimensions, compteur de références.
- Traitement : rotation EXIF → redimension 1600 px max → ré-encodage (supprime les métadonnées) → miniature. Conversion WebP optionnelle.
- Purge des orphelins (`GestionOrphelins`) : parcours de `var/uploads` (fichiers cachés ignorés), comparaison avec `fichiers` ; lignes `fichiers` sans photo ni logo (de plus d'une heure) ; liste dans `fichiers_orphelins` avec date de détection, tenue à jour par la tâche quotidienne `core.maintenance` ; suppression par un administrateur après 7 jours, revérifiée fichier par fichier, journalisée.
- Contrôles de cohérence (`ControleInterface`, `Module::controles()`, ADR 0022) : noyau (fichiers introuvables, compteurs d'utilisation), Stock (disponibilités, quantités, photos de fiches disparues). Les contrôles « automatiques » (caches) sont réparés par la tâche quotidienne ; les autres d'un clic depuis l'écran Maintenance.
- Tâches planifiées (`Infrastructure/Cron/`) : `corbeille:purger`, `fichiers:orphelins`, `prets:retards`, `rgpd:tiers-a-anonymiser`, `disponibilite:verifier`. Déclenchement par `/cron/{jeton}` ou de manière paresseuse (voir `SPECIFICATION.md §22.3`), verrou pour éviter l'exécution concurrente. Chaque tâche (`Core\Taches\TacheInterface`) déclare un libellé et une **icône**, et son `executer()` renvoie un `RapportTache` : un compte rendu rédigé pour un bénévole, avec un indicateur « à regarder » quand une personne doit agir (`taches_executions.resultat = 'attention'`). Maintenance affiche une carte par tâche (phase 39).

---

## 12. Mode démo

- Toutes les tables métier ont une colonne `is_demo TINYINT(1) NOT NULL DEFAULT 0`.
- `GestionDemo` (noyau) crée les comptes et tiers de démo puis appelle le `JeuDemoInterface` de chaque module (`Module::jeuxDemo()`), qui charge son jeu **par ses propres services** au nom des comptes de démo (règles, disponibilités, quantités et journal identiques au réel) ; illustrations PNG dessinées par `ImagesDemo`, circuit normal des photos.
- Suppression : chaque composant marque (`marquer()` : créé par un compte de démo, ou dépendant d'une fiche de démo), vérifie les liens réel ↔ démo (`liens()`), puis supprime ses propres lignes `is_demo = 1` (`supprimer()`), dans une transaction ; fichiers effacés après validation ; comptes de démo anonymisés ; journal jamais modifié (ADR 0021).
- Bannière : `association.demo` dans les gabarits (paramètre `demo.actif`) ; chargement refusé si des données réelles existent (`donneesReelles()`).

---

## 13. Performances et dimensionnement

Cible : quelques milliers d'objets, dizaines de milliers d'événements de journal, quelques dizaines d'utilisateurs, hébergement mutualisé. Index sur toutes les clés étrangères, les codes, `disponibilite_cache`, `lieu_id`, dates ; FULLTEXT pour la recherche ; pagination partout (50 par défaut) ; miniatures pour les listes ; cache des pages publiques. Aucun traitement lourd dans une requête HTTP (redimensionnement d'une image : acceptable ; recalcul global : tâche planifiée).

Mesuré en phase 22 sur 10 000 objets (démo + objets générés, serveur de développement) : toutes les pages de liste, fiche, journal, statistiques et maintenance répondent en moins de 0,1 s. Les contrôles de maintenance qui parcourent tous les objets le font **par lots** (`ObjetDepot::tous()`, 1 000 lignes) avec les faits de disponibilité préchargés en une requête chacun (`Disponibilites::calculerTout()`), jamais une requête par objet.

---

## 14. Internationalisation et paramètres

Chaînes de l'interface externalisées (`translations/fr.php`) dès le jalon 1, même si seule la version française est livrée ; dates et montants formatés via `intl`. Paramètres applicatifs en table `parametres` (clé, valeur JSON, modifié par, le) avec cache ; les secrets uniquement dans `var/config.php`.

---

## 15. Évolutions anticipées et comment l'architecture les accueille

| Évolution | Point d'accroche |
|---|---|
| Adhérents, cotisations, dons, reçus | modules `src/Modules/Adherents/` et `src/Modules/Dons/` s'appuyant sur `Core/Domain/Tiers` ; tables `adherents_*`, `dons_*` ; reçus immuables (table en ajout seul, numérotation séquentielle par année) |
| Rôle par module | table `utilisateurs_roles_modules (utilisateur_id, module, role)` consultée par `Policy` avant le rôle global |
| Rappels e-mail | `Infrastructure/Mail` + tâche `prets:rappels` |
| Documents PDF (rapport de garde, contrat, fiche, étiquette) | `ServiceDocuments` + modèle `Domain/Document`; adaptateur `Infrastructure/Document/PdfRenderer` (`tc-lib-pdf`); les modules fournissent leurs données structurées |
| Import CSV | `Infrastructure/Import` réutilisant `Domain/Champ/Validateur` |
| Multi-associations | colonne `organisation_id` sur les tables métier, prévue mais non exploitée (défaut 1) |
| API d'écriture | contrôleurs `Api/` + jetons |
| Hors ligne PWA | file d'attente d'actions côté client, résolution de conflits par `version` ; **nécessite une spécification propre** |
| Nouvelle famille d'objets | ligne dans `stock_familles` + préfixe de code + champs personnalisés ; aucune modification de code attendue |
| Nouveau module | dossier `src/Modules/<Nom>/` (avec `Module.php`, `module.json`, `migrations/`, `templates/`, `translations/`) + `modules/<nom>/SPECIFICATION.md` ; aucune modification du noyau attendue |
