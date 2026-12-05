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
| `ROADMAP.md` | Jalons et phases, état d'avancement | Au début de chaque phase |
| `ACCEPTANCE_TESTS.md` | Critères d'acceptation par phase | Avant de déclarer une phase terminée |
| `INSTALLATION.md`, `API.md`, `UI.md`, `PRIVACY.md` | Références thématiques | Selon la tâche |
| `modules/aide/SPECIFICATION.md` | Aide en ligne : dossier `Aide/fr/` de chaque composant, format des articles, filtrage par module et par rôle | Toute phase qui ajoute ou modifie un écran |
| `modules/<nom>/SPECIFICATION.md` | Spécification d'un module futur | Quand ce module est en cours |
| `docs/adr/` | Une fiche par décision d'architecture | Avant de proposer un changement structurel |

En cas de contradiction entre documents : `SPECIFICATION.md` l'emporte sur le fonctionnel, `ARCHITECTURE.md` sur le technique, `DATABASE.md` sur le schéma. Signale la contradiction et propose la correction du document perdant.

## 2. Comment on travaille

### 2.1. Une phase à la fois
- Ne jamais coder plusieurs phases, ni tout le projet, en une seule étape.
- Une phase = le périmètre défini dans `ROADMAP.md`. Avant de commencer : annoncer le périmètre, lire les documents, inspecter le code et les tests existants, lister les impacts.
- Ne pas commencer la phase suivante sans validation explicite d'Eric.

