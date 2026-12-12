# ADR 0057 — Import des enfants d'un module vers le référentiel commun

- **Statut :** accepté (décision d'Eric du 12/12/2026 ; rédigé en pilotage automatique pour VDE-03)
- **Date :** 12 décembre 2026
- **Spécification :** `docs/specifications/reprise-enfants-vestiaire.md`

## Contexte

L'ADR 0056 fait du module Famille le fournisseur de la liste commune des enfants, par un contrat du noyau **en lecture seule** (`EnfantsInterface`). Le Vestiaire des enfants tient encore ses propres enfants et doit les reprendre dans Famille sans perte (VDE-03). Un module n'écrit jamais dans les tables d'un autre (ADR 0048), et l'ADR 0056 dit qu'aucun module ne déclare de dépendance envers Famille.

## Options

1. **Contrat d'import du noyau.** Interface `ImportEnfantsInterface` dans `src/Core/` avec trois opérations : `chercher` une correspondance, `creer` un enfant (prénom, date de naissance, couleur, état actif, corbeille, démonstration, comptes rattachés ; rend son identifiant) et `rattacher` des comptes à un enfant existant (ajout seul), implémentation neutre qui refuse, remplacée par Famille dans `services()`. Aucune dépendance entre modules.
2. **Dépendance déclarée** du Vestiaire envers Famille et appel de `Famille\Service\GestionEnfants`. Plus court ; contredit l'ADR 0056 et rend le Vestiaire inutilisable sans Famille.
3. **Commande du noyau** qui lit les deux modules. Interdit : le noyau ne connaît aucun module par son nom.

## Décision

Option 1 (Eric, 12/12/2026). Le contrat sert aussi à tout futur module qui aurait ses propres enfants à reprendre. Il n'est appelé que par une commande ou un écran d'administration (permission de gestion du module appelant et `famille.gerer`), dans une transaction par enfant, journalisée par Famille. Lors d'un rapprochement, `rattacher` réunit les comptes des deux côtés : aucun parent ne perd la vue sur l'enfant.

Le même jour, Eric a rendu Famille **obligatoire** pour le Vestiaire : celui-ci déclare `famille` dans `dependances` (ADR 0056 amendée). La dépendance règle l'activation ; l'écriture passe malgré tout par ce contrat, et la lecture par `EnfantsInterface`.

## Conséquences

- La tâche du noyau CORE-66 livre le contrat et son implémentation dans Famille avant VDE-03.
- `EnfantsInterface` reste en lecture seule ; l'écriture est un contrat à part, plus étroit.
- La reprise est lancée par une tâche planifiée, jamais par une migration bloquante (voir la spécification, §3).
