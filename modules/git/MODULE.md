# MODULE.md — Gestion Git (`git`, préfixe GIT)

**État :** en cours (GIT-01) · **Noyau :** >=1.26 <2 · **Dépend de :** aucun module · **Environnements :** preproduction, recette, qualification, developpement · **Distribué :** non · **Code :** `src/Modules/Git/` · **Tables :** aucune en G5 · **Version :** 0.2.0 (GIT-01B)

Rôle : consulter l'état des dépôts Git explicitement autorisés sur le serveur qui héberge ce portail. Le module est un outil d'administration et de développement, jamais une interface Git publique.

## Expose au noyau

- Espace « Gestion Git » et pages de consultation des dépôts autorisés.
- Permissions `git.consulter` et `git.diagnostiquer`, accordées aux administrateurs uniquement.
- Aucune migration, tâche planifiée, commande console ou effet externe en G5.

## Services (conteneur)

- `ConsultationGit` (`Service/`) : point d'entrée unique des opérations de lecture. `traiter(RequeteGit)` ou `traiterTableau(array)` rendent toujours une `ReponseGit` conforme au contrat v1, jamais une exception. L'appelant vérifie la permission, pose le verrou et journalise (GIT-01C).
- `ExecuteurGit`, `DepotAutorise`, `ConfigurationGit` (`Infrastructure/`) : internes au module.

## Consomme du noyau

- `Policy` pour chaque action côté serveur.
- `JournalWriter` pour tracer les consultations selon le contrat du journal.
- `Vues`, `Traducteur`, routes et conteneur du noyau.
- Filtrage d'environnement du noyau (ADR 0045) : le module déclare ses environnements dans `module.json` et ne réimplémente jamais la garde.

## Configuration et sécurité

- Configuration d'exploitation hors racine Web, gérée par l'administrateur système.
- Liste explicite des dépôts par identifiant logique, chemins canoniques et racines autorisées ; aucune découverte récursive.
- Le navigateur ne fournit jamais de chemin, de binaire, d'argument Git, de remote ou de commande.
- Exécution du binaire Git de confiance avec arguments séparés, répertoire courant explicite, environnement minimal, délai et sorties bornés. Git 2.32 ou plus récent.
- Option `accept_foreign_owner` par dépôt, à n'utiliser que si le compte PHP n'est pas propriétaire du dépôt et que l'exploitant fait confiance à sa configuration.
- Aucun shell, aucune commande construite par concaténation, aucun hook/helper/pager/diff externe ni filtre de contenu (`filter.*`) du dépôt.
- G5 n'effectue ni fetch, ni clone, ni checkout, ni commit, ni push, ni fast-forward.
- Ne jamais afficher de chemin absolu, de secret, de sortie brute ou de diff complet dans l'interface.

## Tenir ce fichier à jour

Dans la même PR que toute modification du manifeste, des permissions, routes, services, opérations ou effets du module.
