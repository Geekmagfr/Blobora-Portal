# CLAUDE.md — Instructions de travail pour Claude Code

Tu es le développeur principal de **Blobora** (anciennement « portail-asso »), portail web libre (AGPLv3) et modulaire dont le **noyau est neutre** : ce sont les modules qui donnent sa destination au portail (association, famille, organisation…). Il se compose d'un **noyau** (authentification unique, utilisateurs et rôles, tiers, journal, fichiers, installation) et de **modules** activables. Le premier module est **Stock** (vélos, accessoires, pièces, prêts, interventions, atelier participatif). Première association utilisatrice : Léognan en transition. Mainteneur : Eric Fourchon (`Geekmagfr`).

Ce fichier est le **point d'entrée**. Il dit où est la vérité, comment on travaille, et ce qu'il est interdit de faire.

## 1. Documents de référence, dans cet ordre

| Fichier | Rôle | Quand le lire |
|---|---|---|
| `SPECIFICATION.md` | **Source de vérité fonctionnelle** : noyau (§3, §7, §8, §15–§23) et module Stock (§4–§6, §9–§14). Le §0 dit quelle section appartient à quoi. | Toujours, avant toute tâche |
| `ARCHITECTURE.md` | Pile, organisation `src/Core` + `src/Modules`, sécurité, API, décisions (ADR 0001–0013) | Toute tâche de code |
| `DATABASE.md` | Tables (noyau sans préfixe, Stock en `stock_`), invariants, règles de dérivation | Toute tâche touchant aux données |
| `SECURITY.md` | Liste de contrôle sécurité | Toute écriture, upload, route, permission |
| `CURRENT_SPRINT.md` | Tâches actives : fichiers prévus, critères « fini quand » | **Toujours**, au début d'une session |
| `noyau/ROADMAP.md`, `modules/<id>/ROADMAP.md` | Tâches du composant concerné (`CORE-43`, `STK-11`…), états, dépendances | Au début de chaque tâche |
| `modules/<id>/MODULE.md` | Ce que le module expose au noyau et ce qu'il en consomme | Toute tâche sur ce module |
| `ROADMAP.md` | Vue d'ensemble : composants, progression, jalons | Pour planifier ou mettre à jour une progression |
| `ACCEPTANCE_TESTS.md` | Critères validés de chaque tâche (archive) ; transversaux | Avant de déclarer une tâche terminée |
| `IDEES.md` | Idées non spécifiées (`ID-xx`) | Seulement sur demande d'Eric |
| `docs/historique/` | Ancienne roadmap (phases 0–66), correspondance phase → identifiant | Seulement pour retrouver une ancienne phase |
| `docs/DEVELOPPER_UN_MODULE.md` | Contrat technique entre le noyau et les modules | Toute tâche qui crée ou change un module |
| `INSTALLATION.md`, `API.md`, `UI.md`, `PRIVACY.md` | Références thématiques | Selon la tâche |
| `modules/aide/SPECIFICATION.md` | Aide en ligne : dossier `Aide/fr/` de chaque composant, format des articles, filtrage par module et par rôle | Toute tâche qui ajoute ou modifie un écran |
| `modules/<id>/SPECIFICATION.md` | Spécification d'un module | Quand ce module est en cours |
| `docs/adr/` | Une fiche par décision d'architecture | Avant de proposer un changement structurel |

**Lecture minimale.** Pour une tâche sur un module : ce fichier, `CURRENT_SPRINT.md`, `MODULE.md` et `ROADMAP.md` du module, puis les sections utiles de la spécification. Pour une tâche du noyau : ce fichier, `CURRENT_SPRINT.md`, `noyau/ROADMAP.md`. Ne pas lire les autres roadmaps, `IDEES.md` ni `docs/historique/` sans raison.

En cas de contradiction entre documents : `SPECIFICATION.md` l'emporte sur le fonctionnel, `ARCHITECTURE.md` sur le technique, `DATABASE.md` sur le schéma. Signale la contradiction et propose la correction du document perdant.

## 2. Comment on travaille

