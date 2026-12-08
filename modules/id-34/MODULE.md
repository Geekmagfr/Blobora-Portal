# MODULE.md — ID-34 : Classification et découverte des applications

**État :** spécification en cours (ID-34-01) · **Nature :** chantier transverse, pas un module PHP installable  
**Pilotage :** préfixe temporaire `ID-34` pour la spécification · **Code concerné :** `src/Core/Kernel/Module/`, manifestes `src/Modules/*/module.json`, catalogue et Workspace  
**Dépendances :** contrat de manifeste ADR 0036 ; environnements ADR 0043/0045 ; catalogue signé ADR 0047 ; pilotage par composant ADR 0048 ; Workspace ADR 0051  
**Spécification :** `modules/id-34/SPECIFICATION.md`

Rôle : définir un référentiel commun de classification et un service de découverte des applications Blobora. Le chantier couvre les métadonnées déclarées par les modules, leur validation et normalisation par le noyau, les informations de compatibilité calculées, les filtres de la boutique et l'alimentation du catalogue d'applications du futur Desktop.

Ce dossier est un dossier de pilotage documentaire. Il ne correspond pas à `src/Modules/ID-34/` et ne doit pas créer un module runtime artificiel. Les tâches d'implémentation seront attribuées aux composants réels (principalement le noyau, puis les interfaces catalogue et Workspace) après validation de la spécification.

## Principes de pilotage

- Une seule source déclarative pour les métadonnées générales du module ; le noyau normalise et expose un modèle commun.
- Ne pas confondre module distribuable, application ouvrable, widget, service et connecteur.
- Ne pas dupliquer les contrats déjà définis par la gestion des modules, le catalogue signé ou Workspace.
- Les métadonnées descriptives ne donnent aucun droit ; les permissions restent contrôlées côté serveur et au niveau du navigateur.
- La compatibilité ascendante des modules existants est impérative.
- Les préférences personnelles du Desktop sont stockées hors des manifestes.

## Expose aux composants consommateurs

Après réalisation, le noyau fournira un modèle de découverte normalisé, des critères de recherche combinables et des états calculés. La boutique et Workspace consommeront ce service ; ils ne maintiendront pas leur propre classification.

## Consomme des composants existants

- `LecteurManifeste`, `Manifeste`, `ModuleRegistry` et `VerificateurModules` ;
- catalogue signé, versions et niveaux de confiance ;
- `EnvironnementPortail`, dépendances et garde des effets ;
- contrats d'applications et widgets de Workspace ;
- permissions et identité du compte courant.

## Règles propres

- Ne jamais rendre un module indisponible uniquement parce que son bloc facultatif de découverte est absent ou invalide.
- Ne jamais inférer une capacité disponible à partir d'une simple déclaration.
- Ne jamais afficher un service/connecteur comme application lançable sans déclaration applicative explicite.
- Ne jamais placer favoris, ordre, catégories masquées ou préférences utilisateur dans `module.json`.
- Toute évolution du vocabulaire central doit conserver les identifiants déjà publiés et être traduite.

## Tenir ce fichier à jour

Mettre à jour ce document dans chaque PR qui modifie le périmètre, les responsabilités ou les contrats du chantier ID-34.
