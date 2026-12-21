# SECURITY.md — Exigences et liste de contrôle sécurité

**Projet :** Blobora · **Version :** 1.1 — 15 novembre 2026

Ce document complète `SPECIFICATION.md §23` et `ARCHITECTURE.md §5`. Chaque phase vérifie la liste de contrôle du §14 avant sa pull request.

## 1. Authentification

- Mots de passe hachés avec `password_hash` (bcrypt ou argon2id selon la plateforme), rehachage transparent si l'algorithme par défaut évolue. Aucun mot de passe en clair, nulle part, jamais.
- Longueur minimale 12 caractères ; vérification contre les mots de passe triviaux.
- Sessions **stockées en base** (table `sessions`, ADR 0015) : cookie `pa_session` aléatoire (256 bits) `HttpOnly`, `Secure` (si HTTPS), `SameSite=Lax` ; seule l'empreinte SHA-256 du jeton est conservée ; nouvelle session à chaque connexion ; déconnexion = session fermée côté serveur (le cookie rejoué est refusé). Utilisateur relu en base à chaque requête : changement de rôle ou désactivation immédiats.
- Durée d'inactivité : illimitée par défaut (décision du 19/11/2026), réglable (12 h, 7 j, 30 j). **Risque accepté** : sur un appareil partagé, la personne suivante agit sous le nom du précédent tant qu'il ne s'est pas déconnecté. Mesures : bouton « Se déconnecter » sur toutes les pages, réglage de durée, « Déconnecter tous ses appareils » pour l'administrateur.
- Limitation des tentatives : 10 échecs / 15 min par identifiant **ou** par IP (`tentatives_connexion`) ; IP de la connexion TCP (`REMOTE_ADDR`), jamais `X-Forwarded-For` qui est falsifiable. Message identique que le compte existe, soit désactivé ou non, et même temps de réponse (vérification contre une empreinte factice).
- Mot de passe oublié sans courriels : l'administrateur attribue un mot de passe provisoire, changement imposé à la connexion suivante ; toutes les sessions du compte sont fermées et les liens en cours annulés. Changer son propre mot de passe ferme ses autres sessions.
- **Lien « Mot de passe oublié » et invitations** (CORE-43 et CORE-44, ADR 0044) : jeton de 256 bits dont seule l'empreinte SHA-256 est stockée ; 1 heure (7 jours pour une invitation), usage unique réclamé atomiquement, un seul lien actif par compte ; réponse et chemin d'exécution identiques que le compte existe ou non, envoi après la réponse ; 3 liens par compte et 10 demandes par IP et par heure ; lien effacé de `courriels_sortants` après l'envoi ; pages en `no-store` et `no-referrer`, sans ressource tierce, CSRF par double soumission, sans paramètre `retour` ; indisponible en production sans HTTPS et sans adresse du portail (`app.url`, le lien n'est jamais construit depuis l'en-tête `Host`) ; désactivation, anonymisation et mot de passe provisoire annulent les liens ; un compte invité est créé avec l'empreinte d'un mot de passe aléatoire que personne ne connaît (vraie empreinte : la connexion échoue au même coût, sans révéler l'invitation) ; l'invitation n'alerte pas (premier mot de passe) et se renvoie seulement par un administrateur des comptes (`core.utilisateur.gerer`, CSRF), la vérification et le remplacement se faisant dans une transaction qui verrouille l'invitation en attente (`SELECT … FOR UPDATE`) : une acceptation simultanée l'emporte, jamais de second lien pour un compte accepté ; les demandes de lien sont comptées à part (`tentatives_connexion.nature`) et ne bloquent jamais la connexion ; le jeton n'apparaît dans aucun log ni journal (chemin masqué `/mot-de-passe/nouveau/***` dans les logs du portail, ligne d'accès sans chemin dans les VirtualHost fournis ; sur un hébergement dont on ne règle pas Apache, le lien peut figurer dans le journal d'accès jusqu'à son expiration, une heure au plus) ; après le changement, anciennes sessions fermées, fin d'accès, puis session neuve ouverte après la transaction ; courriel d'alerte sans lien à chaque changement de mot de passe.
- Formulaire de connexion protégé contre le CSRF (« login CSRF ») par double soumission (cookie `pa_csrf`, `SameSite=Strict`).
- Paramètre `retour` après connexion : chemin interne uniquement (pas de redirection ouverte).
- Authentification **unique pour tout le portail** : une session, tous les modules ; aucun module n'implémente sa propre connexion.
- **Fournisseur d'identité OpenID Connect** (phase 24, ADR 0023) pour les applications connectées (Nextcloud…) : `league/oauth2-server` pour le cœur OAuth 2, couche OpenID Connect du noyau. Seul le flux « code d'autorisation » existe ; **PKCE S256 obligatoire** ; adresses de retour comparées à l'identique (https, sans fragment ni identifiants ; http seulement hors production) ; une demande dont l'application ou l'adresse est inconnue n'est **jamais redirigée** ; code de 60 s **réclamé atomiquement** (deux échanges simultanés ne réussissent pas tous deux) ; jetons d'accès de 10 min, aucun jeton de rafraîchissement ; jeton d'identité RS256 (`kid`), `sub` = HMAC propre à chaque application (ni numéro interne ni identifiant) ; secret des applications affiché une seule fois, haché, comparé en temps constant même si l'application est inconnue ; clé privée de signature **chiffrée** en base (AES-256-GCM, clé dérivée de `app.cle`) ; `userinfo` refuse un jeton dont le compte a été désactivé, anonymisé ou rétrogradé, ou l'application suspendue ; HTTPS exigé en production ; l'origine de l'application n'est ajoutée à `form-action` (CSP) que sur la page de connexion qui la concerne.
- **Fin d'accès** (phase 25) : désactivation, anonymisation, rôle abaissé, mot de passe provisoire ou sessions fermées révoquent les jetons d'accès du compte et envoient, **après** la transaction, un jeton de déconnexion back-channel signé (`typ` `logout+jwt`, `iss`, `aud`, `sub`, `jti`, `events`, 2 min, sans `nonce`) à chaque application concernée ; un échec réseau est consigné, jamais bloquant. Requêtes sortantes : `ClientHttp` (certificats vérifiés, aucune redirection suivie, 5 s) ; jamais de réseau pendant les tests. Un compte désactivé ou anonymisé quitte tous ses groupes.
- **Messagerie** (phase 26) : secret du robot Talk généré par le portail (64 caractères hexadécimaux), **chiffré** en base, montré une seule fois, jamais journalisé (le journal masque toute clé de paramètre dont le dernier segment est `secret` ou finit par `_secret`, `ParametreDepot::masquee`) ; chaque message est signé (HMAC-SHA256 sur aléa ‖ message, en-têtes `X-Nextcloud-Talk-Bot-*`) et envoyé en HTTPS (HTTP admis seulement hors production) ; jeton de conversation validé (`[a-z0-9]{4,30}`) ; la raison d'un échec affichée à l'administrateur ne contient jamais le secret ; les événements diffusés ne portent aucune donnée personnelle (code, désignation, lien vers une fiche protégée par les droits du portail).

