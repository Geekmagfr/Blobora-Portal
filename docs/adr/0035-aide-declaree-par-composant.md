# ADR 0035 — Aide en ligne déclarée par chaque composant, affichée par le module Aide

- **Statut :** accepté (phase 36)
- **Date :** 27 novembre 2026

## Contexte

Le portail doit offrir une aide en ligne (`modules/aide/SPECIFICATION.md`). Chaque module doit porter sa propre aide, et un module décoché ne doit laisser ni rubrique, ni lien, ni résultat. Le noyau ne connaît aucun module par son nom (ARCHITECTURE.md §4).

## Décision

- **Le module Aide est un moteur, pas un contenu.** Le contenu vit à côté du code : `src/Core/Aide/<langue>/` pour le noyau, `src/Modules/<Nom>/Aide/<langue>/` pour chaque module. `ModuleInterface::dossierAide()` le déclare ; `ModuleAbstrait` le trouve tout seul.
- **Le noyau expose un contrat**, `Core\Domain\Aide\FournisseurAideInterface`, avec une implémentation vide par défaut (`AucuneAide`) que le module Aide remplace, comme pour l'encaissement (ADR 0031). Les gabarits appellent `aide_contexte()`, `aide_centre()` et `aide_url(cle)` sans savoir si le module est actif.
- **Une clé par article, déduite de son chemin** (`stock.prets.preter` pour `Stock/Aide/fr/prets/preter.md`) : pas de clé à recopier, pas de doublon possible entre composants.
- **Le lien écran → article est déclaré dans l'article** (`routes: [stock.prets.nouveau, stock.prets.*]`) plutôt que dans `Module.php` : l'auteur de l'article décide de sa portée, et le module n'a rien d'autre à déclarer que son dossier. Le nom exact l'emporte sur le préfixe le plus long ; sans correspondance, le panneau montre l'aide du composant de l'écran.
- **Tout est compilé, rien n'est copié ni filtré à la compilation** : le catalogue réunit l'aide de tous les modules découverts, dans `var/cache/aide/`. Il est recompilé seulement quand l'empreinte des fichiers change (mise à jour) ou par `bin/console aide:compiler`. Le filtrage (composant actif, modules requis actifs, rôle, brouillon) se fait à la lecture : réactiver un module fait revenir son aide sans recompiler.
- **Un lien `aide:cle` vers un article invisible devient du texte** ; un paragraphe `::: si-module x` n'est montré que si `x` est actif.
- **`bin/console aide:verifier`** contrôle les fichiers, les liens et les routes citées (erreurs), et signale les écrans sans article (avertissements ; `--strict` les rend bloquants). Un test unitaire exige zéro erreur et zéro avertissement pour l'aide livrée.

## Conséquences

- Ajouter un module ne demande aucune modification du module Aide ni du noyau : un dossier `Aide/fr/` suffit.
- Une phase qui ajoute un écran écrit son article (règle de `CLAUDE.md`), sinon le test de couverture échoue.
- Le contenu officiel ne se modifie pas depuis le portail ; les contenus locaux de l'association (lot 3) viendront dans une table du module.
