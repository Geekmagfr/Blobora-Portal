# ADR 0038 — « Personnaliser » un module, jamais modifier son code depuis l'interface

- **Statut :** accepté (phase 40, validé par Eric le 28/11/2026)
- **Date :** 28 novembre 2026

## Contexte

La page Extensions de Paheko propose « Modifier le code » sur certaines extensions. Chez Paheko, cela ne concerne que les modules Brindille (des gabarits dans un langage limité), jamais les plugins PHP. Les modules du portail sont du PHP.

## Décision

- Aucun écran ne permet d'éditer le PHP d'un module. Ce serait de l'exécution de code arbitraire depuis le web, contraire à `SECURITY.md`. Une telle modification casserait aussi la signature des modules (ADR 0037) et serait écrasée à chaque mise à jour.
- Le bouton de la carte s'appelle **Personnaliser**. Il mènera aux gabarits que le module déclare personnalisables (reçus, étiquettes, courriels, textes publics), dans le langage sûr que choisira la spécification des personnalisations (jalon 9). Une modification survit aux mises à jour et peut être remise à l'état d'origine. Un badge « Personnalisé » le signale sur la carte.
- Jusqu'à la livraison de l'éditeur de gabarits, le bouton n'est pas affiché.

## Conséquences

- Le manifeste et `ModuleInterface` n'évoluent pas pour cela dans le jalon 10 ; la déclaration des gabarits personnalisables sera fixée par la spécification du jalon 9.
