# ADR 0033 — Écritures vers Paheko par la boîte d'envoi

- **Statut :** accepté (phase 35)
- **Date :** 27 novembre 2026

## Contexte

Les écritures de la caisse doivent arriver dans Paheko sans se perdre ni se doubler, même si Paheko est arrêté ou mis à jour (ADR 0029, 0030). La boîte d'envoi du noyau (ADR 0024) réessaie pendant 24 h, puis abandonne. Elle ne garde pas de donnée personnelle.

## Décision

- **Une ligne `caisse_envois` par écriture.** La référence est unique : la pièce, ou la pièce suivie de `-ESP`, `-CHQ` ou `-ANNUL`. La ligne est créée dans la transaction de l'opération, avec un événement `caisse.ecriture` qui ne porte que la pièce.
- **L'événement est déclaré `interne`.** Seule la destination du module (`caisse.paheko`) le reçoit. Il n'est jamais proposé aux conversations Talk.
- **À l'envoi, l'écriture est recalculée depuis la caisse** (`GenerateurEcritures`, le même que pour l'export CSV). Le nom de la personne n'est donc jamais stocké dans la boîte d'envoi.
- **Avant de créer, la passerelle cherche la référence dans l'exercice**, par la route `sql` de Paheko. Une réponse perdue ne produit pas de doublon.
- **Au-delà des 24 h de la boîte d'envoi**, une tâche horaire réémet les écritures non envoyées. Un administrateur peut aussi « Renvoyer ».
- **Tout passe par l'interface `ComptabiliteExterneInterface`**, dont `ClientPaheko` est l'implémentation.
- Le client HTTP du noyau gagne une requête qui rend la réponse (`requete()`). En test, un simulateur se branche dans le même processus.

## Conséquences

- Paheko peut s'arrêter sans conséquence pour les bénévoles.
- L'état de chaque écriture est visible, et peut être relancé.
- Une écriture corrigée à la main dans Paheko n'est pas réécrasée : elle est retrouvée par sa référence.
