# Spécification — Module Gestion Git

**Version :** 0.1 · **Tâche :** GIT-01 · **Contrat :** Blobora Git Core v1 · **Statut :** GIT-01 livrée (module 0.3.0).

## 1. Objectif et frontière d'exécution

Le module permet à un administrateur de consulter des dépôts Git présents sur le serveur Portal. Les opérations sont exécutées sur ce serveur, sous l'identité système du processus PHP. Elles ne s'exécutent pas sur le poste de l'administrateur ni dans Blobora Local Manager.

L'adaptateur est PHP natif, sans service HTTP secondaire, daemon, exécutable autonome ou dépendance au script Bash Local Manager. Le contrat JSON v1 est la représentation canonique des requêtes/réponses et fixtures inter-adaptateurs ; les classes PHP peuvent employer des objets typés en interne.

## 2. Périmètre GIT-01 — lecture seule

| Opération Git Core | Comportement |
|---|---|
| `repository.list` | Liste les seuls dépôts explicitement déclarés dans la configuration de confiance |
| `repository.inspect` | État du worktree, branche, HEAD, upstream, avance/retard et statut |
| `branch.list` | Branches locales ; aucune création ni suppression |
| `history.list` | Historique borné, métadonnées de commits uniquement |
| `diff.summary` | Résumé borné des fichiers et volumes de différences ; aucun contenu de diff |

GIT-01 ne propose aucune opération d'écriture ou de réseau : `repository.fetch`, `repository.clone`, `repository.fast_forward`, checkout, commit, push, gestion des remotes et fournisseurs distants sont exclus.

## 3. Configuration serveur de confiance

La configuration est fournie par l'exploitant dans un fichier PHP hors de la racine Web, indiqué par une variable d'environnement serveur dédiée. Elle contient un chemin absolu vers le binaire Git, les racines autorisées, les dépôts nommés explicitement et les limites d'exécution. Aucun écran Portal ne permet de modifier cette configuration.

Un dépôt est adressé depuis l'application uniquement par un identifiant logique. Le résolveur refuse les identifiants inconnus, les chemins non canoniques, les liens symboliques, les dépôts hors racines et les dépôts qui ne sont pas des dépôts Git valides. Il n'explore jamais récursivement une racine.

## 4. Exécution sûre

- Utiliser `proc_open` avec un tableau d'arguments ; jamais de shell ni de fonction d'exécution de commande shell.
- Le binaire Git doit être absolu, configuré côté serveur et non modifiable par PHP.
- Le répertoire courant est le dépôt résolu ; l'environnement transmis au processus est minimal.
- Désactiver les invites, pagers, diff externe, hooks et fsmonitor.
- Fermer stdin, lire stdout/stderr sans blocage, borner leurs tailles et appliquer un délai strict.
- Les arguments sont produits par une table blanche par opération ; aucune option Git ne vient du navigateur.
- Les données Git (noms de branches, fichiers, messages) sont non fiables et doivent être échappées à l'affichage.

## 5. Permissions, audit et concurrence

Les permissions `git.consulter` et `git.diagnostiquer` sont contrôlées côté serveur avant chaque action. Elles sont attribuées aux administrateurs uniquement par la matrice du module. Le masquage d'un lien ne constitue pas un contrôle d'accès.

Chaque consultation est journalisée avec l'acteur, l'identifiant de requête, l'opération, l'identifiant logique du dépôt, l'environnement, le résultat et la durée. Aucun chemin absolu, secret, commande complète, sortie brute ou contenu de diff ne doit être journalisé.

Les accès à un même dépôt utilisent un verrou applicatif situé hors du dépôt et de la racine Web. Les lectures simultanées ne sont autorisées que si leur innocuité est démontrée par les tests.

## 6. Manifeste et environnement

Le manifeste déclare `environnements` avec les seules valeurs `preproduction`, `recette`, `qualification`, `developpement` et `noyau` `>=1.26 <2`. Le noyau est seul responsable du filtrage. En l'absence de déclaration d'environnement du portail, le noyau applique sa politique de production et le module n'est pas chargé.

