# ADR 0045 — Modules réservés à certains environnements

- **Statut :** proposé (phase 63, décisions d'Eric du 04/12/2026)
- **Date :** 4 décembre 2026
- **Spécification :** `docs/specifications/catalogue-blobora.md` §3

## Contexte

L'ADR 0043 donne à chaque portail un environnement (`production`, `preproduction`, `recette`, `qualification`, `developpement`) et protège des **effets** : les modules demandent au noyau si un type d'effet est permis, sans tester le nom de l'environnement.

Certains modules ne doivent pas exister du tout sur un portail réel. Le premier est la Gestion du catalogue (`catalogue_blobora`), qui détient la clé de signature du projet et publie le catalogue officiel. Aucune règle ne permet aujourd'hui de réserver un module entier à certains environnements, et un module qui le ferait lui-même (`if ($env === Production) return;`) contredirait l'ADR 0043 et ne serait jamais à l'abri d'un oubli : route, tâche ou commande enregistrée malgré tout.

## Options

1. **Test dans le code du module**, à chaque route, tâche et commande. Simple, mais chaque module invente sa règle, et le code du module est chargé même là où il n'a rien à faire.
2. **Un effet « outil de développement »** consulté par le module. Détourne la garde : un effet décrit ce que fait le code, pas où le module a le droit d'exister, et le module resterait chargé.
3. **Déclaration dans `module.json`, appliquée par le registre du noyau.** Le manifeste se lit sans exécuter le code : un module refusé n'est jamais chargé.

## Décision

Option 3.

- Champ facultatif `environnements` dans `module.json` : la liste des environnements où le module fonctionne. Absent : tous. Liste vide ou valeur inconnue : manifeste invalide.
- Hors de ces environnements, le module est **Indisponible** : rien n'est enregistré (routes, services, tâches, commandes, menus, aide), l'activation et l'installation sont refusées, ses données sont conservées. Un module resté actif dans la base n'est pas chargé et Maintenance le signale. Un module qui dépend d'un module indisponible l'est aussi.
- Un portail non déclaré est considéré comme production (ADR 0043).
- Un module ne teste jamais l'environnement lui-même. Le champ ne remplace pas la garde des effets.

## Conséquences

- Aucun module existant ne change : le champ est absent, ils fonctionnent partout.
- Le registre, l'installation, le téléversement, Maintenance, le panneau Détails et `modules:verifier` lisent le champ.
- Un outil de mainteneur peut être livré comme un module ordinaire sans risque pour les portails réels.
- Le contrat de module ne change pas : c'est un champ facultatif du manifeste.
- Une commande isolée qui doit être refusée en production garde son propre contrôle : la règle porte sur le module entier.
