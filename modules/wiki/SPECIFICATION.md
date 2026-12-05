# SPECIFICATION.md — Module Wiki (`wiki`, préfixe WIK)

**État :** validée par Eric le 05/12/2026 (WIK-01) · **Ouvert le :** 05/12/2026  
**Origine :** `IDEES.md`, jalon d'idées 7 « Connecteur Wiki BookStack » (ID-20 à ID-23).  
**Décisions déjà prises (05/12/2026) :** identifiant `wiki`, préfixe `WIK` ; `remplissage-auto/` reste un sous-dossier de `modules/wiki/` ; découpage spécification + trois tâches (WIK-02 à WIK-04) ; `remplissage-auto/` conservé dans le dépôt mais exclu des archives de distribution ; création de l'application connectée par le module (§4.2) ; groupes en liste de noms grâce au profil BookStack (§4.3, ADR 0049) ; `remplissage-auto/` ignoré pour l'instant, WIK-04 reportée (§5).

Les points marqués **[Q n]** attendent une décision d'Eric (liste au §8).

---

## 1. Objet

Donner aux membres d'un portail Blobora un **wiki BookStack** relié au portail :

- une seule identité : on se connecte à BookStack avec son compte du portail ;
- un administrateur règle la liaison depuis le portail et voit son état ;
- plus tard (WIK-04, reportée) : des pages préparées et relues dans Git (dossier `remplissage-auto/`) pourront être publiées dans BookStack de façon contrôlée.

BookStack reste une **application séparée**, installée et administrée à part (VPS, autre hébergement). Le module ne l'installe pas, ne lit pas sa base et ne la remplace pas.

## 2. Ce qui existe déjà

| Élément | Où | Utilité pour le module |
|---|---|---|
| Fournisseur d'identité OpenID Connect | Noyau, SPECIFICATION.md §17.1, API.md §2, ADR 0023 | Code d'autorisation + **PKCE S256 obligatoire**, `sub` opaque par application, portées `openid profile email groups`, déconnexion back-channel |
| Applications connectées | Administration → Personnes et accès | Déclaration du client BookStack (adresses de retour, rôles autorisés, secret affiché une fois) |
| Groupes transmis | SPECIFICATION.md §17.2 | Revendication `groups` au format Nextcloud : liste d'objets `{"gid", "displayName"}` |
| Modèle d'intégration externe | Module Messagerie (Nextcloud Talk) | Espace externe, réglages, secret chiffré par `Chiffreur`, requêtes sortantes hors requête utilisateur, effet `service_externe` |
| `modules/wiki/remplissage-auto/` | Dépôt documentaire de Léognan en transition (Goupil G3) | Pages Markdown par chapitre (`pages/`), registres CSV (`sources/`, `project/`), scripts bash d'import et de synchronisation BookStack (`scripts/`), règles éditoriales strictes (`AGENTS.md`, `protocol/`) |

Côté BookStack (documentation officielle, à revérifier sur la version installée) : connexion OpenID Connect native (`AUTH_METHOD=oidc`), **PKCE utilisé depuis la version 24.02**, compte relié par la revendication `sub`, synchronisation facultative des groupes vers les rôles BookStack (`OIDC_USER_TO_GROUPS`, `OIDC_GROUPS_CLAIM`) qui attend **une liste de noms (chaînes)** ; API REST par jeton (identifiant + secret) sur `/api/*`.

## 3. Réglages et outils d'administration (WIK-02 ; ex-ID-20, ID-22)

### 3.1. Structure
- Code dans `src/Modules/Wiki/` selon `docs/DEVELOPPER_UN_MODULE.md` ; `wiki` rejoint `Manifeste::IDENTIFIANTS_RESERVES`.
- Module officiel, distribué, disponible dans tous les environnements.
- **Décision du 05/12/2026 : les appels à BookStack sont réels dans tous les environnements**, hors production compris (on y relie un BookStack de test). Le module ne déclare donc pas l'effet `service_externe` pour ces appels.