## 7. Critères d'acceptation GIT-01

- [x] Le manifeste est valide et le module n'est jamais chargé en production (tests noyau/intégration).
- [x] Dépôts listés exclusivement depuis la configuration serveur explicite.
- [x] Liste, inspection, branches, historique et résumé de différences bornés et fonctionnels.
- [x] Permission refusée : aucun processus Git ne démarre.
- [x] Chemins inconnus, absolus non canoniques, liens symboliques et sorties de racine refusés.
- [x] Aucun argument ou chemin contrôlé par le navigateur.
- [x] Aucun shell ; tests des arguments, du délai, des tailles stdout/stderr et de l'environnement.
- [x] Données hostiles échappées ; aucune fuite de chemin absolu ou de secret.
- [x] Audit et verrouillage testés.
- [x] Les fixtures de requêtes/réponses restent conformes aux schémas Git Core v1.
- [x] `composer test`, `composer analyse`, `composer cs` passent.

## 8. Opérations de lecture réalisées (GIT-01B)

Service `ConsultationGit`. Toute requête passe par `RequeteGit` (champs du schéma v1 seulement ; champ inconnu → `INVALID_REQUEST`, version ≠ `1` → `UNSUPPORTED_CONTRACT_VERSION`, opération inconnue ou hors GIT-01 → `UNSUPPORTED_OPERATION`, sans lancer Git). Un `repository_id` absent de la configuration donne `REPOSITORY_NOT_FOUND` avant tout accès au disque.

Options globales de chaque appel : `--no-pager --no-optional-locks` et `-c core.pager=cat core.fsmonitor=false core.hooksPath=/dev/null core.quotePath=false core.untrackedCache=false color.ui=false log.showSignature=false gc.auto=0 maintenance.auto=false protocol.allow=never`. Environnement complet : `PATH=/usr/bin:/bin`, `HOME` temporaire, `LC_ALL=C`, `GIT_CONFIG_NOSYSTEM=1`, `GIT_CONFIG_GLOBAL=/dev/null`, `GIT_TERMINAL_PROMPT=0`, `GIT_OPTIONAL_LOCKS=0`, `GIT_CEILING_DIRECTORIES` = dossier parent du dépôt. `-c safe.directory=<dépôt>` seulement si l'exploitant a posé `accept_foreign_owner`.

