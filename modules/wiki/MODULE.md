# MODULE.md — Wiki (`wiki`, préfixe WIK)

**Version :** 1.1.0 · **Noyau :** >=1.28 <2 · **Dépend de :** aucun module · **Effets :** aucun (appels à BookStack réels dans tous les environnements) · **Code :** `src/Modules/Wiki/` · **Tables :** aucune (réglages dans `parametres`)
Rôle : relier le portail à un wiki **BookStack** affiché dans le portail, avec connexion des membres par leur compte du portail (WIK-03) ; plus tard, interactions avec un dépôt de pages préparées (`remplissage-auto/`, WIK-04 reportée). Spéc. : `SPECIFICATION.md` (ce dossier). Origine : idées ID-20 à ID-23 (`IDEES.md`, jalon d'idées 7).

## Expose au noyau (`Module.php`)
- Espace « Wiki » : page `/wiki` (`wiki.ouvrir`) qui affiche BookStack dans un cadre, comme Talk (ADR 0028), avec lien de secours ; ou redirection vers BookStack si l'affichage « à la place de la page » est choisi.
- Administration → **Wiki** (`/admin/wiki`, `wiki.reglages`) : adresse de BookStack, jeton d'API (secret chiffré), mode d'affichage, essai de connexion (`POST /admin/wiki/essai`), ligne `ALLOWED_IFRAME_HOSTS` à recopier.
- Permissions `wiki.*` : acceder (Contributeur et au-delà), configurer (Administrateur).
- Profil d'application connectée `wiki.bookstack` (`profilsApplications()`, ADR 0049) : retour `/oidc/callback`, portées `openid profile email groups`, groupes en liste de noms, pas de déconnexion back-channel, bloc `.env` BookStack (OIDC, `AUTH_AUTO_INITIATE`, groupes, `ALLOWED_IFRAME_HOSTS`). Réglages › **Créer la connexion unique** mène à l'écran du noyau `/admin/applications/proposee` ; état de l'application dans les réglages.
- Tuile d'accueil `wiki.resume`, action rapide « Ouvrir le wiki ». Pas d'autres outils d'administration pour l'instant.

## Consomme du noyau
`ParametreDepot` (réglages `wiki.adresse`, `wiki.jeton_id`, `wiki.jeton_secret`, `wiki.affichage`, journalisés, secret masqué), `Chiffreur` (usage `wiki.jeton`), `ClientHttpInterface`, `Emetteur` et `ReglesApplication` (validation de l'adresse), en-tête `SecurityHeadersMiddleware::CADRE` (`frame-src`), Policy ; profils d'application connectée et création proposée (CORE-53, ADR 0049), `ApplicationDepot` (lecture de l'application au profil `wiki.bookstack`), `GroupesTransmis` (exemple de nom de groupe).

## Règles propres
- BookStack reste une application séparée : le module ne lit ni n'écrit sa base, il passe par son API REST (en-tête `Authorization: Token <id>:<secret>`).
- `modules/wiki/remplissage-auto/` est un dépôt documentaire tiers (restauration du Goupil G3, Léognan en transition) : **ignoré** par le module pour l'instant et **jamais modifié** ; exclu des archives de distribution (`.gitattributes`).
- Aucun secret dans les journaux, les pages ni le dépôt. Aucune lecture d'une table, d'un dépôt (`Infrastructure/`), d'un contrôleur ni d'un gabarit d'un autre composant (`CLAUDE.md §3`).

## Tenir ce fichier à jour
Dans la même PR que tout changement d'une déclaration de `Module.php` ou de `module.json` (route, permission, espace, tâche, service, dépendance, effet).
