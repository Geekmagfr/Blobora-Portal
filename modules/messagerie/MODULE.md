# MODULE.md — Messagerie (`messagerie`, préfixe MSG)

**Version :** 1.8.0 · **Noyau :** >=1.25 <2 · **Dépend de :** aucun module · **Effets :** `service_externe` · **Code :** `src/Modules/Messagerie/` · **Tables :** `messagerie_*`
Rôle : relier le portail à Nextcloud Talk (robot signé, diffusions, Talk affiché dans le portail). Spéc. : `SPECIFICATION.md` (ce dossier), ADR 0023–0025, 0028.

## Expose au noyau (`Module.php`)
- Espace « Messagerie » ; routes `/messagerie`, réglages sous `/admin`.
- Permissions `messagerie.*` : acceder, configurer.
- Destinations des événements diffusés (conversations Talk) ; tuiles, « À faire », actions rapides.

## Consomme du noyau
Fournisseur d'identité OpenID Connect et groupes (connexion automatique à Nextcloud), événements diffusés (`EvenementsDiffuses`, `Emetteur`), client HTTP, en-têtes de sécurité (cadre Talk), environnement (Talk retenu hors production).

## Règles propres
- Ne connaît les autres modules que par les événements qu'ils déclarent (ex. `stock.objet.confie`).
- Aucun secret dans les journaux ; les requêtes sortantes passent par la boîte d'envoi, jamais dans une requête utilisateur. Aucune lecture d'une table, d'un dépôt (`Infrastructure/`), d'un contrôleur ni d'un gabarit d'un autre composant (`CLAUDE.md §3`).

## Tenir ce fichier à jour
Dans la même PR que tout changement d'une déclaration de `Module.php` ou de `module.json` (route, permission, espace, tâche, service, dépendance, effet).
