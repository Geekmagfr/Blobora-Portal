# ADR 0021 — Démonstration chargée par les services des modules, supprimée par chaque composant

- **Statut :** proposé (phase 20), à valider avec la PR `phase-20-demo`
- **Date :** 21 novembre 2026

## Contexte

Le mode démonstration (SPECIFICATION.md §22.5) doit fournir un jeu riche et cohérent (prêts en retard, interventions, objets confiés, quantités de pièces, kits) et se supprimer sans jamais toucher une donnée réelle, même quand des données réelles ont été saisies entre-temps. Le journal est en ajout seul (aucun UPDATE ni DELETE, vérifié par un test) ; un module ne lit pas les tables d'un autre composant.

## Options

1. Jeu figé inséré en SQL avec `is_demo = 1`, suppression générique de toutes les tables par l'`information_schema`.
2. Chargement par les services des modules au nom de comptes de démo, marquage « créé par un compte de démo », suppression par chaque composant de ses propres tables.

## Décision

Option 2.

- `ModuleInterface::jeuxDemo()` → `JeuDemoInterface` : `charger()`, `donneesReelles()`, `marquer()`, `liens()`, `supprimer()`, `apresSuppression()`.
- `GestionDemo` (noyau) : refuse le chargement s'il existe des données réelles ; crée 4 comptes `is_demo` aux mots de passe aléatoires (montrés une fois) et 10 tiers ; appelle les jeux dans une transaction ; marque ce que les comptes de démo ont créé.
- `JournalWriter` marque `is_demo` dès l'écriture pour un auteur de démo : le journal n'est jamais modifié ni purgé.
- Suppression : marquage (créé par un compte de démo, ou entièrement dépendant d'une fiche de démo), puis refus si un lien réel ↔ démo existe (liste explicite par composant, messages lisibles), puis suppression par chaque composant ; photos détachées et fichiers effacés après validation ; comptes de démo anonymisés (le journal y fait référence) ; lieux de démo cités par l'historique réel conservés, désactivés.

## Conséquences

- Le jeu suit automatiquement les règles du portail (disponibilité, quantités, journal) ; une évolution des services le garde cohérent, et `DemoTest` le vérifie.
- Une nouvelle table d'un module doit être prise en compte dans `marquer()`, `liens()` et `supprimer()` de son jeu ; `DemoTest` vérifie qu'aucune ligne `is_demo = 1` ne reste et que l'empreinte des données réelles est identique avant et après.
- Ce que des comptes réels font sur des fiches de démo (sauf rattachement à une fiche réelle) suit la démo ; l'inverse bloque la suppression, avec l'explication.
