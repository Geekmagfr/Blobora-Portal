# ADR 0061 — Hébergement de l'enfant par un contrat du noyau

**Statut :** proposé (SCO-01, 20/12/2026) ; à valider par Eric ; mise en œuvre dans CORE-68 · **Date :** 20/12/2026

## Contexte

Le module Vie scolaire (ID-49) affiche, jour par jour, chez quel parent dort l'enfant, pour coordonner devoirs et affaires lors des changements de garde. La fiche supposait un module « Garde alternée » qui n'existe pas. Eric a décidé le 20/12/2026 que ce lien serait **optionnel** et passerait par un **contrat du noyau**.

L'ADR 0048 classe les échanges entre modules : contrat du noyau ou événement (préféré), dépendance déclarée (toléré), lecture directe (interdit). Le référentiel des enfants suit déjà ce modèle (`EnfantsInterface`, ADR 0056).

## Options

1. **Contrat du noyau** `HebergementEnfantsInterface`, implémentation neutre par défaut, remplacée par un futur module de garde alternée.
2. **Calendrier d'hébergement dans Vie scolaire** : utilisable tout de suite, mais à reprendre et migrer quand un module de garde alternée existera.
3. **Dépendance déclarée** envers un module de garde alternée : impossible tant que ce module n'existe pas.

## Décision

Option 1 (proposée).

- Interface dans `src/Core/` :
  - `disponible(): bool` ;
  - `hebergements(Utilisateur $compte, int $enfantId, DateTimeImmutable $du, DateTimeImmutable $au): list<HebergementJour>` — pour chaque jour connu, un libellé court (« chez Papa ») et, facultativement, un tiers ou un compte ; les jours inconnus sont absents, jamais devinés.
- Visibilité identique à `EnfantsInterface` : un enfant non visible du compte donne une liste vide.
- Implémentation neutre : `disponible()` faux, listes vides. Aucun module existant ne change de comportement.
- Le consommateur (Vie scolaire) n'affiche rien quand le contrat n'est pas disponible, et ignore une erreur du fournisseur.

## Conséquences

- Vie scolaire 1.0.0 (SCO-02) ne dépend pas de CORE-68 ; l'affichage arrive avec SCO-03.
- Un futur module de garde alternée (calendrier, alternance, échanges) n'aura qu'à fournir l'implémentation ; d'autres modules familiaux pourront lire le même contrat.
- Le contrat ne dit rien des règles de garde elles-mêmes : il expose un résultat par jour.
