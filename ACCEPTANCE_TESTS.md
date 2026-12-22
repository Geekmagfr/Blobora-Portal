# ACCEPTANCE_TESTS.md — Critères d'acceptation

**Projet :** Blobora · **Version :** 1.0 — 15 novembre 2026

Chaque tâche (`CORE-43`, `STK-11`…, voir `CLAUDE.md §2.1`) est acceptée quand **tous** ses critères sont vérifiés. Les critères des tâches actives sont rédigés dans `CURRENT_SPRINT.md`, puis recopiés ici sous un titre « IDENTIFIANT — intitulé » quand la tâche passe ☑. Les sections antérieures au 05/12/2026 gardent leur numéro de phase, complété de l'identifiant (`docs/historique/CORRESPONDANCE_PHASES.md`). Chaque critère indique **comment** il se vérifie : `AUTO` (test automatisé dans `tests/`, exécuté par `composer test` et la CI), `LOCAL` (vérification manuelle par Eric sur une instance locale ; depuis le 12/12/2026, plus aucun test sur le VPS — les critères antérieurs gardent `VPS`), `DOC` (relecture de la documentation). Un critère `AUTO` non couvert par un test nommé dans la pull request n'est pas considéré comme rempli.

Convention des scénarios : *Étant donné* (état de départ) — *Quand* (action) — *Alors* (résultat observable).

## CLD-02 — Module Auto Cloud et première maquette · ☑

- [x] La page `/cloud` est privée et refuse côté serveur les rôles sans `cloud.acceder` (AUTO).
- [x] Hello World s'affiche dans Portal ; le Mode Autoradio s'ouvre en plein écran et son bouton revient au portail (AUTO / revue navigateur locale le 11/12/2026).
- [x] L'icône SVG, les traductions françaises, le manifeste et l'aide en ligne respectent les contrats Portal (AUTO).
- [x] Aucune donnée véhicule, API, stockage ou connexion Cloud indépendante n'est ajoutée (DOC).
- [x] `composer test`, `composer analyse`, `composer cs` et `bin/console modules:verifier` sont verts en CI sur la révision finale.