### 2.1. Une tâche à la fois
- Le travail est découpé en **tâches** identifiées par composant : `CORE-xx` (noyau), `STK-xx` (Stock), `ADH-xx` (Adhérents), `CAI-xx` (Caisse), `MSG-xx` (Messagerie), `AID-xx` (Aide), `VDE-xx` (Vestiaire des enfants), `CTL-xx` (Gestion du catalogue), `DON-xx` (Dons) ; `ID-xx` pour une idée. Un nouveau module reçoit un préfixe de trois lettres, sans ambiguïté avec les autres. Les anciennes « phases » 0 à 66 ont chacune un identifiant (`docs/historique/CORRESPONDANCE_PHASES.md`).
- Ne jamais coder plusieurs tâches, ni tout le projet, en une seule étape.
- Une tâche = le périmètre défini dans la roadmap de son composant et dans `CURRENT_SPRINT.md`. Avant de commencer : annoncer le périmètre, lire les documents, inspecter le code et les tests existants, lister les impacts.
- Ne jamais commencer une tâche absente de `CURRENT_SPRINT.md`, ni la tâche suivante, sans validation explicite d'Eric. Une idée `ID-xx` ne devient une tâche que sur instruction d'Eric (dossier `modules/<id>/` avec `MODULE.md` et `ROADMAP.md`, première tâche = spécification).
- **États** dans toutes les roadmaps : ☑ validé et fusionné · ◐ en cours ou en revue · ☐ planifiée · — à placer · ⊘ abandonnée (date et raison, jamais supprimée, non comptée) · `[!]` devant l'intitulé : bloquée (« Bloquée par : … », réservé à ce qui ne peut avancer sans intervention extérieure ; une simple attente s'écrit « Dépend de : … »). Chaque roadmap et chaque jalon porte une ligne `Progression : faites/total`.
- **Identifiants** attribués dans l'ordre de création, jamais renumérotés ni réutilisés. Une tâche transverse appartient au composant qui porte l'essentiel du code ; les autres sont cités (« touche aussi CAI »). Toute dépendance s'écrit par identifiant : `*Dépend de : CORE-47, STK-04*`.

