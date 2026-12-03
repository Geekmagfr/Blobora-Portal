# ADR 0041 — Modules officiels publiés séparément, chacun regroupé dans son dossier

- **Statut :** accepté (phase 48, validé par Eric le 03/12/2026, PR #59)
- **Date :** 3 décembre 2026
- **Spécification :** `docs/specifications/mises-a-jour.md` §2, §4, §11

## Contexte

L'archive de distribution contient le noyau et tous les modules officiels. Corriger le Stock oblige donc à publier tout le portail. Les fichiers d'un module sont aujourd'hui dispersés :
- `src/Modules/<Nom>/` ;
- `templates/modules/<id>/` ;
- `translations/<id>/` ;
- `migrations/<id>/`.

Ses classes figurent en plus dans la *classmap* de Composer. On ne peut donc ni remplacer ni installer un module seul. Eric a choisi le 03/12/2026 de publier les modules officiels séparément : l'archive du portail ne contient plus que le noyau, et l'assistant télécharge les modules choisis.

## Décision

- **Une archive par composant** :
  - `blobora-X.Y.Z.zip` (noyau seul) ;
  - `blobora-<id>-X.Y.Z.zip` (un module officiel).

  Chaque archive porte un `signature.json` signé par la clé du projet. Tags Git : `vX.Y.Z` pour le noyau, `<id>-vX.Y.Z` pour un module.
- **Un module officiel regroupe tout dans `src/Modules/<Nom>/`** : code, `migrations/`, `templates/`, `translations/`, `Aide/`, `assets/`, comme un module tiers dans `extensions/<id>/`.
  - Les ressources publiques sont copiées dans `public/assets/modules/<id>/`.
  - Les tables et les séquences de migrations ne changent pas.
- **Chargement des classes** : par le chargeur PSR-4 du noyau, pour les modules officiels comme pour les modules tiers. `Blobora\Modules\` sort de l'autoload de Composer.
- **`vendor/` appartient au noyau** : un module ne livre pas de dépendance Composer, il exige une version du noyau (contrainte `noyau`).
- **Le catalogue liste le noyau et tous les modules officiels**, chacun à sa dernière version, avec archive, empreinte et taille. `bin/catalogue publier` refuse de publier si la dernière version d'un module n'est pas compatible avec la dernière version du noyau.
- **Sans réseau**, un module officiel s'installe en téléversant son archive. Sa signature par la clé du projet suffit à la vérifier.

## Conséquences

- Un correctif du Stock sort seul, sans toucher au portail.
- Une nouvelle installation n'a aucun module tant que l'assistant (ou l'administrateur) ne les a pas ajoutés. Elle a donc besoin d'un accès réseau sortant, ou d'un téléversement.
- La phase 49 déplace des fichiers dans tout le dépôt et adapte le `Migrateur`, Twig, le traducteur, l'aide et la CI. Elle ne touche à aucune donnée.
- Publier devient plus long sur le poste du mainteneur (une archive par module à signer). La commande `publier` regroupe ces signatures en une phrase secrète.
- Les installations existantes gardent leurs modules : une mise à jour du noyau ne remplace jamais `src/Modules/`.

## Options écartées

- **Modules uniquement dans l'archive du portail** : simple, mais un correctif de module oblige à publier tout le portail.
- **Les deux (archive complète + archives par module)** : écarté par Eric, qui préfère une seule façon d'installer.
- **Tous les modules dans `extensions/`** : mélange visuel avec les modules tiers et perte des identifiants réservés à `src/Modules/`. La confiance reste cependant calculée par la signature dans les deux cas.
- **Dépendances Composer par module** : il faudrait Composer sur l'hébergement ou fusionner des `vendor/`, ce qui est hors de portée d'un mutualisé.
