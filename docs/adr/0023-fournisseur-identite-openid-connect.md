# ADR 0023 — Le portail, fournisseur d'identité OpenID Connect, avec un profil minimal écrit dans le noyau

- **Statut :** proposé (phase 23), à valider avec la PR `phase-23-specification-messagerie`
- **Date :** 21 novembre 2026

## Contexte

Eric veut une **authentification unique** : les membres se connectent à la messagerie (Nextcloud Talk) avec leur compte du portail (SPECIFICATION.md §17.1, `modules/messagerie/SPECIFICATION.md`). Nextcloud accepte un fournisseur OpenID Connect externe avec l'application officielle `user_oidc`. Le portail doit rester installable sur un hébergement mutualisé (PHP seul, pas de processus permanent) et garder peu de dépendances (ADR 0014). Le Nextcloud est partagé avec d'autres communautés.

## Options

1. **Fournisseur externe** (Keycloak, Authentik) que le portail et Nextcloud utiliseraient tous deux. Solide, mais c'est un serveur de plus (Java ou Python), impossible sur un mutualisé, et la gestion des comptes quitterait le portail.
2. **Bibliothèque PHP d'autorisation OAuth 2** et son extension OpenID Connect. Éprouvée pour OAuth 2, mais elle amène une pile de dépendances (requêtes PSR-7, JWT, chiffrement) que le portail n'utilise pas ailleurs, et l'extension OpenID Connect est un projet séparé, au rythme d'entretien incertain.
3. **Profil minimal écrit dans le noyau** : uniquement ce dont une application de l'association a besoin, avec les fonctions cryptographiques de PHP (`openssl`, déjà exigé à l'installation).

## Décision

Option 3, **limitée strictement** à :

- découverte (`/.well-known/openid-configuration`) et clés publiques (JWKS) ;
- flux « code d'autorisation » **avec PKCE obligatoire** (S256), sans flux implicite, sans mot de passe transmis à l'application ;
- jetons d'identité signés **RS256**, durée courte ; point `userinfo` ; aucun jeton de rafraîchissement au départ (l'application garde sa propre session) ;
- déconnexion **back-channel** (jeton de déconnexion signé envoyé à l'application) ;
- clients confidentiels uniquement, secret haché comme un mot de passe, adresses de retour comparées octet par octet.

Tout le reste (inscription dynamique, consentement, flux implicite ou hybride, jetons chiffrés) est **refusé**, pas « non encore fait ».

## Conséquences

- Aucune dépendance nouvelle ; fonctionne sur un mutualisé en HTTPS.
- Code sensible pour la sécurité, écrit par nous : chaque règle des RFC retenues a son test (code réutilisé, PKCE absent ou faux, adresse de retour différente d'un caractère, `nonce`, expiration, signature, `aud`, `iss`) et une recette de bout en bout contre un **vrai Nextcloud avec `user_oidc`** en intégration continue, comme pour WordPress (phase 19). Une revue externe est recommandée avant un usage hors de Léognan en transition.
- Si le besoin grandit (applications tierces, nombreux clients), l'option 2 reste possible : les écrans « Applications connectées » et les données ne changent pas.