## 2. Autorisation

- Rôles globaux : Lecteur, Bénévole, Gestionnaire, Administrateur (`SPECIFICATION.md §17`).
- Permissions nommées et préfixées par composant (`core.*`, `stock.*`), déclarées par chaque module ; `Policy::autorise()` appelé **côté serveur avant toute écriture et toute lecture restreinte**. Masquer un bouton n'est pas une protection.
- Test automatisé obligatoire : toutes les routes d'écriture, noyau et modules actifs, répondent 403 à un lecteur et 401 à un anonyme.
- Un bénévole ne peut pas : créer ou modifier des valeurs de liste, des champs, des lieux ; sortir ou vendre un objet ; gérer la corbeille ; voir le journal global ; accéder aux paramètres ; gérer les comptes.
- Un module désactivé n'accorde aucune permission et ses routes ne sont pas enregistrées.

## 3. SQL

- PDO avec requêtes préparées exclusivement ; aucune concaténation de données utilisateur dans une requête, y compris pour `ORDER BY` et les noms de colonnes (listes blanches).
- Les champs personnalisés en JSON sont interrogés via des paramètres liés et des chemins JSON validés contre `champs_definitions`.
- L'utilisateur SQL de production n'a pas besoin de `DROP` ; il peut se voir retirer `UPDATE`/`DELETE` sur `journal`.

