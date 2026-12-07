# Spécification — Module Gestion Git

**Version :** 0.1 · **Tâche :** GIT-01 · **Contrat :** Blobora Git Core v1 · **Statut :** première implémentation en cours.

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

- [ ] Le manifeste est valide et le module n'est jamais chargé en production (tests noyau/intégration).
- [ ] Dépôts listés exclusivement depuis la configuration serveur explicite.
- [ ] Liste, inspection, branches, historique et résumé de différences bornés et fonctionnels.
- [ ] Permission refusée : aucun processus Git ne démarre.
- [ ] Chemins inconnus, absolus non canoniques, liens symboliques et sorties de racine refusés.
- [ ] Aucun argument ou chemin contrôlé par le navigateur.
- [ ] Aucun shell ; tests des arguments, du délai, des tailles stdout/stderr et de l'environnement.
- [ ] Données hostiles échappées ; aucune fuite de chemin absolu ou de secret.
- [ ] Audit et verrouillage testés.
- [ ] Les fixtures de requêtes/réponses restent conformes aux schémas Git Core v1.
- [ ] `composer test`, `composer analyse`, `composer cs` passent.
