# ADR 0017 — Références aux listes de valeurs déclarées par les modules

- **Statut :** proposé (phase 5), à valider avec la PR `phase-05-stock-referentiels`
- **Date :** 20 novembre 2026

## Contexte

Les listes de valeurs (`listes`, `listes_valeurs`) appartiennent au noyau, mais ce sont surtout les tables des modules qui les référencent (`stock_lieux.type_id`, puis l'état, la destination et le mode d'entrée des objets…). Deux règles de la spécification obligent le noyau à savoir où une valeur est utilisée : une valeur utilisée ne peut pas être supprimée, et une **fusion** remplace la valeur partout. Or le noyau ne doit connaître aucun module ni lire ses tables.

## Options

1. Le noyau parcourt `information_schema` à la recherche des clés étrangères vers `listes_valeurs`.
2. Chaque module déclare ses colonnes dans un tableau que le noyau interroge lui-même en SQL.
3. Chaque module fournit un objet `ReferencesListesInterface` (`utilisations()`, `remplacer()`) que le noyau appelle dans sa transaction.

## Décision

Option 3 : `ModuleInterface::referencesListes(Container)` renvoie des `ReferencesListesInterface`. Le module Stock les implémente dans `ReferencesListesStock`, qui liste ses colonnes et ignore les tables pas encore créées. `GestionListes` les appelle **dans la transaction** de la suppression ou de la fusion, et la fusion est journalisée avec le nombre de fiches modifiées.

## Conséquences

- Le noyau reste ignorant des tables des modules ; chaque module reste maître de ses données.
- Toute nouvelle colonne d'un module qui pointe vers `listes_valeurs` doit être ajoutée à sa classe de références. Un oubli laisserait supprimer une valeur utilisée, ce que la clé étrangère refuserait (erreur SQL, mais aucune perte de données). Un test par phase le vérifie.
- La même approche servira aux catégories et lieux du Stock (supprimables seulement s'ils ne sont pas utilisés).
