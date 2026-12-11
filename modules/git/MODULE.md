# MODULE.md — Gestion Git (`git`, préfixe GIT)

**État :** GIT-01 livrée, lecture seule · **Noyau :** >=1.26 <2 · **Dépend de :** aucun module · **Environnements :** preproduction, recette, qualification, developpement · **Distribué :** non · **Code :** `src/Modules/Git/` · **Tables :** aucune (journal du noyau) · **Version :** 0.3.0 (GIT-01C)

Rôle : consulter l'état des dépôts Git explicitement autorisés sur le serveur qui héberge ce portail. Le module est un outil d'administration et de développement, jamais une interface Git publique.

## Expose au noyau

- Espace « Gestion Git » (ordre 90) ; menu **Dépôts** (`git.consulter`) et **Diagnostic** (`git.diagnostiquer`).
- Routes, toutes en GET : `git.liste` `/git`, `git.depot` `/git/depots/{depot}` (onglet `?vue=etat|branches|historique|modifications`), toutes deux sous `git.consulter` ; `git.diagnostic` `/git/diagnostic` sous `git.diagnostiquer`.
- Permissions `git.consulter` et `git.diagnostiquer`, accordées aux administrateurs uniquement.
- Journal : entité `git.depot`, événements `git.consultation` et `git.diagnostic`.
- Aucune migration, tâche planifiée, commande console ou effet externe.

## Services (conteneur)

- `AccesGit` (`Service/`) : porte d'entrée de l'interface. `consulter(?Utilisateur, RequeteGit)` et `diagnostiquer(?Utilisateur)` vérifient la permission, chargent la configuration, posent le verrou du dépôt, appellent `ConsultationGit` et journalisent ; ils rendent toujours une `ReponseGit`.
- `ConsultationGit` (`Service/`) : opérations de lecture du contrat v1. `traiter(RequeteGit)` ou `traiterTableau(array)` rendent toujours une `ReponseGit`, jamais une exception. Ne vérifie ni permission ni verrou : n'est appelé que par `AccesGit`.
- `VerrouDepot`, `ExecuteurGit`, `DepotAutorise`, `ConfigurationGit` (`Infrastructure/`) : internes au module.

## Consomme du noyau

- `Policy` pour chaque action côté serveur.
- `JournalWriter` et `Connexion` pour tracer les consultations, dans une transaction.
- `GardeEnvironnement` pour inscrire l'environnement dans le journal.
- `Vues`, `Traducteur`, routes et conteneur du noyau.
- Filtrage d'environnement du noyau (ADR 0045) : le module déclare ses environnements dans `module.json` et ne réimplémente jamais la garde.

## Configuration et sécurité

- Configuration d'exploitation hors racine Web, gérée par l'administrateur système.
- Liste explicite des dépôts par identifiant logique, chemins canoniques et racines autorisées ; aucune découverte récursive.
- Le navigateur ne fournit jamais de chemin, de binaire, d'argument Git, de remote ou de commande.
- Exécution du binaire Git de confiance avec arguments séparés, répertoire courant explicite, environnement minimal, délai et sorties bornés. Git 2.32 ou plus récent.
- Option `accept_foreign_owner` par dépôt, à n'utiliser que si le compte PHP n'est pas propriétaire du dépôt et que l'exploitant fait confiance à sa configuration.
- Aucun shell, aucune commande construite par concaténation, aucun hook/helper/pager/diff externe ni filtre de contenu (`filter.*`) du dépôt.
- Verrou applicatif par dépôt dans `var/git/verrous/` : partagé pour les lectures, exclusif pour les futures opérations avec effets ; attente bornée à 3 secondes.
- GIT-01 n'effectue ni fetch, ni clone, ni checkout, ni commit, ni push, ni fast-forward.
- Ne jamais afficher de chemin absolu, de secret, de sortie brute ou de diff complet dans l'interface.

## Tenir ce fichier à jour

Dans la même PR que toute modification du manifeste, des permissions, routes, services, opérations ou effets du module.