Contrôles ciblés rapportés dans la PR : 26 tests / 257 assertions avant intégration de CORE-44 ; `composer validate --strict`, `composer cs`, `composer analyse`, `bin/console modules:verifier` et `composer audit` réussis. CI finale : [PR #139](https://github.com/Geekmagfr/Blobora-Portal/pull/139), tests/analyse PHP 8.2 et 8.4, qualification des changements, contrôles documentaires, stack locale et recette OIDC réussis ; validation syntaxique des workflows ignorée car non applicable. Revue visuelle Safari sur Portal local : page, Mode Autoradio et retour vérifiés le 11/12/2026. Aucune validation sur autoradio réel.

Les critères des phases 1 à 7 (jalon 1) sont détaillés. Ceux des jalons suivants sont résumés et seront détaillés au début de chaque jalon, avant la première phase concernée.

---

## CLD-03 — UI commune dans le Mode Autoradio · ☑

- [x] Le Mode Autoradio reprend les classes/styles communs LCH-03 et conserve une interface tactile/clavier (AUTO / revue navigateur).
- [x] Ouverture plein écran à la demande, bouton Retour Portal et repli utilisable si le navigateur refuse le plein écran (AUTO).
- [x] Vitesse, carburant et ouvrants restent indisponibles ; aucun accès direct à une API ou donnée véhicule (AUTO / DOC).
- [x] Styles chargés depuis une feuille de même origine ; scripts/styles inline conservent leur nonce CSP (AUTO).
- [x] CI Portal verte sur la PR #144 ; revue Safari locale du 11/12/2026 : zone Cloud et retour souris/clavier vérifiés (VPS/local). Aucun essai tactile sur téléphone ni autoradio réel n'est revendiqué.

PR #144 fusionnée : [CLD-03 — UI commune dans le Mode Autoradio](https://github.com/Geekmagfr/Blobora-Portal/pull/144), commit `a845c0f`.

## CLD-04 — Simulateur en ligne multi-appareils · ☑

- [x] Deux navigateurs connectés au même compte créent, lisent et modifient une session commune ; le second reçoit la révision actualisée (AUTO : `testSessionPartageeEntreDeuxAppareilsEtCommandesIdempotentes`).
- [x] L'état initial est marqué `SIMULATED`, les commandes restent dans les bornes, le snapshot initial et les réponses sont `private, no-store` (AUTO).
- [x] L'expiration inactive est de 15 minutes, une session expirée est masquée en 404 et l'expiration est plafonnée à quatre heures depuis la création (AUTO : `testSessionExpireEtLimiteLesCommandes`).
- [x] CSRF, droits, confidentialité entre comptes, format strict des commandes, corps de plus de 4096 octets (413) et cadence supérieure à 10 commandes/s (429) sont vérifiés (AUTO).
- [x] Révision obsolète (409), rejeu idempotent du même UUID et lecture conditionnelle sans changement (204) sont vérifiés (AUTO).
- [x] Le client suspend son polling quand l'onglet est masqué, reprend à son retour avec temporisation plafonnée à 8 s, et réutilise le même UUID après échec réseau ambigu (DOC : revue de `public/assets/js/cloud/simulateur.js`; aucun essai sur autoradio réel).
- [x] Aucune valeur ni commande ne rejoint le Data Hub ou un véhicule : le service Cloud persiste seulement l'état synthétique (AUTO / DOC).
- [x] Aide, spécification Cloud, manifeste, version, changelog, roadmap et critères reflètent l'implémentation (DOC).

CI de la PR #147 : tests et analyse PHP 8.2/8.4, PHP-CS-Fixer, PHPStan, `bin/console modules:verifier`, contrôles de stack, documentation, syntaxe WordPress et recette Nextcloud réussis. PR fusionnée : [CLD-04 — Simulateur Cloud multi-appareils](https://github.com/Geekmagfr/Blobora-Portal/pull/147), commit `8bf01bb`. Les cas limites ajoutés au test d'intégration sont suivis dans la PR de clôture liée.

## Jalon 1 — Le portail et le stock existent

### CORE-01 (phase 1) — Socle technique (`phase-01-socle`)

| # | Critère | Vérif. |
|---|---|---|
| 1.1 | `docker compose up -d` démarre `app` (PHP 8.4 + Apache), `db` (MariaDB) et `mail` (Mailpit) ; `http://localhost:8080/` répond 200 avec une page « Blobora » | VPS/local |
| 1.2 | `composer install` réussit sans avertissement de sécurité (`composer audit` propre) | AUTO (CI) |
| 1.3 | Arborescence conforme à `ARCHITECTURE.md §4` : `public/index.php` unique point d'entrée ; `src/Core/`, `src/Modules/`, `migrations/core/`, `templates/core/`, `translations/`, `tests/`, `var/` présents | DOC |
| 1.4 | Toute requête vers un chemin hors `public/` (ex. `/src/Core/Kernel/Kernel.php`, `/var/config.php`, `/.git/config`) renvoie 403 ou 404 | AUTO + VPS |
| 1.5 | Une requête vers une route inconnue renvoie une page 404 au gabarit du portail ; une exception non gérée renvoie une page 500 **sans trace** en production et avec trace en mode développement (`APP_ENV`) | AUTO |
| 1.6 | Le routeur gère GET/POST/PUT/PATCH/DELETE, les paramètres nommés (`/objets/{code}`) et les groupes de routes avec middlewares | AUTO |
| 1.7 | La configuration est lue depuis `var/config.php` ; en son absence (hors installation), l'application affiche « portail non installé » et aucune autre route n'est servie | AUTO |
| 1.8 | `bin/console migrate` crée la table `migrations (composant, version, …)` puis applique `migrations/core/*.sql` dans l'ordre ; relancé, il n'applique rien et le dit | AUTO |
| 1.9 | Une migration en échec laisse la base dans l'état précédent (transaction) ou, si le DDL n'est pas transactionnel, est signalée comme partiellement appliquée avec instruction de reprise | AUTO |
| 1.10 | `ModuleRegistry` découvre les classes `src/Modules/*/Module.php`, lit `parametres.modules_actifs` (ou la liste par défaut si la table n'existe pas encore) et n'enregistre que les routes des modules actifs ; un module factice de test (`tests/Fixtures/ModuleTest`) sert à le prouver | AUTO |
| 1.11 | Les en-têtes de sécurité sont présents sur toute réponse HTML : `Content-Security-Policy`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `X-Frame-Options: DENY` | AUTO |
| 1.12 | Les logs techniques vont dans `var/logs/app-AAAA-MM-JJ.log` avec niveau, horodatage, identifiant de requête ; aucun secret (test : une exception contenant le mot de passe SQL est journalisée masquée) | AUTO |
| 1.13 | `deploy.sh` : refuse de s'exécuter avec des modifications locales non commitées ; sinon exécute `git pull`, `composer install --no-dev --optimize-autoloader`, `bin/console migrate` (si installé), vidage du cache, droits sur `var/` ; code de retour non nul au premier échec | VPS |
| 1.14 | GitHub Actions : sur chaque push et PR, `composer test`, `composer analyse` (PHPStan niveau 6) et `composer cs` (PHP-CS-Fixer en mode vérification) s'exécutent sur PHP 8.4 avec un service MariaDB ; le badge est vert sur la branche | AUTO (CI) |
| 1.15 | `README.md` indique les commandes de développement ; `CHANGELOG.md` mentionne la phase 1 | DOC |

### CORE-02 (phase 2) — Installation et mise à jour (`phase-02-installation`)

| # | Critère | Vérif. |
|---|---|---|
| 2.1 | Sans `var/installed.lock`, toute URL redirige vers `/install` | AUTO |
| 2.2 | Étape prérequis : affiche PHP, extensions (`pdo_mysql`, `mbstring`, `fileinfo`, `json`, `intl`, `gd`/`imagick`, `openssl`), droits sur `var/`, `mod_rewrite`, HTTPS, et le test « `var/` inaccessible depuis le web » ; un prérequis bloquant empêche de continuer, un avertissement non | AUTO + VPS |
| 2.3 | « Tester la connexion » avec des identifiants faux affiche un message compréhensible sans détail technique ; avec les bons, « Connexion réussie » | AUTO |
| 2.4 | Mot de passe administrateur < 12 caractères ou confirmation différente → refus avec message ; stocké haché (`password_verify` passe, la colonne ne contient pas le clair) | AUTO |
| 2.5 | L'exécution affiche les étapes dans l'ordre d'`INSTALLATION.md §6` et les coche ; en cas d'échec à l'étape N, les étapes 1..N-1 ne sont pas rejouées à la reprise | AUTO |
| 2.6 | À la fin : `var/config.php` existe en `0640` (jamais lisible par « les autres »), `var/installed.lock` existe, l'administrateur peut se connecter (phase 3) ou, avant la phase 3, est présent en base avec le rôle `admin` | AUTO + VPS |
| 2.7 | Avec `installed.lock` présent, `/install` renvoie 404 et les routes d'installation ne figurent pas dans la table de routage | AUTO |
| 2.8 | Mise à jour : si une migration de `migrations/core/` ou d'un module actif n'est pas appliquée, toute requête (sauf `/sante`) renvoie une page « maintenance » (503, `Retry-After`) ; `./deploy.sh` ou `bin/console migrate` applique les migrations ; ensuite le portail fonctionne et une ligne de journal technique est écrite. *L'écran web `/mise-a-jour` réservé à l'administrateur est déplacé en phase 3 (critère 3.12), faute d'authentification avant celle-ci.* | AUTO + VPS |
| 2.11 | Si `installed.lock` a disparu, l'assistant refuse une base contenant déjà un administrateur (pas de prise de contrôle par réinstallation) | AUTO |
| 2.12 | Les formulaires de l'assistant sont refusés (400) sans jeton anti-CSRF valide | AUTO |
| 2.9 | Installation complète sur le VPS, depuis un navigateur, sans ligne de commande après `deploy.sh`, en moins de 10 minutes | VPS |
| 2.10 | `bin/console install --admin <nom> [--demo]` réalise la même installation en ligne de commande (développement, CI) | AUTO |

### CORE-03 (phase 3) — Authentification, rôles, comptes (`phase-03-authentification`)

| # | Critère | Vérif. |
|---|---|---|
| 3.1 | Connexion avec identifiant + mot de passe valides → session ouverte, identifiant de session régénéré, redirection vers le tableau de bord | AUTO |
| 3.2 | Identifiant inconnu et mot de passe faux produisent **le même message** et le même temps de réponse à 50 ms près | AUTO |
| 3.3 | 10 échecs en 15 min sur un compte ou une IP → blocage temporaire avec message ; une réussite ne réinitialise pas le compteur d'une autre IP | AUTO |
| 3.4 | Cookie de session : `HttpOnly`, `SameSite=Lax`, `Secure` si HTTPS ; déconnexion détruit la session côté serveur (le cookie rejoué est refusé) | AUTO |
| 3.5 | Durée de session réglable par l'administrateur : illimitée (défaut, la session survit à 400 jours d'inactivité), 12 h, 7 jours, 30 jours ; une requête après expiration redirige vers la connexion et la session est fermée en base | AUTO |
| 3.6 | Toute requête modifiante sans jeton CSRF valide (formulaire et htmx) → 403 ; aucune route modifiante n'accepte GET | AUTO |
| 3.7 | Test transversal **« matrice »** : pour chaque route enregistrée (noyau + modules actifs), un anonyme reçoit 401/redirection connexion, un lecteur reçoit 403 sur toute route d'écriture, et chaque rôle reçoit exactement ce que la matrice rôle → permissions autorise ; le test échoue si une route n'est pas couverte par la matrice | AUTO |
| 3.8 | Administration des comptes : créer (identifiant unique, rôle), modifier le rôle, désactiver (connexion refusée, sessions existantes invalidées), attribuer un mot de passe provisoire (sessions fermées ; changement imposé à la connexion suivante, toute autre page y renvoie), déconnecter tous les appareils d'un compte, verrouillage optimiste de la fiche (409 sans écrasement), anonymiser (confirmation par saisie de « ANONYMISER » (identifiant et e-mail remplacés, `anonymise_le` renseigné, aucune ligne de `journal` supprimée ni modifiée) | AUTO |
| 3.9 | Un administrateur ne peut ni se désactiver ni se rétrograder s'il est le dernier administrateur actif | AUTO |
| 3.10 | Gabarit du portail : barre de navigation avec les entrées de menu déclarées par les modules actifs, menu utilisateur (nom, rôle, déconnexion), rendu utilisable à 360 px de large | VPS |
| 3.11 | Toutes les chaînes affichées proviennent de `translations/fr/*.php` (test : aucune chaîne française en dur dans `templates/` hors fixtures) | AUTO |
| 3.12 | Écran `/mise-a-jour` (venu de la phase 2) : pendant la maintenance, il reste accessible ; il affiche le nombre de mises à jour en attente et un rappel de sauvegarde ; il exige l'identifiant et le mot de passe d'un administrateur actif (réauthentification, indépendante des sessions dont les tables peuvent être en cours de création) ; le détail des migrations n'est montré qu'après authentification ; jeton anti-CSRF exigé ; toute autre page affiche « maintenance » | AUTO + VPS |

### CORE-04 (phase 4) — Journal, fichiers, paramètres, tâches (`phase-04-journal-fichiers-parametres`)

| # | Critère | Vérif. |
|---|---|---|
| 4.1 | `JournalWriter::ecrire()` insère une ligne complète (`le`, `utilisateur_id`, `entite_type`, `entite_id`, `entite_code`, `type_evenement`, `champ`, `ancienne_valeur`, `nouvelle_valeur`, `commentaire`, `contexte`) ; appelé dans une transaction annulée, la ligne n'existe pas ; appelé hors transaction, il lève une exception. Pas de copie du nom de l'auteur ; valeurs des données personnelles non conservées (ADR 0016) | AUTO |
| 4.2 | Aucun code de l'application n'émet `UPDATE` ou `DELETE` sur `journal` (test statique par grep sur `src/` + test d'intégration avec un utilisateur SQL privé de ces droits) | AUTO |
| 4.3 | Historique d'une entité : `/journal/{entite_type}/{entite_id}` affiche les événements du plus récent au plus ancien, lisibles (« Sophie — Modification état : Bon état → À réparer ») | AUTO + VPS |
| 4.4 | Journal d'administration : filtres utilisateur, type, période, entité ; pagination ; réservé à `core.journal.consulter` | AUTO |
| 4.5 | Upload d'une image : type réel vérifié par `finfo` (un `.jpg` contenant du PHP est refusé), ré-encodée, redimensionnée à 1600 px max, miniature 320 px, **aucune métadonnée EXIF** dans le résultat (test avec une photo contenant des coordonnées GPS), nom UUID, stockée sous `var/uploads/AAAA/MM/` | AUTO |
| 4.6 | `/media/{uuid}` sert le fichier avec le bon `Content-Type` et un cache long ; un fichier d'une entité non accessible à l'utilisateur renvoie 403 (politique fournie par l'entité propriétaire ; par défaut : connecté uniquement) | AUTO |
| 4.7 | Une image dépassant la taille maximale configurée ou d'un type hors liste blanche est refusée avec un message clair | AUTO |
| 4.8 | `fichiers.nb_references` est incrémenté/décrémenté par `FichierService` ; la suppression physique est refusée si `nb_references > 0` | AUTO |
| 4.9 | Table `parametres` : lecture avec cache, écriture journalisée (`entite_type = parametre`), écran *Paramètres* réservé à l'administrateur ; les secrets ne sont jamais stockés dans `parametres` | AUTO |
| 4.10 | `/cron/{jeton}` : jeton faux → 404 ; jeton bon → exécute les tâches dues, trace dans `taches_executions`, verrou empêchant deux exécutions simultanées ; mode paresseux déclenché à la connexion d'un gestionnaire si > 24 h | AUTO |
| 4.11 | Le jeton de cron s'affiche une seule fois à sa génération et n'apparaît ni dans les logs ni dans le journal | AUTO |

### STK-01 (phase 5) — Module Stock : référentiels (`phase-05-stock-referentiels`)

| # | Critère | Vérif. |
|---|---|---|
| 5.1 | `src/Modules/Stock/Module.php` déclare identifiant `stock`, version, permissions `stock.*`, matrice rôle → permissions, routes, entrées de menu, migrations `src/Modules/Stock/migrations/` (depuis la 1.18, ADR 0041) ; désactiver le module dans `parametres.modules_actifs` fait disparaître menu et routes sans erreur | AUTO |
| 5.2 | Migrations `stock/0001_initial` (familles, categories, lieux) et `stock/0002_valeurs_par_defaut` appliquées par `bin/console migrate` et par l'écran de mise à jour ; `DATABASE.md` à jour | AUTO + DOC |
| 5.3 | Listes de valeurs du noyau (`listes`, `listes_valeurs`) créées avec les codes qualifiés `stock.etat`, `stock.destination`, `stock.type_intervention`, `stock.mode_entree`, `stock.type_sortie`, `stock.priorite`, `stock.type_lieu`, `stock.categorie_article`, `stock.unite`, `core.qualite_tiers`, et les valeurs par défaut de `SPECIFICATION.md §6, §7.2, §8, §12.1` | AUTO |
| 5.4 | Un gestionnaire peut ajouter, renommer, réordonner, désactiver une valeur ; une valeur `systeme` ne peut être désactivée ni supprimée ; une valeur utilisée ne peut être supprimée, seulement désactivée ou fusionnée (la fusion remplace les références et est journalisée) | AUTO |
| 5.5 | Un bénévole voit les listes dans les formulaires mais reçoit 403 sur toute route d'administration des listes | AUTO (matrice) |
| 5.6 | Familles : `velo` (préfixe `VELO`) et `accessoire` (préfixe `ACC`) créées avec `prochain_numero = 1` ; catégories par défaut de `SPECIFICATION.md §4.1` ; lieux : aucun par défaut, écran de création avec type et tiers rattaché optionnel (choix du tiers depuis la phase 8) | AUTO + VPS |

### STK-02 (phase 6) — Objets (`phase-06-objets`)

| # | Critère | Vérif. |
|---|---|---|
| 6.1 | Création d'un objet : famille, catégorie, désignation, état, destination, lieu, date d'entrée (défaut aujourd'hui), mode d'entrée obligatoires ; le code `VELO-000001` est attribué sous verrou (test : 20 créations concurrentes → 20 codes distincts et consécutifs) ; une ligne de journal `creation` et un `mouvements_objets` de type `entree` sont écrits dans la même transaction | AUTO |
| 6.2 | `/objets/VELO-000001` s'ouvre en **mode consultation** : aucun champ de formulaire dans le HTML, bouton « Modifier » présent pour un bénévole, absent pour un lecteur | AUTO |
| 6.3 | « Modifier » → mode édition : champs éditables, boutons « Enregistrer » et « Annuler » ; « Annuler » revient en consultation sans requête d'écriture ; « Enregistrer » valide, écrit, journalise chaque champ modifié avec ancienne et nouvelle valeur, revient en consultation avec message de confirmation | AUTO + VPS |
| 6.4 | Erreur de validation (ex. date d'entrée future, catégorie d'une autre famille) → la fiche reste en édition, le champ fautif est signalé, rien n'est écrit | AUTO |
| 6.5 | Verrouillage optimiste : deux formulaires ouverts sur la même fiche, le second enregistrement reçoit 409 avec message et lien pour recharger ; aucune donnée du premier n'est écrasée | AUTO |
| 6.6 | Action **Déplacer** : formulaire court (nouveau lieu, commentaire) ; met à jour `lieu_id`, crée `mouvements_objets` (`changement_lieu`, lieu avant/après) et la ligne de journal ; le même lieu est refusé | AUTO |
| 6.7 | Photos : ajout depuis la fiche (dont capture caméra sur mobile via `capture`), définition de la photo principale, réordonnancement, suppression (décrémente `nb_references`) ; les critères 4.5 à 4.8 s'appliquent | AUTO + VPS |
| 6.8 | Historique de la fiche : onglet listant les événements de `journal` de l'objet, dont l'entrée initiale et les déplacements | VPS |
| 6.9 | Recherche globale : trouve par code (exact et partiel), désignation, marque, modèle, numéro de série, numéro de marquage, commentaire ; insensible à la casse et aux accents ; résultats paginés par 50 | AUTO |
| 6.10 | Filtres combinables : famille, catégorie, état, destination, lieu, période d'entrée ; l'URL reflète les filtres (partageable) ; les compteurs correspondent | AUTO |
| 6.11 | `disponibilite_cache` vaut `disponible` à la création et le reste tant qu'aucun événement d'une phase ultérieure n'existe ; le calculateur est en place avec ses tests unitaires pour les cas déjà possibles (création, corbeille non encore exposée) | AUTO |
| 6.12 | Liste mobile : à 360 px, chaque ligne montre miniature, code, désignation, état, lieu, et un accès aux actions ; aucun défilement horizontal | VPS |
| 6.13 | Une famille ajoutée en base (ex. `trottinette`, préfixe `TROT`) est immédiatement utilisable à la création sans modification de code | AUTO |

### CORE-05 (phase 7) — Export et tableau de bord (`phase-07-export-tableau-de-bord`)

| # | Critère | Vérif. |
|---|---|---|
| 7.1 | Export CSV de la liste d'objets courante (filtres appliqués) : UTF-8 avec BOM, séparateur `;` par défaut (configurable), en-têtes en français, dates ISO, une ligne par objet, toutes les colonnes du noyau ; s'ouvre dans LibreOffice sans assistant | AUTO + VPS |
| 7.2 | Permission `stock.objet.exporter` accordée au bénévole ; export des tiers (phase 8) réservé au gestionnaire | AUTO (matrice) |
| 7.3 | Tableau de bord : le noyau affiche les widgets déclarés par les modules actifs ; le module Stock déclare « vélos par disponibilité », « accessoires », « dernières entrées », « derniers déplacements » ; un module désactivé n'affiche rien | AUTO |
| 7.4 | Page « À propos » : nom, version du portail, version de chaque module actif, association, créateur, licence, lien vers `CHANGELOG.md` | VPS |
| 7.5 | Temps de réponse de la liste d'objets < 500 ms avec 5 000 objets de test et un filtre (jeu généré par `bin/console stock:fixtures-objets 5000` — les commandes d'un module portent son préfixe —, non `is_demo`) | AUTO |
| 7.6 | Tag `v0.1.0` posé après fusion ; GitHub Actions produit l'archive `blobora-0.1.0.zip` contenant `vendor/` et sans `tests/`, `.git`, ni données de `var/` (seule sa protection `var/.htaccess` est livrée) | AUTO (CI) |

---

## Jalon 2 — L'atelier travaille (résumé ; détail au début du jalon)

### CORE-06 (phase 8) — Tiers (`phase-08-tiers`)

| # | Critère | Vérif. |
|---|---|---|
| 8.1 | Validation : type, nom (150 car.), e-mail et téléphone vérifiés ; prénom ignoré pour une organisation ; case d'information **obligatoire pour une personne**, facultative pour une organisation, date enregistrée | AUTO |
| 8.2 | Création par un bénévole ; doublon (même nom et prénom, ou même e-mail) signalé avec lien vers la fiche existante, création possible après confirmation | AUTO |
| 8.3 | Modification avec verrouillage optimiste (409) ; le journal note les champs changés sans valeur personnelle et identifie le tiers par `T-id` | AUTO |
| 8.4 | Qualités multiples ; recherche (nom, prénom, e-mail, téléphone), filtres type et qualité, pagination par 50 ; fusion d'une qualité sans doublon | AUTO |
| 8.5 | Fiche : lieux chez ce tiers et objets dont il est la provenance (liens fournis par le module Stock) ; provenance choisie sur la fiche objet, tiers choisi sur la fiche lieu | AUTO |
| 8.6 | Lien compte ↔ tiers par l'administrateur ; un compte n'est lié qu'à un tiers | AUTO |
| 8.7 | Anonymisation (gestionnaire, mot ANONYMISER) : nom « Tiers anonymisé #id », autres champs vidés, lien au compte retiré, références conservées, fiche non modifiable, absent de la liste et des choix sauf filtre | AUTO |
| 8.8 | Export CSV des tiers filtrés réservé au gestionnaire et journalisé ; lecteur : 403 sur toutes les routes tiers | AUTO |
| 8.9 | Formulaire tiers lisible et utilisable à 360 px | VPS |

### STK-03 (phase 9) — Objets confiés (`phase-09-objets-confies`)

| # | Critère | Vérif. |
|---|---|---|
| 9.1 | Dépôt : mode « Confié par son propriétaire » proposé à la création, propriétaire obligatoire (message + CHECK en base), tiers anonymisé refusé ; mouvement `depot_confie` avec le propriétaire ; mode figé en correction | AUTO |
| 9.2 | Cycle déposé → en cours → à récupérer → rendu par actions manuelles (décision du 20/11/2026), transitions interdites refusées (409), disponibilité recalculée à chaque étape ; les interventions (phase 11) prendront le relais | AUTO |
| 9.3 | Restitution : mouvement `retour_proprietaire` (type de sortie « Rendu au propriétaire »), disponibilité `sorti`, plus de déplacement ; « Nouveau dépôt » sur la même fiche avec lieu obligatoire | AUTO |
| 9.4 | Don : proposé par un bénévole, accepté ou refusé par un gestionnaire ; à l'acceptation, détention association, provenance = ancien propriétaire, mode « Don » daté du jour, historique conservé | AUTO |
| 9.5 | Droits : lecteur 403 sur toutes les actions ; bénévole 403 sur accepter/refuser le don ; conflit de version 409 | AUTO |
| 9.6 | Journal : étapes en libellés lisibles, propriétaire noté `T-id`, aucun nom de tiers | AUTO |
| 9.7 | Un objet confié est refusé au prêt (phase 10) et à la vente (phase 13) : garanti par la priorité « confié » du calculateur, testé avec ces phases | AUTO (phases 10, 13) |
| 9.8 | Fiche d'un objet confié lisible à 360 px : propriétaire, avancement, actions | VPS |

### STK-04 (phase 10) — Prêts (`phase-10-prets`)

| # | Critère | Vérif. |
|---|---|---|
| 10.1 | Règles : début pas dans le passé, retour ≥ début, caution (montant, forme obligatoire si montant), codes d'objets nettoyés, prolongation, dégradation par rang d'état | AUTO |
| 10.2 | Prêt multi-lignes en une opération ; état au départ noté ; disponibilité « Prêté » ; journal du prêt et de chaque objet, emprunteur noté `T-id` | AUTO |
| 10.3 | Second prêt du même objet refusé (message) ; la base refuse une seconde ligne active ; **concurrence** : une transaction concurrente non validée fait attendre puis refuser (409) le second prêt, sans rien écrire | AUTO |
| 10.4 | Réservation (début futur) : disponibilité « Réservé », action « Remettre » (état au départ, début ramené au jour), annulation d'une réservation seulement ; conflit de version 409 | AUTO |
| 10.5 | Retour partiel puis total (clos) ; l'état de l'objet suit le retour ; retour dégradé signalé (avis + journal) ; ligne déjà revenue refusée | AUTO |
| 10.6 | Prolongation journalisée (ancienne → nouvelle date) ; caution « à rendre » puis rendue | AUTO |
| 10.7 | Emprunteur créé sur place avec case d'information obligatoire, doublon signalé ; objets refusés expliqués (confié, famille non prêtable, code inconnu) | AUTO |
| 10.8 | Retards : filtre, alerte sur la fiche, widget « Prêts » du tableau de bord, pastille sur la fiche objet | AUTO |
| 10.9 | Lecteur : 403 sur toutes les routes de prêt, ni nom d'emprunteur ni widget ; voit seulement « Prêté » | AUTO |
| 10.10 | Formulaire de prêt et fiche de prêt utilisables à 360 px | VPS |
| 10.11 | Retour dégradé → proposition de créer une intervention | AUTO (phase 11) |

### STK-05 (phase 11) — Interventions (`phase-11-interventions`)

| # | Critère | Vérif. |
|---|---|---|
| 11.1 | Règles : type, priorité, description obligatoires ; date prévue ; temps passé en minutes ou heures (99 h au plus) ; retard | AUTO |
| 11.2 | « Signaler un problème » depuis la fiche objet, bloquante par défaut ; bloquante → « En intervention », prêt refusé ; non bloquante → disponible ; journal de l'intervention et de l'objet | AUTO |
| 11.3 | Vue Atelier : tri par priorité puis date prévue, filtres statut / lieu / type, compteurs par priorité ; « Je m'en occupe » depuis la vue (on y reste) | AUTO |
| 11.4 | Correction (journal champ par champ, 409 si conflit) ; clôture avec temps passé, commentaire et état après appliqué à l'objet ; annulation avec motif | AUTO |
| 11.5 | Objet confié : ouverture → « en cours », clôture de la dernière → « à récupérer », propriétaire demandeur, interventions sur la fiche du tiers ; objet rendu : plus d'intervention | AUTO |
| 11.6 | Retour de prêt dégradé : bouton « Créer l'intervention », formulaire prérempli, intervention rattachée à la ligne (une seule fois) | AUTO |
| 11.7 | Lecteur : vue Atelier et fiches en lecture, aucune action (403) ; widget « Atelier » du tableau de bord | AUTO |
| 11.8 | Vue Atelier utilisable sur tablette (1024 px) et téléphone (360 px) | VPS |

### STK-06 (phase 12) — Articles (`phase-12-articles`)

| # | Critère | Vérif. |
|---|---|---|
| 12.1 | Règles : quantités décimales (2 chiffres) sans erreur d'arrondi, fiche (désignation, catégorie, unité, état, seuil, prix), code `ART-000001`, seuil « à recommander » | AUTO |
| 12.2 | Création avec stock de départ ; entrée (fournisseur, prix), sortie (motif de sortie), transfert (décimal), ajustement (quantité comptée, motif obligatoire, écart journalisé) | AUTO |
| 12.3 | `quantite >= 0` : sortie ou consommation au-delà du stock refusée sans rien écrire ; la base refuse une quantité négative | AUTO |
| 12.4 | Quantités recalculables : `stock:recalculer-quantites` sans écart ; écart signalé puis corrigé avec `--corriger` et journalisé | AUTO |
| 12.5 | Pièce utilisée sur une intervention ouverte : stock diminué dans la même transaction, mouvement lié ; retrait (stock rétabli, une seule fois) ; plus d'ajout une fois l'intervention close | AUTO |
| 12.6 | Récupération sur un vélo : article créé sur place (« Récupération ») ou existant, entrée liée au vélo, visible sur les deux fiches ; refusée sur un vélo confié | AUTO |
| 12.7 | « À recommander » : filtre de la liste et widget du tableau de bord ; lecteur : consultation seulement (403 sur les écritures) | AUTO |
| 12.8 | Liste et fiche article utilisables à 360 px | VPS |

### STK-07 (phase 13) — Sorties et ventes (`phase-13-sorties-ventes`)

| # | Critère | Vérif. |
|---|---|---|
| 13.1 | Vente : acquéreur et prix obligatoires, date non future, prix envisagé proposé et conservé avec le prix réel ; conflit de version 409 | AUTO |
| 13.2 | Fiche archivée : type, date, prix, acquéreur ; consultable par tous ; non modifiable par un bénévole (correction, déplacement, photos : 403 ou refus) ; corrigeable par un gestionnaire | AUTO |
| 13.3 | Archives : masquées de la liste Stock, vue « Archives » avec filtres (type, période de sortie) et total des ventes ; export avec type, date et prix de sortie | AUTO |
| 13.4 | Blocages : prêt ou réservation en cours → refus ; interventions ouvertes annulées (« Objet sorti ») ; objet confié → refus ; destruction sans destinataire | AUTO |
| 13.5 | Annulation d'une sortie (gestionnaire, motif obligatoire) : retour en stock dans son lieu, mouvement et journal | AUTO |
| 13.6 | `bin/console stock:verifier-disponibilites` sans écart sur le jeu de test ; écart signalé (code 1) puis corrigé avec `--corriger` | AUTO |
| 13.7 | Bouton « Vendre / Sortir » réservé au gestionnaire (403 pour le bénévole) | AUTO |
| 13.8 | Formulaire de sortie et fiche archivée utilisables à 360 px ; tag `v0.2.0` et archive de la release | VPS |


## Jalon 3 — L'association s'organise (résumé)

- **Phase 14 — Champs personnalisés** : création par l'administrateur, apparition sur les fiches ciblées (famille/catégorie), validation par type, type verrouillé dès une valeur, suppression refusée si valeurs, filtrable avec index fonctionnel, exporté en CSV, visibilité publique par champ, champs système déclarés et non supprimables.
- **Phase 15 — Regroupements et QR** : ensemble (un seul actif par objet) et lot ; prêt d'un ensemble en une opération ; QR code pointant vers l'URL de la fiche ; page d'impression.
- **Phase 16 — Corbeille et vues** : suppression logique, restauration complète (photos, historique, références), suppression définitive protégée et journalisée conservant le journal, rétention configurable appliquée par la tâche planifiée, vues enregistrées.
- **Phase 17 — Inventaire et RGPD** : inventaire d'un lieu avec pointage et scan, écarts → ajustement ou perte ; durées de conservation par qualité, liste « à anonymiser », export des données d'un tiers, `PRIVACY.md` ; tag `v0.3.0`.

## Jalon 4 — Le portail s'ouvre (résumé)

- **Phase 18 — Public et API** : consultation publique désactivée par défaut ; activée, seuls les objets propriété de l'association, disponibles, à destination prêt/vente sont exposés, avec les seuls champs publics et les photos ; **test automatisé** : aucune donnée de tiers, numéro de série, prix d'achat, lieu, commentaire dans les réponses HTML et JSON ; désactivée, `/public/*` et `/api/v1/public/*` exigent l'authentification ; cache HTTP et CORS limités aux origines configurées ; `API.md` à jour.
- **Phase 19 — Plugin WordPress** : installé sur le WordPress de l'association, `[pa_stock liste="vente"]` affiche la grille des vélos à vendre avec cache ; données échappées ; aucune écriture.
- **Phase 20 — Démo** : chargement à l'installation ou sur base vide uniquement ; bannière sur toutes les pages ; désactivation supprime exclusivement `is_demo = 1` et `var/uploads/demo/` — test avec données réelles mêlées : zéro ligne réelle affectée.
- **Phase 21 — Maintenance** : rapport d'orphelins exact sur un jeu construit, délai de grâce respecté, suppression journalisée ; cohérence base ↔ fichiers ; recalcul des disponibilités ; procédure de sauvegarde/restauration rejouée sur le VPS.
- **Phase 22 — Finalisation** : installable comme PWA ; audit RGAA des parcours principaux sans blocage ; `composer audit` propre ; tous les critères `AUTO` des phases 1 à 21 verts ; `ACCEPTANCE_TESTS.md` rejoué intégralement sur le VPS ; `v1.0.0`.

## Jalon 5 — Le portail se connecte (résumé)

- **Phase 23 — Spécification** : `modules/messagerie/SPECIFICATION.md`, SPECIFICATION.md §17.1–§17.3 et ADR 0023–0025 relus et validés (DOC).
- **Phase 24 — Fournisseur d'identité** : découverte et JWKS conformes ; code d'autorisation à usage unique, expiré après 60 s ; PKCE obligatoire (absent ou faux → refus) ; adresse de retour différente d'un seul caractère → refus sans redirection ; jeton signé, `iss`, `aud`, `nonce`, expiration vérifiés ; identifiant opaque différent par application ; rôle non autorisé → page de refus ; secret affiché une seule fois et haché (AUTO) ; **recette contre un vrai Nextcloud avec `user_oidc`** : connexion de bout en bout (AUTO) ; connexion depuis l'application Talk du téléphone (VPS).
- **Phase 25 — Groupes** : groupes par rôle (avec les rôles inférieurs) et groupes libres transmis avec le préfixe ; compte désactivé ou anonymisé → sorti des groupes, déconnexion back-channel envoyée et signée, nouvelle connexion refusée (AUTO) ; autre communauté non visible dans l'autocomplétion après réglage de Nextcloud (VPS).
- **Phase 26 — Messagerie** : objet confié → une ligne dans la boîte d'envoi dans la même transaction, aucune si la transaction est annulée ni pour une ligne de démo ; message signé envoyé, sans donnée personnelle du déposant ; Nextcloud injoignable → l'enregistrement réussit et l'envoi est réessayé puis abandonné après 24 h ; secret du robot chiffré, jamais réaffiché ; matrice d'accès verte (AUTO) ; message reçu dans la conversation de l'atelier (VPS) ; tag `v1.1.0`.

## Jalon 6 — Le portail s'organise

- **Phase 27 — Espaces et accueil** (`tests/Integration/Stock/EspacesAccueilTest.php`, `MessagerieTest::testEspaceTuileEtAdministration`) :
  - accueil du portail : actions rapides, « À faire » réunis et triés par urgence, tuile du Stock, pas de widget détaillé ; activité récente pour l'administrateur seulement ; un lecteur ne voit ni prêt, ni emprunteur, ni compte des prêts, ni action (AUTO) ;
  - navigation : espace replié sur l'accueil, déplié dans l'espace avec la page courante (`aria-current`), espace actif sur une fiche sans entrée propre, fil d'Ariane Accueil › Stock et atelier › Prêts ; tableau de bord `/espaces/stock` (404 pour un espace inconnu ou un module désactivé) (AUTO) ;
  - Administration : 403 pour un bénévole ; cartes selon les droits (gestionnaire : listes, corbeille, référentiels, RGPD ; administrateur : toutes) ; une page de réglage se situe dans Administration (AUTO) ;
  - recherche globale : code complet → fiche (303), texte → objets et tiers, un lecteur ne trouve aucun tiers, saisie trop courte ou mal formée sans erreur (AUTO) ;
  - Messagerie : espace « externe », tuile (non configurée, puis dernières notifications), notifications abandonnées dans « À faire » des seuls administrateurs (AUTO) ;
  - audit axe-core (WCAG 2.1 AA) sans violation sur l'accueil, l'espace Stock, Prêts, Administration, Plus, Ajouter, la recherche, en largeur ordinateur et téléphone (manuel, script de la phase 22) ;
  - sur le VPS : parcours au téléphone (barre du bas, Ajouter, Plus, menu du compte) et au clavier seul (VPS).

- **Phase 28 — Installer l'app** (`PwaTest::testPropositionDInstallation`) : bandeau caché par défaut, page `/app` réservée aux comptes connectés avec les marches à suivre Android et iPhone, lien depuis « Plus », script externe (CSP inchangée) (AUTO) ; au téléphone émulé : bandeau visible, fenêtre avec la marche iPhone sur Safari iOS et Android ailleurs, « Plus tard » mémorisé, rien sur ordinateur ; axe-core sans violation (manuel) ; sur le VPS en HTTPS : installation directe depuis Chrome Android et en trois gestes sur iPhone, bandeau absent dans l'app installée (VPS).

- **Phase 29 — Ajout rapide et galerie** (`AjoutRapideTest`, `DesignationAutoTest`) :
  - un objet enregistré sans rien saisir reçoit « Vélo à décrire », « Autre », « À vérifier », « Indéterminée », « Don », la date du jour et le premier atelier ; il est marqué « à compléter » (AUTO) ;
  - désignation construite à partir de la catégorie, de la marque et de la couleur ; le lieu suivant est celui du dernier objet ; « Enregistrer + un autre » revient au formulaire (AUTO) ;
  - « À compléter » visible sur l'accueil, dans le filtre et sur la fiche ; une correction le retire sauf si l'état reste « À vérifier » (AUTO) ;
  - objet confié sans propriétaire refusé (AUTO) ;
  - fiche « à compléter » : ni bouton « Prêter », ni proposition au prêt, prêt refusé avec le motif ; une fois complétée, le prêt passe (AUTO) ;
  - pièce enregistrée avec sa seule désignation : quantité 1 au lieu habituel ; sans rien : « Pièce à décrire » (AUTO) ;
  - plusieurs photos envoyées d'un coup à la création et depuis la fiche ; galerie (compteur, vignettes, visionneuse) (AUTO) ;
  - au téléphone : barre d'enregistrement compacte, puces, aperçu de la désignation, visionneuse (glisser, flèches, Échap) ; axe-core sans violation (manuel) ; sur le VPS : photos prises avec l'appareil du téléphone (VPS).

- **Phase 30 — Talk dans le portail** (`MessagerieTest`, `CadreNextcloudTest`) :
  - `/messagerie` affiche Nextcloud dans un cadre, avec la barre du bas et un lien de secours (AUTO) ;
  - seule l'origine de Nextcloud est dans `frame-src`, et seulement sur cette page ; micro et caméra lui sont délégués ; le portail reste non encadrable (AUTO) ;
  - le numéro du fournisseur donne la connexion directe ; le réglage « onglet » redirige comme avant ; une saisie invalide est refusée (AUTO) ;
  - la vérification lit les en-têtes de Nextcloud : refus, accord, injoignable (AUTO) ;
  - contre un vrai Nextcloud 35 + `user_oidc`, en-tête modifié comme par Apache : cadre accepté et connexion automatique par le portail, en ordinateur et en téléphone (manuel) ;
  - sur le VPS après les lignes Apache : Talk utilisable dans le portail, dans Edge, Chrome, Safari, sur iPhone et sur Android, appel audio compris (VPS).

## Jalon 7 — L'association tient ses comptes

- **Phase 31 — Spécification** : `modules/adherents/SPECIFICATION.md` et ADR 0029–0030 relus et validés (DOC).
- **Phase 32 — Caisse** (`CaisseTest`, `DomaineCaisseTest`, `MatriceAccesTest`) :
  - un bénévole encaisse au téléphone (montant, nature en puces, moyen, caisse), avec un numéro `ENC-AAAA-NNNN` sans trou, même après des saisies refusées (AUTO) ;
  - refus : montant nul, date future ou de plus de 30 jours, chèque sans caisse, vente sans payeur, cotisation hors parcours (AUTO) ;
  - nouvelle personne créée en même temps (AUTO) ;
  - un bénévole ne voit que les siens, et la fiche d'un autre répond 403 ; un Lecteur reçoit 403 partout (AUTO) ;
  - annulation : motif obligatoire ; l'auteur annule le sien pendant 15 minutes, puis seul le gestionnaire ; la ligne reste ; la caisse est recalculée (AUTO) ;
  - remise : solde exact ; « Remise en banque à faire » au-delà du seuil ; un encaissement remis ne s'annule pas ; remettre deux fois est refusé sans consommer de numéro ; l'annulation d'une remise remet les encaissements en caisse (AUTO) ;
  - vente du Stock encaissée dans la même transaction ; une vente ne s'encaisse qu'une fois ; l'annulation de la vente rappelle l'encaissement ; « Encaisser » prérempli depuis la fiche d'une vente non encaissée (AUTO) ;
  - export comptable : écritures, contre-écritures, comptes réglés (AUTO) ;
  - réglages : comptes, caisses, caisse par défaut, natures, verrouillage optimiste, droits (AUTO) ;
  - au téléphone sur le VPS : encaisser 5 € en espèces en moins de 20 secondes (VPS).
- **Phase 33 — Adhérents** (`AdherentsTest`, `PeriodeAdhesionTest`, `MatriceAccesTest`) :
  - adhérer le jour J donne une adhésion valable jusqu'à J + 1 an − 1 jour ; un 29 février finit le 28 février (AUTO) ;
  - renouveler avant la fin : la nouvelle adhésion commence le lendemain (AUTO) ;
  - la cotisation est encaissée par la caisse (nature cotisation, lien vers l'adhésion), et la personne reçoit la qualité « adhérent » (AUTO) ;
  - annuler la cotisation dans la caisse annule l'adhésion et redate la suivante ; le formulaire libre de la caisse ne peut pas viser une adhésion (AUTO) ;
  - listes : à jour, expire bientôt, expirée, à renouveler (expire bientôt ou depuis moins de 3 mois) ; « À renouveler » sur l'accueil des gestionnaires ; export réservé au gestionnaire ; Lecteur refusé (AUTO) ;
  - prêt : alerte « Pas encore adhérent » ou « Cotisation expirée », avec le bouton « Adhérer maintenant » qui revient au prêt ; le prêt reste possible ; le journal note `non_a_jour` ; le retour vers un autre site est refusé (AUTO) ;
  - réglages : montant du tarif, nouveau tarif, dernier tarif actif gardé, seuil (AUTO) ;
  - barre du bas : Stock et Messagerie ; Caisse et Adhérents dans « Plus » (AUTO).
- **Phase 34 — Annuaire** (`AnnuaireTest`, `MatriceAccesTest`) :
  - « Ma fiche » : refusée sans accord ; avec accord, photo et texte, la fiche est visible (compte actif) ;
  - téléphone montré seulement s'il est choisi, e-mail caché par défaut ;
  - nom abrégé (« Bernard M. ») ;
  - une nouvelle photo remplace l'ancienne et le fichier ancien est effacé ;
  - une ancienne version donne 409 (AUTO) ;
  - photo sans EXIF ni GPS, servie avec les droits ; Lecteur refusé partout (AUTO) ;
  - retrait : fiche, photo et fichier effacés, journal écrit (AUTO) ;
  - fiche remplie par un gestionnaire : moyen de l'accord obligatoire ; elle reste invisible sans adhésion ni compte, puis devient visible avec une adhésion ; un bénévole ne gère pas la fiche d'un autre (AUTO) ;
  - anonymisation : la fiche disparaît aussitôt, puis la tâche l'efface (AUTO) ;
  - groupes montrés ou non selon le choix (AUTO).
- **Phase 35 — Passerelle Paheko** (`PahekoTest` contre un Paheko simulé, recette manuelle contre un vrai Paheko 1.3.19) :
  - réglages : HTTPS exigé en production ; secret jamais affiché, journalisé ni tracé (AUTO) ;
  - vérification : connexion, exercice ouvert, comptes manquants signalés, mauvais identifiant signalé (AUTO) ;
  - rien n'est envoyé avant la validation des comptes, ni avant la date de début (AUTO) ;
  - un encaissement donne une écriture `REVENUE` (530 au débit, 754 au crédit, référence de la pièce) (AUTO et manuel) ;
  - Paheko arrêté : l'encaissement est enregistré, l'écriture passe en erreur, apparaît dans « À faire », puis part avec « Renvoyer » (AUTO et manuel) ;
  - renvoi d'une écriture déjà dans Paheko : retrouvée par sa référence, pas recréée (AUTO et manuel) ;
  - annulation : contre-écriture `-ANNUL` (AUTO et manuel) ;
  - remise : un virement interne par moyen, 512 / 530 et 512 / 5112 (AUTO) ;
  - exercice absent : erreur claire (AUTO) ;
  - suspension des envois (AUTO) ;
  - tâche de rattrapage après plus d'une heure (AUTO) ;
  - sur le VPS : Paheko installé, vérification OK, encaissement visible dans Paheko (VPS).
- **Synthèse du jalon** :
  - encaissement en ajout seul, sans trou de numérotation, même en concurrence ;
  - solde de caisse exact ;
  - dates d'adhésion exactes (12 mois glissants, renouvellement anticipé) ;
  - alerte de prêt ;
  - annuaire seulement avec accord ;
  - une seule écriture Paheko par pièce, même après panne et réessai ;
  - recette contre un vrai Paheko (AUTO et VPS).

### Recette de la 1.0.0 sur le VPS (à cocher par Eric)

Sur une base de recette, après `git checkout phase-22-finalisation && ./deploy.sh` puis `bin/console demo:charger --admin <id>` :

- [ ] **Téléphone** : ouvrir le portail en HTTPS, « Ajouter à l'écran d'accueil » ; l'icône et le nom sont ceux de l'association ; couper le réseau → page « Hors ligne », la reconnexion recharge.
- [ ] **Parcours bénévole** (compte de démo Bénévole) : rechercher un vélo, ouvrir sa fiche, prêter puis rendre un objet, ouvrir une intervention.
- [ ] **Parcours gestionnaire** : Statistiques de l'année, export CSV ouvert dans un tableur, taux de réemploi plausible.
- [ ] **Parcours administrateur** : Paramètres → Maintenance, lancer les contrôles (aucun écart attendu après la démo) ; Consultation publique activée, `/public/objets` sans donnée personnelle.
- [ ] **WordPress** : le shortcode `[pa_stock liste="vente"]` affiche la grille.
- [ ] **Clavier seul** : connexion, menu, formulaire de prêt, sans souris ; le focus reste visible.
- [ ] **Sauvegarde/restauration** : procédure d'`INSTALLATION.md §9` rejouée.
- [ ] **Démo supprimée** (`bin/console demo:supprimer --admin <id>`) : plus de bannière, données réelles intactes.
- [ ] **Archive** : après le tag `v1.0.0`, la release GitHub contient `blobora-1.0.0.zip` et le plugin ; l'archive s'installe par l'assistant web sur un hébergement vierge.

---

## Jalon 8 — Le portail s'explique

- **Phase 36 — Aide en ligne, lot 1** (`AideTest`, `ContenuAideTest`, `CatalogueTest`, `ConvertisseurMarkdownTest`) :
  - le bouton Aide d'un écran mène à son article (`/prets/nouveau` → « Prêter un ou plusieurs objets ») ; le panneau est un fragment sans gabarit ; un écran sans article mène à l'aide de son composant (AUTO) ;
  - un Lecteur ne voit ni ne trouve un article réservé aux bénévoles ou aux administrateurs (404, absent des listes) (AUTO) ;
  - décocher le Stock : ses articles répondent 404, sa carte disparaît du centre d'aide, un lien vers lui devient du texte ; le réactiver les restaure ; un paragraphe `si-module` d'un module inactif est masqué (AUTO) ;
  - décocher l'Aide : aucun bouton ni panneau, `/aide` répond 404, les autres pages fonctionnent (AUTO) ;
  - aucun `<script>`, lien `javascript:` / `data:` ni attribut `onerror` ne traverse la conversion (AUTO) ;
  - l'aide livrée compile sans erreur, chaque écran a son article, et elle est au vouvoiement (AUTO) ;
  - sur le VPS : sur un téléphone, ouvrir l'aide de l'écran « Prêter », la lire, la fermer sans perdre la saisie (VPS).

## CORE-20 — Refonte des Paramètres généraux (phase 39, 1.10.0)

- **Phase 39** (`ParametresGenerauxTest`, `TachesTest`, `TempsEtRapportTest`, spécification `docs/specifications/parametres-generaux.md`) :
  - `/admin/parametres` est un sommaire en tuiles (Association, Données et confidentialité, Connexion, Exports, Modules) avec la valeur actuelle de chaque réglage, sans formulaire ni lien en double avec la page Administration ; titre « Paramètres généraux » comme le fil d'Ariane (AUTO) ;
  - chaque sous-page a son bouton Enregistrer et n'écrit que ses réglages : un champ d'une autre page envoyé avec le formulaire est ignoré (AUTO) ;
  - durées de conservation en tableau, une liste par qualité avec une étiquette complète ; logo en aperçu avec « Remplacer le logo… » en français (AUTO) ;
  - tâches automatiques dans Maintenance : une carte par tâche (icône et titre comme les tuiles, pastille, compte rendu rédigé, moment et déclencheur), détail hébergeur replié ; une tâche réussie qui demande une action est « À regarder » et n'est pas relancée avant son intervalle ; le sommaire des Paramètres en donne l'état (AUTO) ;
  - sur le VPS : parcourir le sommaire et chaque sous-page sur téléphone et sur ordinateur, enregistrer un réglage, vérifier le message et la tuile mise à jour (VPS).

## Gestion des modules (jalon 9, ex-jalon 10, `docs/specifications/modules.md`)

- **Phase 41** — manifestes et icônes, version 1.11.0 (`ManifesteTest`, `AssainisseurSvgTest`, `SignatureCatalogueTest`, `EtatModulesTest`) :
  - chaque module et le noyau ont un `module.json` / `noyau.json` valide ; `ModuleAbstrait` y lit l'identifiant, le nom, la version et les dépendances ; `bin/console modules:verifier` est vert en CI et signale un manifeste incomplet, un contrat ou un noyau incompatible, une icône piégée, une traduction manquante (AUTO) ;
  - les contraintes à plusieurs bornes (`>=1.11 <2`) sont comprises (AUTO) ;
  - les émojis des modules sont remplacés par une icône SVG unique, assainie (aucun script, gestionnaire `on…`, style ni lien externe), dans le menu, la barre du bas, l'accueil, l'administration et l'aide (AUTO) ;
  - table `modules` : reprise des modules actifs à la mise à jour, version notée après les migrations, activation et désactivation datées et journalisées ; la liste des modules actifs reste dans les paramètres (retour arrière vers 1.10 sans perte) (AUTO) ;
  - `bin/catalogue` : clé privée chiffrée par phrase secrète, signature et vérification d'un fichier ; un octet changé invalide la signature (AUTO) ;
  - article d'aide administrateur « Catalogue des versions : hébergement et signature », avec bouton Copier sur chaque bloc ; l'hôte virtuel fourni passe `apache2ctl configtest` avant et après l'obtention du certificat (AUTO pour l'article ; hôte virtuel testé sur Apache 2.4.58 pendant la phase) ;
  - sur le VPS : icônes lisibles sur téléphone et ordinateur (menu, barre du bas, accueil, centre d'aide) ; bouton Copier de l'article (VPS).

- **Phase 42** — page Modules en cartes, version 1.12.0 (`PageModulesTest`, `ActivationTest`) :
  - une carte par module : icône, nom, description, auteur avec lien, version, pastilles Actif / Inactif / Officiel / Indisponible, accès calculé (rôle minimal de la matrice, Public, Administration seulement), dépendances et modules qui en dépendent ; onglets Tous / Actifs / Inactifs ; carte du noyau avec sa version (AUTO) ;
  - boutons : Ouvrir (espace du module), Configurer (`<id>.reglages` ou première page d'administration du module), Documentation (aide du module ; présentation seule pour un module inactif) (AUTO) ;
  - activer passe par une confirmation qui nomme les dépendances activées en même temps et annonce la mise à jour de la base ; désactiver liste ce qui disparaît et désactive en cascade les modules dépendants ; données conservées ; tout est journalisé (AUTO) ;
  - présentation d'un module inactif (`/aide/<id>?depuis=modules`) réservée à `core.module.gerer` ; le centre d'aide l'ignore toujours (AUTO) ;
  - un manifeste invalide rend le module indisponible, jamais le portail (AUTO) ;
  - sur le VPS : parcourir la page sur téléphone et ordinateur, désactiver puis réactiver la Caisse (Adhérents suit), ouvrir la présentation d'un module inactif (VPS).

- **Phase 43** — Détails, lots, modules tiers, version 1.13.0 (`ModulesTiersTest`, `SignatureModuleTest`) :
  - un module déposé dans `extensions/` apparaît « Non vérifié », inactif, **sans qu'aucun de ses fichiers PHP ne soit lu** ; ses routes n'existent pas ; il est écarté d'un lot (AUTO) ;
  - acceptation : case à cocher et mot de passe obligatoires (422 sinon), journalisée ; puis activation habituelle, migrations lues dans son dossier, traductions et routes du module chargées (AUTO) ;
  - une nouvelle version déposée n'est pas chargée avant une nouvelle acceptation (AUTO) ;
  - `signature.json` (`bin/catalogue signer-module`) + auteur approuvé = « Vérifié » ; fichier modifié ou auteur retiré = « Non vérifié » ; approbation et retrait journalisés (AUTO) ;
  - identifiant réservé, espace de noms absent, `'modules' => ['tiers' => false]` : module écarté ou jamais chargé (AUTO) ;
  - panneau Détails : présentation, version, dépendances, ce que le module ajoute, droits par rôle, données, confidentialité ; page sans JavaScript et fragment pour la boîte de dialogue (AUTO) ;
  - actions par lot Activer / Désactiver : une confirmation qui réunit les conséquences (AUTO) ;
  - sur le VPS : déposer le module d'exemple, l'accepter, le signer, approuver l'auteur ; ouvrir Détails sur téléphone (VPS).

- **Phase 44** — volets et notes de version, version 1.14.0 (`LecteurVersionsTest`, `ModulesTiersTest`) :
  - chaque section du panneau Détails porte un indicateur de volet : triangle vers le bas replié, vers le haut déplié (VPS, captures) ;
  - tout en bas du panneau, « Notes de version » : une ligne par version, « Version x.y.z (JJ/MM/AAAA) — note », lues dans `versions.json` du module, y compris pour un module tiers non accepté (AUTO) ;
  - `versions.json` validé (SemVer décroissantes, date réelle, note d'une ligne) ; `modules:verifier` exige, pour chaque module officiel, que la première entrée soit sa version (AUTO).

- **Phase 45** — Blobora, noyau neutre et vocabulaire, version 1.15.0 (`VocabulaireTest` unitaire et d'intégration, `ComptesTest`, `GroupesEtDeconnexionTest`, `ExportTableauDeBordTest`, `LibellesJournalTest`) :
  - le portail s'appelle Blobora (titre, pied de page, À propos avec devise et présentation, `/sante` → `"application": "blobora"`) (AUTO) ;
  - sans module associatif, l'interface du noyau dit « Contributeur » et ne parle pas d'association ; avec Stock (ou Adhérents, Caisse), elle dit « Bénévole », dans l'aide aussi (AUTO) ;
  - Paramètres › Vocabulaire : terme en vigueur et son origine ; mots personnalisés appliqués partout puis retour à l'automatique ; saisie invalide refusée (422) ; choix journalisé ; page réservée à l'administrateur (AUTO) ;
  - migration `core/0016` sur une base 1.14 : `benevole` → `contributeur` (comptes et applications), `association.nom` → `portail.nom`, sans perte (vérifiée à la main sur une base de démonstration) ;
  - Nextcloud : le groupe `role-contributeur` apparaît à la prochaine connexion (VPS) ;
  - plugin WordPress 1.1.0 : `[pa_stock]` et le bloc existants s'affichent toujours (`PluginWordpressTest`, AUTO).

- **Phase 46** — logo de Blobora, version 1.16.0 (`PwaTest`, `ExportTableauDeBordTest`, `ManifesteTest`) :
  - l'icône du noyau est le blob et passe l'assainissement sans perte (`modules:verifier`) (AUTO) ;
  - sans logo du portail, `/pwa/icone-192.png` et `/pwa/icone-512.png` montrent le blob ; avec un logo, le logo du portail (AUTO) ;
  - la page À propos montre le logo et le lien vers `TRADEMARKS.md` ; la connexion et l'installateur montrent le logo (AUTO) ;
  - lisibilité à 16, 32 et 40 px vérifiée sur captures (VPS).

- **Phase 47** — versions disponibles, version 1.17.0 (`CatalogueVersionsTest`, `VersionsDisponiblesTest`) :
  - un catalogue falsifié (signature), expiré ou rejoué (séquence plus ancienne) est refusé, et signalé dans Maintenance (AUTO) ;
  - la seconde adresse prend le relais si la première ne répond pas (AUTO) ;
  - une version incompatible est signalée (« nécessite le portail … ») (AUTO) ;
  - badge, onglet Mises à jour avec compteur, panneau Détails, « À faire » réservé à l'administrateur (AUTO) ;
  - aucune requête réseau pendant les requêtes de personnes, connexion comprise ; aucune quand la vérification est désactivée (AUTO) ;
  - le catalogue produit par `bin/catalogue generer` se relit (AUTO) ; signature et publication réelles sur `blobora.geekmag.fr` (VPS, après création de la clé du projet).

## Jalon 11 — Le portail de la famille

### CORE-37 (phase 54) — Courriels du noyau (1.19.0, ADR 0042)

| # | Critère | Vérif. |
|---|---|---|
| 54.1 | Paramètres généraux → Courriels réservé à l'administrateur (403 pour un Gestionnaire, lecture et écriture) | AUTO |
| 54.2 | Mot de passe SMTP chiffré en base, jamais réaffiché, absent du journal (même chiffré) ; l'enregistrer sans le retaper le garde ; « Effacer » le retire | AUTO |
| 54.3 | Saisie invalide refusée (adresse, serveur, port, chiffrement) ; retours à la ligne refusés (injection d'en-têtes) | AUTO |
| 54.4 | Écriture métier annulée → aucun courriel ; envoi désactivé ou démo → rien de programmé | AUTO |
| 54.5 | Échec → nouvel essai plus tard ; jamais deux envois ; abandon après 24 h, visible et renvoyable ; purge après 30 jours | AUTO |
| 54.6 | Courriel de test reçu dans la boîte de l'administrateur sur le VPS (SMTP réel) ; message d'erreur du serveur affiché en cas d'échec | VPS ☑ (04/12) |
| 54.7 | Réglages fournis par `var/config.php` : écran en lecture seule, mot de passe jamais affiché | AUTO |
| 54.8 | Port 25 et expéditeur `noreply@` + domaine du portail proposés par défaut ; courriel de test vers un destinataire et avec un message libres (prérempli avec le nom du portail), validés côté serveur, saisie gardée en cas d'échec | AUTO |

### VDE-01 (phase 55) — Module Blobora: Vestiaire des enfants (module 1.0.0)

| # | Critère | Vérif. |
|---|---|---|
| 55.1 | Un gestionnaire déclare des comptes comme foyers (couleur de la palette, contraste ≥ 4,5) et ajoute enfants et listes par lot (doublons ignorés) ; un Lecteur reçoit 403 sur l'administration | AUTO |
| 55.2 | Un Lecteur consulte le vestiaire mais ne crée, ne prête ni ne demande rien (403, vérifié côté serveur) | AUTO |
| 55.3 | Prêt : localisation chez l'emprunteur ; un vêtement déjà prêté est refusé (409) ; l'emprunteur signale, le propriétaire valide ou répond « Pas reçu » ; le vêtement revient chez le prêteur ; journal et déplacements tracés | AUTO |
| 55.4 | Demande : envoyée au détenteur et au propriétaire ; « Je l'apporte » puis « Apporté » range le vêtement chez le demandeur | AUTO |
| 55.5 | Un vêtement n'est que dans un seul lot (le ranger ailleurs l'en sort) mais dans plusieurs ensembles ; « Déplacer tout le lot » | AUTO |
| 55.6 | Corbeille : le vêtement sort des listes et apparaît dans la Corbeille du portail ; rien n'est publié par défaut ; un lien court sans session mène à la connexion | AUTO |
| 55.7 | Démonstration chargée (12 vêtements) sur une base sans vêtement réel, puis supprimée en entier | AUTO |
| 55.8 | Chaque écran a son article d'aide ; aucune chaîne en dur ; chaque opération journalisée a son libellé | AUTO |
| 55.9 | Scénario de garde alternée sur téléphone, avec photo prise à l'appareil et courriels reçus (demande, retour signalé, rappel) | VPS ☑ (04/12) |
| 55.10 | Identifiant `vestiaire_enfants` partout (tables, permissions, journal, tâche, publication, archive) ; adresses `/vestiaire-enfants/…`, liens courts `/ve/v/`, `/ve/e/`, `/ve/l/` ; « vetement » reste libre pour d'autres modules | AUTO |

### VDE-02 (phase 56) — Vestiaire des enfants : gestion des enfants (module 1.1.0)

| # | Critère | Vérif. |
|---|---|---|
| 56.1 | Un parent (foyer) ajoute un enfant depuis le vestiaire ; son foyer doit rester coché (422 sinon) ; création journalisée | AUTO |
| 56.2 | Un enfant d'un autre foyer est introuvable pour ce parent (404), y compris pour la corbeille ; un contributeur sans foyer ne gère aucun enfant (403) ; un lecteur n'a pas accès (403) | AUTO |
| 56.3 | Un enfant avec des vêtements ne va pas à la corbeille, il s'archive ; un enfant sans vêtement va à la corbeille, disparaît des listes et des fiches, et apparaît dans la Corbeille du portail | AUTO |
| 56.4 | Le gestionnaire voit tous les enfants ; boutons Enfants et Réglages sur l'accueil du vestiaire | AUTO |
| 56.5 | Parcours sur téléphone : ajout d'un enfant par un parent, archivage, corbeille puis restauration par un gestionnaire | VPS ☑ (04/12) |

### CORE-33 (phase 52) — Revenir à la version précédente (version 1.22.0)

| # | Critère | Vérif. |
|---|---|---|
| 52.1 | Après une mise à jour réussie, des saisies puis un retour : code et base d'avant (fichiers ajoutés par la mise à jour retirés, compte créé depuis disparu), lignes du journal écrites depuis réinsérées avec leurs identifiants (auteur disparu noté dans le contexte), historique « revenue » + ligne « retour » | AUTO |
| 52.2 | Un retour qui échoue après la restauration de la base remet l'état d'avant le retour (base et code) ; il est reporté dans l'historique et un nouvel essai reste possible | AUTO |
| 52.3 | Retour refusé après 7 jours, sans sauvegarde, après une autre opération, ou une seconde fois (un seul niveau) ; module installé par l'opération retiré | AUTO |
| 52.4 | Confirmation : décompte des saisies perdues tiré du journal, case à cocher et mot de passe obligatoires (422 sinon), réservée à l'administrateur (403) | AUTO |
| 52.5 | Maintenance → Sauvegardes de mise à jour : liste, téléchargement de la base avec mot de passe (journalisé), suppression avec confirmation (journalisée, plus de retour possible) | AUTO |
| 52.6 | Essai réel sur le VPS : mise à jour 1.22.0 → 1.22.1 par le script d'essai, quelques saisies, puis **Revenir à la version précédente** : portail en 1.22.0, saisies défaites, journal intact | VPS ☑ (04/12) |

### CORE-34 (phase 53) — Modules d'autres auteurs et téléversement (version 1.23.0)

| # | Critère | Vérif. |
|---|---|---|
| 53.1 | Module d'un autre auteur mis à jour depuis son catalogue : archive signée par la clé approuvée installée dans `extensions/<id>/`, nouvelle version acceptée, autres modules et portail intacts ; retour à la version précédente : version et acceptation d'avant | AUTO |
| 53.2 | Archive signée par une autre clé que celle de l'auteur : refusée avant toute écriture ; version qui demande un portail plus récent : bloquée et expliquée | AUTO |
| 53.3 | Ajouter un module officiel par téléversement (clé du projet) : installé sans téléchargement, opération `televersement` | AUTO |
| 53.4 | Ajouter un module d'un autre auteur de confiance : installé dans `extensions/`, non accepté ; écran : signataire, empreinte, case et mot de passe obligatoires (422), réservé à l'administrateur (403) | AUTO |
| 53.5 | Refus : non signée, clé inconnue (empreinte donnée), module officiel signé par une autre clé, identifiant réservé, fichier qui n'est pas un zip, version pas plus récente, archive d'un autre administrateur | AUTO |
| 53.6 | Essai réel sur le VPS : téléverser l'archive d'un module officiel (Messagerie) dans le portail d'essai, puis un module d'un autre auteur signé par une clé de test approuvée | VPS ☑ (04/12) |

## Jalon 12 — Le portail connaît son environnement (`docs/specifications/environnements.md`)

| # | Critère | Vérif. |
|---|---|---|
| 58.1 | Politique de chaque environnement × chaque effet ; surcharges ; nom inconnu ou accentué refusé au démarrage | AUTO (`GardeEnvironnementTest`) |
| 58.2 | Recette : bandeau bleu, titre et application installée préfixés, `X-Robots-Tag` et `robots.txt` fermés ; production : rien | AUTO (`EnvironnementTest`) |
| 58.3 | Recette : courriel redirigé vers l'adresse de contrôle, objet préfixé, destinataire d'origine jamais contacté ; sans adresse, retenu | AUTO |
| 58.4 | Recette : événement en attente (Talk, Paheko) retenu, aucune requête sortante ; abandon depuis Maintenance, journalisé | AUTO |
| 58.5 | Portail installé sans la clé : étape avec message d'information, aucun choix présélectionné, identification exigée, clé écrite en gardant le reste de `var/config.php`, question posée une seule fois ; repli avec la ligne à copier si le fichier n'est pas modifiable | AUTO |
| 58.6 | `bin/console install --environnement` et `environnement:declarer` (refus sans `--forcer` si déjà déclaré) | AUTO (`ConsoleTest`) |
| 59.1 | Champ `effets` des manifestes : effet inconnu refusé ; panneau Détails : effets et mode dans l'environnement courant | AUTO (`ManifesteTest`, `EnvironnementCaisseTest`) |
| 59.2 | Recette : encaissement planifié mais jamais transmis à Paheko (boîte d'envoi, appel direct, rattrapage) ; pièce « à envoyer » | AUTO |
| 59.3 | Recette : pièce et bordereau marqués « SPÉCIMEN », export `SPECIMEN-caisse-…` ; production inchangée | AUTO |
| 59.4 | Objets de test du Stock refusés sur le portail réel, permis en recette même en mode « prod » | AUTO |
| 59.5 | VPS en recette : encaisser, vérifier la mention « SPÉCIMEN » et le message des réglages de la Caisse ; aucune écriture dans Paheko | VPS |
| 58.7 | VPS : `./deploy.sh` rappelle la déclaration ; `bin/console environnement:declarer recette --courriel-controle …` ; bandeau bleu partout, aucun courriel ni message Talk ne part | VPS |

## WIK-01 — Spécification du module Wiki (BookStack)

| # | Critère | Vérif. |
|---|---|---|
| WIK-01.1 | Questions §8 de `modules/wiki/SPECIFICATION.md` tranchées par Eric et reportées dans le texte (05/12/2026) | DOC |
| WIK-01.2 | WIK-02 et WIK-03 précisées dans `modules/wiki/ROADMAP.md` (fichiers prévus, critères) ; WIK-04 à placer ; CORE-53 ouverte (ADR 0049) | DOC |
| WIK-01.3 | Aucun fichier de `modules/wiki/remplissage-auto/` dans l'archive du noyau (`git archive HEAD \| tar -t \| grep -c remplissage-auto` → 0) | AUTO |

## WIK-02 — Module Wiki 1.0.0 : structure, réglages, BookStack dans le portail

| # | Critère | Vérif. |
|---|---|---|
| WIK-02.1 | Réglages enregistrés (adresse HTTPS en production, jeton, mode d'ouverture) et journalisés ; secret chiffré, jamais réaffiché ni journalisé ; secret vide = conservé ; « Retirer le jeton » l'efface (`WikiTest::testReglagesEtSecretChiffre`) | AUTO |
| WIK-02.2 | Essai de connexion : réussi, jeton refusé, permission manquante, injoignable, autre chose que BookStack, chacun avec son message ; secret masqué dans la trace (`WikiTest::testEssaiDeConnexion`, `BookStackTest`) | AUTO |
| WIK-02.3 | `/wiki` réservée à `wiki.acceder` ; cadre avec `frame-src` limité à l'origine de BookStack ; lien de secours ; redirection si « à la place de la page » (`WikiTest::testBookStackDansLePortail`, `testNonConfigureEtDroits`, `MatriceAccesTest`) | AUTO |
| WIK-02.4 | Aide présente ; `composer test`, `composer analyse` verts (`ContenuAideTest` couvre `aide:verifier`) | AUTO |
| WIK-02.5 | VPS : BookStack affiché dans le portail, essai de connexion réussi avec un vrai jeton | VPS |

## CORE-53 — Profils d'application connectée fournis par les modules (ADR 0049)

| # | Critère | Vérif. |
|---|---|---|
| CORE-53.1 | Sans profil : jetons et `userinfo` identiques à avant, groupes en objets (`ProfilsApplicationsTest::testGroupesAuFormatDuProfilEtModuleDesactive`, `FournisseurIdentiteTest`) | AUTO |
| CORE-53.2 | Profil `noms` : `groups` en liste de noms dans le jeton d'identité et `userinfo` | AUTO |
| CORE-53.3 | Application proposée : récapitulatif, rien de créé avant validation, profil introuvable ou mal déclaré → 404, retour local seulement, secret et configuration affichés une fois (création et renouvellement), origine et profil enregistrés, journal sans secret ; réservé à l'administrateur (`testRecapitulatifPuisCreationValideeParLAdministrateur`, `testReserveALAdministrateur`, `ProfilApplicationTest`) | AUTO |
| CORE-53.4 | Module d'origine désactivé : connexion maintenue, profil par défaut, « Profil indisponible » dans la liste | AUTO |
| CORE-53.5 | `composer test`, `composer analyse` verts | AUTO |
| CORE-53.6 | VPS : validé par Eric le 10/12/2026 | VPS |

## WIK-03 — Connexion unique à BookStack

| # | Critère | Vérif. |
|---|---|---|
| WIK-03.1 | Réglages › **Créer la connexion unique** mène au récapitulatif du noyau (profil `wiki.bookstack`, adresse de BookStack, retour aux réglages) ; l'application créée porte le profil et l'origine « wiki » ; bloc `.env` complet (OIDC, `AUTH_AUTO_INITIATE`, groupes, `ALLOWED_IFRAME_HOSTS`) ; état affiché dans les réglages (`WikiTest::testConnexionUniqueProposeeParLeModule`) | AUTO |
| WIK-03.2 | Groupes en liste de noms pour un profil `noms` (`ProfilsApplicationsTest`, CORE-53) | AUTO |
| WIK-03.3 | VPS : un membre ouvre `/wiki` et se retrouve connecté à BookStack dans le cadre avec ses rôles ; un compte désactivé ne peut plus s'y connecter — validé par Eric le 10/12/2026 | VPS |

## CORE-43 — Mot de passe oublié (ADR 0044)

| # | Critère | Vérif. |
|---|---|---|
| CORE-43.1 | Compte existant, inexistant, sans adresse ou désactivé : même réponse ; un courriel programmé dans le premier cas seulement (`MotDePasseOublieTest::testMemeReponsePourTousLesComptesEtCourrielSeulementPourUnCompteValable`) | AUTO |
| CORE-43.2 | Lien valable : mot de passe changé, anciennes sessions fermées, jetons des applications révoqués (`FinAcces`), journal, alerte programmée, connexion directe (`testLienValableMotDePasseChangeConnexionDirecteEtAutresAppareilsDeconnectes`, `testAlerteAChaqueChangementDeMotDePasseSansJamaisLeMotDePasse`) | AUTO |
| CORE-43.3 | Enregistrement en échec : aucune session ouverte (`testEnregistrementEnEchecAucuneSessionOuverte`) | AUTO |
| CORE-43.4 | Lien expiré, réutilisé, annulé ou inconnu : même message ; deux envois simultanés → un seul réussit (`testLienExpireReutiliseAnnuleOuInconnuMemeMessage`, `testDeuxEnvoisSimultanesUnSeulReussit`) | AUTO |
| CORE-43.5 | Le jeton n'apparaît ni dans `courriels_sortants` après envoi, ni dans les logs, ni dans le journal (`testLeJetonNApparaitNiDansLaBoiteDEnvoiNiDansLesLogsNiDansLeJournal`) | AUTO |
| CORE-43.6 | Courriels désactivés, ou production sans HTTPS : lien masqué, `/mot-de-passe/oublie` répond 404 (`testLienMasqueEt404QuandLaFonctionEstIndisponible`) | AUTO |
| CORE-43.7 | Limites par compte et par IP sans bloquer la connexion ; désactivation et anonymisation annulent les liens ; purge (`testLimitesParCompteEtParAdresseIpSansBloquerLaConnexion`, `testDesactivationEtAnonymisationAnnulentLesLiensPuisPurge`, `JetonUniqueTest`) | AUTO |
| CORE-43.8 | `composer test`, `composer analyse`, aide (`ContenuAideTest`) verts | AUTO |
| CORE-43.9 | VPS : lien reçu, mot de passe changé, connecté directement, autre appareil déconnecté, alerte reçue — validé par Eric le 10/12/2026 | VPS |

## CORE-44 — Invitations des nouveaux comptes (ADR 0044)

| # | Critère | Vérif. |
|---|---|---|
| CORE-44.1 | Invitation proposée par défaut quand les courriels sont actifs ; compte créé avec un mot de passe que personne ne connaît, journal `invitation_envoyee` (l'administrateur), courriel avec l'identifiant et un lien de 7 jours, effacé de la boîte d'envoi (`InvitationsTest::testInvitationEnvoyeeCompteBloqueJusquALAcceptationPuisConnexionDirecte`) | AUTO |
| CORE-44.2 | Le compte invité ne peut pas se connecter avant acceptation ; acceptation par la page « Choisir votre mot de passe », connexion directe, journal `invitation_acceptee`, pas d'alerte, lien à usage unique (même test) | AUTO |
| CORE-44.3 | Renvoi : nouveau lien, l'ancien annulé ; expiration : lien refusé, « Invitation expirée », renvoi possible ; renvoi réservé à l'administrateur des comptes et à un compte avec invitation en attente (`testRenvoiAnnuleLAncienLienEtExpiration`) | AUTO |
| CORE-44.4 | Sans courriels ou sans adresse : invitation refusée, mot de passe provisoire toujours possible ; adresse de plus de 190 caractères refusée sur le champ (`testInvitationImpossibleSansCourrielsOuSansAdresse`, `testAdresseTropLonguePourLEnvoiRefuseeDansLeFormulaire`) | AUTO |
| CORE-44.4 bis | Renvoi pendant une acceptation (deux processus) : le renvoi attend puis refuse, aucun nouveau lien (`testRenvoiPendantLAcceptationNeRemplacePasUneInvitationAcceptee`) | AUTO |
| CORE-44.5 | Un mot de passe provisoire annule l'invitation ; la purge garde une invitation en attente, sans son adresse IP (`testMotDePasseProvisoireAnnuleLInvitationEtLaPurgeGardeUneInvitationEnAttente`) | AUTO |
| CORE-44.6 | `composer test`, `composer analyse`, aide (`ContenuAideTest`) verts | AUTO |
| CORE-44.7 | VPS : une personne invitée choisit son mot de passe sans que l'administrateur le connaisse — validé par Eric le 10/12/2026 | VPS |

## CTL-01 — Module Gestion du catalogue 1.0.0

| # | Critère | Vérif. |
|---|---|---|
| CTL-01.1 | En production, le module est Indisponible et rien n'en est chargé (`GestionCatalogueTest`, tests noyau CORE-46) | AUTO |
| CTL-01.2 | Publication d'une version vers GitHub et SFTP, vérification des deux adresses et reprise après coupure, contre des transports enregistrés (`GestionCatalogueTest`, `CatalogueBloboraTest`) | AUTO |
| CTL-01.3 | Renouvellement automatique dès J-10, « À faire » sans secrets mémorisés ou en cas d'échec, urgent à J-3 (`GestionCatalogueTest`) | AUTO |
| CTL-01.4 | Poste d'Eric : réglages du serveur enregistrés, clé SSH dédiée générée par le module, installée sur un compte SFTP enfermé du VPS, **Tester la connexion** réussi (catalogue en ligne trouvé). Publication et renouvellement réels **par le module** non exécutés : clé du projet et jeton GitHub non saisis ; la 1.36.0 a été publiée le même jour en ligne de commande. Critère déclaré validé par Eric le 11/12/2026 | POSTE |

## GIT-01 — Module Gestion Git : adaptateur Portal en lecture seule

| # | Critère | Vérif. |
|---|---|---|
| GIT-01.1 | Le module n'est pas chargé en production et l'est en recette (`testLeModuleNEstPasChargeEnProduction`, tests noyau ADR 0045) | AUTO |
| GIT-01.2 | Dépôts listés exclusivement depuis la configuration serveur ; liste, état, branches, historique et résumé des modifications bornés et fonctionnels (`ConsultationGitTest`, `testLAdministrateurConsulteChaqueVueDuDepot`) | AUTO |
| GIT-01.3 | Permission refusée (Contributeur, Gestionnaire, appel direct du service sans permission) : 403 et aucun lancement de Git ; refus journalisés (`testSansPermissionAucunProcessusGitNeDemarre`) | AUTO |
| GIT-01.4 | Identifiants inconnus ou mal formés, chemins hors racine et liens symboliques refusés sans lancer Git (`testUnDepotInconnuOuMalFormeNeLancePasGit`, `ConfigurationGitTest`) | AUTO |
| GIT-01.5 | Aucun shell ; arguments en table blanche ; délai, sorties et environnement bornés ; configuration piégée du dépôt neutralisée (`ExecuteurProcessusTest`, `ConsultationGitTest`) | AUTO |
| GIT-01.6 | Noms de branches, de fichiers, auteurs et messages hostiles échappés ; ni chemin absolu ni adresse électronique dans les pages (`testLAdministrateurConsulteChaqueVueDuDepot`) | AUTO |
| GIT-01.7 | Chaque consultation journalisée (acteur, identifiant de requête, opération, dépôt, environnement, résultat, durée), sans chemin ni contenu (`testChaqueConsultationEstJournaliseeSansChemin`) | AUTO |
| GIT-01.8 | Verrou par dépôt : lectures simultanées sans attente, écriture exclusive, attente bornée puis `OPERATION_TIMEOUT` / `repository_locked` sans lancer Git (`VerrouDepotTest`, `testUnDepotVerrouilleEnEcritureFaitAttendrePuisRenoncer`) | AUTO |
| GIT-01.9 | Configuration absente : pages affichées sans erreur serveur, raison donnée par le diagnostic (`testUneConfigurationAbsenteEstSignaleeSansErreurServeur`) | AUTO |
| GIT-01.10 | `composer test`, `composer analyse`, `composer cs`, aide (`ContenuAideTest`) verts | AUTO |
| GIT-01.11 | Relecture de l'interface et du parcours sur un portail hors production | VPS |

## CORE-63 — Nouvelle clé de signature du catalogue

| # | Critère | Vérif. |
|---|---|---|
| CORE-63.1 | `noyau.json` livre la nouvelle clé publique ; `php bin/catalogue empreinte` affiche FC75 E868 47DB 17B9 2187 20CE 1EB5 E3A3 (`CleCatalogueTest`) | AUTO |
| CORE-63.2 | Un catalogue signé avec la nouvelle clé privée est vérifié avec la clé de `noyau.json` (`bin/catalogue verifier`) | MANUEL |
| CORE-63.3 | Aide et CHANGELOG donnent la nouvelle empreinte et la consigne de mise à jour manuelle des portails 1.34.1 et antérieurs | MANUEL |
| CORE-63.4 | `composer test`, `composer analyse`, `composer cs` verts | AUTO |

## CORE-62 — Qualités des tiers fournies par les modules (ADR 0055)

| # | Critère | Vérif. |
|---|---|---|
| CORE-62.1 | Noyau seul : seules « Partenaire » et « Fournisseur » sont proposées ; les cinq qualités associatives existent, marquées `fournie_par_module` (`QualitesTiersTest::testLeNoyauSeulNeProposeQueDesQualitesNeutres`) | AUTO |
| CORE-62.2 | Stock actif : emprunteur, acquéreur, donateur en plus ; Stock et Adhérents : toutes (`testChaqueModuleActifAjouteSesQualites`) | AUTO |
| CORE-62.3 | Module désactivé : la qualité reste sur la fiche et cochée dans le formulaire de ce tiers, n'est plus proposée à un nouveau tiers, est refusée à la saisie (`testUneQualiteDUnModuleInactifResteSurLaFicheSansEtreProposee`) | AUTO |
| CORE-62.4 | Qualité déclarée absente recréée ; libellé renommé et désactivation respectés (`testUneQualiteDeclareeAbsenteEstCreeeEtLesChoixDeLAdministrateurSontGardes`, `testActiverUnModuleCreeSesQualitesTouteDeSuite`) | AUTO |
| CORE-62.5 | Listes : pastille « Module », suppression refusée, désactivation possible (`testUneQualiteFournieParUnModuleNeSeSupprimePas`) | AUTO |
| CORE-62.6 | Manifeste : `qualites_tiers` validé (code, libellé, champ inconnu), Stock et Adhérents déclarent les leurs (`ManifesteTest::testQualitesTiers`, `testLesModulesOfficielsDeclarentLeursQualitesTiers`) | AUTO |
| CORE-62.7 | `composer test`, `composer analyse`, `composer cs` verts | AUTO |
| CORE-62.8 | VPS : migration `core/0025` sur la base de Léognan, qualités existantes conservées, formulaire Tiers inchangé avec Stock et Adhérents actifs | VPS |

## VDE-04 — Migration de rétention des anciens enfants du Vestiaire (Vestiaire 1.3.0)

| # | Critère | Vérif. |
|---|---|---|
| VDE-04.1 | Reprise terminée (tables vides) : la migration `vestiaire_enfants/0004` supprime `vestiaire_enfants_enfants`, `vestiaire_enfants_enfants_foyers` et `vetements.enfant_id`, garde `enfant_ref`, est enregistrée et plus rien n'est en attente (`RetentionEnfantsTest::testRepriseTermineeLaStructureVideEstSupprimee`) | AUTO |
| VDE-04.2 | Il reste un ancien enfant : échec clair (reprise non terminée, installer d'abord la 1.2.x), rien supprimé, aucun enfant perdu, migration toujours en attente (`testRepriseInacheveeEchecClairSansRienSupprimer`) | AUTO |
| VDE-04.3 | Un vêtement encore lié à un ancien enfant bloque aussi la migration sans rien perdre (`testVetementEncoreLieAUnAncienEnfantBloqueAussi`) | AUTO |
| VDE-04.4 | Installation neuve : les migrations 0001 à 0004 passent, les anciennes tables n'existent pas ; le Vestiaire lit les enfants uniquement par `EnfantsInterface` et `enfant_ref` (`VestiaireEnfantsTest`, suite complète) | AUTO |
| VDE-04.5 | Tâche, commande, route `POST /admin/vestiaire-enfants/reprise` et écran de reprise retirés ; les réglages gardent le lien vers Famille (`testChacunNeVoitQueLesVetementsDesEnfantsQuIlVoit`) | AUTO |
| VDE-04.6 | Démonstration chargée puis supprimée sans toucher au réel (`testDemonstrationChargeeEtSupprimeeSansToucherAuReel`) | AUTO |
| VDE-04.7 | Sur une copie locale d'une base en 1.2.0 (reprise faite) : `bin/console migrate` applique 0004, vêtements et prénoms intacts | LOCAL |
| VDE-04.8 | Aide (`enfants.md`, `reglages.md`, `presentation.md`, nouveautés 1.3.0), `MODULE.md`, `DATABASE.md`, `CHANGELOG.md` à jour | DOC |

## VDE-03 — Enfants du Vestiaire repris dans le module Famille (Vestiaire 1.2.0)

| # | Critère | Vérif. |
|---|---|---|
| VDE-03.1 | Migration `vestiaire_enfants/0003` de schéma seul, sans condition : `famille_enfant_id`, `vetements.enfant_ref` sans clé étrangère, `enfant_id` facultatif et sans clé étrangère ; le Vestiaire déclare la dépendance `famille >=1.1` (`ManifesteTest`, `modules:verifier`) | AUTO |
| VDE-03.2 | Reprise sur un jeu connu (3 enfants : un archivé sans date, un à la corbeille, un déjà présent dans Famille ; 2 foyers) : 2 créations, 1 rapprochement qui ajoute le compte manquant sans en retirer, état et corbeille recopiés, première couleur libre, vêtements pointant l'enfant du référentiel, journal `reprise` et `vidage` sans prénom (`RepriseEnfantsTest::testRepriseRapprocheCreeBasculeEtVide`) | AUTO |
| VDE-03.3 | Fin de reprise : contrôle, paramètre `vestiaire_enfants.enfants_repris` = 1 et anciennes tables vidées dans une transaction ; relancer ne fait plus rien ; la commande `vestiaire_enfants:reprendre-enfants` sort en succès | AUTO |
| VDE-03.4 | Un refus de Famille laisse la reprise inachevée sans rien vider ni basculer ; le Vestiaire fonctionne comme avant (`testErreurDImportLaisseLaRepriseInacheveeSansRienPerdre`) | AUTO |
| VDE-03.5 | Écran d'administration : avancement et « Relancer la reprise » pour `vestiaire_enfants.gerer`, 403 pour un parent (`testEcranDAdministrationRelanceLaReprise`) | AUTO |
| VDE-03.6 | Après la reprise, un compte ne voit que les vêtements des enfants qu'il voit (liste, fiche, API, choix de l'enfant, enregistrement refusé pour un enfant non visible) ; le gestionnaire voit tout ; les anciennes adresses des enfants mènent à Famille ; permission `vestiaire_enfants.enfants` retirée (`VestiaireEnfantsTest::testChacunNeVoitQueLesVetementsDesEnfantsQuIlVoit`) | AUTO |
| VDE-03.7 | Démonstration : enfants de Famille (Léa, Tom) et Jade créée par le contrat d'import ; chargée puis supprimée sans toucher au réel (`testDemonstrationChargeeEtSupprimeeSansToucherAuReel`) | AUTO |
| VDE-03.10 | Deux reprises ne tournent jamais en même temps (verrou nommé commun à la tâche, à l'écran et à la commande) ; un enfant repris entre-temps est sauté sans doublon (`testDeuxReprisesNeTournentJamaisEnMemeTemps`) ; un vêtement réel d'un enfant de démo bloque la suppression de la démo | AUTO |
| VDE-03.8 | Sur une copie locale d'une base avec des enfants du Vestiaire : mise à jour, reprise automatique (ou relance), vêtements et prénoms intacts, chacun voit les vêtements de ses enfants | LOCAL |
| VDE-03.9 | Aide (`enfants.md`, `reglages.md`, `presentation.md`, nouveautés 1.2.0), `MODULE.md`, `DATABASE.md`, `PRIVACY.md` à jour | DOC |

## CORE-66 — Contrat d'import des enfants vers le référentiel commun (noyau 1.38.0, Famille 1.1.0)

| # | Critère | Vérif. |
|---|---|---|
| CORE-66.1 | Sans Famille, `chercher`, `creer` et `rattacher` refusent avec `core.referentiel.import_indisponible` (`Unit\Famille\ImportEnfantsTest`) | AUTO |
| CORE-66.2 | `chercher` trouve l'enfant par prénom sans casse, accents ni espaces, même date (ou toutes deux vides) et au moins un compte commun ; ignore la corbeille ; rien sans compte commun | AUTO |
| CORE-66.3 | `creer` recopie état, corbeille, `is_demo`, prend la première couleur libre, ignore les comptes inexistants ou anonymisés, refuse une saisie invalide sans rien écrire, journalise `import` sans prénom ni date | AUTO |
| CORE-66.4 | `rattacher` ajoute seulement les comptes manquants, n'en retire aucun, journalise ; enfant introuvable refusé | AUTO |
| CORE-66.5 | Contrat décrit dans `docs/DEVELOPPER_UN_MODULE.md` et `modules/famille/MODULE.md` | DOC |

## JOU-05 — Coffre à jouets 1.3.0 : prêts, rappels, consultation publique minimale

| # | Critère | Vérif. |
|---|---|---|
| JOU-05.1 | Prêter un ou plusieurs jouets (tout ou rien) ; date de début future refusée ; durée proposée par le réglage (30 jours par défaut, journalisé) | AUTO |
| JOU-05.2 | Un second prêt en cours est refusé, même en contournant le service (index unique) | AUTO |
| JOU-05.3 | Retour (l'état indiqué devient l'état du jouet) et prolongation journalisés ; onglets En cours / En retard / Rendus | AUTO |
| JOU-05.4 | Un prêt en retard apparaît dans « À faire » et sur l'accueil de l'espace ; la tâche `coffre_jouets.rappels` écrit à l'auteur du prêt au plus une fois par semaine, jamais à l'emprunteur, rien si les courriels sont désactivés | AUTO |
| JOU-05.5 | Le Lecteur voit « prêté », jamais l'emprunteur ; 403 sur les prêts et leurs écritures | AUTO |
| JOU-05.6 | Consultation publique fermée par défaut (lien court et fiche publique → connexion) ; ouverte, seuls les jouets proposés en possession sont montrés avec photo, nom, catégorie et état, jamais de montant ni de note ; `noindex` | AUTO |
| JOU-05.7 | Notices PDF : reportées, *Dépend de : CORE-65* (notices en images) | DOC |
| JOU-05.8 | Validation visuelle en local par Eric (prêt depuis la fiche et en sélection, retour, consultation publique) | LOCAL |

## JOU-04 — Coffre à jouets 1.2.0 : tableau de bord et comparateur

| # | Critère | Vérif. |
|---|---|---|
| JOU-04.1 | Cocher ou décocher un critère recalcule indicateurs, podium et graphiques ; sans script, « Appliquer » donne le même résultat (critères dans l'adresse) | AUTO + LOCAL |
| JOU-04.2 | Sur un jeu d'essai connu, les totaux par proche, l'écart direct (€ et %) et la remise moyenne sont exacts au centime et à l'unité (`StatistiquesTest`) | AUTO |
| JOU-04.3 | Chaque graphique a son tableau des valeurs (exportable en CSV) et reste lisible sans les couleurs (libellés directs, légende textuelle, tirets) | AUTO + LOCAL |
| JOU-04.4 | Un Lecteur reçoit 403 sur le tableau de bord, ses mises à jour et ses exports ; son accueil ne montre aucun montant (`TableauDeBordTest`) | AUTO |
| JOU-04.5 | Tests, analyse statique, style et `modules:verifier` verts ; validation visuelle en local par Eric à faire (pilotage automatique) | AUTO + LOCAL |

## JOU-03 — Coffre à jouets 1.1.0 : filtres, vues enregistrées, export CSV

| # | Critère | Vérif. |
|---|---|---|
| JOU-03.1 | « Enfant A ET (Noël OU Anniversaire) » renvoie exactement les jouets attendus ; le compteur suit ; « Réinitialiser » vide tous les filtres (`FiltresExportTest`) | AUTO |
| JOU-03.2 | Un filtre de prix passé par un Lecteur est ignoré ; l'export lui est refusé (403) | AUTO |
| JOU-03.3 | L'export CSV suit les filtres et les droits (montants seulement avec `coffre_jouets.montants`) | AUTO |
| JOU-03.4 | Vues enregistrées personnelles et partagées sur la liste des jouets | AUTO |
| JOU-03.5 | Tests, analyse statique, style et `modules:verifier` verts ; validation visuelle en local par Eric à faire (pilotage automatique) | AUTO + LOCAL |

## JOU-02 — Module Coffre à jouets 1.0.0

| # | Critère | Vérif. |
|---|---|---|
| JOU-02.1 | Un jouet se crée avec son seul nom et son coffre ; sans l'un des deux, refus avec message ; la fiche est « à compléter » et apparaît dans « À faire » | AUTO |
| JOU-02.2 | Sur smartphone, seuls nom, coffre, prix, origine et photos sont visibles ; le reste est replié ; le formulaire marche sans script | AUTO + LOCAL |
| JOU-02.3 | Trois proches à 60 € donnent trois parts de 20 € ; une répartition saisie dont la somme diffère du prix est refusée ; « Achat direct » et proches sont exclusifs | AUTO |
| JOU-02.4 | L'écart est calculé, jamais saisi, seulement si les deux prix existent | AUTO |
| JOU-02.5 | Un transfert garde le coffre initial, crée un mouvement et une ligne de journal ; refusé vers le même coffre ou pour un jouet sorti | AUTO |
| JOU-02.6 | Une sortie est refusée pour un jouet prêté ; son annulation exige un motif et ramène le jouet dans son coffre | AUTO |
| JOU-02.7 | Un fichier autre que JPEG, PNG, WebP est refusé ; les métadonnées des photos sont retirées (service du noyau) | AUTO |
| JOU-02.8 | Un Lecteur ne voit aucun montant, ni dans les pages, ni dans la recherche globale ; ses écritures sont refusées (403) | AUTO |
| JOU-02.9 | Le module ne lit aucune table d'un autre composant ; les enfants viennent du contrat `EnfantsInterface` | AUTO |
| JOU-02.10 | La démonstration se charge et se supprime sans toucher aux données réelles ; chaque écran a son article d'aide | AUTO |
| JOU-02.11 | `composer test` (hors échec préexistant de `FichiersTest`), `composer analyse`, `composer cs`, `modules:verifier` verts ; validation visuelle en local à faire par Eric (fusion en pilotage automatique, décision du 12/12/2026) | AUTO + LOCAL |

## FAM-01 — Module Famille 1.0.0 et contrat du noyau des enfants

| # | Critère | Vérif. |
|---|---|---|
| FAM-01.1 | Sans module Famille, le contrat `EnfantsInterface` est vide (`disponible()` faux) et aucun module existant ne change de comportement | AUTO |
| FAM-01.2 | Un parent ajoute un enfant et y est rattaché d'office ; il ne peut pas se détacher lui-même ; il ne voit ni ne trouve les enfants des autres foyers (liste, fiche 404, recherche, contrat) | AUTO + LOCAL |
| FAM-01.3 | Le gestionnaire voit tous les enfants et choisit le compte de l'enfant ; un compte n'est celui que d'un seul enfant ; l'enfant voit sa fiche sans la modifier | AUTO + LOCAL |
| FAM-01.4 | Archivage et réactivation ; corbeille refusée tant qu'un module déclare une utilisation ; restauration et suppression définitive par la corbeille du portail (photo, rattachements, compte retirés ; journal conservé) | AUTO + LOCAL |
| FAM-01.5 | L'anonymisation d'un compte retire ses rattachements, y compris si le module était désactivé (lecture du contrat + tâche quotidienne de rattrapage) | AUTO + LOCAL |
| FAM-01.6 | Photo ré-encodée sans métadonnées, servie seulement aux comptes qui voient l'enfant, jamais publique ; journal sans prénom ni date de naissance (`E-12`) | AUTO + LOCAL |
| FAM-01.7 | Démonstration chargée avant celle des autres modules et supprimée sans toucher aux données réelles ; aide complète (`ContenuAideTest`) | AUTO |
| FAM-01.8 | `composer test` (hors échec préexistant de `FichiersTest`), `composer analyse`, `composer cs`, `modules:verifier` verts ; validation fonctionnelle en local par Eric le 12/12/2026 | AUTO + LOCAL |

## CORE-64 — Référentiel commun des enfants : spécification et ADR 0056

| # | Critère | Vérif. |
|---|---|---|
| CORE-64.1 | Décisions d'Eric du 11/12/2026 appliquées : module Famille derrière un contrat du noyau, gestion par les parents pour leurs enfants, 0 à n comptes rattachés, prénom, date de naissance, couleur, photo, compte de l'enfant (`docs/specifications/referentiel-enfants.md` §2) | DOC |
| CORE-64.2 | Contrat en lecture seule, visibilité, `LiensEnfantsInterface`, événements, références sans clé étrangère, comportement sans Famille (§3) | DOC |
| CORE-64.3 | Écrans, droits, sécurité, données personnelles, démonstration et critères de FAM-01 (`modules/famille/SPECIFICATION.md`) ; ADR 0056 et `ARCHITECTURE.md` | DOC |
| CORE-64.4 | Spécification et ADR validées explicitement par Eric le 11/12/2026 | DOC |

## SCO-11 — Vie scolaire 1.7.0 : quatre opérations et niveaux du CP à la 6e

| # | Critère | Vérif. |
|---|---|---|
| SCO-11.1 | Chaque compétence donne un résultat juste (recalculé depuis l'énoncé affiché), positif et saisissable, et 4 choix différents dont un seul bon | AUTO (Node) |
| SCO-11.2 | Chaque classe a des compétences pour les quatre opérations ; nombres entiers jusqu'à 100 au CP, 1 000 au CE1, 10 000 au CE2 ; aucun signe ÷ avant le CE2 | AUTO (Node) |
| SCO-11.3 | Plusieurs opérations : à parts égales ; jamais deux fois de suite le même calcul | AUTO (Node) |
| SCO-11.4 | Tables au choix pour les quatre opérations, sans division par zéro | AUTO (Node) |
| SCO-11.5 | Une compétence du moteur a un libellé dans la page, et inversement ; mêmes classes des deux côtés | AUTO |
| SCO-11.6 | Parties complètes en saisie (réponses décimales) et en QCM chronométré ; réglages, jeu et fin utilisables à 375 px | MANUEL |

## SCO-10 — Vie scolaire 1.6.0 : exercices de calcul mental

| # | Critère | Vérif. |
|---|---|---|
| SCO-10.1 | Une table donne ses 11 opérations, dans l'ordre ou au hasard ; plusieurs tables donnent le nombre choisi, sans répétition avant épuisement ni deux fois de suite | AUTO (Node) |
| SCO-10.2 | Le QCM propose 4 réponses différentes dont une seule bonne, pour toutes les opérations des 10 tables | AUTO (Node) |
| SCO-10.3 | Paliers du score (80 % et 50 % compris) et couleurs du temps, du violet au jaune | AUTO (Node) |
| SCO-10.4 | Pages ouvertes au compte de l'enfant et sans module Famille, fermées sans connexion ; textes traduits, images présentes | AUTO |
| SCO-10.5 | Partie complète en saisie et en QCM, avec et sans chronomètre : passage à la suite après validation ou temps écoulé, correction, score, animation, « Revoir mes erreurs » | MANUEL |
| SCO-10.6 | Réglages, jeu et fin utilisables à 375 px et au clavier ; image fixe si les animations sont réduites | MANUEL |

## SCO-07 — Vie scolaire 1.5.0 : photos de classe et identification

| # | Critère | Vérif. |
|---|---|---|
| SCO-07.1 | Les repères restent en place quelle que soit la taille d'affichage : calque aux proportions de l'image, positions relatives | AUTO + MANUEL |
| SCO-07.2 | Le réglage « Prénom et initiale » masque le nom des camarades et des adultes saisis en texte partout (fiche, liste, filtre, recherche), pas celui des enfants de la famille | AUTO |
| SCO-07.3 | Image et fiche servies selon la visibilité des enfants : parent et compte de l'enfant oui, autre compte 404 ; `private, no-store` ; aucun UUID dans la page ; `/media/{uuid}` et sa miniature répondent 403 à tous, pour les photos de classe comme pour les souvenirs ; le compte de l'enfant ne modifie pas | AUTO |
| SCO-07.4 | « À identifier » (repère sans nom, ou aucun repère depuis moins de 60 jours) dans « À faire » et le filtre ; saisie refusée : position hors de la photo, prénom manquant, enfant non visible, enfants d'années différentes ; 409 sur un repère modifié entre-temps | AUTO |
| SCO-07.5 | Une photo partagée par deux enfants reste à l'autre quand une inscription est supprimée ; suppression définitive : image, repères et noms effacés ; démonstration chargée et supprimée ; journal sans nom de camarade | AUTO |
| SCO-07.6 | Liste, fiche, formulaire, identification (toucher pour placer) et réglage utilisables à 375 px | MANUEL |
| SCO-07.7 | Une position saisie est toujours un pourcentage, même sous 1 % ; un repère portant un enfant non visible du compte se déplace sans perdre cet enfant, dont ni le nom ni l'identifiant n'apparaissent | AUTO |

## SCO-09 — Vie scolaire 1.4.0 : souvenirs de sorties et carnet de l'année

| # | Critère | Vérif. |
|---|---|---|
| SCO-09.1 | Chaque photo du souvenir est servie selon la visibilité de l'enfant : parent et compte de l'enfant oui, autre compte 404, photo d'une autre sortie 404, `private, no-store`, aucun UUID de fichier dans la page | AUTO |
| SCO-09.2 | Pas de souvenir avant le jour de la sortie ; le compte de l'enfant ne modifie pas | AUTO |
| SCO-09.3 | Récit et mots d'enfants enregistrés, modification concurrente → 409 | AUTO |
| SCO-09.4 | Le carnet montre les sorties passées des enfants visibles, pas les sorties à venir ni celles d'enfants non visibles | AUTO |
| SCO-09.5 | Retrait d'une photo ; suppression définitive de la sortie ou de l'inscription : photos et fichiers effacés | AUTO |
| SCO-09.6 | Fiche souvenir, formulaire et carnet utilisables à 375 px | MANUEL |

## SCO-08 — Vie scolaire 1.3.0 : sorties scolaires et accompagnement

| # | Critère | Vérif. |
|---|---|---|
| SCO-08.1 | Le statut d'accompagnement d'un parent est visible des autres parents de l'enfant et de personne d'autre (ni gestionnaire non rattaché, ni compte d'un autre enfant, ni journal) | AUTO |
| SCO-08.2 | Saisie refusée : coût invalide, retour avant le départ, lien non `https`, date de réponse après la sortie | AUTO |
| SCO-08.3 | La sortie apparaît dans la semaine et dans « À faire » tant que le parent n'a pas répondu | AUTO |
| SCO-08.4 | Le rappel de la veille annonce la sortie et son matériel | AUTO |
| SCO-08.5 | Modification concurrente → 409 ; seuls les champs changés sont journalisés ; corbeille et restauration | AUTO |
| SCO-08.6 | Liste, fiche, formulaire et réponse utilisables à 375 px | MANUEL |

## SCO-04 — Vie scolaire 1.2.0 : liens scolaires et renvois KeePass

| # | Critère | Vérif. |
|---|---|---|
| SCO-04.1 | Un lien non `https` est refusé, comme une adresse avec identifiant (`https://nom:secret@…`) | AUTO |
| SCO-04.2 | Interrupteur fermé : aucun lien ni renvoi pour un Lecteur, y compris dans la recherche ; ouvert, seulement les liens qui concernent cet enfant | AUTO |
| SCO-04.3 | Un Contributeur ne vise que des enfants qu'il voit et ne voit pas un lien réservé à un enfant qu'il ne voit pas (404) | AUTO |
| SCO-04.4 | Modification concurrente → 409 ; corbeille et restauration journalisées | AUTO |
| SCO-04.5 | Aucun champ ne demande d'identifiant ni de mot de passe ; le formulaire et l'aide le rappellent | MANUEL |
| SCO-04.6 | Liste et formulaire utilisables à 375 px | MANUEL |

## SCO-03 — Vie scolaire 1.1.0 : hébergement du jour

| # | Critère | Vérif. |
|---|---|---|
| SCO-03.1 | Sans fournisseur d'hébergement, aucune ligne ni message | AUTO |
| SCO-03.2 | Avec un fournisseur, le libellé du jour (« Nuit : chez Papa ») s'affiche sur la carte du jour | AUTO |
| SCO-03.3 | Une erreur du fournisseur n'empêche pas l'affichage : la ligne est omise | AUTO |

## CORE-68 — Contrat d'hébergement de l'enfant

| # | Critère | Vérif. |
|---|---|---|
| CORE-68.1 | Sans module fournisseur, le conteneur donne l'implémentation neutre : `disponible()` faux, aucune journée | AUTO |
| CORE-68.2 | Un hébergement a un libellé court non vide (60 caractères au plus) et au plus une valeur par jour ; un jour inconnu est absent | AUTO |
| CORE-68.3 | Le contrat est décrit dans `docs/DEVELOPPER_UN_MODULE.md` (visibilité, jours inconnus, erreur du fournisseur) | DOC |

## SCO-02 — Vie scolaire 1.0.0 : socle scolaire et planning

| # | Critère | Vérif. |
|---|---|---|
| SCO-02.1 | Un enfant non visible du compte n'apparaît nulle part (pages, tuile, « À faire », recherche, courriels) ; son adresse directe renvoie 404 | AUTO |
| SCO-02.2 | Deux inscriptions d'un même enfant sur une même année sont refusées ; deux créneaux qui se chevauchent aussi (A et B compatibles) | AUTO |
| SCO-02.3 | La semaine A/B d'une date est juste de part et d'autre d'un changement d'année civile et sans alternance | AUTO |
| SCO-02.4 | Les heures effectives d'arrivée et de sortie tiennent compte d'un professeur absent en première ou en dernière heure et des heures annoncées | AUTO |
| SCO-02.5 | Le rappel part une seule fois par jour et par parent rattaché, à partir de l'heure réglée, même si le planificateur passe plusieurs fois ; aucun courriel s'il n'y a rien ; un parent qui a coupé le rappel ne reçoit rien ; courriel sans classe ni établissement | AUTO |
| SCO-02.6 | Aucun envoi depuis une copie d'essai (garde d'environnement de la boîte d'envoi du noyau, ADR 0043) | AUTO (noyau) |
| SCO-02.7 | Le compte personnel d'un enfant coche « Fait » sur ses devoirs et rien d'autre ; toute autre écriture d'un Lecteur → 403 | AUTO |
| SCO-02.8 | Les interrupteurs de l'accès de l'enfant sont fermés par défaut et leur changement est journalisé | AUTO |
| SCO-02.9 | Sans module Famille, l'espace affiche une invitation et aucune erreur | AUTO |
| SCO-02.10 | Deux modifications simultanées donnent un conflit 409 et un message clair | AUTO |
| SCO-02.11 | La démonstration se charge et se supprime sans toucher aux données réelles | AUTO |
| SCO-02.12 | Chaque écran a son article d'aide (`ContenuAideTest`) | AUTO |
| SCO-02.13 | Chaque écran reste utilisable à 375 px de large | LOCAL |

## SCO-01 — Spécification du module Vie scolaire

| # | Critère | Vérif. |
|---|---|---|
| SCO-01.1 | Les questions ouvertes d'ID-49 sont arbitrées par Eric le 20/12/2026, et les choix propres à la spécification signalés comme tels (`modules/sco/SPECIFICATION.md` §1) | DOC |
| SCO-01.2 | La version 1.0.0 est assez détaillée pour être codée : règles, calculs, droits, critères (§4, §11, §16) | DOC |
| SCO-01.3 | Chaque fonction d'ID-49 est affectée à une tâche, SCO-02 à SCO-09, ou son écart est écrit (§1, §15) ; le « Vault CORE » est remplacé par des renvois KeePass | DOC |
| SCO-01.4 | Besoins envers le noyau identifiés : CORE-68 et ADR 0061, CORE-65, CORE-67 | DOC |
| SCO-01.5 | Spécification et ADR 0061 validées explicitement par Eric le 20/12/2026 (PR #213) | DOC |

## MAI-01 — Spécification du module Maison & Patrimoine

| # | Critère | Vérif. |
|---|---|---|
| MAI-01.1 | Les questions ouvertes d'ID-48 sont arbitrées par Eric le 17/12/2026 ou reprises avec leur proposition, et signalées comme telles (`modules/maison_patrimoine/SPECIFICATION.md` §1) | DOC |
| MAI-01.2 | La version 1.0.0 est assez détaillée pour être codée : règles, calculs, droits, critères (§4, §13, §18) ; factures dues conservées à l'abandon d'un chantier (revue de la PR #204) | DOC |
| MAI-01.3 | Chaque fonction d'ID-48 est affectée à une tâche, MAI-02 à MAI-12, ou son écart est écrit (§1.3, §17) | DOC |
| MAI-01.4 | Besoins envers le noyau identifiés : CORE-65, CORE-67, ADR 0060 | DOC |
| MAI-01.5 | Spécification validée explicitement par Eric le 17/12/2026 (PR #204) | DOC |

## JOU-01 — Spécification du module Coffre à jouets

| # | Critère | Vérif. |
|---|---|---|
| JOU-01.1 | Toutes les fonctions de la fiche ID-47 sont spécifiées, sans technologie ni nom de table hors de `DATABASE.md` (`modules/coffre_jouets/SPECIFICATION.md` §4) | DOC |
| JOU-01.2 | Les arbitrages d'Eric du 11/12/2026 sont appliqués (§1.1), avec trois de plus : PDF par CORE-65, parts des proches égales par défaut et saisissables, proches = personnes et « Achat direct » | DOC |
| JOU-01.3 | Prise en charge par le noyau, permissions, vocabulaire, données prévues, courriels, aide, démonstration et découpage JOU-02 à JOU-05 décrits (§2, §3, §5 à §9, §12) | DOC |
| JOU-01.4 | Sécurité, données personnelles et critères d'acceptation de JOU-02 à JOU-05 rédigés (§10, §11, §13) ; fiche publique sans aucun montant (décision 7, revue de la PR #155) | DOC |
| JOU-01.5 | Spécification validée explicitement par Eric le 11/12/2026 | DOC |

## Critères transversaux (toutes tâches)

| # | Critère | Vérif. |
|---|---|---|
| T.1 | `composer test` et `composer analyse` verts ; CI verte sur la branche | AUTO |
| T.2 | Toute nouvelle route d'écriture est couverte par le test « matrice » (3.7) | AUTO |
| T.3 | Toute écriture métier produit sa ligne de `journal` dans la même transaction (test générique sur les services) | AUTO |
| T.4 | Toute nouvelle table a `is_demo`, et `version` si éditable par formulaire ; `DATABASE.md` et la migration sont dans le même commit | DOC |
| T.5 | Aucune chaîne d'interface en dur hors `translations/` | AUTO |
| T.6 | `CHANGELOG.md`, état de la tâche dans la roadmap de son composant, progressions (composant, jalon, `ROADMAP.md`), `CURRENT_SPRINT.md` et `MODULE.md` si besoin mis à jour dans la PR | DOC |
| T.7 | La liste de contrôle `SECURITY.md §14` est cochée dans la PR | DOC |
| T.8 | La PR contient la commande de test VPS (`git checkout <branche> && ./deploy.sh`) et ce qu'Eric doit observer | DOC |

## CLD-14 — Poste de travail Auto Cloud

| # | Critère | Vérif. |
|---|---|---|
| CLD-14.1 | Le Launcher occupe toute la largeur de contenu Portal au format 16:9 ; le simulateur est accessible dans le menu global et depuis l’accueil ; aucune création de session n’est demandée | LOCAL |
| CLD-14.2 | Un changement de signal est diffusé à l’iframe de même origine et aux autres onglets ; toutes les valeurs portent `SIMULATED` | AUTO + LOCAL |
| CLD-14.3 | La console journalise le contenu synthétique transmis ; le diagramme anime le parcours vers la maquette sans inventer d’accusé de réception Android | LOCAL |
| CLD-14.4 | Les cibles Android et véhicule sont indiquées Non implémentées et n’ouvrent aucun canal réel | AUTO + LOCAL |
| CLD-14.5 | L’Interface de l’autoradio permet nouvel onglet et plein écran web ; la croix de sortie n’apparaît qu’en plein écran web | LOCAL |
| CLD-14.6 | Paramètres Cloud expose l’inventaire d’options du cahier Cloud et de la checklist Launcher, avec état Maquette, Non implémenté ou À préciser | DOC + LOCAL |
| CLD-14.7 | Acronymes BCM, UCH, OBD-II, API, JSON et GPX sont définis dans l’UI et l’aide ; navigation clavier et préférence de mouvement réduit sont respectées | LOCAL |
| CLD-14.8 | Le menu latéral global affiche les quatre destinations Auto Cloud sans colonne de navigation interne dans les pages | LOCAL |
| CLD-14.9 | CI et contrôles ciblés du rendu/contrats sont décrits avec leurs vrais résultats ; aucune validation matérielle n’est revendiquée | AUTO + DOC |

## CLD-20 — Synchronisation de la maquette Launcher

| # | Critère | Vérif. |
|---|---|---|
| CLD-20.1 | La copie Portal contient l’horloge du host, les widgets Animation Pioneer et vu-mètre stéréo et le lecteur audio du `main` Automotive `473598a`, sans perdre le widget Voiture ni l’import du pack | AUTO + LOCAL |
| CLD-20.2 | `GET /cloud/api/v1/clock` exige `cloud.acceder`, répond sans cache `{time, date, nextRefreshMs}` dans le fuseau du portail ; la maquette affiche cette heure | AUTO + LOCAL |
| CLD-20.3 | Aucun clip `.lkd` ni catalogue de clips n’est distribué ; sans clip, le widget affiche « Aucun clip importé » | AUTO + LOCAL |
| CLD-20.4 | Les clips importés (100 au plus, 16 Mo chacun, signature `zLKD` vérifiée) sont lus depuis IndexedDB, jamais envoyés au serveur, et peuvent être retirés | LOCAL |
| CLD-20.5 | howler.js est crédité dans « À propos » ; aide, `MODULE.md`, `UI_REFERENCE.md`, roadmap et `CHANGELOG.md` sont à jour | DOC |

## CLD-21 — Orientation dynamique du widget Voiture

| # | Critère | Vérif. |
|---|---|---|
| CLD-21.1 | Au-dessus de 5 km/h, le widget montre la voiture de l’arrière ; sous 2 km/h pendant 3 s, il la montre de profil (hystérésis, pas d’oscillation dans les bouchons) | LOCAL |
| CLD-21.2 | En roulant, une rotation manuelle revient seule à la vue arrière 5 s après le relâchement | LOCAL |
| CLD-21.3 | Un tap ou un clic sans glissement fige l’angle courant, signalé par un pictogramme ; un nouveau tap rend le comportement automatique ; un glissement reste une rotation ; le double-tap garde le mode déplacement | LOCAL |
| CLD-21.4 | Un ouvrant ouvert reste prioritaire sur l’orientation automatique et sur le figeage ; à la fermeture, le widget reprend le comportement applicable | LOCAL |
| CLD-21.5 | `rearView` et `sideView` facultatifs dans `pack.json`, ramenés dans `[0, frames)` ; à défaut, profil = `homeView` + un sixième de tour et arrière = profil + un quart de tour (16 et 28 pour les packs à 48 images, accueil en 8), vérifié avec le pack Peugeot 307 ; documentés dans la spécification | DOC |
| CLD-21.6 | Les transitions passent image par image par le plus court chemin et sont instantanées si `prefers-reduced-motion` est actif | LOCAL |
| CLD-21.7 | Article d’aide et version du module Cloud (0.6.0) mis à jour ; marche arrière signalée comme non gérée | DOC |

## CLD-22 — Widget Voiture : vue de conduite côte à côte

| # | Critère | Vérif. |
|---|---|---|
| CLD-22.1 | Widget au moins 1,6 fois plus large que haut : en roulant, la voiture tourne vers l’arrière et glisse en même temps contre le bord gauche ; le compteur de vitesse apparaît en fondu à droite et suit la vitesse | LOCAL |
| CLD-22.2 | À l’arrêt, figée ou à vitesse inconnue : voiture centrée, zone masquée ; une rotation manuelle en roulant recentre, puis la voiture se range de nouveau 5 s après le relâchement | LOCAL |
| CLD-22.3 | Un ouvrant ouvert recentre la voiture et masque la zone ; à sa fermeture en roulant, la vue de conduite reprend | LOCAL |
| CLD-22.4 | Format plus carré (ratio < 1,6 ou moins de 120 px libres) : comportement CLD-21 inchangé, sans zone | LOCAL |
| CLD-22.5 | Dans toutes les dispositions du Launcher (1024×600, 1280×720, 1920×720), aucune vue n’est tronquée ; seule l’antenne peut l’être ; dézoom limité au nécessaire | LOCAL |
| CLD-22.6 | Article d’aide, spécification, `UI_REFERENCE.md`, CHANGELOG et version du module Cloud (0.7.0) mis à jour | DOC |

## CLD-24 — Simulateur lié vitesse, régime et rapport ; pack voiture complet

| # | Critère | Vérif. |
|---|---|---|
| CLD-24.1 | Spécification § CLD-24 et JSON de la 307 validés par Eric (PR #184) | DOC |
| CLD-24.2 | Mode lié : la vitesse engage le rapport adapté et donne le régime ; règles 1 à 8, hystérésis, repli sur la 1re et marche arrière de la 307 (9,17 km/h à 1 000 tr/min, coupure à 44 km/h) couverts par `node --test tests/js/cloud/` (21 tests) | AUTO |
| CLD-24.3 | Sélecteur R · N · 1 … n : rapport engagé en surbrillance sans dépendre de la couleur, rapports absents masqués, flèches du clavier, annonce aux lecteurs d’écran | AUTO, LOCAL |
| CLD-24.4 | Sans pack : 6 rapports synthétiques, 220 km/h, 6 000 tr/min, mention « Profil synthétique » | AUTO, LOCAL |
| CLD-24.5 | Pack 307 v3 : 5 rapports, 220 km/h / 6 000 tr/min, seuils du compte-tours du pack ; pack de test 210 km/h : curseur à 210 ; `powertrain.json` invalide : modèle 3D conservé, profil synthétique et message | AUTO, LOCAL |
| CLD-24.6 | Mode libre : curseurs indépendants comme avant CLD-24 | LOCAL |
| CLD-24.9 | Marche arrière non synchronisée : R refusé en roulant, sortie de R vers un rapport avant ou Auto refusée en reculant, message dans la ligne d’état ; point mort toujours accessible | AUTO, LOCAL |
| CLD-24.7 | Session en ligne : `setDrive` validée, bornée, rejouable, 409 sur révision périmée, `reset` efface l’état de conduite (`CloudTest`) | AUTO |
| CLD-24.8 | Aide `accueil.md`, spécification, `MODULE.md`, CHANGELOG et version du module Cloud (0.17.0) mis à jour | DOC |

## CLD-28 — Menus et parcours d’apprentissage dans la maquette

| # | Critère | Vérif. |
|---|---|---|
| CLD-28.1 | « Portes et ordinateur de bord » s’ouvre depuis Véhicule et Paramètres et montre trois apprentissages avec leur état | LOCAL |
| CLD-28.2 | Un ouvrant du simulateur fait avancer « Apprendre ma voiture » ; un élément passé ou non vu est annoncé « non reconnu » | AUTO, LOCAL |
| CLD-28.3 | Une valeur n’est « Trouvée » qu’après un second relevé différent ou un kilométrage exact ; saisie et stockage invalides refusés (`node --test tests/js`) | AUTO |
| CLD-28.4 | Fermer le volet abandonne le parcours sans rien enregistrer ; volet sans défilement horizontal en 1024×600 | LOCAL |
| CLD-28.5 | Aide, spécification, `UI_REFERENCE.md`, CHANGELOG et version du module Cloud (0.12.0) à jour | DOC |

## CLD-27 — Écran de démarrage simulé dans la maquette

| # | Critère | Vérif. |
|---|---|---|
| CLD-27.1 | Au chargement de la maquette, l’écran de démarrage s’affiche environ 3 secondes puis laisse place à l’accueil ; toucher ou Échap le ferme aussitôt | LOCAL |
| CLD-27.2 | Logo de marque choisi affiché en priorité, sinon logo du pack, sinon logo Blobora ; image illisible remplacée par le logo Blobora | LOCAL |
| CLD-27.3 | Étapes ordonnées, durée minimale, limite de 10 s, lecture du logo et du véhicule dans le ZIP, archive invalide refusée (`node --test tests/js`) | AUTO |
| CLD-27.4 | Écran absent du mode vitrine de la galerie des widgets | LOCAL |
| CLD-27.5 | Aide, spécification, `UI_REFERENCE.md`, CHANGELOG et version du module Cloud (0.11.0) à jour ; `composer test`, `composer analyse` et `aide:verifier` passés | AUTO, DOC |

## CLD-25 — Galerie des widgets en mode démo

| # | Critère | Vérif. |
|---|---|---|
| CLD-25.1 | Eric valide la spécification § CLD-25 avant toute implémentation (14/12/2026) | DOC |
| CLD-25.2 | Panneau « Galerie des widgets » sur la Vue d'ensemble, rangeable par l'organiseur ; une carte par widget avec vignette, nom, fonction et mini-aide des gestes ; filtres par catégorie (Divers vide masquée) | AUTO, LOCAL |
| CLD-25.3 | Vignettes WebP animées ≤ 300 Ko et image fixe par widget ; image fixe en mouvement réduit et après « Mettre les vignettes en pause » | AUTO, LOCAL |
| CLD-25.4 | Un clic active le widget en mode démo ; une seule carte active ; retour par bouton ou Échap ; démo arrêtée hors écran et onglet masqué, reprise au même point | LOCAL |
| CLD-25.5 | Cycles de démo bornés, en boucle, variation de ± 10 % ; paliers de 2 s en mouvement réduit (`node --test tests/js`) | AUTO |
| CLD-25.6 | Le mode vitrine n'écrit dans aucun stockage : disposition du Launcher, logo et préférences inchangés après usage de la galerie | AUTO, LOCAL |
| CLD-25.7 | Aide « Essayer les widgets dans la galerie », `MODULE.md`, `UI_REFERENCE.md`, CHANGELOG et version du module Cloud (0.10.0) ; `composer test` et `composer analyse` passés | AUTO, DOC |

## CLD-23 — Sélecteur de widgets dans la maquette de référence

| # | Critère | Vérif. |
|---|---|---|
| CLD-23.1 | Appui long sur une zone vide : fenêtre « Choisir un widget » à 96 % de l’écran, sans la mention « Ajouter un widget » | LOCAL |
| CLD-23.2 | Catégories Tous (11), Données véhicule (6), Identité (3), Audio (2), Android ; « Divers » vide masquée ; dernier filtre retenu à la réouverture | LOCAL |
| CLD-23.3 | Tuiles de même largeur, calée sur le nom le plus long ; 3 colonnes en 800×480, davantage en grand format, en français et en anglais | LOCAL |
| CLD-23.4 | Widget Voiture présent dans Identité et ajouté depuis sa tuile ; « Déjà sur ce bureau » conforme au bureau visé ; filtre Android : « Disponible sur l’appareil uniquement » | LOCAL |
| CLD-23.5 | Ajouts Portal conservés (horloge du portail, import des clips, pack voiture) ; aucun fichier d’Automotive recopié en bloc | REVUE |
| CLD-23.6 | Aide `accueil.md`, `UI_REFERENCE.md`, CHANGELOG et version du module Cloud (0.8.0) mis à jour | DOC |

## CLD-29 — Maquette Launcher bilingue FR/EN

Fusionnée par [PR #193](https://github.com/Geekmagfr/Blobora-Portal/pull/193). [CI PR](https://github.com/Geekmagfr/Blobora-Portal/actions/runs/49548987544) : 28 tests Node (dont qualification Chrome 800 × 480), PHP 8.2/8.4 verts.

| # | Critère | Vérif. |
|---|---|---|
| CLD-29.1 | Menus, volets, messages, libellés accessibles et trois parcours d’apprentissage localisés ; retour FR et langue persistée au rechargement | AUTO |
| CLD-29.2 | Identifiants de champ et stockage indépendants de la langue ; aucune donnée véhicule réelle | AUTO, REVUE |
| CLD-29.3 | Aide, spécification, référence UI et changelog Cloud 0.12.1 à jour ; aucune validation matérielle | DOC |

## MAI-02 — Maison & Patrimoine 1.0.0 : pièces et chantiers

Tests : `tests/Unit/MaisonPatrimoine/`, `tests/Integration/MaisonPatrimoine/ChantiersTest.php`.

| # | Critère | Vérif. |
|---|---|---|
| MAI-02.1 | Un chantier se crée avec son seul titre ; un modèle ajoute ses jalons, sans date ni montant | AUTO |
| MAI-02.2 | L'état d'un jalon est calculé ; un jalon prévu hier et non terminé est « En retard » et figure dans « À faire » ; il en sort si le chantier est terminé, abandonné ou à la corbeille | AUTO |
| MAI-02.3 | Les deux exemples du §4.4.2 de la spécification donnent exactement les montants indiqués ; devis soldé, avoir et trop-perçu sont testés | AUTO |
| MAI-02.4 | Abandonner un chantier n'efface pas une facture non réglée : elle reste dans le reste à payer, le coût net et les totaux consolidés | AUTO |
| MAI-02.5 | Un Lecteur et un [[contributeur]] ne reçoivent aucun montant (pages, export, recherche, historique, « À faire ») ; l'accès direct à une route de coûts renvoie 403 | AUTO |
| MAI-02.6 | Glissière et fondu fonctionnent à la souris, au doigt et au clavier ; sans script, les deux photos s'affichent | LOCAL |
| MAI-02.7 | Une photo ne peut être associée au jalon ni à la comparaison d'un autre chantier | AUTO |
| MAI-02.8 | Un fichier autre que JPEG, PNG ou WebP est refusé ; la position GPS est retirée | AUTO |
| MAI-02.9 | Une pièce utilisée s'archive et ne se supprime pas | AUTO |
| MAI-02.10 | Deux modifications simultanées d'un chantier donnent un conflit 409 et un message clair | AUTO |
| MAI-02.11 | La démonstration se charge et se supprime sans toucher aux données réelles | AUTO |
| MAI-02.12 | Chaque écran a son article d'aide (`ContenuAideTest`) et reste utilisable à 375 px de large | AUTO, LOCAL |

## MAI-04 — Maison & Patrimoine 1.1.0 : équipements, garanties et entretien

Tests : `tests/Unit/MaisonPatrimoine/EcheancesTest.php`, `tests/Integration/MaisonPatrimoine/EquipementsTest.php` et `ChantiersTest.php` (démonstration).

| # | Critère | Vérif. |
|---|---|---|
| MAI-04.1 | Fin de garantie et prochaine date d'entretien sont calculées, fins de mois comprises | AUTO |
| MAI-04.2 | « Fait » crée l'intervention et replanifie à partir de la réalisation réelle ; un double envoi ne compte qu'une fois ; corriger ou retirer l'intervention recalcule la date | AUTO |
| MAI-04.3 | « À faire » montre les entretiens en retard ou dus dans les 15 jours et les garanties qui finissent dans les 60 jours, sauf pour un équipement à la corbeille | AUTO |
| MAI-04.4 | Aucun coût d'intervention n'est envoyé sans la permission `finances` ; un coût posté sans elle est refusé (403) et le coût existant est conservé | AUTO |
| MAI-04.5 | Droits vérifiés sur chaque route ; une garantie, un entretien, une intervention ou une photo ne se trouve que sur sa propre fiche | AUTO |
| MAI-04.6 | Corbeille, suppression définitive avec photos et démonstration | AUTO |
| MAI-04.7 | Chaque écran a son article d'aide (`ContenuAideTest`) et reste utilisable à 375 px de large | AUTO, LOCAL |

## MAI-06 — Maison & Patrimoine 1.2.0 : frais fixes, tarifs et taxes de l'énergie

Tests : `tests/Unit/MaisonPatrimoine/FraisEtTarifsTest.php`, `tests/Integration/MaisonPatrimoine/FraisTest.php` et `ChantiersTest.php` (démonstration).

| # | Critère | Vérif. |
|---|---|---|
| MAI-06.1 | Un nouveau montant ou tarif ne change aucun total passé | AUTO |
| MAI-06.2 | Effet volume + effet prix = écart total, au centime | AUTO |
| MAI-06.3 | Un tarif court jusqu'au suivant de même énergie et même option, sans trou ni chevauchement | AUTO |
| MAI-06.4 | Tout le lot est réservé à `finances` : 403 pour un Lecteur et un parent, aucun libellé ni montant ailleurs (recherche, tiers, accueil) | AUTO |
| MAI-06.5 | Corbeille, démonstration, aide et droits sur chaque route ; conflit 409 ; essai des écrans | AUTO, LOCAL |

## MAI-05 — Maison & Patrimoine 1.7.0 : sinistres et journal de la maison

Tests : `tests/Unit/MaisonPatrimoine/SinistresTest.php`, `tests/Integration/MaisonPatrimoine/SinistresTest.php`, `JournalMaisonTest.php` et `ChantiersTest.php` (démonstration).

| # | Critère | Vérif. |
|---|---|---|
| MAI-05.1 | Sinistre : type, date et heure, pièces, circonstances, photos du constat et de la remise en état, état (Ouvert → Clos) noté dans l'historique | AUTO |
| MAI-05.2 | Reste à charge = dépenses − indemnisations perçues, exact au centime ; une indemnisation annoncée est montrée à part | AUTO |
| MAI-05.3 | Sans `finances` : ni dossier, ni expertise, ni montant, ni historique financier ; 403 sur les routes du suivi d'assurance ; corbeille d'un sinistre avec montants refusée | AUTO |
| MAI-05.4 | Journal de la maison visible de tous ; seul l'auteur modifie son entrée et ses photos ; l'auteur ou un gestionnaire la met à la corbeille | AUTO |
| MAI-05.5 | Corbeille, droits sur chaque route, conflit 409, démonstration, aide ; essai des écrans | AUTO, LOCAL |

## MAI-15 — Maison & Patrimoine 1.9.0 : abri sur cuve enterrée, situation et abri renforcé

Tests : `tests/Unit/MaisonPatrimoine/AbriSurCuveTest.php`, `PlanAbriTest.php`, `MaquetteAbriTest.php`, `tests/Integration/MaisonPatrimoine/CahierTest.php`.

| # | Critère | Vérif. |
|---|---|---|
| MAI-15.1 | Avec la cuve 4rain proposée, l'abri 3 × 3 m retrouve le plan local : 6 pieux à 3500 entre axes, IPE 180 de 3600, 99 sous l'acier, regard sous la trappe | AUTO |
| MAI-15.2 | Pour toute cuve acceptée : pieux à 1 m au moins de la cuve, fouille hors des appuis de la rampe, regard sous la trappe entre deux poutres, pièces dans leurs limites | AUTO |
| MAI-15.3 | Cuve trop large ou trop longue, regard hors de la cuve ou sur une poutre, acier trop près du sol : refusés avec le réglage à changer, rien n'est enregistré | AUTO |
| MAI-15.4 | Un cahier existant garde ses plots et ses sept planches ; planche 9 introuvable sur plots | AUTO |
| MAI-15.5 | L'abri renforcé passe l'OSB à 18, ajoute tôle, serrure 3 points, pentures renforcées, battue et verrous (deux vantaux) et deux ancrages, sur plots comme sur cuve | AUTO |
| MAI-15.6 | Neuf planches sur cuve tiennent dans la feuille, sans clé ni paramètre manquant ; maquette en volumes fermés avec cuve et maison | AUTO |
| MAI-15.7 | Planches, PDF et maquette lus et vérifiés à l'œil, maison à gauche et à droite | LOCAL |

## MAI-14 — Maison & Patrimoine 1.8.0 : maquette 3D du plan d'abri

Tests : `tests/Unit/MaisonPatrimoine/MaquetteAbriTest.php`, `tests/Integration/MaisonPatrimoine/CahierTest.php`, `tests/js/maison-patrimoine/maquette-cadrage.test.mjs`.

| # | Critère | Vérif. |
|---|---|---|
| MAI-14.1 | La maquette suit les cotes des planches (plancher fini, hauteur maximale, nombre de plots) ; chaque volume est fermé, faces vers l'extérieur, pour un petit abri, l'abri proposé et un grand | AUTO |
| MAI-14.2 | Le fichier COLLADA est du XML valide, en millimètres, z vers le haut ; noms de pièces et de calques échappés | AUTO |
| MAI-14.3 | Lecteur : maquette et fichier SketchUp ; sans compte : refusé ; sans plan ou chantier à la corbeille : 404 | AUTO |
| MAI-14.4 | Visionneuse chargée au clic seulement, sans ressource tierce ; vues, calques et clavier ; message si la 3D manque | LOCAL |
| MAI-14.5 | Le fichier `.dae` s'importe dans SketchUp à la bonne taille | LOCAL |

## MAI-13 — Maison & Patrimoine 1.6.0 : cahier des charges et plan d'abri à vélos

Tests : `tests/Unit/MaisonPatrimoine/PlanAbriTest.php`, `tests/Integration/MaisonPatrimoine/CahierTest.php` et `ChantiersTest.php` (démonstration).

| # | Critère | Vérif. |
|---|---|---|
| MAI-13.1 | Avec les réglages proposés, le calcul redonne les cotes, sections et métrés du plan 3 × 3 m d'origine | AUTO |
| MAI-13.2 | Sur une grille de dimensions et de charges, aucune pièce ne dépasse sa contrainte ni sa flèche ; un abri impossible est refusé avec le réglage à changer, rien n'est enregistré | AUTO |
| MAI-13.3 | Les sept planches n'ont ni texte manquant ni texte hors du cadre, pour un petit abri, l'abri proposé et un grand | AUTO, LOCAL |
| MAI-13.4 | Rubriques : liste, sous-titre, tableau, photo, ordre, 409 en cas de conflit ; contenu échappé à l'écran et dans les planches | AUTO |
| MAI-13.5 | Photo ou rubrique d'un autre chantier refusée ; Lecteur : lecture et PDF, 403 en écriture ; chantier à la corbeille : 404 | AUTO |
| MAI-13.6 | Le budget du chantier ne figure pas dans le PDF, même pour un gestionnaire | AUTO |
| MAI-13.7 | PDF lisible dans un lecteur courant : rubriques en A4, planches en A3 ; écrans utilisables à 375 px | LOCAL |

## MAI-09 — Maison & Patrimoine 1.4.0 : compteurs, relevés et tableau de bord quotidien

Tests : `tests/Unit/MaisonPatrimoine/RelevesTest.php`, `tests/Integration/MaisonPatrimoine/RelevesTest.php`. Pas de données de démonstration (décision d'Eric du 18/12/2026).

| # | Critère | Vérif. |
|---|---|---|
| MAI-09.1 | Un index inférieur au précédent est refusé, sauf « Changement de compteur » ; un relevé par jour | AUTO |
| MAI-09.2 | Import CSV : aperçu sans écriture, doublons signalés, tout ou rien | AUTO |
| MAI-09.3 | Tableau de bord : aujourd'hui, hier, mois en cours, même période l'an passé, autoconsommation ; « Pas de relevé », jamais zéro | AUTO |
| MAI-09.4 | Volumes visibles de tous ; valeur en euros seulement avec `finances`, au tarif en vigueur chaque jour | AUTO |
| MAI-09.5 | Droits sur chaque route, compteur relevé archivé et figé, aide ; essai des écrans | AUTO, LOCAL |

## MAI-07 — Maison & Patrimoine 1.3.0 : crédit immobilier

Tests : `tests/Unit/MaisonPatrimoine/CreditTest.php`, `tests/Integration/MaisonPatrimoine/CreditsTest.php` et `ChantiersTest.php` (démonstration).

| # | Critère | Vérif. |
|---|---|---|
| MAI-07.1 | Rien n'est enregistré avant la validation de l'aperçu ; dates strictement croissantes exigées | AUTO |
| MAI-07.2 | Capital amorti et capital restant dû contrôlés à 1 € près ; un écart doit être confirmé | AUTO |
| MAI-07.3 | Un nouvel échéancier daté remplace l'ancien pour les échéances suivantes seulement ; l'assurance séparée s'additionne par date | AUTO |
| MAI-07.4 | Indicateurs du jour (payé, dû, nombres, compte à rebours) exacts au centime | AUTO |
| MAI-07.5 | Tout est réservé à `finances` ; corbeille, démonstration, aide ; essai des écrans | AUTO, LOCAL |

## CLD-33 — Réparer la CI du module Cloud

| # | Critère | Vérif. |
|---|---|---|
| CLD-33.1 | `composer cs` et `composer analyse` sans erreur | AUTO |
| CLD-33.2 | Articles d’aide pour `cloud.entretien` et `cloud.van` (`ContenuAideTest`) | AUTO, DOC |
| CLD-33.3 | Aucun texte en dur dans les gabarits du module (`GabaritsTest`) ; HTML rendu identique avant et après, à l’indentation près | AUTO |
| CLD-33.4 | Les 32 widgets (11 du Launcher et 21 VAN) sont présents une seule fois et conservés dans les six thèmes ; l’ajout d’office ne déplace aucun widget placé (`launcher-themes.test.mjs`) | AUTO |
| CLD-33.5 | Écrans Entretiens et rappels, Documentation VAN et Simuler l’ordinateur de bord inchangés ; aide accessible depuis les deux premiers | LOCAL |
