# ADR 0057 — Import des enfants d'un module vers le référentiel commun

- **Statut :** proposé (VDE-03, rédigé en pilotage automatique le 12/12/2026, à valider par Eric)
- **Date :** 12 décembre 2026
- **Spécification :** `docs/specifications/reprise-enfants-vestiaire.md`

## Contexte

L'ADR 0056 fait du module Famille le fournisseur de la liste commune des enfants, par un contrat du noyau **en lecture seule** (`EnfantsInterface`). Le Vestiaire des enfants tient encore ses propres enfants et doit les reprendre dans Famille sans perte (VDE-03). Un module n'écrit jamais dans les tables d'un autre (ADR 0048), et l'ADR 0056 dit qu'aucun module ne déclare de dépendance envers Famille.

## Options

1. **Contrat d'import du noyau.** Interface `ImportEnfantsInterface` dans `src/Core/` (créer un enfant avec prénom, date de naissance, couleur, état actif, corbeille, démonstration et comptes rattachés ; rendre son identifiant ; chercher une correspondance), implémentation neutre qui refuse, remplacée par Famille dans `services()`. Aucune dépendance entre modules.
2. **Dépendance déclarée** du Vestiaire envers Famille et appel de `Famille\Service\GestionEnfants`. Plus court ; contredit l'ADR 0056 et rend le Vestiaire inutilisable sans Famille.
3. **Commande du noyau** qui lit les deux modules. Interdit : le noyau ne connaît aucun module par son nom.

## Décision proposée

Option 1. Le contrat sert aussi à tout futur module qui aurait ses propres enfants à reprendre. Il n'est appelé que par une commande ou un écran d'administration (permission de gestion du module appelant et `famille.gerer`), dans une transaction par enfant, journalisée par Famille.

## Conséquences

- Une tâche du noyau (CORE) livre le contrat et son implémentation dans Famille avant VDE-03.
- `EnfantsInterface` reste en lecture seule ; l'écriture est un contrat à part, plus étroit.
- Si Eric préfère l'option 2, l'ADR 0056 doit être amendé (dépendance du Vestiaire envers Famille) et le Vestiaire ne fonctionnera plus sans Famille.
