# ADR 0034 — Convertisseur Markdown : league/commonmark en mode sûr

- **Statut :** accepté (phase 36)
- **Date :** 27 novembre 2026

## Contexte

Les articles de l'aide en ligne sont écrits en Markdown, versionnés avec le code (`modules/aide/SPECIFICATION.md` §5). Il faut les convertir en HTML. ADR 0014 limite les dépendances d'exécution et n'en ajoute une que si une phase en a réellement besoin. Le lot 3 de l'aide prévoit des contenus saisis par les gestionnaires dans le portail : la conversion doit être sûre face à un texte non fiable.

## Options

| Option | Pour | Contre |
|---|---|---|
| **`league/commonmark` 2.x** (retenue) | Norme CommonMark et Markdown de GitHub complets, très éprouvé (Laravel en dépend), options de sécurité intégrées, extensible | Environ six paquets ajoutés à `vendor/` (league/config, nette/schema, nette/utils, dflydev/dot-access-data, psr/event-dispatcher, symfony/deprecation-contracts) |
| Sous-ensemble écrit dans le noyau | Aucune dépendance | Plusieurs centaines de lignes à maintenir, cas limites, et surtout un risque XSS porté par notre propre code |

## Décision

- `league/commonmark` avec le convertisseur GitHub (tableaux, cases à cocher), réglé en **mode sûr** : `html_input = escape`, `allow_unsafe_links = false`, profondeur d'imbrication bornée. Même réglage pour tout contenu.
- La bibliothèque n'est appelée que par `Modules\Aide\Service\ConvertisseurMarkdown` : en changer ne touche qu'une classe.
- Les blocs propres au portail (`::: astuce`, `::: attention`, `::: gestionnaires`, `::: si-module <modules>`) sont découpés **avant** la conversion ; chaque morceau est converti seul, et l'enveloppe est posée par le gabarit. Pas d'extension de la bibliothèque à maintenir.
- L'en-tête des fichiers est lu par un lecteur maison au format restreint (`cle: valeur`, listes `[a, b]`, entiers, `oui`/`non`), sans `symfony/yaml`.
- Les titres de niveau 2 reçoivent une ancre et forment le sommaire ; les images ne viennent que du dossier `images/` du composant, avec un texte alternatif obligatoire.

## Conséquences

- `composer audit` (CI) suit aussi ces paquets.
- Un test vérifie qu'aucun `<script>`, lien `javascript:` / `data:` ni attribut `onerror` ne traverse la conversion.
- La conversion a lieu à la compilation du catalogue, jamais à chaque requête : le coût de la bibliothèque est négligeable.
