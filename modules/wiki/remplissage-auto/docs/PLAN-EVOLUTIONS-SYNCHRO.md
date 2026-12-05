# Plan d'évolution — synchronisation, médias et tableau de bord

## Priorité 1 — Synchronisation bidirectionnelle contrôlée

Objectif : permettre aux bénévoles de modifier BookStack tout en conservant Git comme historique et base de revue. Aucune modification distante ne doit écraser silencieusement une page Git.

| ID | Tâche | Livrable | Critère d'acceptation | Statut |
|---|---|---|---|---|
| SYNC-01 | Inventorier versions BookStack/API et sauvegarde | Fiche d'environnement | Version et endpoint API documentés | À faire |
| SYNC-02 | Cartographier page Git ↔ ID BookStack | `.bookstack-state.json` | Chaque page suivie possède chemin et ID | À faire |
| SYNC-03 | Exporter BookStack vers une zone de réception | `sync-inbox/` | Aucun fichier de `pages/` écrasé | Script livré, test à faire |
| SYNC-04 | Comparer empreintes Git / BookStack | `status` | Changements locaux, distants et conflits distingués | Script livré, test à faire |
| SYNC-05 | Bloquer la publication si la copie distante a changé | `push` | Aucun écrasement si empreinte distante différente de la base | Script livré, test à faire |
| SYNC-06 | Ajouter une procédure d'arbitrage humain | Guide de revue | Une modification importée n'entre dans `pages/` qu'après revue/commit | À faire |
| SYNC-07 | Gérer les créations, suppressions et renommages | Mapping stable | Pas de suppression automatique ; détection explicite | À faire |
| SYNC-08 | Tester sur une instance de préproduction | Rapport de tests | Tests création/édition/conflit/indisponibilité réussis | À faire |
| SYNC-09 | Ajouter verrou d'exécution et sauvegarde d'état | Script durci | Deux synchronisations simultanées impossibles | À faire |
| SYNC-10 | Documenter restauration après erreur | Procédure de retour arrière | Restauration vérifiée depuis sauvegarde | À faire |

### Procédure opératoire actuelle

1. `scripts/bookstack-sync.sh status` — lecture seule.
2. `scripts/bookstack-sync.sh pull` — exporte les pages BookStack modifiées dans `sync-inbox/`.
3. Un bénévole compare le fichier exporté à `pages/`, reporte manuellement les changements utiles, vérifie les sources et crée un commit.
4. `scripts/bookstack-sync.sh push --dry-run` — simulation.
5. Après sauvegarde et validation, `scripts/bookstack-sync.sh push` — publication des pages suivies sans conflit.

**Limites actuelles :** les pages déjà associées à un ID dans l'état sont synchronisées. La création automatique des pages, la suppression, le renommage, l'arbitrage automatique et la fusion ligne à ligne ne sont pas activés. Les champs exacts renvoyés par l'API doivent être confirmés sur la version locale de BookStack avant usage réel.

## Priorité 2 — Gestion des PDF, images et schémas

| ID | Tâche | Livrable | Critère d'acceptation | Statut |
|---|---|---|---|---|
| MEDIA-01 | Définir arborescence et convention de nommage | `media/README.md` | Chaque média a un identifiant stable | À faire |
| MEDIA-02 | Créer registre des pièces jointes | `sources/registre-medias.csv` | Type, origine, droits, hash et page liée renseignés | À faire |
| MEDIA-03 | Définir politique de droits et confidentialité | Guide média | Aucun document tiers publié sans vérification des droits | À faire |
| MEDIA-04 | Développer upload API des images | Script média | Upload testé avec un fichier non sensible | À faire |
| MEDIA-05 | Développer upload/liaison des PDF | Script média | PDF téléversé et lien vérifié dans BookStack | À faire |
| MEDIA-06 | Contrôler intégrité et doublons | Rapport SHA-256 | Détection des fichiers identiques et manquants | À faire |
| MEDIA-07 | Générer miniatures et légendes | Métadonnées média | Chaque schéma/photo possède légende et provenance | À faire |

## Priorité 3 — Tableau de bord de restauration

| ID | Tâche | Livrable | Critère d'acceptation | Statut |
|---|---|---|---|---|
| DASH-01 | Définir registre des actions | `project/actions.csv` | ID, responsable, priorité, échéance, statut, dépendances | À faire |
| DASH-02 | Définir registre pièces et dons | `project/pieces.csv` | Origine, état, compatibilité confirmée ou inconnue | À faire |
| DASH-03 | Définir registre contacts | `project/contacts.csv` | Organisation, sujet, date, suivi ; données personnelles limitées | À faire |
| DASH-04 | Générer résumé Markdown | `scripts/build-dashboard.sh` | Comptages par statut et actions bloquantes | À faire |
| DASH-05 | Publier le tableau de bord dans BookStack | Intégration sync | Page de synthèse mise à jour après validation | À faire |
| DASH-06 | Ajouter indicateurs de sécurité et validation | Dashboard | Aucun essai sensible affiché « autorisé » sans validation humaine | À faire |

## Règles de sûreté et de gouvernance

- Git reste le référentiel d'historique et de validation ; BookStack est l'interface de consultation et de contribution.
- `pull` ne modifie jamais `pages/` : les exports vont dans `sync-inbox/`.
- `push` bloque si BookStack a évolué depuis la dernière empreinte validée.
- Pas de suppression distante automatisée.
- Toute donnée technique doit conserver son niveau de certitude et ses références.
- Les procédures liées à l'électricité, aux batteries, au freinage, à la direction et aux essais nécessitent une validation humaine compétente.
