# ADR 0016 — Journal sans copie des données personnelles

- **Statut :** proposé (phase 4), à valider avec la PR `phase-04-journal-fichiers-parametres`
- **Date :** 20 novembre 2026

## Contexte

Le journal est en ajout seul : aucune ligne n'est modifiée ni effacée. `DATABASE.md` prévoyait une colonne `utilisateur_nom` (copie du nom de l'auteur, pour qu'il « survive » à l'anonymisation) et des valeurs avant/après pour tout champ modifié. Or la suppression d'un compte ou d'un tiers est une **anonymisation** destinée à satisfaire le droit à l'effacement (RGPD) : un journal immuable qui recopie noms et e-mails rendrait cette anonymisation illusoire, sans moyen de corriger.

## Options

1. Copier le nom de l'auteur et toutes les valeurs (traçabilité maximale, anonymisation incomplète).
2. Référencer l'auteur par son identifiant de compte et ne pas conserver les valeurs des données personnelles.
3. Copier, puis réécrire le journal lors d'une anonymisation (contredit l'ajout seul).

## Décision

Option 2.
- `journal.utilisateur_id` seul ; le nom affiché est lu dans `utilisateurs` au moment de la consultation (après anonymisation : « Utilisateur supprimé #n »).
- Pour les champs personnels (identifiant, nom affiché, e-mail d'un compte ; plus tard coordonnées d'un tiers), `JournalWriter::ecrireModifications()` enregistre le champ modifié avec `ancienne_valeur = nouvelle_valeur = NULL` et `contexte = {"donnee_personnelle": true}`. L'écran affiche « donnée personnelle, valeur non conservée ».
- Les valeurs secrètes (`cron.jeton_hash`) sont traitées de même.
- Les valeurs non personnelles (rôle, état d'un vélo, lieu…) restent intégralement tracées.

## Conséquences

- Le journal dit **qui** (compte) a changé **quoi** et **quand**, mais pas l'ancien e-mail d'une personne.
- Une anonymisation efface vraiment la personne, journal compris, sans jamais modifier une ligne.
- Chaque module doit déclarer ses champs personnels lorsqu'il journalise (règle à appliquer aux tiers en phase 8).
