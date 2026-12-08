# ADR 0052 — Classification et découverte unifiées des applications

- **Statut :** proposé, soumis à validation d'Eric dans ID-34-01
- **Date :** 8 décembre 2026
- **Spécification :** `modules/id-34/SPECIFICATION.md`
- **Origine :** idée ID-34, archivée par la PR #96

## Contexte

Blobora accueille des modules aux fonctions et modes d'utilisation très différents. Le manifeste `module.json` fournit déjà une description lisible sans exécuter le code, mais ne porte pas de classification fonctionnelle, de mode d'utilisation ni de prérequis normalisés. Le futur catalogue et le mode bureau de Workspace ont besoin d'une source commune.

Les contrats existants doivent rester cohérents : ADR 0036 (manifeste), ADR 0043 et 0045 (environnements et effets), ADR 0047 (catalogue signé), ADR 0048 (pilotage par composant) et ADR 0051 (Workspace).

## Options

1. **Classifications séparées par interface** : chaque écran définit ses propres catégories et règles. Écartée : incohérences, doublons et comportements divergents.
2. **Tout déclarer dans les méthodes PHP des modules** : écartée pour les métadonnées nécessaires au catalogue distant, qui doit pouvoir lire les manifestes sans exécuter le code.
3. **Étendre le manifeste pour les métadonnées générales, normaliser dans le noyau et réutiliser le modèle dans les interfaces** : proposition retenue pour revue. Les déclarations détaillées de routes, fenêtres et capacités de présentation restent dans le contrat Workspace.

## Décision proposée

- Ajouter un bloc facultatif `decouverte` dans `module.json` pour les métadonnées générales, avec un numéro de schéma : catégorie, sous-catégorie, mots-clés, mode d'utilisation, fonctionnement hors ligne, type technique, interfaces, connectivité et matériel.
- Le noyau maintient le référentiel central et produit un modèle de découverte normalisé.
- La boutique et Workspace consomment le même service ; aucun ne réimplémente la classification ou les règles de compatibilité.
- Les états d'installation, d'activation, de confiance, d'environnement, de compatibilité, de droits et de disponibilité sont calculés par le noyau, jamais déclarés par le module.
- Une erreur dans le bloc facultatif de découverte ne désactive pas un module métier ; elle rend son classement inexploitable et déclenche un diagnostic.
- Les applications déclarées dans Workspace héritent de la classification de leur module parent. Les préférences personnelles du Desktop restent indépendantes du manifeste.
- Les capacités déclarées ne confèrent aucune permission. Leur disponibilité peut être inconnue et une autorisation matérielle n'est demandée qu'au moment de l'action.
- La taxonomie initiale comporte dix catégories à identifiants stables, définies dans la spécification ID-34-01.

## Conséquences proposées

- Le noyau devra faire évoluer `Manifeste`, `LecteurManifeste`, la validation des modules et le service de découverte.
- Le guide des auteurs de modules et les manifestes officiels devront être migrés progressivement.
- Le catalogue signé continuera de garantir l'origine et l'intégrité des archives ; ID-34 enrichira les informations de classement, sans modifier la confiance.
- Workspace conservera le moteur, les déclarations applicatives et les préférences définis par ADR 0051.
- Les choix de noms de classes, de stockage, de routes et le découpage exact des lots seront décidés dans les tâches d'implémentation après validation de la spécification.

Cette ADR est une proposition : elle ne devient acceptée qu'après revue explicite d'Eric.
