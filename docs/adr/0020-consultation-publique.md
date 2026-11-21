# ADR 0020 — Consultation publique : publications déclarées par les modules, liste blanche, cache sans cookie

- **Statut :** proposé (phase 18), à valider avec la PR `phase-18-public-api`
- **Date :** 21 novembre 2026

## Contexte

La consultation publique (SPECIFICATION.md §18) ouvre sans connexion une partie du stock, en pages HTML et en API JSON pour le plugin WordPress. Le risque principal est la **fuite** : un tiers, un numéro de série, un lieu ou un commentaire interne exposé par erreur. Le réglage (activer, que publier) est global, mais ce qui est publiable n'est connu que du module. Les pages doivent pouvoir être mises en cache, alors que le portail pose un cookie anti-CSRF à tout visiteur anonyme.

## Options

1. Réutiliser les requêtes des listes internes et masquer les champs sensibles à l'affichage (liste noire).
2. Requêtes dédiées ne lisant que des colonnes autorisées (liste blanche), réduites ensuite aux champs marqués « visible en public ».
3. Une table de « vitrine » alimentée à chaque modification.

## Décision

Option 2.

- `ModuleInterface::publications()` : chaque module déclare ses `PublicationInterface` (code, choix proposés à l'administrateur — pour le Stock, les destinations —, nombre publié, route de la liste). Les réglages sont au noyau : page `/admin/public` (administrateur), paramètres `public.actif`, `public.publications`, `public.texte_contact`, `public.indexation`, `public.origines_cors`, journalisés.
- Le Stock lit les objets publics par `CataloguePublicDepot`, dont la requête ne sélectionne que des colonnes autorisées ; `FichePublique` retire ensuite les champs fixes non publics. Les champs personnalisés passent par `ChampsPersonnalises::publics()` ; un champ de type tiers ou lieu ne peut pas être marqué public, et reste masqué même s'il l'était en base.
- Les photos publiques sont servies par le module sous l'URL de l'objet (`/public/objets/{code}/photos/{uuid}`), après vérification que l'objet est public et que la photo lui appartient ; `/media/{uuid}` reste réservé aux comptes.
- `ConsultationPubliqueMiddleware` (noyau) s'applique à toutes ces routes : connexion exigée si la consultation est désactivée (aperçu pour les comptes) ; `Cache-Control: public, max-age=300` et `ETag`/304 pour les anonymes, `private, no-store` pour les comptes ; CORS limité aux origines exactes configurées, `Vary: Origin` ; `X-Robots-Tag: noindex` sur l'API, et sur les pages tant que l'indexation n'est pas autorisée. `SessionMiddleware` ne pose aucun cookie sur une réponse `public`.

## Conséquences

- Ajouter une colonne à `stock_objets` ne la rend jamais publique par accident : il faut l'ajouter à la liste blanche.
- Un test d'intégration (`PublicTest`) vérifie qu'aucune valeur sensible n'apparaît dans les réponses HTML et JSON.
- Après une désactivation, un cache intermédiaire peut servir une page publique encore 5 minutes au plus.
- Un module futur (Adhérents : annuaire public ?) se publie en déclarant sa `PublicationInterface`.
