# ADR 0022 — Contrôles de maintenance déclarés par les modules ; caches corrigés seuls, le reste sur décision

- **Statut :** proposé (phase 21), à valider avec la PR `phase-21-maintenance`
- **Date :** 21 novembre 2026

## Contexte

Après une restauration partielle, une saisie directe en base ou un bug, la base et `var/uploads` peuvent diverger, et les caches (disponibilité des objets, quantités de pièces, compteurs d'utilisation des fichiers) s'écarter de la vérité calculée. Il existait des commandes console pour le Stock, inutilisables sur un hébergement mutualisé. Le noyau ne connaît pas les tables des modules.

## Options

1. Commandes console seulement.
2. Écran Maintenance avec des contrôles déclarés par chaque composant ; tout réparé automatiquement.
3. Même écran ; seuls les caches recalculables sont réparés automatiquement, le reste (photos introuvables, photos de fiches disparues, fichiers orphelins) sur décision de l'administrateur.

## Décision

Option 3 (décisions d'Eric du 21/11/2026).

- `ControleInterface` (code, libellé, aide, `verifier()` → `Ecarts`, `automatique()`, `reparer()`) ; `Module::controles()` ; le noyau fournit « fichiers introuvables » et « compteurs d'utilisation ».
- Tâche quotidienne `core.maintenance` : répare les contrôles automatiques et recherche les orphelins.
- `GestionOrphelins` : orphelins listés dans `fichiers_orphelins` avec leur date de détection ; suppression par un administrateur, avec confirmation, après 7 jours ; chaque fichier est revérifié au moment de la suppression ; journalisé (`maintenance` / `purge_orphelins`).
- Chaque réparation est journalisée ; les photos introuvables passent par `PhotoService::retirer()`, comme un retrait à la main.

## Conséquences

- Un module ajoute ses invariants sans toucher au noyau.
- Un fichier utilisé ne peut pas être effacé : le compteur est d'abord corrigé, puis l'absence de photo et de logo revérifiée.
- Les commandes `stock:verifier-disponibilites` et `stock:recalculer-quantites` restent pour la ligne de commande.
