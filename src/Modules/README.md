# Modules du portail

Chaque module est un dossier `src/Modules/<Nom>/` contenant au minimum `Module.php`, qui définit la classe `PortailAsso\Modules\<Nom>\Module` implémentant `PortailAsso\Core\Kernel\Module\ModuleInterface` (le plus simple : étendre `ModuleAbstrait`).

Le noyau découvre les modules au démarrage et n'active que ceux listés dans le paramètre `modules.actifs` (choisis à l'installation, modifiables par l'administrateur). Voir `ARCHITECTURE.md §2.1`.

```
src/Modules/<Nom>/
├── Module.php          # déclarations : id, version, dépendances, routes, permissions, matrice, menu, widgets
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