## 4. XSS

- Twig avec auto-échappement activé ; `|raw` interdit sauf sur du HTML généré par l'application et revu.
- Tous les contenus saisis (désignations, commentaires, noms de tiers, valeurs de champs personnalisés) sont du texte, jamais du HTML.
- En-tête `Content-Security-Policy` stricte : scripts et styles propres uniquement, `nonce` pour l'inline nécessaire à htmx, pas de `unsafe-eval`.
- En-têtes `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy` (caméra autorisée pour la prise de photo), `X-Frame-Options: DENY` sauf pages publiques embarquables. **Page Messagerie** (phase 30, ADR 0028) : elle seule ajoute l'origine de Nextcloud à `frame-src` et lui délègue caméra, micro, partage d'écran et plein écran (`Permissions-Policy`), par un en-tête interne jamais envoyé (`X-Portail-Cadre`, origine validée) ; partout ailleurs `frame-src 'self'` ; le portail reste **non encadrable** (`frame-ancestors 'none'`).
- **Caisse** (phase 32, ADR 0030) :
  - encaissements et remises en **ajout seul** : aucune route ne modifie ni ne supprime un montant, une date ou un payeur ; l'annulation exige un motif et elle est journalisée ;
  - un bénévole ne voit que ses encaissements : le contrôle est fait côté serveur, et la fiche d'un autre répond 403 ;
  - numéros de pièce sans trou, garantis dans la transaction ;
  - une fiche liée (vente) ne s'encaisse qu'une fois, garanti par un index unique ;
  - exports réservés à `caisse.voir_tout`.
- **Adhérents** (phase 33, ADR 0032) :
  - la cotisation et l'adhésion sont créées dans la même transaction ;
  - une adhésion ne s'annule que par l'annulation de son encaissement ;
  - le formulaire libre de la caisse ne peut pas rattacher un encaissement à une adhésion ;
  - l'adresse de retour après « Adhérer » est interne uniquement (`retourSur`) ;
  - export réservé à `adherents.exporter`.
- **Passerelle Paheko** (phase 35) :
  - HTTPS obligatoire en production, sauf 127.0.0.1 ;
  - mot de passe d'API chiffré, jamais réaffiché ni journalisé, et masqué dans les traces de test. Avant la 1.9.1, sa valeur **chiffrée** était recopiée dans le journal (clé `caisse.paheko.secret`, non reconnue par le masquage) : elle reste illisible sans la clé du serveur, mais il est conseillé de changer le mot de passe d'API dans Paheko ;
  - les références et les comptes sont validés par expression régulière avant d'entrer dans une requête SQL de l'API Paheko ;
  - réglages réservés à `caisse.configurer` ;
  - aucun envoi sans validation de la correspondance des comptes ;
  - pas de doublon : référence unique côté portail, et recherche dans Paheko avant chaque création.
- **Annuaire** (phase 34) :
  - accord obligatoire, journalisé ;
  - visible par `adherents.annuaire.voir` (Bénévole et plus), jamais par un Lecteur ni en public ;
  - photo servie par un contrôleur qui applique ces droits (`Cache-Control: private, no-store`), ré-encodée par le service du noyau ;
  - une personne ne gère que sa propre fiche, celle d'un autre demande `adherents.annuaire.gerer` ;
  - verrouillage optimiste.

- **Icônes des modules** (phase 41) : un SVG n'est jamais inséré tel quel. `AssainisseurSvg` (liste blanche de balises de dessin et d'attributs ; couleurs limitées aux valeurs de couleur et à `url(#id)` internes) retire scripts, gestionnaires `on…`, `style`, liens et images externes, et refuse `DOCTYPE` et entités. `modules:verifier` fait échouer la CI si l'assainissement retire quoi que ce soit d'une icône livrée.

## 5. CSRF

