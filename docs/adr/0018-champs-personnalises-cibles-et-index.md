# ADR 0018 — Champs personnalisés : définitions au noyau, valeurs et index chez le module

- **Statut :** proposé (phase 14), à valider avec la PR `phase-14-champs-personnalises`
- **Date :** 20 novembre 2026

## Contexte

Les champs personnalisés (SPECIFICATION.md §7.1) sont administrés au même endroit pour toutes les fiches, mais leurs valeurs vivent dans les tables des modules (`stock_objets.champs_perso`, `stock_articles.champs_perso`, ADR 0004). Le noyau doit savoir si un champ porte des valeurs (type verrouillé, suppression refusée) et les champs filtrables doivent être indexés (ARCHITECTURE.md §7). MariaDB, cible de l'association, n'a pas d'index sur expression : il faut une colonne virtuelle indexée, donc une instruction `ALTER TABLE` décidée à l'exécution. Enfin `DATABASE.md` prévoyait des clés étrangères de `champs_definitions` vers les familles et catégories, qui sont des tables du module Stock.

## Options

1. Le noyau lit directement les colonnes JSON des modules et crée lui-même les colonnes virtuelles.
2. Une table de définitions par module (`stock_champs_definitions`), administrée par chaque module.
3. Définitions au noyau ; chaque module déclare des **cibles** (`CibleChampsInterface`) qui comptent les valeurs et entretiennent l'index de leur table.

## Décision

Option 3.

- `champs_definitions` (noyau) porte la cible qualifiée (`stock.objet`), le code (clé JSON), le type et les options. `famille_id` / `categorie_id` restent des entiers **sans clé étrangère** : ils désignent des lignes du module propriétaire de la cible, qui propose les portées et les valide (`portees()`). Le noyau ne référence jamais une table de module (ADR 0011).
- `ModuleInterface::ciblesChamps()` déclare les cibles. La cible compte les fiches porteuses d'une valeur (`JSON_CONTAINS_PATH`) et crée ou retire la colonne `cp_<code>` (`GENERATED ALWAYS AS (…) VIRTUAL` + index).
- Le DDL n'est **jamais** exécuté dans une transaction (validation implicite) : la définition et son journal sont enregistrés d'abord, l'index ensuite. Si l'index échoue, les filtres lisent le JSON (plus lents, mêmes résultats) et `bin/console stock:indexer-champs` le recrée.
- Les noms de colonne et d'index ne proviennent que d'un code validé par `ReglesDefinition::CODE` (`^[a-z][a-z0-9_]{0,39}$`, contrainte CHECK en base), jamais d'une saisie brute.
- Les valeurs sont validées par `Domain/Champ/Validateur` et mises en forme par `Domain/Champ/Rendu` (consultation, journal, export), communs à toutes les cibles.

## Conséquences

- Un module futur (Adhérents…) obtient champs personnalisés, filtres et export en déclarant une cible et une colonne `champs_perso`.
- L'utilisateur SQL du portail doit avoir le droit `ALTER` sur sa base (déjà nécessaire aux migrations).
- Changer le type d'un champ sans valeur recrée sa colonne virtuelle ; supprimer un champ (sans valeur) la supprime.
- Les champs système (`systeme = 1`) déclarent les champs fixes publiables de la fiche objet, pour régler leur visibilité publique (phase 18) ; les champs jamais publics (numéro de série, lieu, tiers, commentaire, prix d'achat) ne sont pas déclarés et ne peuvent donc pas le devenir.