### 3.2. Écran Réglages → Wiki (Administrateur)
- **Adresse de BookStack** (HTTPS obligatoire en production).
- **Jeton d'API BookStack** : identifiant et secret ; secret chiffré en base (`Chiffreur`), jamais réaffiché, remplaçable ; jamais dans le journal ni les logs.
- **Essayer la connexion** : appel en lecture (`GET /api/books?count=1` ou équivalent) ; résultat clair (joignable, jeton refusé, droits insuffisants, version de BookStack si l'API la donne).
- (Reporté avec WIK-04) **Livre cible** pour la publication (§5).
- Les réglages sont des paramètres du portail (`wiki.adresse`, `wiki.jeton_id`, `wiki.jeton_secret`, `wiki.affichage`), comme ceux de la Messagerie : chaque changement est journalisé, le secret jamais (WIK-02 : pas de table ni de migration propre, donc pas de verrouillage optimiste, comme pour les autres paramètres).

### 3.3. Outils d'administration
**Décision du 05/12/2026 : sans objet pour l'instant.** L'écran Réglages → Wiki se limite au §3.2 ; le résultat de l'essai de connexion s'affiche sur la page, sans être conservé. Pistes écartées pour l'instant : « À faire » si BookStack est injoignable, statistiques, liste des livres.

### 3.4. Espace et accueil
**Décision du 05/12/2026 : BookStack s'affiche dans un cadre du portail, comme Talk (ADR 0028).**
- Page `/wiki` (permission `wiki.acceder`) : en-tête, colonne et barre du bas du portail conservés, BookStack dans un cadre qui occupe le reste de l'écran, lien de secours « Ouvrir le wiki dans un nouvel onglet » toujours visible ; tuile d'accueil vers cette page.
- Réglage « Le portail ouvre BookStack à la place de la page » (comme pour Talk), pour les cas où le cadre ne fonctionne pas.
- Côté portail : l'adresse de BookStack est ajoutée à `frame-src` de la CSP de cette page seulement.
- Côté BookStack, à recopier dans son `.env` (bloc affiché par le portail) : `ALLOWED_IFRAME_HOSTS=<adresse du portail>` (BookStack refuse sinon d'être affiché dans un autre site) et `AUTH_AUTO_INITIATE=true` (la connexion par le portail démarre d'elle-même dans le cadre).
- Les cookies de session de BookStack ne passent dans le cadre que si BookStack et le portail sont sur le **même domaine** (par exemple `wiki.lestransitionneurs.fr` et `leognanentransition.lestransitionneurs.fr`) ; sinon l'aide recommande le réglage d'ouverture à la place de la page.

## 4. Connexion unique (WIK-03 ; ex-ID-21)

### 4.1. Principe
BookStack est une **application connectée** du portail. Le module ne réécrit pas OpenID Connect : il prépare et vérifie la déclaration, et donne à l'administrateur la configuration à recopier dans BookStack.

### 4.2. Déclaration
- **Décision du 05/12/2026 : le module crée lui-même l'application connectée, en indiquant ce qu'il fait.** Le fournisseur d'identité reste dans le noyau ; le module déclare le **profil `wiki.bookstack`** (ADR 0049, tâche du noyau **CORE-53**, dont dépend WIK-03).
- Depuis Réglages → Wiki, bouton **Créer la connexion unique** : l'administrateur arrive sur l'écran du noyau qui récapitule ce qui sera créé (application « BookStack » et description du profil, adresse de retour `<adresse BookStack>/oidc/callback`, portées, groupes en liste de noms, rôles autorisés modifiables, origine « module Wiki »), valide, puis voit une seule fois le secret et le bloc de configuration ci-dessous. Le secret ne passe pas par le code du module. L'application apparaît ensuite dans Applications connectées avec la mention « créée par le module Wiki » ; la suspendre ou la supprimer reste possible depuis cet écran ; l'état est repris dans Réglages → Wiki. Création journalisée.
- Le portail affiche ensuite (WIK-03, mis en œuvre) le bloc à recopier dans le `.env` de BookStack : `AUTH_METHOD=oidc`, `OIDC_NAME`, `OIDC_DISPLAY_NAME_CLAIMS=name`, `OIDC_CLIENT_ID`, `OIDC_CLIENT_SECRET` (affiché une seule fois, comme aujourd'hui), `OIDC_ISSUER=<app.url>`, `OIDC_ISSUER_DISCOVER=true`, et, si les groupes sont transmis, `OIDC_ADDITIONAL_SCOPES=groups`, `OIDC_USER_TO_GROUPS=true`, `OIDC_GROUPS_CLAIM=…`.
- Prérequis affiché : BookStack 24.02 ou plus récent (PKCE), sans quoi le portail refuse la connexion.

### 4.3. Groupes → rôles BookStack

**Décision du 05/12/2026 (ADR 0049) :** le profil `wiki.bookstack` demande le format `noms` ; le noyau envoie alors la liste des noms affichés des groupes (préfixe compris). Les rôles BookStack portent ces noms (par exemple « LET — Contributeur ») ; BookStack les rapproche sans tenir compte de la casse. Les options étudiées avant cette décision :
Le portail transmet aujourd'hui `groups` sous forme d'objets `{"gid": "role-contributeur", "displayName": "LET — Contributeur"}` (format attendu par Nextcloud `user_oidc`). BookStack attend une **liste de noms**. Sans changement, la synchronisation des rôles BookStack ne fonctionne pas ; la connexion elle-même fonctionne. Options **[Q 5]** :

- **A.** Tâche du noyau (nouvelle CORE-xx) : format de la revendication `groups` réglable **par application connectée** (« objets » par défaut, « liste de noms » pour BookStack). WIK-03 en dépend.
- **B.** Revendication supplémentaire, par exemple `group_names` (liste des `displayName`), envoyée à toutes les applications ; BookStack lit `OIDC_GROUPS_CLAIM=group_names`. Touche aussi le noyau, plus simple, sans réglage.
- **C.** Pas de synchronisation des groupes en 1.x : les rôles sont attribués à la main dans BookStack.

### 4.4. Fin d'accès
Désactiver un compte ou lui retirer un rôle autorisé refuse toute nouvelle connexion à BookStack (comportement du noyau). La déconnexion back-channel n'est, à notre connaissance, **pas prise en charge par BookStack** : une session déjà ouverte dans BookStack reste valable jusqu'à son expiration. À vérifier sur la version installée et à écrire dans l'aide.

## 5. Interactions avec `remplissage-auto/` (WIK-04 ; ex-ID-23) — reporté

**Décision du 05/12/2026 :** le module **ignore** `modules/wiki/remplissage-auto/` pour l'instant, sans l'effacer ; il sera utilisé plus tard. WIK-04 passe « à placer ». La question de l'emplacement (§5.3) est abandonnée pour le moment. Les éléments ci-dessous sont gardés comme pistes.

### 5.1. Contraintes
1. **Aucune modification** des fichiers de `modules/wiki/remplissage-auto/` (décision d'Eric) : le module lit, il n'écrit jamais dans ce dossier.
2. Ses scripts (`bash`, `curl`, `jq`, `sha256sum`) ne tournent pas sur un hébergement mutualisé : le module ne les appelle pas ; ce qu'il en reprend est réécrit en PHP dans `src/Modules/Wiki/`.
3. Le dossier est **exclu des archives** : un portail installé depuis le ZIP ne l'a pas. Il n'existe que sur un portail déployé par Git (VPS d'Eric, développement).
4. Ses règles éditoriales s'imposent : Git est la source de vérité, BookStack la publication ; pas de suppression ni de renommage automatique ; publication bloquée si la page distante a changé depuis la dernière publication ; relecture humaine avant publication.

### 5.2. Niveaux possibles **[Q 6]**
- **Niveau 1 — Lecture et état** : le module lit `pages/`, `sources/registre-*.csv` et `project/*.csv` et affiche dans l'administration l'inventaire des pages, leur chapitre, leur empreinte et l'état comparé à BookStack (à jour, modifiée dans Git, modifiée dans BookStack, conflit). Aucune écriture nulle part.
- **Niveau 2 — Publication contrôlée** : en plus, **Publier** une page ou un chapitre vers le livre cible (équivalent de `bookstack-sync.sh push`, avec simulation préalable obligatoire et refus en cas de conflit). L'état de correspondance page ↔ identifiant BookStack est gardé dans une table `wiki_pages_publiees`, jamais dans `.bookstack-state.json` du dossier.
- **Niveau 3 — Retour de BookStack** : en plus, **Récupérer** les modifications faites dans BookStack et les présenter en différence, pour report manuel dans Git (équivalent de `pull` ; le module n'écrit pas dans `pages/`).

### 5.3. Emplacement du dossier lu **[Q 7]**
- **Fixe** : `modules/wiki/remplissage-auto/` du portail (fonctionne seulement sur un déploiement Git) ;
- **Réglable** : chemin d'un dossier de même structure, sur le serveur, choisi par l'administrateur (permet d'autres livres que le Goupil, et un dossier hors du dépôt Blobora).

## 6. Sécurité (rappel de `SECURITY.md`)
- Toutes les routes d'écriture : CSRF, `Policy` (`wiki.configurer`), journal dans la même transaction.
- Appels sortants vers BookStack : adresse validée (HTTPS), délai court, jamais pendant le rendu d'une page publique ; secret jamais journalisé.
- Lecture de fichiers (§5) : chemin résolu et confiné au dossier configuré (pas de `..`, pas de lien symbolique sortant), extensions `.md` et `.csv` seulement.
- Contenu Markdown envoyé tel quel à BookStack (BookStack le convertit) ; tout affichage dans le portail passe par `ConvertisseurMarkdown`.

## 7. Hors périmètre
Installation ou mise à jour de BookStack ; édition des pages depuis le portail ; téléversement des médias et pièces jointes (MEDIA-04 à 06 de `remplissage-auto/docs/PLAN-EVOLUTIONS-SYNCHRO.md`) ; autre wiki que BookStack.

## 8. Questions (toutes tranchées)

Toutes tranchées le 05/12/2026.

1. ~~Environnements~~ — appels réels hors production (§3.1).
2. ~~Outils d'administration~~ — sans objet pour l'instant (§3.3).
3. ~~Affichage~~ — dans un cadre, comme Talk (§3.4).
4. ~~Déclaration de l'application connectée~~ — tranché le 05/12/2026 : le module la crée en indiquant ce qu'il fait (§4.2, CORE-53).
5. ~~Groupes~~ — tranché le 05/12/2026 : profils d'application fournis par les modules, format `noms` pour BookStack (ADR 0049, CORE-53).
6. ~~remplissage-auto~~ — tranché le 05/12/2026 : ignoré pour l'instant, WIK-04 reportée.
7. ~~Emplacement~~ — abandonné pour le moment (05/12/2026).
