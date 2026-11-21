# Revue de sécurité — version 1.0.0

Revue menée en phase 22, avant publication de la 1.0.0 (noyau + module Stock), contre la liste de `SECURITY.md`. Chaque point indique **comment** il a été vérifié : un test automatisé (rejoué à chaque intégration continue) vaut mieux qu'une relecture ponctuelle.

| § SECURITY.md | Point | Vérification | Résultat |
|---|---|---|---|
| 1 | `password_hash` (algorithme par défaut, rehachage transparent), jeton de session stocké en empreinte, blocage après 10 échecs par identifiant ou par IP, même message et même temps que le compte existe ou non, pas de redirection ouverte | `ConnexionTest` (11 tests) | ✅ |
| 1 | Cookies `HttpOnly`, `SameSite` (Lax pour la session, Strict pour le CSRF), `Secure` en HTTPS ; déconnexion côté serveur (cookie rejoué refusé) | `ConnexionTest::testCookieDeSessionEtDeconnexionCoteServeur` ; en-têtes réels relevés en HTTP local (`Secure` n'est posé qu'en HTTPS) | ✅ |
| 2 | Toute route d'écriture non publique porte une permission | `MatriceAccesTest::testToutesLesRoutesDEcritureNonPubliquesOntUnePermission` (parcourt **toutes** les routes du noyau et des modules) | ✅ |
| 2 | Anonyme → routes publiques seulement ; chaque rôle obtient exactement sa matrice ; un lecteur ne modifie rien | `MatriceAccesTest` (3 autres tests, toutes routes) | ✅ |
| 3 | Requêtes préparées | Recherche des concaténations dans `src/` : seules restent des constantes de classe (`COLONNES`, fragments `WHERE` à paramètres liés) et des entiers bornés (`LIMIT`). La dernière concaténation d'un identifiant (`TiersDepot::remplacerQualites`, entier typé) a été convertie en requête préparée par cohérence. | ✅ |
| 4 | Échappement Twig | Seul `|raw` : `champs_perso_saisie.html.twig`, attributs ARIA construits depuis des constantes et des identifiants `[a-z0-9_]` (commentaire en place). `GabaritsTest` interdit les textes en dur. | ✅ |
| 4 | CSP stricte à nonce, `frame-ancestors 'none'`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, HSTS en HTTPS | En-têtes relevés sur une réponse réelle | ✅ |
| 5 | CSRF sur toute écriture | `CsrfMiddleware` global, sans exemption ; `POST /connexion` sans jeton → 403 | ✅ |
| 6 | Téléversements : `finfo`, ré-encodage (EXIF/GPS supprimés), nom aléatoire, hors racine | `FichiersTest` | ✅ |
| 7 | Pas de traversée de chemin, URL opaques | `/fichiers/../../config.php` → 404 ; `public/` ne contient que `index.php` et `assets/` ; `.env`, `config/`, `var/`, `vendor/` → 404 | ✅ |
| 8 | Aucun secret dans le dépôt | Recherche de motifs (mots de passe, clés privées, jetons) dans le suivi Git : aucun | ✅ |
| 9 | Pas de détail technique affiché à l'utilisateur ; journal en ajout seul | Gestionnaire d'erreurs du noyau (page générique, détail dans le log) ; `JournalTest` | ✅ |
| 10 | Corbeille, anonymisation au lieu de `DELETE` | `CorbeilleVuesTest`, `RgpdTest` | ✅ |
| 11 | Maintenance : corrections journalisées, orphelins jamais supprimés sans confirmation | `MaintenanceTest` (phase 21) | ✅ |
| 12 | Dépendances | `composer audit` : aucune vulnérabilité connue. Aucune dépendance ajoutée en phase 22 (axe-core utilisé seulement pour l'audit, hors dépôt). | ✅ |
| 13 | Vie privée | Consultation publique par liste blanche de colonnes (`CataloguePublicDepot`), aucun cookie sur les réponses publiques (`PublicTest`) | ✅ |
| — | Service worker | Ne met en cache que `/assets/` et la page hors ligne : aucune page authentifiée ni donnée personnelle sur l'appareil (`PwaTest`) | ✅ |

## Limites connues

- Pas de test d'intrusion externe : la revue repose sur les tests automatisés et la relecture. Un audit par un tiers reste souhaitable avant un usage par des associations qui stockent beaucoup de données personnelles.
- La limitation par IP utilise `REMOTE_ADDR` (jamais `X-Forwarded-For`, falsifiable) : derrière un proxy inverse, toutes les tentatives semblent venir du proxy, et seul le blocage par identifiant reste discriminant. Risque accepté, documenté dans `SECURITY.md §1`.