- Jeton par session sur **toute** requête modifiante (POST, PUT, PATCH, DELETE), formulaires classiques et requêtes htmx (en-tête).
- Les routes modifiantes refusent GET.
- L'API publique est en lecture seule ; l'API authentifiée future utilisera des jetons porteurs, insensibles au CSRF.
- Exceptions explicites (option de route `sans_csrf`, refusée par le routeur sur une route non publique) : `POST /oidc/jeton` (authentifié par le secret de l'application) et `/oidc/utilisateur` (jeton porteur), appelés de serveur à serveur, sans session.

## 6. Fichiers téléversés

- Vérification du type par le contenu (`finfo`), pas par l'extension ni l'en-tête du navigateur ; liste blanche : JPEG, PNG, WebP ; SVG réservé aux illustrations de démo fournies par l'application.
- **Ré-encodage** systématique de l'image (neutralise les charges utiles, supprime les métadonnées EXIF dont la géolocalisation), limite de dimensions et de taille.
- Tout nouvel upload, photo ou autre fichier, est rangé sous `var/uploads/<id-module>/` de l'installation Portal, hors racine web et sur le même système de fichiers que l'installation. Aucun chemin externe ni écriture directe par un module.
- Nom de stockage aléatoire (UUID), sans lien avec le nom fourni. Les images passent par `FichierService` et `/media/{uuid}` ; les autres formats utilisent `StockageModuleService`, une validation propre au format et un contrôleur autorisé.
- Aucune exécution possible dans le stockage (hors racine ; `.htaccess` de secours pour la variante « tout dans la racine »).
- Suppression physique uniquement si `fichiers.nb_references = 0` et hors délai de grâce ; purge des orphelins réservée à l'administrateur et journalisée. Phase 21 : chaque orphelin est revérifié au moment de sa suppression (aucune photo, pas le logo), le chemin doit rester dans `var/uploads` (`realpath`), confirmation explicite exigée.
- Limites : taille (`fichiers.taille_max_mo`, 10 Mo par défaut, en plus de `upload_max_filesize`), 40 millions de pixels (bombes de décompression), redimensionnement à 1600 px et miniature de 320 px ; orientation EXIF appliquée avant ré-encodage.
- `/media/{uuid}` : fichier `public` (logo de l'association) servi à tous ; sinon connexion exigée (403) ; les photos des types déclarés par un module dans `photosRestreintes()` y sont refusées à tous (403), module inactif compris : seule la route du module les sert, après contrôle de visibilité, en `private, no-store` ; identifiant inconnu → 404. `X-Content-Type-Options: nosniff`, `Content-Disposition: inline` avec un nom neutre, cache long `private` pour les fichiers non publics.

## 7. URL et identifiants

- Les objets sont désignés par leur **code lisible** (`VELO-000123`) dans toutes les URL, internes et publiques : c'est un choix assumé (étiquettes, QR codes, communication avec les bénévoles). Les identifiants SQL internes (`id`) n'apparaissent jamais dans une URL publique.
- Une URL publique ne révèle que les champs marqués publics d'un objet public ; si la consultation publique est désactivée, toute URL `/public/*` et `/api/v1/public/*` exige une authentification (redirection vers la connexion, ou 401 pour l'API).
- Lecture publique par liste blanche de colonnes (`CataloguePublicDepot`), jamais par masquage des requêtes internes ; les photos publiques passent par `/public/objets/{code}/photos/{uuid}` (objet public et photo de cet objet vérifiés) ; `/media/{uuid}` reste réservé aux comptes. Réponses publiques mises en cache sans aucun cookie ; réponses aux comptes connectés `private, no-store`. CORS : origines exactes configurées seulement, jamais `*` (ADR 0020).
- L'énumération des codes séquentiels permet de connaître le volume du stock : accepté ; aucune donnée de tiers n'est jamais publique.
- Les jetons (réinitialisation, cron, API future) sont aléatoires (≥ 32 octets), transmis une fois, stockés hachés.

## 8. Configuration et secrets

- `var/config.php` (identifiants SQL, clé d'application, jeton de cron) hors racine web, droits `0640` (propriétaire et groupe du serveur web, jamais « les autres » ; le groupe permet à `deploy.sh` et `bin/console` de le lire), exclu du dépôt (`.gitignore`) ; le dépôt ne contient aucun secret, aucune base, aucun upload.
- Les paramètres applicatifs non secrets vivent en base (`parametres`).
- **Environnement du portail** (phase 58, ADR 0043) : déclaré dans `var/config.php`, jamais en base (une base restaurée ne l'emporte pas) ni modifiable depuis l'interface. Seule exception : la déclaration initiale d'un portail installé avant la 1.24.0, à l'écran de mise à jour, après identification d'un administrateur, CSRF, et seulement tant que la clé manque ; le fichier est réécrit atomiquement, relu et comparé, l'original gardé (`config.php.avant-environnement`, `0600`). Hors production, la garde des effets retient ou redirige courriels et envois vers d'autres applications, et pose `X-Robots-Tag: noindex`. Un nom inconnu empêche le démarrage. `/api/v1/public/sante` n'expose pas l'environnement.
- Installateur verrouillé par `var/installed.lock` ; ses routes ne sont pas enregistrées une fois le verrou présent ; aucun fichier d'installation autonome ne reste exécutable.
- **Fenêtre d'installation ouverte (décision du 19/11/2026)** : l'assistant n'exige pas de jeton ; tant que l'installation n'est pas terminée, le premier visiteur peut la réaliser et créer l'administrateur. Mesure compensatoire : installer **immédiatement** après le déploiement (`INSTALLATION.md §4`). Si le risque devient inacceptable (serveur exposé longtemps avant installation), un jeton d'installation lu dans `var/` pourra être ajouté sans changer le reste.
- **Pas de prise de contrôle par réinstallation** : si `installed.lock` disparaît, l'assistant refuse une base contenant déjà un administrateur (hors reprise d'une installation interrompue, reconnue par `var/install-progression.json`).
- Formulaires de l'assistant protégés contre le CSRF par double soumission (cookie `HttpOnly`, `SameSite=Strict`, chemin `/install`, recopié dans le formulaire), en l'absence de session avant la phase 3.
- Les messages d'erreur de connexion SQL de l'assistant sont génériques ; le détail va dans `var/logs/install-*.log`, mots de passe masqués.
- La vérification « fichiers internes inaccessibles depuis le web » est faite par le navigateur, sur la même origine : le serveur ne s'appelle jamais lui-même à une adresse déduite de l'en-tête `Host` (risque de requête forgée vers un tiers).

## 9. Journaux et logs

- Le `journal` métier (ajout seul) et les logs techniques (`var/logs/`) ne contiennent jamais : mot de passe, jeton de session, jeton de réinitialisation ou d'API, clé secrète, contenu de fichier.
- Les adresses IP ne sont conservées que dans `tentatives_connexion` (30 jours, purgées par la tâche `core.purge_tentatives`).
- **Données personnelles dans le journal (ADR 0016)** : l'auteur est référencé par son identifiant de compte, sans copie de son nom ; pour l'identifiant, le nom et l'e-mail d'un compte (et les coordonnées et notes d'un tiers ; un tiers cité ailleurs, comme la provenance ou le propriétaire d'un objet, l'est par son numéro `T-12`), le journal note que le champ a changé, sans en conserver les valeurs. Une anonymisation efface donc vraiment la personne, journal compris.
- Les erreurs affichées à l'utilisateur sont génériques ; le détail technique va dans les logs serveur.

## 10. Corbeille, archives, anonymisation

- Restauration et suppression définitive : permission `core.corbeille.*` (gestionnaire), confirmation explicite, journalisation.
- La suppression définitive ne détruit jamais le journal.
- Suppression d'un compte ou d'un tiers = anonymisation ; aucun `DELETE` sur `utilisateurs` ni `tiers`. L'anonymisation d'un tiers (gestionnaire) exige de saisir le mot ANONYMISER, retire le lien au compte, conserve toutes les références et se journalise.
- **Prêts** : consultation réservée au bénévole et au-dessus (ils nomment l'emprunteur) ; le journal note l'emprunteur `T-id`. Exclusivité d'un objet garantie par `UNIQUE(objet_actif_id)` et un verrou `FOR UPDATE`, y compris en concurrence.
- **Interventions** : le lecteur consulte la vue Atelier et les fiches sans le nom du demandeur (affiché « Objet confié ») ; toute écriture exige `stock.intervention.gerer` (bénévole).
- **Articles** : écritures réservées à `stock.article.gerer` ; quantité ≥ 0 garantie par verrou et CHECK ; le fournisseur ou destinataire d'un mouvement n'est nommé qu'à qui peut consulter les tiers, et noté `T-id` au journal.
- **Sorties** : `stock.sortie.gerer` (gestionnaire) pour sortir, annuler une sortie et corriger une fiche archivée (le contrôle porte sur la correction, le déplacement et les photos, côté serveur) ; l'acquéreur est noté `T-id` au journal.
- **Export des tiers** réservé au gestionnaire (`core.tiers.exporter`), journalisé (`export` : nombre de lignes et filtres, sans le texte recherché, qui peut contenir un nom) ; réponse `Cache-Control: private, no-store`.

## 11. Maintenance et tâches planifiées

- Écran de maintenance réservé à l'administrateur.
- **Exports CSV** : permission dédiée (`stock.objet.exporter`), `Cache-Control: private, no-store`, cellules de texte commençant par `=`, `+`, `-`, `@`, tabulation ou retour chariot préfixées d'une apostrophe (pas d'injection de formule dans le tableur).
- **À propos** : réservée aux comptes connectés (versions du portail, des modules et de PHP non exposées au public).
- `/cron/{jeton}` : jeton de 32 octets aléatoires affiché une seule fois, seule son empreinte SHA-256 est conservée (`parametres.cron.jeton_hash`, valeur jamais recopiée dans le journal) ; comparaison en temps constant ; jeton absent ou faux → 404 ; verrou contre l'exécution concurrente (409) ; chaque exécution tracée dans `taches_executions`. Le chemin est masqué (`/cron/***`) dans les logs du portail ; les VirtualHost fournis (`docker/apache-vhost.conf`, `docs/apache-vhost.example.conf`) écrivent aussi la ligne d'accès sans le chemin. **Sur un hébergement dont on ne règle pas Apache, le journal d'accès contient l'URL complète** : préférer le cron du serveur (`bin/console taches`), qui n'expose aucun jeton ; sinon, régénérer le jeton en cas de doute.
- Mode paresseux : à la connexion d'un gestionnaire ou d'un administrateur, si aucune tâche n'a tourné depuis 24 h ; une erreur n'empêche jamais la connexion.
- Le mode démo ne peut être activé sur une base contenant des données réelles ; sa suppression n'agit que sur `is_demo = 1`.

## 12. Dépendances et chaîne de construction

- Dépendances Composer minimales et justifiées ; `composer audit` dans la CI ; `league/oauth2-server` et ses dépendances (`lcobucci/jwt`, `defuse/php-encryption`, `league/uri`, `league/event`, interfaces PSR-7) ajoutées en phase 24 avec `nyholm/psr7` (ADR 0023) ; `vendor/` non commité, construit par GitHub Actions pour l'archive de distribution.
- **Modules d'autres auteurs** (phase 43, ADR 0037) : aucun fichier PHP d'un module de `extensions/` n'est lu avant son acceptation par un administrateur réauthentifié (mot de passe, limitation des tentatives) ; acceptation par version ; chargeur PSR-4 confiné à l'espace de noms et au dossier `src/` du module (`realpath`) ; identifiants officiels réservés ; `extensions/` hors racine web ; option `'modules' => ['tiers' => false]`. Un module accepté a tous les droits du portail : l'écran d'acceptation le dit.
- **Catalogue des versions** (ADR 0037) : signature Ed25519 (`sodium`, natif) ; clé privée sur le poste du mainteneur uniquement, chiffrée par phrase secrète (Argon2id + secretbox) par `bin/catalogue`, jamais sur un serveur ni dans GitHub (ni dépôt, ni secrets d'Actions) ; `bin/catalogue` est exclu de l'archive de distribution.
- **Archives des composants** (phase 49, ADR 0040, 0041) : une archive par composant (noyau, chaque module officiel), chacune portant un `signature.json` signé par la clé du projet (empreinte de chaque fichier) ; leur empreinte SHA-256 et leur taille sont inscrites dans le catalogue signé. Toute archive est ouverte par `ExtracteurArchive`, qui contrôle **toutes** les entrées avant d'écrire : un seul dossier racine, ni chemin absolu, ni `..`, ni antislash, ni lien symbolique, ni caractère de contrôle, taille décompressée (200 Mo) et nombre de fichiers (20 000) bornés. Les classes des modules sont chargées par un chargeur confiné à `src/Modules/` (`realpath`), plus par la *classmap* de Composer.
- **Mise à jour depuis l'interface** (phase 50, ADR 0040) : réservée à `core.mises_a_jour.installer` (administrateur), réauthentification au lancement ; catalogue **relu et vérifié** au lancement (jamais le cache) ; URL d'archive venant seulement de ce catalogue, HTTPS seulement, 3 redirections, taille bornée à celle du catalogue ; empreinte SHA-256 vérifiée **avant** extraction, `signature.json` de la clé du projet vérifié **avant** toute copie ; avancement autorisé par un jeton d'opération aléatoire (cookie `HttpOnly`, `SameSite=Strict`, `Secure` en HTTPS, haché dans `etat.json`) et un en-tête propre à la page ; page de secours : jeton de l'opération, ou identifiant et mot de passe d'un administrateur actif (`password_verify`, pause de 2 s après un échec), formulaire d'annulation avec jeton, CSP `default-src 'none'`, `no-store` ; état et sauvegardes dans `var/` (hors racine web), fichiers en `0600` ; aucun secret dans `etat.json` ni dans les journaux (le mot de passe de la base est relu dans `var/config.php`) ; désactivée pour une installation Git et par `mises_a_jour.installer = false`.
- **Retour à la version précédente et sauvegardes de mise à jour** (phase 52) : réservés à `core.mises_a_jour.installer` (administrateur) ; retour confirmé par une case à cocher **et** le mot de passe, seulement sur la dernière opération réussie de moins de 7 jours (un seul niveau), avec le même jeton d'opération et la même page de secours qu'une mise à jour ; journal en ajout seul préservé (lignes réinsérées, jamais modifiées) ; téléchargement de la base d'une sauvegarde : formulaire POST avec CSRF et mot de passe, identifiant d'opération vérifié (`[0-9a-f-]{36}`), fichier lu dans `var/sauvegardes/` seulement, envoyé en pièce jointe `no-store`, journalisé ; suppression confirmée et journalisée.
- **Modules d'autres auteurs et téléversement** (phase 53) : réservés à `core.mises_a_jour.installer` ; catalogue de l'auteur relu et vérifié avec la clé **approuvée** au lancement, archive signée par cette même clé ; archive téléversée : 20 Mo au plus, origine `is_uploaded_file`, type vérifié par `finfo` (zip), rangée hors racine web (`0600`), liée au compte qui l'a envoyée (jeton aléatoire), extraite par `ExtracteurArchive` (§12.3) dans un dossier d'analyse sans rien exécuter, puis revérifiée au lancement et dans l'opération ; clé du projet exigée pour la forme officielle, clé approuvée pour un autre auteur, identifiants réservés refusés ; case « Je comprends… » et mot de passe avant l'installation d'un module d'un autre auteur ; aucune requête réseau pour une archive téléversée.
- **Modules depuis l'interface et l'assistant** (phase 51) : seuls les modules **officiels** du catalogue du projet (jamais un module tiers par ce chemin) ; mêmes contrôles que le portail (empreinte, signature du projet, garde-fous d'archive, dossier racine `<Nom>` égal à l'identifiant) ; le plan est recalculé côté serveur au lancement à partir du catalogue relu, jamais repris du formulaire ; l'assistant ne lit le catalogue que sur demande explicite (bouton), jamais à l'affichage.
- **Modules réservés à certains environnements** (phase 64, ADR 0045) : le champ `environnements` du manifeste est appliqué par le registre ; hors de ces environnements, aucune route, aucun service, aucune tâche ni commande n'est enregistré, et l'installation comme le téléversement sont refusés avant toute écriture. Un module ne teste jamais l'environnement lui-même. Un module `distribue: false` n'a ni archive ni entrée au catalogue publié.
- **Revue Blobora** (phase 64, ADR 0046) : clé de revue distincte de la clé du projet, clé publique dans `noyau.json` (`cle_revue`), sans pouvoir sur le catalogue officiel ni sur les modules officiels ; la signature de revue porte sur les fichiers **et** la clé de l'auteur, dont la signature reste exigée ; l'acceptation du module (réauthentification) reste obligatoire ; une nouvelle version d'un auteur reconnu par la seule revue doit être revue elle aussi, vérifiée à la préparation avant toute copie ; `modules.revue_blobora = false` l'ignore. `bin/catalogue contresigner-module` refuse la clé du projet.
- **Gestion du catalogue** (phase 65, ADR 0047) : module réservé hors production et non distribué ; permissions `catalogue_blobora.*` réservées à l'administrateur, réauthentification pour publier, modifier les réglages, importer, oublier ou télécharger une clé. Clés et secrets dans `var/cles/catalogue_blobora/` (droits 600, `.htaccess`), jamais en base ni dans les journaux ni dans l'état des opérations ; un secret utilisable seul n'est gardé que sur demande, chiffré par `Chiffreur` ; une clé de signature importée doit être celle de `noyau.json` ; une phrase est vérifiée avant d'être mémorisée. Dépôts : GitHub par HTTPS (jeton dans l'en-tête, masqué dans les traces de test), SFTP par le client OpenSSH avec la clé publique de l'hôte imposée (`StrictHostKeyChecking=yes`, fichier d'hôtes propre à l'opération), clé SSH protégée déverrouillée dans un agent éphémère (phrase par `SSH_ASKPASS`, jamais sur une ligne de commande) ; clé SSH générée par le portail (Ed25519, libsodium, `sodium_memzero` après usage) jamais affichée, téléchargeable une seule fois après réauthentification, ligne `authorized_keys` proposée avec `restrict`, fichiers de travail en 600 supprimés après usage ; noms et chemins distants validés par liste blanche. Garde `publication_catalogue` avant chaque dépôt ; fichiers servis au téléchargement limités par liste blanche de noms.
- Versions de PHP supportées : ≥ 8.2, cible 8.4 ; les versions en fin de vie sont retirées du support à la version majeure suivante.

## 13. Vie privée

Voir `SPECIFICATION.md §21` et `PRIVACY.md` : minimisation, durées de conservation, anonymisation, export des données d'un tiers, suppression des métadonnées des photos.

## 14. Liste de contrôle par phase

Avant d'ouvrir la pull request d'une phase, vérifier et cocher dans la PR :

- [ ] Chaque nouvelle route d'écriture appelle `Policy` et refuse GET.
- [ ] Chaque nouvelle route est couverte par le test « lecteur → 403, anonyme → 401 ».
- [ ] Chaque formulaire et requête htmx modifiante porte le jeton CSRF.
- [ ] Aucune requête SQL n'inclut de donnée utilisateur hors paramètres liés.
- [ ] Aucune sortie Twig en `|raw` sans justification écrite.
- [ ] Chaque upload passe par `FichierService` (finfo, ré-encodage, UUID, hors racine).
- [ ] Chaque écriture métier produit sa ligne de journal dans la même transaction.
- [ ] Aucun secret dans le code, les logs, les messages d'erreur, le dépôt.
- [ ] Les nouvelles tables ont `is_demo`, et `version` si éditables par formulaire.
- [ ] Les actions irréversibles demandent confirmation.
- [ ] `composer audit` propre.

## 15. Signalement d'une vulnérabilité

Écrire au mainteneur via les *Security Advisories* du dépôt GitHub (`Geekmagfr/Blobora-Portal`) plutôt que par une issue publique. Un correctif est publié avant la divulgation.


## 16. Module Sécurité et maintenance des composants (jalon 16)

- Inventaire détaillé et rapports de vulnérabilités accessibles uniquement à l'administrateur par des permissions dédiées ; aucun détail de vulnérabilité ou de version exacte dans les pages publiques par défaut.
- Analyses exécutées en CI ou dans un environnement de maintenance contrôlé. Portal importe des rapports horodatés, liés à un commit/artefact, avec version de l'outil, périmètre et limites de couverture.
- Rapports absents, échoués, périmés ou incomplets jamais interprétés comme « aucun problème ».
- Le module ne lance pas de commandes arbitraires, n'exécute pas de mise à jour Composer, ne télécharge pas de paquet et ne modifie pas le code ou le runtime en production.
- Montées de version, migrations, changements majeurs et exceptions décidés et validés par le mainteneur ; la CI fournit les preuves de compatibilité et de non-régression.
- Pour PHP : matrice des versions supportées et cible, analyse des appels dépréciés/retirés, localisation et suivi des corrections avant retrait du support.
- Actions administratives et décisions de risque journalisées ; réauthentification pour les actions sensibles.
- La page publique « À propos » expose crédits, licences et notices nécessaires, pas l'inventaire opérationnel ni les rapports détaillés.