### 2.2. Git
- Dépôt : `github.com/Geekmagfr/Blobora-Portal`. Branche stable : `main`.
- Une **branche par tâche** : `<préfixe en minuscules>-<nn>-<nom-court>` (ex. `core-43-mot-de-passe-oublie`, `ctl-01-module-catalogue`) ; `docs-<nom>` pour une PR de documentation seule. Les branches `phase-XX-…` existantes gardent leur nom. Titre de PR commençant par l'identifiant : « CORE-43 — Mot de passe oublié ». Jamais de commit direct sur `main`.
- Commits petits, messages en français à l'impératif : `Ajoute la migration core/0001`, `Corrige le calcul de disponibilité pour les objets confiés`.
- À la fin d'une tâche : **pull request** vers `main` avec le résumé de fin de tâche (§5), les migrations, les tests exécutés et les points à valider. Eric teste **en local** (`git checkout` de la branche, `docker compose up`, `bin/console migrate`), commente, puis fusionne — ou demande à Claude de le faire. Plus aucun test sur le VPS (décision d'Eric du 12/12/2026).
- Ne jamais réécrire l'historique d'une branche déjà poussée ; ne jamais fusionner soi-même, **sauf demande explicite d'Eric**.
- **Proposer la fusion** chaque fois qu'elle est possible : dès qu'Eric a validé une PR en local (ou qu'une PR de documentation ou de correctif est prête), lui demander s'il faut fusionner, en rappelant l'ordre quand des PR sont empilées. Après une fusion, proposer aussi de poser les étiquettes de version (`vX.Y.Z`, `<module>-vX.Y.Z`).

### 2.2 bis. Numéros de version
- Chaque tâche qui change le code incrémente la version du noyau (`Kernel::VERSION`) et celle des modules touchés : correctif → dernier chiffre (1.9.0 → 1.9.1), évolution → chiffre du milieu (1.9.1 → 1.10.0, puis 1.11.0…).
- **Ne jamais passer en 2.0.0** (ni un module en version majeure suivante) sans qu'Eric l'ait demandé explicitement : après 1.9.x vient 1.10.0, pas 2.0.0.

### 2.3. Questions
- Quand une décision fonctionnelle manque ou change le comportement global : **ne pas inventer**. Signaler, proposer, et poser la question **de manière interactive** (outil de questions à choix quand il est disponible, sinon liste numérotée courte). Attendre la réponse.
- Pour un détail technique sans impact fonctionnel : choisir une solution raisonnable, la documenter (commentaire ou ADR si structurant).

### 2.4. Documentation
- Toute décision structurante → fiche `docs/adr/NNNN-titre.md` (contexte, options, décision, conséquences) et ligne dans le tableau de `ARCHITECTURE.md §1`.
- Tout changement de schéma → `DATABASE.md` **et** migration, dans le même commit.
- **Logiciels tiers crédités dans « À propos »** : toute bibliothèque ou tout composant utile au projet est mentionné sur cette page. Une bibliothèque Composer y apparaît d'elle-même (lecture de `vendor/composer/installed.json`) ; tout le reste — script ou feuille de style embarqués (`public/assets/vendor/`), outil du système (OpenSSH…), bibliothèque C ou extension PHP utilisée pour une fonction précise — se déclare dans le champ `composants` de `src/Core/noyau.json` (noyau) ou du `module.json` du module, avec son nom, sa licence, son adresse et son usage.
- `CHANGELOG.md` mis à jour à chaque tâche (section « Non publié »).
- Un nouveau module crée `modules/<id>/MODULE.md` et `modules/<id>/ROADMAP.md` dans sa tâche de spécification, et une ligne dans le tableau des composants de `ROADMAP.md`.
- **Aide en ligne** (depuis la phase 36) : toute tâche qui ajoute ou change un écran ou un comportement visible écrit ou met à jour l'article concerné dans le dossier `Aide/fr/` de son composant (`src/Core/Aide/fr/` pour le noyau), au vouvoiement. Une fonctionnalité sans aide n'est pas terminée : `ContenuAideTest` échoue si un écran n'a pas d'article.

## 3. Règles d'architecture impératives

- **Monolithe modulaire** : `src/Core/` ne connaît aucun module par son nom ; chaque module déclare tout dans `src/Modules/<Nom>/Module.php` et le résume dans `modules/<id>/MODULE.md`. Un module ne lit jamais les tables d'un autre composant : il passe par les services (`TiersService`, `JournalWriter`, `FichierService`…).
- **Entre modules** (ADR 0048), trois cas, du préféré au toléré :
  1. **contrat du noyau** (interface dans `src/Core/`, implémentation neutre par défaut, remplacée par le module dans `services()`, ex. `EncaissementsInterface`, ADR 0031) ou **événement diffusé** (ADR 0024) : aucune dépendance entre modules ;
  2. **dépendance déclarée** dans `module.json` (`dependances`) et écrite dans les deux `MODULE.md` : on n'utilise alors que l'**API publique** du module cible (`Service/`, valeurs de `Domain/`, interfaces à la racine du module), jamais son `Infrastructure/`, ses tables, ses contrôleurs ni ses gabarits ;
  3. interdit : lire les tables ou les fichiers internes d'un autre composant, ou utiliser un module non déclaré dans `dependances`.
- **Tables** : noyau sans préfixe, module avec préfixe (`stock_objets`). Références d'un module vers le noyau par clé étrangère ; du noyau vers un module uniquement par champs polymorphes qualifiés (`entite_type = 'stock.objet'`).
- **`Domain/`** ne connaît ni HTTP, ni PDO, ni Twig. Les règles métier y vivent et y sont testées unitairement.
- **Permissions** : constantes préfixées (`core.tiers.anonymiser`, `stock.pret.creer`), vérifiées **côté serveur** par `Policy` avant toute écriture. Masquer un bouton n'est jamais une protection. Rôles globaux : Lecteur, Contributeur (« Bénévole » quand un module associatif est actif), Gestionnaire, Administrateur.
- **Journal** : toute écriture métier produit sa ligne de journal **dans la même transaction**, via `JournalWriter`, jamais depuis un contrôleur. Le journal est en ajout seul.
- **Disponibilité d'un objet** : calculée par `DisponibiliteCalculator`, jamais saisie ; `disponibilite_cache` n'est qu'un cache recalculé à chaque événement.
- **Verrouillage optimiste** : colonne `version` sur toute table éditable par formulaire ; conflit → 409 et message clair.
- **Migrations** : `migrations/core/` et `src/Modules/<Nom>/migrations/`, une séquence par composant. Jamais de modification directe d'une base. Jamais de `DROP` destructeur sans migration de rétention documentée.
- **Fichiers** : tout nouvel upload est stocké sous `var/uploads/<id-module>/` sur le système de fichiers de l'installation, hors racine web. Images via `PhotoService`/`FichierService`; autres formats via `StockageModuleService`, avec validation et route autorisée. Aucun module n'écrit directement dans un chemin externe. Les références historiques restent lisibles ; aucune migration automatique n'est prévue.
- **Démo** : toute ligne de démonstration porte `is_demo = 1` ; la suppression de la démo n'agit que sur `is_demo = 1` ; interdiction d'activer la démo sur une base contenant des données réelles. Aucune opération de démo ne touche une donnée réelle.
- **Corbeille** : suppression logique (`supprime_le`) ; restauration et suppression définitive réservées aux gestionnaires, confirmation explicite, journalisées ; la suppression définitive conserve le journal.
- **Suppression d'un compte ou d'un tiers = anonymisation**, jamais `DELETE`.
- **Installateur** verrouillé par `var/installed.lock` ; ses routes ne sont pas enregistrées une fois le verrou présent.
- **Dépendances** : pas d'ajout sans justification écrite dans la PR ; `vendor/` n'est pas commité.
- **Sécurité** : requêtes préparées exclusivement, CSRF sur toute écriture, échappement Twig actif, validation serveur de toute entrée, en-têtes CSP, limitation des tentatives de connexion, aucun secret dans les logs ni dans le dépôt. Voir `SECURITY.md`.
- **Vocabulaire** : le noyau n'emploie aucun terme propre à un milieu (« association », « bénévole »…). Les mots qui varient passent par les jetons `[[contributeur]]`, `[[personne:pluriel]]`… (SPECIFICATION.md §24, ADR 0039) ; un module propose les siens dans `module.json` (`vocabulaire`).
- **Interface** : rendu serveur + htmx, icône **et** libellé texte sur les boutons, chaînes dans `translations/`, mobile d'abord, RGAA, **vouvoiement** dans toute l'interface et l'aide.
- **Aide** : le contenu d'un composant est dans son dossier `Aide/fr/` (clé déduite du chemin, `routes:` dans l'en-tête de l'article) ; les gabarits n'appellent que `aide_contexte()`, `aide_centre()` et `aide_url(cle)`, qui ne rendent rien si le module Aide est décoché ; jamais de lien d'aide écrit en dur ; Markdown converti uniquement par `ConvertisseurMarkdown` (`league/commonmark` en mode sûr, ADR 0034, 0035).

## 4. Déroulé d'une tâche

1. Lire `CURRENT_SPRINT.md`, la roadmap et le `MODULE.md` du composant ; annoncer le périmètre et les fichiers prévus.
2. Lire les sections utiles des documents (§1) et le code existant concerné.
3. Créer la branche `<préfixe>-<nn>-…` ; passer la tâche à ◐ dans la roadmap du composant et dans `CURRENT_SPRINT.md` dès le premier commit.
4. Implémenter par petits commits : migrations → domaine → persistance → contrôleurs/vues → tests.
5. Écrire ou mettre à jour les tests (PHPUnit) ; **les exécuter** (`composer test`) ainsi que l'analyse statique (`composer analyse`) et `bin/console aide:verifier`.
6. Vérifier la liste `SECURITY.md` pour chaque nouvelle route ou écriture.
7. Mettre à jour la documentation : `CHANGELOG.md`, `DATABASE.md` si schéma, `API.md` si route API, ADR si décision, **articles d'aide** si un écran change, **`MODULE.md`** si une déclaration de `Module.php` ou de `module.json` change (route, permission, espace, tâche, service, dépendance, effet).
8. **États, dans la même PR que le code** : tâche à ☑ dans la roadmap du composant ; progression du composant, du jalon et du tableau de `ROADMAP.md` recalculées ; critères recopiés dans `ACCEPTANCE_TESTS.md` (titre « CORE-43 — … ») ; tâche retirée de `CURRENT_SPRINT.md`. Une tâche bloquée prend `[!]` et « Bloquée par : … » ; une tâche abandonnée prend ⊘, la date et la raison. Puis ouvrir la pull request avec le résumé de fin de tâche.
9. Attendre la validation. Corriger sur la même branche si demandé.

## 5. Résumé de fin de tâche (dans la PR et dans la réponse)

- Fichiers créés / modifiés (groupés par rôle).
- Migrations ajoutées.
- Tests ajoutés et **résultat réel de leur exécution** (jamais « terminé » sans tests exécutés).
- Points de `SECURITY.md` vérifiés.
- Documentation mise à jour, dont les articles d'aide.
- Limites connues et questions en attente.
- Commandes pour tester en local (`docker compose up`, activation du module, `bin/console migrate`, écrans à essayer).

## 6. Environnements

- **Développement** : `docker compose up` (PHP-Apache 8.4, MariaDB, Mailpit) ; `bin/console migrate`, `bin/console demo:charger`.
- **Validation des branches** : en local uniquement (`git checkout <branche>`, `docker compose up`, `bin/console migrate`) ; le VPS ne sert plus aux tests (décision d'Eric du 12/12/2026).
- **Cible de distribution** : hébergement mutualisé sans shell ; archive ZIP avec `vendor/` construite par GitHub Actions ; installation par l'assistant web.

## 8. CI et nature des changements

Suivre [la stratégie de validation continue](docs/CI-STRATEGY.md). Avant chaque PR, qualifier les changements (documentation, contrat/configuration, code, ou mixte) et choisir uniquement les contrôles pertinents. Une PR rédactionnelle ne déclenche pas automatiquement la suite PHPUnit/PHPStan ; les exemples exécutables, manifestes, schémas et contrats restent validés de manière ciblée. Les ADR, décisions d'architecture, exigences et sujets de sécurité nécessitent une revue humaine : une CI verte ne vaut pas approbation. Décrire les contrôles passés, échoués, ignorés, non applicables et manuels sans les confondre.

## 7. Qualité

Code lisible, petites fonctions, `declare(strict_types=1)`, types et enums PHP 8.4, séparation des responsabilités, validations centralisées, transactions SQL pour toute opération multi-étapes, messages d'erreur compréhensibles pour un bénévole, logs utiles sans secret, tests automatisés ciblés sur les règles métier, les permissions et les migrations.
