# MODULE.md — Wiki (`wiki`, préfixe WIK)

**État :** à créer (WIK-02) · **Noyau :** à fixer à WIK-02 (>=1.26 <2 prévu) · **Dépend de :** aucun module · **Effets :** aucun (appels à BookStack réels dans tous les environnements) · **Code prévu :** `src/Modules/Wiki/` · **Tables :** `wiki_*`
Rôle : relier le portail à un wiki **BookStack** : connexion unique des membres par le fournisseur d'identité du portail, réglages et outils d'administration, plus tard, interactions avec un dépôt de pages préparées (`remplissage-auto/`, WIK-04 reportée). Spéc. : `SPECIFICATION.md` (ce dossier, brouillon WIK-01). Origine : idées ID-20 à ID-23 (`IDEES.md`, jalon d'idées 7).

## Exposera au noyau (prévu, à confirmer par la spécification)
- Espace « Wiki » : page `/wiki` qui affiche BookStack dans un cadre, comme Talk (ADR 0028), avec lien de secours et réglage d'ouverture à la place de la page.
- Administration → **Réglages des espaces → Wiki** : adresse de BookStack, jeton d'API, mode d'ouverture, essai de connexion, état de la connexion unique.
- Permissions `wiki.*` : acceder, configurer (noms définitifs à WIK-02).
- Tuile d'accueil ; journal. Pas d'autres outils d'administration pour l'instant.

## Consommera du noyau
Fournisseur d'identité OpenID Connect et **Applications connectées**, dont les profils d'application et la création d'une application proposée par un module (CORE-53, ADR 0049) ; le module déclarera le profil `wiki.bookstack` (SPECIFICATION.md §17.1, ADR 0023), groupes (§17.2), client HTTP, `Chiffreur` pour le secret du jeton d'API, en-têtes de sécurité (cadre : `frame-src`), Policy, JournalWriter.

## Règles propres
- BookStack reste une application séparée : le module ne lit ni n'écrit sa base, il passe par son API REST et par OpenID Connect.
- `modules/wiki/remplissage-auto/` est un dépôt documentaire tiers (restauration du Goupil G3, Léognan en transition) : **ignoré** par le module pour l'instant et **jamais modifié** ; exclu des archives de distribution (`.gitattributes`).
- Aucun secret dans les journaux ni dans le dépôt. Aucune lecture d'une table, d'un dépôt (`Infrastructure/`), d'un contrôleur ni d'un gabarit d'un autre composant (`CLAUDE.md §3`).

## Tenir ce fichier à jour
Dans la même PR que tout changement d'une déclaration de `Module.php` ou de `module.json` (route, permission, espace, tâche, service, dépendance, effet).