Filtres de contenu : avant chaque opération, `git config --includes --null --name-only --get-regexp '^filter\.'` (qui n'exécute rien) liste les filtres de la configuration effective du dépôt ; chacun est vidé par `-c filter.<nom>.clean= -c filter.<nom>.smudge= -c filter.<nom>.process= -c filter.<nom>.required=false`, sans quoi `status` et `diff` lanceraient le programme déclaré pour comparer l'arbre de travail. Un nom contenant « = » (impossible à passer par `-c`) ou plus de 100 filtres → `GIT_OPERATION_FAILED` avec `details.reason` (`unsupported_filter_name`, `too_many_filters`), sans lecture.

Le délai s'applique jusqu'à la fin du processus, même s'il a fermé ses sorties : au-delà, il est tué (`OPERATION_TIMEOUT`).

| Opération | Arguments (table blanche) | Résultat |
|---|---|---|
| `repository.list` | aucun processus | `repositories[]` : `repository_id`, `available`, `error_code` |
| `repository.inspect` | `status --porcelain=v2 --branch --untracked-files=normal --ignore-submodules=all -z` | `branch`, `head`, `detached`, `upstream`, `ahead`, `behind`, `worktree` (`clean`/`dirty`), `changes` (`staged`, `unstaged`, `untracked`, `conflicted`) |
| `branch.list` | `for-each-ref --count=501 --sort=refname --format=… refs/heads/` | `branches[]` : `name`, `head`, `upstream`, `current` ; `truncated` (au-delà de 500 → `warning`) |
| `history.list` | `rev-parse --verify --quiet HEAD^{commit}` puis `log --no-color --no-decorate --no-show-signature --max-count=N+1 --format=… HEAD --` | `commits[]` : `hash`, `short_hash`, `author` (nom seul, sans adresse), `date` (ISO 8601), `subject` ; `has_more`. N = `limit` (défaut 20) borné par `max_history_entries` |
| `diff.summary` | `diff --numstat -z --no-renames --no-ext-diff --no-textconv --no-color --ignore-submodules=all HEAD --` | `base` (`HEAD`, ou `null` sans commit), `files[]` : `path`, `added`, `deleted`, `binary` ; `totals` ; `truncated` (au-delà de `max_diff_files` → `warning`). Fichiers suivis seulement, aucun contenu |

Toute donnée textuelle issue de Git passe par `TexteGit` (UTF-8 vérifié, caractères de contrôle retirés, 255 caractères pour un nom, 1 024 pour un chemin, 500 pour un message). Un échec de Git ne renvoie jamais sa sortie : « dubious ownership » → `GIT_OPERATION_FAILED` avec `details.reason = repository_owner_mismatch`, « not a git repository » → `REPOSITORY_NOT_GIT`, autre cas → `GIT_OPERATION_FAILED` avec le code de sortie.

La forme des résultats ci-dessus n'est pas encore décrite dans le contrat Git Core (dépôt Local Manager), qui ne donne que l'exemple de `repository.inspect` : elle est à y reporter pour que les deux adaptateurs restent alignés.

## 9. Interface, permissions, journal et verrou (GIT-01C)

**Pages.** `/git` liste les dépôts (`repository.list`) ; `/git/depots/{id}` montre un dépôt, un onglet par opération : `etat` (`repository.inspect`, par défaut), `branches` (`branch.list`), `historique` (`history.list`, 20 commits) et `modifications` (`diff.summary`). L'identifiant est contraint par la route au format de la configuration (`[a-z][a-z0-9_-]{1,63}`) ; un onglet inconnu ramène à `etat`. `/git/diagnostic` montre la validité de la configuration et le code de chaque dépôt indisponible. Une seule opération Git par affichage. Codes et raisons d'erreur ne sont affichés qu'avec `git.diagnostiquer` ; sinon, seul le message générique du code.

**Permissions.** Chaque route exige `git.consulter` (diagnostic : `git.diagnostiquer`). Le service `AccesGit` revérifie la permission avant de charger la configuration ou de lancer quoi que ce soit : sans elle, la réponse est `OPERATION_FORBIDDEN` et aucun processus ne démarre.

**Configuration.** Elle n'est lue qu'à la première consultation. Absente ou invalide : `GIT_UNAVAILABLE` (`details.reason = configuration_invalid`) ; le diagnostic affiche le message de `ConfigurationGit`, qui ne contient jamais de chemin.

**Verrou.** Un fichier par dépôt dans `var/git/verrous/<id>.lock` (dossier 0700, hors du dépôt et de la racine Web), `flock` partagé pour les lectures et exclusif pour les opérations avec effets (GIT-02). Les lectures se croisent sans s'attendre : Git y est lancé avec `--no-optional-locks` et n'écrit rien dans le dépôt (démontré par `VerrouDepotTest` et les tests d'intégration). L'attente est bornée à 3 secondes, puis `OPERATION_TIMEOUT` avec `details.reason = repository_locked`, sans lancer Git. La liste des dépôts ne pose pas de verrou.

**Journal.** Une ligne par consultation, diagnostic ou refus, dans une transaction : `entite_type = git.depot`, `type_evenement = git.consultation` ou `git.diagnostic`, `entite_code` = identifiant logique du dépôt, auteur = utilisateur. `contexte` : `request_id`, `operation`, `repository_id`, `environment`, `status`, `duration_ms`, et en cas d'échec `error_code` et `reason`. Jamais de chemin, de commande, d'argument, de sortie ni de contenu du dépôt.
