# ADR 0047 — Publication du catalogue depuis un portail hors production

- **Statut :** proposé (phase 63, décisions d'Eric du 04/12/2026)
- **Date :** 4 décembre 2026
- **Spécification :** `docs/specifications/catalogue-blobora.md` §4 et §5

## Contexte

Le catalogue officiel est signé sur le poste du mainteneur et déposé à la main sur GitHub Releases et sur `blobora.geekmag.fr` (`mises-a-jour.md` §4.5). Il expire 30 jours après sa signature : un renouvellement oublié prive tous les portails de la détection des mises à jour.

Le mainteneur veut faire ce travail depuis son Blobora local, dans une interface, avec un renouvellement automatique et une publication automatique. Trois questions se posent : où vit cet outil, où sont gardés la clé et les accès, et comment il publie alors que la garde de l'ADR 0043 retient tout envoi externe hors production.

## Options

**Outil** : (a) un module distribué comme les autres ; (b) un module officiel **non distribué**, réservé hors production (ADR 0045) ; (c) un programme séparé du portail.

**Secrets** : (a) en base ; (b) toujours saisis ; (c) dans `var/`, saisis par défaut, **mémorisés en option**.

**Publication** : (a) surcharge `service_externe => reel` sur le poste, qui relâche aussi Paheko, Talk et les webhooks ; (b) exception codée dans le module, contraire à l'ADR 0043 ; (c) **nouvel effet du noyau** `PUBLICATION_CATALOGUE`.

## Décision

(b), (c) et (c).

- Module officiel `catalogue_blobora` (« Gestion du catalogue »), `environnements` = tout sauf `production`, `distribue: false` : ni archive construite par la CI, ni entrée au catalogue. Il n'existe que dans une installation par Git.
- Clés et accès dans `var/cles/catalogue_blobora/` (`600`), jamais en base, dans les sauvegardes ni dans les journaux. Un fichier chiffré importé est gardé ; un secret utilisable seul (phrase secrète, jeton, clé SSH sans phrase) n'est gardé que si l'administrateur coche « Mémoriser » pour cet élément. Une phrase mémorisée ne sert automatiquement qu'au renouvellement et à sa publication ; toute autre signature demande le mot de passe du portail.
- Effet `PUBLICATION_CATALOGUE` : bloqué en production, réel ailleurs, surchargeable. Le bandeau d'environnement le mentionne quand un module qui le déclare est actif.
- Renouvellement par une tâche quotidienne de type réseau dès J-10 ; « À faire » sur l'accueil si rien n'est mémorisé ou si l'opération échoue. Pas de courriel.
- `bin/catalogue` reste disponible et partage les mêmes services.

## Conséquences

- Le mainteneur publie et renouvelle sans ligne de commande ; un catalogue incohérent entre les deux adresses est détecté.
- Mémoriser une phrase revient à garder la clé utilisable sur le poste : c'est un choix explicite, expliqué à l'écran, jamais un défaut.
- Le noyau gagne un effet, une ligne de politique, une mention du bandeau et le champ `distribue` du manifeste, lu par `construire-archive` et `bin/catalogue publier`.
- Sur un poste de développement, l'automatisme dépend d'un planificateur : un service facultatif `planificateur` est ajouté au `docker-compose.yml`.
- Le VPS de recette, installé par Git, dispose aussi du module ; il ne fait rien tant qu'aucune clé n'y est importée.
