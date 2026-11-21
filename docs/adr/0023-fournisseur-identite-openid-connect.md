# ADR 0023 — Le portail, fournisseur d'identité OpenID Connect : `league/oauth2-server` et une couche OpenID Connect écrite dans le noyau

- **Statut :** proposé (phase 23), à valider avec la PR `phase-23-specification-messagerie` — option choisie par Eric le 21/11/2026
- **Date :** 21 novembre 2026

## Contexte

Eric veut une **authentification unique** : les membres se connectent à la messagerie (Nextcloud Talk) avec leur compte du portail (SPECIFICATION.md §17.1, `modules/messagerie/SPECIFICATION.md`). Nextcloud accepte un fournisseur OpenID Connect externe avec l'application officielle `user_oidc`. Le portail doit rester installable sur un hébergement mutualisé (PHP seul, pas de processus permanent) et garder peu de dépendances (ADR 0014). La spécification prévoit aussi, plus tard, une **API d'écriture authentifiée** (§24), qui demandera des jetons d'accès.

## Options

1. **Fournisseur externe** (Keycloak, Authentik) : un serveur de plus, impossible sur un mutualisé ; la gestion des comptes quitterait le portail.
2. **`league/oauth2-server` et une extension OpenID Connect** (`steverhoades/oauth2-openid-connect-server` ou un dérivé) : très répandue, mais l'extension n'est pas portée par The PHP League, a déjà dû être reprise par d'autres pour suivre les versions, et ne couvre pas la déconnexion back-channel ni une découverte complète.
3. **Profil minimal entièrement écrit dans le noyau**, sans dépendance : exact et léger, mais toute la logique OAuth 2 (code, PKCE, authentification des clients) — la plus sensible — reposerait sur notre seul code, et l'API d'écriture authentifiée serait à écrire elle aussi.
4. **`league/oauth2-server` seule, et une fine couche OpenID Connect écrite dans le noyau.**

## Décision

Option 4.

- **`league/oauth2-server`** fournit le cœur OAuth 2 : flux « code d'autorisation », **PKCE obligatoire** (S256), authentification des clients confidentiels, durée de vie et usage unique des codes. Le flux implicite, le flux « mot de passe » et l'enregistrement dynamique ne sont **pas enregistrés** ; aucun jeton de rafraîchissement au départ.
- **Le noyau écrit** la couche OpenID Connect : jeton d'identité RS256 (`iss`, `sub` opaque par application, `aud`, `nonce`, `iat`, `exp`), découverte (`/.well-known/openid-configuration`), clés publiques (JWKS), `userinfo`, **déconnexion back-channel**. Le jeton est signé avec la bibliothèque JWT déjà requise par `league/oauth2-server` : pas de dépendance JWT supplémentaire.
- **Passerelle** entre `Requete`/`Reponse` du portail et les messages PSR-7 attendus par la bibliothèque, limitée aux routes OAuth.
- Stockage des clients, codes et jetons dans des tables du noyau (dépôts implémentant les interfaces de la bibliothèque) ; secrets des clients hachés ; adresses de retour comparées à l'identique.

## Conséquences

- **Dépendances ajoutées** en phase 24 : `league/oauth2-server` et ce qu'elle requiert (bibliothèque JWT, interfaces et implémentation PSR-7, composant de chiffrement). La liste exacte, leurs licences et leur poids dans l'archive sont justifiés dans la PR de la phase 24 ; `composer audit` les surveille.
- La partie la plus risquée bénéficie des relectures et correctifs d'un projet largement utilisé ; notre code se limite à la couche OpenID Connect, testée règle par règle (signature, `iss`, `aud`, `nonce`, expiration, `sub` différent par application, jeton de déconnexion).
- **Recette de bout en bout** contre un vrai Nextcloud avec `user_oidc` en intégration continue, comme pour WordPress (phase 19). Une revue externe reste recommandée avant un usage hors de Léognan en transition.
- L'**API d'écriture authentifiée** pourra réutiliser le même serveur (jetons d'accès, portées, rafraîchissement) sans nouvelle architecture.
