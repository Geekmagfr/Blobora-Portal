# Modules du portail

Chaque module est un dossier `src/Modules/<Nom>/` contenant au minimum `module.json` (son identité : id, version, nom, description, icône, auteur, licence, compatibilité ; ADR 0036), `icone.svg` et `Module.php`, qui définit la classe `PortailAsso\Modules\<Nom>\Module` étendant `PortailAsso\Core\Kernel\Module\ModuleAbstrait`. Guide complet : `docs/DEVELOPPER_UN_MODULE.md`.

Le noyau découvre les modules au démarrage et n'active que ceux listés dans le paramètre `modules.actifs` (choisis à l'installation, modifiables par l'administrateur). Voir `ARCHITECTURE.md §2.1`.

```
src/Modules/<Nom>/
├── module.json         # identité : id, version, nom, description, icône, auteur, licence, noyau, contrat, dépendances
├── icone.svg           # icône unique du module (couleurs, viewBox carré, assainie à l'affichage)
├── versions.json       # notes de version du module, de la plus récente à la plus ancienne
├── Module.php          # déclarations : routes, permissions, matrice, menu, widgets…
├── Http/               # contrôleurs du module
├── Domain/             # règles métier (ni HTTP, ni PDO, ni Twig)
├── Infrastructure/     # dépôts PDO du module
└── Demo/               # jeu de démonstration du module
migrations/<id>/        # migrations du module (NNNN_description.sql)
templates/modules/<id>/ # gabarits, exposés sous l'espace de noms Twig "@<id>"
translations/fr/<id>.php
```

Règles (`CLAUDE.md §3`) : identifiant en minuscules ; tables préfixées `<id>_` ; permissions préfixées `<id>.` ; un module n'accède jamais aux tables d'un autre composant, il passe par les services du noyau.

Premier module : **Stock** (phase 5). Un module qui référence des listes de valeurs du noyau les déclare dans `referencesListes()` (ADR 0017).