### 2.2. Git
- Dépôt : `github.com/Geekmagfr/Blobora-Portal`. Branche stable : `main`.
- Une **branche par phase** : `phase-XX-nom-court` (ex. `phase-01-socle`). Jamais de commit direct sur `main`.
- Commits petits, messages en français à l'impératif : `Ajoute la migration core/0001`, `Corrige le calcul de disponibilité pour les objets confiés`.
- À la fin d'une phase : **pull request** vers `main` avec le résumé de fin de tâche (§5), les migrations, les tests exécutés et les points à valider. Eric teste sur le VPS (`git checkout` de la branche + `./deploy.sh`), commente, puis fusionne — ou demande à Claude de le faire.
- Ne jamais réécrire l'historique d'une branche déjà poussée ; ne jamais fusionner soi-même, **sauf demande explicite d'Eric**.
- **Proposer la fusion** chaque fois qu'elle est possible : dès qu'Eric a validé une PR sur le VPS (ou qu'une PR de documentation ou de correctif est prête), lui demander s'il faut fusionner, en rappelant l'ordre quand des PR sont empilées. Après une fusion, proposer aussi de poser les étiquettes de version (`vX.Y.Z`, `<module>-vX.Y.Z`).

### 2.2 bis. Numéros de version
- Chaque phase qui change le code incrémente la version du noyau (`Kernel::VERSION`) et celle des modules touchés : correctif → dernier chiffre (1.9.0 → 1.9.1), évolution → chiffre du milieu (1.9.1 → 1.10.0, puis 1.11.0…).
- **Ne jamais passer en 2.0.0** (ni un module en version majeure suivante) sans qu'Eric l'ait demandé explicitement : après 1.9.x vient 1.10.0, pas 2.0.0.

### 2.3. Questions
- Quand une décision fonctionnelle manque ou change le comportement global : **ne pas inventer**. Signaler, proposer, et poser la question **de manière interactive** (outil de questions à choix quand il est disponible, sinon liste numérotée courte). Attendre la réponse.
- Pour un détail technique sans impact fonctionnel : choisir une solution raisonnable, la documenter (commentaire ou ADR si structurant).

### 2.4. Documentation
- Toute décision structurante → fiche `docs/adr/NNNN-titre.md` (contexte, options, décision, conséquences) et ligne dans le tableau de `ARCHITECTURE.md §1`.
- Tout changement de schéma → `DATABASE.md` **et** migration, dans le même commit.
- `CHANGELOG.md` mis à jour à chaque phase (section « Non publié »).
- **Logiciels tiers crédités dans « À propos »** : toute bibliothèque ou tout composant utile au projet est mentionné sur cette page. Une bibliothèque Composer y apparaît d'elle-même (lecture de `vendor/composer/installed.json`) ; tout le reste — script ou feuille de style embarqués (`public/assets/vendor/`), outil du système (OpenSSH…), bibliothèque C ou extension PHP utilisée pour une fonction précise — se déclare dans le champ `composants` de `src/Core/noyau.json` (noyau) ou du `module.json` du module, avec son nom, sa licence, son adresse et son usage.
- **Aide en ligne** (depuis la phase 36) : toute phase qui ajoute ou change un écran ou un comportement visible écrit ou met à jour l'article concerné dans le dossier `Aide/fr/` de son composant (`src/Core/Aide/fr/` pour le noyau), au vouvoiement. Une fonctionnalité sans aide n'est pas terminée : `ContenuAideTest` échoue si un écran n'a pas d'article.

## 3. Règles d'architecture impératives

- **Monolithe modulaire** : `src/Core/` ne connaît aucun module par son nom ; chaque module déclare tout dans `src/Modules/<Nom>/Module.php`. Un module ne lit jamais les tables d'un autre composant : il passe par les services (`TiersService`, `JournalWriter`, `FichierService`…).
- **Tables** : noyau sans préfixe, module avec préfixe (`stock_objets`). Références d'un module vers le noyau par clé étrangère ; du noyau vers un module uniquement par champs polymorphes qualifiés (`entite_type = 'stock.objet'`).
- **`Domain/`** ne connaît ni HTTP, ni PDO, ni Twig. Les règles métier y vivent et y sont testées unitairement.
- **Permissions** : constantes préfixées (`core.tiers.anonymiser`, `stock.pret.creer`), vérifiées **côté serveur** par `Policy` avant toute écriture. Masquer un bouton n'est jamais une protection. Rôles globaux : Lecteur, Contributeur (« Bénévole » quand un module associatif est actif), Gestionnaire, Administrateur.
- **Journal** : toute écriture métier produit sa ligne de journal **dans la même transaction**, via `JournalWriter`, jamais depuis un contrôleur. Le journal est en ajout seul.
- **Disponibilité d'un objet** : calculée par `DisponibiliteCalculator`, jamais saisie ; `disponibilite_cache` n'est qu'un cache recalculé à chaque événement.
- **Verrouillage optimiste** : colonne `version` sur toute table éditable par formulaire ; conflit → 409 et message clair.
- **Migrations** : `migrations/core/` et `src/Modules/<Nom>/migrations/`, une séquence par composant. Jamais de modification directe d'une base. Jamais de `DROP` destructeur sans migration de rétention documentée.
- **Fichiers** : stockés dans `var/uploads/` hors racine web, servis par un contrôleur qui applique les droits ; images ré-encodées (supprime l'EXIF, dont le GPS), nom aléatoire, type vérifié par `finfo`. Ne jamais supprimer un fichier sans vérifier `fichiers.nb_references`.
- **Démo** : toute ligne de démonstration porte `is_demo = 1` ; la suppression de la démo n'agit que sur `is_demo = 1` ; interdiction d'activer la démo sur une base contenant des données réelles. Aucune opération de démo ne touche une donnée réelle.
- **Corbeille** : suppression logique (`supprime_le`) ; restauration et suppression définitive réservées aux gestionnaires, confirmation explicite, journalisées ; la suppression définitive conserve le journal.
- **Suppression d'un compte ou d'un tiers = anonymisation**, jamais `DELETE`.
- **Installateur** verrouillé par `var/installed.lock` ; ses routes ne sont pas enregistrées une fois le verrou présent.
- **Dépendances** : pas d'ajout sans justification écrite dans la PR ; `vendor/` n'est pas commité.
- **Sécurité** : requêtes préparées exclusivement, CSRF sur toute écriture, échappement Twig actif, validation serveur de toute entrée, en-têtes CSP, limitation des tentatives de connexion, aucun secret dans les logs ni dans le dépôt. Voir `SECURITY.md`.
- **Vocabulaire** : le noyau n'emploie aucun terme propre à un milieu (« association », « bénévole »…). Les mots qui varient passent par les jetons `[[contributeur]]`, `[[personne:pluriel]]`… (SPECIFICATION.md §24, ADR 0039) ; un module propose les siens dans `module.json` (`vocabulaire`).
- **Interface** : rendu serveur + htmx, icône **et** libellé texte sur les boutons, chaînes dans `translations/`, mobile d'abord, RGAA, **vouvoiement** dans toute l'interface et l'aide.
- **Aide** : le contenu d'un composant est dans son dossier `Aide/fr/` (clé déduite du chemin, `routes:` dans l'en-tête de l'article) ; les gabarits n'appellent que `aide_contexte()`, `aide_centre()` et `aide_url(cle)`, qui ne rendent rien si le module Aide est décoché ; jamais de lien d'aide écrit en dur ; Markdown converti uniquement par `ConvertisseurMarkdown` (`league/commonmark` en mode sûr, ADR 0034, 0035).

## 4. Déroulé d'une phase

1. Annoncer le périmètre et les fichiers prévus.
2. Lire les documents (§1) et le code existant concerné.
3. Créer la branche `phase-XX-…`.
4. Implémenter par petits commits : migrations → domaine → persistance → contrôleurs/vues → tests.
5. Écrire ou mettre à jour les tests (PHPUnit) ; **les exécuter** (`composer test`) ainsi que l'analyse statique (`composer analyse`) et `bin/console aide:verifier`.
6. Vérifier la liste `SECURITY.md` pour chaque nouvelle route ou écriture.
7. Mettre à jour la documentation : `CHANGELOG.md`, `DATABASE.md` si schéma, `API.md` si route API, `ROADMAP.md` (état), ADR si décision, **articles d'aide** si un écran change.
8. Ouvrir la pull request avec le résumé de fin de tâche.
9. Attendre la validation. Corriger sur la même branche si demandé.

## 5. Résumé de fin de tâche (dans la PR et dans la réponse)

- Fichiers créés / modifiés (groupés par rôle).
- Migrations ajoutées.
- Tests ajoutés et **résultat réel de leur exécution** (jamais « terminé » sans tests exécutés).
- Points de `SECURITY.md` vérifiés.
- Documentation mise à jour, dont les articles d'aide.
- Limites connues et questions en attente.
- Commande pour tester sur le VPS.

## 6. Environnements

- **Développement** : `docker compose up` (PHP-Apache 8.4, MariaDB, Mailpit) ; `bin/console migrate`, `bin/console demo:charger`.
- **VPS de test (Eric)** : Apache + PHP 8.4 natifs, MariaDB ; `git checkout <branche> && ./deploy.sh`.
- **Cible de distribution** : hébergement mutualisé sans shell ; archive ZIP avec `vendor/` construite par GitHub Actions ; installation par l'assistant web.

## 7. Qualité

Code lisible, petites fonctions, `declare(strict_types=1)`, types et enums PHP 8.4, séparation des responsabilités, validations centralisées, transactions SQL pour toute opération multi-étapes, messages d'erreur compréhensibles pour un bénévole, logs utiles sans secret, tests automatisés ciblés sur les règles métier, les permissions et les migrations.
