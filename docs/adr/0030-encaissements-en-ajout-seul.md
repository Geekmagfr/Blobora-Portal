# ADR 0030 — Encaissements en ajout seul, pièces numérotées, envois sans doublon

- **Statut :** accepté (validé par Eric le 27/11/2026)
- **Date :** 27 novembre 2026

## Contexte

Les encaissements saisis dans le portail deviennent des écritures comptables dans Paheko (ADR 0029). Une écriture comptable ne se modifie pas en silence. Paheko peut être indisponible, et une même opération ne doit jamais y être enregistrée deux fois.

## Décision

- **Ajout seul** : un encaissement ou une remise ne se modifie jamais et ne se supprime jamais, pas même par la corbeille. Une erreur se corrige par une **annulation** avec motif, qui garde la ligne, puis par une nouvelle saisie. Seules les colonnes d'annulation, de remise et d'état d'envoi changent. Ces tables n'ont donc ni `version` ni `supprime_le`.
- **Pièces numérotées** : la numérotation est séquentielle, par année et par type (`ENC-2026-0042`, `REM-2026-0007`). Elle est attribuée dans la transaction, sous verrou sur `caisse_sequences`, et ne laisse aucun trou : une pièce annulée garde son numéro.
- **Montants en centimes entiers.**
- **Envoi** : on dépose un événement dans `evenements_sortants`, dans la même transaction que l'encaissement, avec les réessais habituels. Avant de créer l'écriture, l'adaptateur vérifie qu'aucune écriture de l'exercice ne porte déjà la référence de la pièce. S'il en trouve une, l'envoi est marqué envoyé. Une annulation envoie une **contre-écriture** (`<pièce>-ANNUL`).
- **Petite tolérance** : un bénévole peut annuler son propre encaissement dans les 15 minutes, pour une faute de frappe. Au-delà, l'annulation revient au gestionnaire.

## Conséquences

- La caisse du portail et Paheko racontent la même histoire, annulations comprises, ce qui rassure les financeurs.
- Une erreur coûte deux lignes au lieu d'une : c'est le prix de la traçabilité.
- Le moyen de vérifier une référence dans Paheko (route `sql` en lecture, ou journal d'un compte) est à confirmer pendant la recette contre un vrai Paheko (phase 35).
