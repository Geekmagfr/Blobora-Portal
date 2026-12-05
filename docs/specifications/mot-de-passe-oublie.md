# Mot de passe oublié, alertes et invitations par courriel

État : **décisions d'Eric du 04/12/2026 intégrées (§2) ; aucune question ouverte ; à valider dans la pull request de la phase 60**. Composant : **noyau**. ADR : **0044 « Liens à usage unique envoyés par courriel »**. Remplace, dans `SPECIFICATION.md §17`, la phrase « Un lien de réinitialisation par e-mail pourra s'ajouter quand le SMTP sera configuré ».

---

## 1. Constats

- En cas d'oubli, seul un administrateur peut aider : il attribue un **mot de passe provisoire** et le communique lui-même (décision du 19/11/2026, faute de serveur de courriel). La personne attend, et l'administrateur doit transmettre un mot de passe par un autre canal.
- Depuis la phase 54 (ADR 0042), le noyau **sait envoyer des courriels** par une boîte d'envoi (`courriels_sortants`), après la réponse, avec réessais.
- Les comptes ont un champ `email` **facultatif** et unique. On se connecte avec l'**identifiant**. Seul un administrateur peut modifier l'adresse d'un compte.
- La table `jetons_reinitialisation` est prévue dans `DATABASE.md` (« évolution, quand le SMTP sera configuré ») mais n'a jamais été créée.
- Aucun courriel ne prévient quelqu'un dont le mot de passe a changé : un changement fait à son insu passe inaperçu.
- La boîte d'envoi garde le texte de chaque courriel 30 jours : un lien de connexion y resterait lisible.

## 2. Décisions

| Sujet | Décision | Date |
|---|---|---|
| Saisie sur « Mot de passe oublié » | **Un seul champ qui accepte l'identifiant ou l'adresse de courriel** | 04/12 (Eric) |
| Validité du lien | **1 heure**, usage unique ; une nouvelle demande annule le lien précédent | 04/12 (Eric) |
| Courriel d'alerte | **À chaque changement de mot de passe** : par le lien, par la personne elle-même, ou mot de passe provisoire attribué par un administrateur | 04/12 (Eric) |
| Invitation des nouveaux comptes | **Oui, en option** à la création d'un compte, à côté du mot de passe provisoire ; phase séparée (§5, phase 62) | 04/12 (Eric) |
| Comptes concernés | Tout compte actif, non anonymisé, qui a une adresse de courriel, **administrateurs compris** | 04/12 (Eric) |
| Après la réinitialisation | **Connexion automatique** sur l'appareil qui a ouvert le lien ; toutes les autres sessions du compte sont fermées | 04/12 (Eric) |
| Mot de passe provisoire | **Conservé** : seul recours pour un compte sans adresse, ou quand les courriels sont désactivés | proposé |
| Hors production (ADR 0043) | Aucune règle propre : les courriels sont redirigés vers l'adresse de contrôle par la garde des effets | proposé |

---

## 3. Parcours « Mot de passe oublié »

### 3.1. Page de connexion

- Sous le formulaire, un lien **« Mot de passe oublié ? »**, affiché seulement si les courriels sont actifs (`Courriels::actif()`) et, en production, si `app.url` est en HTTPS.
- Sinon, une phrase remplace le lien : « Mot de passe oublié ? Adressez-vous à un administrateur du portail. » Maintenance signale pourquoi le lien est masqué (courriels désactivés, adresse du portail sans HTTPS).

### 3.2. Demande (`GET` / `POST /mot-de-passe/oublie`, page publique)

- Un champ **« Identifiant ou adresse de courriel »** et le bouton **Recevoir un lien**.
- Recherche : d'abord un identifiant identique (même règle que la connexion), sinon une adresse de courriel (sans tenir compte des majuscules).
- Un lien n'est créé que si le compte trouvé est **actif, non anonymisé, hors démonstration, avec une adresse de courriel**.
- **Réponse toujours identique**, que le compte existe ou non, qu'il ait une adresse ou non :
  > Si un compte correspond et qu'il a une adresse de courriel, un lien vient d'y être envoyé. Il est valable 1 heure. Pensez à regarder dans les indésirables.
  > Vous ne recevez rien ? Adressez-vous à un administrateur du portail.
- Le courriel part **après la réponse**, par la boîte d'envoi : le temps de réponse ne révèle pas l'existence du compte.
- Limites (§6) : au-delà, la même réponse est affichée, sans rien envoyer.

### 3.3. Le courriel

Texte brut, vouvoiement, vocabulaire neutre (ADR 0039) :

> **Objet :** Réinitialiser votre mot de passe — {Nom du portail}
>
> Bonjour {nom affiché},
>
> Une demande de nouveau mot de passe a été faite pour votre compte « {identifiant} » sur {Nom du portail}.
>
> Pour choisir un nouveau mot de passe, ouvrez ce lien dans l'heure :
> {app.url}/mot-de-passe/nouveau/{jeton}
>
> Le lien ne sert qu'une fois. Si vous n'avez rien demandé, ignorez ce message : votre mot de passe actuel reste valable.

- Le courriel rappelle l'**identifiant**, ce qui aide la personne qui l'a oublié.
- Il ne contient ni adresse IP, ni appareil, ni le mot de passe.
- Après l'envoi réussi (ou l'abandon), le lien est **effacé du texte conservé** dans `courriels_sortants` et remplacé par « [lien retiré après envoi] » (§6).

### 3.4. Page du lien (`GET` / `POST /mot-de-passe/nouveau/{jeton}`, page publique)

- **Lien valable** : titre « Choisir un nouveau mot de passe », rappel « Compte : {identifiant} », deux champs (nouveau mot de passe, confirmation), mêmes règles que partout ailleurs (12 caractères minimum, mots de passe triviaux refusés), bouton **Enregistrer le mot de passe**.
- **Lien inconnu, expiré, déjà utilisé ou annulé** : un seul message, sans détail : « Ce lien n'est plus valable. Demandez-en un nouveau. », avec le bouton vers la page de demande.
- La page n'a ni ressource externe, ni lien sortant ; elle est servie avec `Cache-Control: no-store` et `Referrer-Policy: no-referrer`.

### 3.5. Après l'enregistrement

Dans **une seule transaction** :

1. le jeton est marqué utilisé (réclamé atomiquement, §6) ; les autres jetons du compte sont annulés ;
2. le nouveau mot de passe est haché ; `doit_changer_mdp` repasse à 0 ;
3. **toutes les sessions** du compte sont fermées et la **fin d'accès** s'applique (jetons des applications connectées révoqués, déconnexion back-channel après la transaction, comme pour un mot de passe provisoire) ;
4. ligne de journal `core.journal.types.mot_de_passe_reinitialise` (auteur : le compte lui-même) ;
5. courriel d'alerte programmé (§4) ;
6. **ouverture d'une nouvelle session** pour ce compte, sur l'appareil qui a envoyé le formulaire, exactement comme une connexion réussie : nouveau jeton de session, nouveau jeton CSRF, `derniere_connexion_le` mise à jour, ligne de journal de connexion.

Puis redirection vers l'**accueil du portail**, avec le message « Votre mot de passe a été changé. Vous êtes connecté. » Les autres appareils restent déconnectés : ils devront se reconnecter avec le nouveau mot de passe.

La session est ouverte **après** la validation de la transaction : si l'enregistrement échoue, personne n'est connecté.

### 3.6. Ce qui ne change pas

- Le **mot de passe provisoire** reste disponible pour l'administrateur, dans les mêmes conditions.
- Pour un compte **sans adresse**, ou si les courriels sont **désactivés**, il reste le seul recours.
- L'écran **Comptes** gagne une colonne ou un repère « sans adresse de courriel », pour que l'administrateur voie qui ne pourra pas utiliser le lien.

## 4. Courriel d'alerte à chaque changement de mot de passe

Envoyé à l'adresse du compte, si elle existe, **dans la même transaction** que le changement (boîte d'envoi) :

| Origine du changement | Phrase du courriel |
|---|---|
| Lien « Mot de passe oublié » | « Votre mot de passe a été changé à l'aide du lien reçu par courriel. » |
| La personne elle-même (`/mot-de-passe`, y compris le changement imposé après un provisoire) | « Vous avez changé votre mot de passe. » |
| Mot de passe provisoire attribué par un administrateur | « Un administrateur vous a attribué un mot de passe provisoire. Vous devrez le remplacer à votre prochaine connexion. » |
| Invitation acceptée (§5) | pas d'alerte : c'est le premier mot de passe |

Texte commun :

> **Objet :** Votre mot de passe a été changé — {Nom du portail}
>
> Bonjour {nom affiché},
>
> {phrase selon l'origine} ({date et heure, fuseau du portail}).
>
> Vos appareils connectés ont été déconnectés.
>
> Si ce n'est pas vous, adressez-vous rapidement à un administrateur du portail, ou utilisez « Mot de passe oublié ? » sur la page de connexion.

- Le courriel **ne contient aucun lien** (un courriel d'alerte avec un lien ressemble à de l'hameçonnage) et **jamais** le mot de passe, même provisoire.
- Rien n'est envoyé pour un compte de démonstration ni pour un compte sans adresse.

## 5. Invitation des nouveaux comptes (phase 62, décision du 04/12)

L'administrateur ne connaît jamais le premier mot de passe de la personne et n'a rien à lui transmettre.

- À la création d'un compte, l'administrateur choisit :
  - **Envoyer une invitation** (proposé par défaut si une adresse est saisie et que les courriels sont actifs) ;
  - **Mot de passe provisoire** (comportement actuel, seul choix possible sans adresse).
- Le compte invité est créé **actif** mais avec une empreinte de mot de passe inutilisable : il ne peut pas se connecter tant que l'invitation n'est pas acceptée.
- Le courriel d'invitation (« Votre compte sur {Nom du portail} ») donne l'identifiant et un lien `/mot-de-passe/nouveau/{jeton}`, valable **7 jours**, usage unique.
- La page du lien est la même qu'au §3.4, avec le titre « Choisir votre mot de passe ». L'acceptation suit le §3.5, sans alerte, et le journal note `core.journal.types.invitation_acceptee`.
- L'écran **Comptes** affiche « Invitation envoyée le … » ou « Invitation expirée », avec **Renvoyer l'invitation** (nouveau lien, l'ancien est annulé).
- Une invitation en attente n'empêche pas l'administrateur d'attribuer un mot de passe provisoire : le lien est alors annulé.

## 6. Sécurité

- **Jeton** : 32 octets aléatoires (`random_bytes`), encodés en base64url dans le lien. Seule l'empreinte **SHA-256** est conservée ; la recherche se fait sur l'empreinte. Le jeton n'apparaît jamais dans le journal, les logs techniques ni les messages d'erreur.
- **Usage unique** : réclamation atomique (`UPDATE … SET utilise_le = UTC_TIMESTAMP() WHERE jeton_hash = ? AND utilise_le IS NULL AND annule_le IS NULL AND expire_le > UTC_TIMESTAMP()`, une ligne attendue), dans la transaction du §3.5 : deux envois simultanés du formulaire ne réussissent pas tous les deux.
- **Un seul lien actif** par compte et par type : en créer un annule les précédents.
- **Limites** :
  - 3 liens par compte et par heure ;
  - 10 demandes par adresse IP et par heure (`REMOTE_ADDR`, jamais `X-Forwarded-For`), comptées dans `tentatives_connexion` avec la nature `reinitialisation` ;
  - au-delà, même réponse, rien n'est envoyé, et une ligne va au journal technique.
- **Pas de divulgation** : même message et même chemin d'exécution, que le compte existe ou non (l'envoi a lieu après la réponse).
- **CSRF** : les formulaires publics (demande, nouveau mot de passe) sont protégés par double soumission, comme la connexion.
- **Pages du lien** : `no-store`, `no-referrer`, aucune ressource tierce, jeton relu depuis le chemin et renvoyé dans le formulaire.
- **Lien effacé de la boîte d'envoi** : après envoi réussi ou abandon, le texte conservé dans `courriels_sortants` ne contient plus le lien. Origines concernées : `core.mot_de_passe.lien` et `core.compte.invitation`.
- **HTTPS** : en production, la fonction est indisponible si `app.url` n'est pas en HTTPS (le lien circulerait en clair).
- **Hors production** (ADR 0043) : la garde des effets redirige ces courriels vers l'adresse de contrôle ; un essai en recette ne joint jamais la vraie personne.
- **Administrateurs** (décision du 04/12) : ils peuvent utiliser le lien comme les autres. Le risque (une boîte de courriel compromise donne l'accès administrateur) est réduit par l'alerte du §4 et la durée d'une heure ; il est rappelé dans l'aide de l'administration des comptes.
- La limitation des tentatives de **connexion** n'est pas remise à zéro par une réinitialisation.
- **Connexion automatique** (décision du 04/12) : elle ne crée aucun raccourci. Elle n'est possible qu'avec un lien valable et un nouveau mot de passe accepté, ouvre une session neuve (jamais une session existante reprise) et n'a lieu qu'une fois, puisque le lien est alors consommé. Le paramètre `retour` n'est pas accepté sur ces pages : la redirection va toujours à l'accueil.

## 7. Données

### 7.1. `jetons_reinitialisation` (noyau, migration `core/NNNN_jetons_reinitialisation`)

| Colonne | Type | Rôle |
|---|---|---|
| `id` | INT PK | |
| `utilisateur_id` | FK `utilisateurs` `ON DELETE CASCADE` | compte concerné |
| `nature` | ENUM('reinitialisation', 'invitation') | |
| `jeton_hash` | CHAR(64) UNIQUE | SHA-256 du jeton |
| `cree_le`, `expire_le` | DATETIME | 1 heure ou 7 jours |
| `utilise_le`, `annule_le` | DATETIME NULL | usage unique, annulation |
| `ip` | VARBINARY(16) NULL | adresse de la demande (limites), même format que `tentatives_connexion` |

Index sur (`utilisateur_id`, `nature`, `cree_le`). Les lignes de plus de 30 jours sont effacées par la tâche planifiée `core.jetons.purger` (adresse IP comprise : donnée personnelle, `PRIVACY.md`). L'anonymisation d'un compte annule ses jetons.

### 7.2. `tentatives_connexion`

Nouvelle colonne `nature` ENUM('connexion', 'reinitialisation') DEFAULT 'connexion' : les demandes de lien sont comptées à part et ne bloquent pas la connexion.

### 7.3. `utilisateurs`

Aucune colonne ajoutée : « invitation en attente » se déduit des jetons de nature `invitation` non utilisés.

## 8. Écrans et aide

| Écran | Changement |
|---|---|
| Connexion | lien « Mot de passe oublié ? » ou phrase de repli (§3.1) |
| `/mot-de-passe/oublie` | nouvelle page publique (§3.2) |
| `/mot-de-passe/nouveau/{jeton}` | nouvelle page publique (§3.4, et §5 pour l'invitation) |
| Administration → Comptes | repère « sans adresse de courriel » ; phase 62 : choix à la création, état de l'invitation, **Renvoyer l'invitation** |
| Maintenance | raison pour laquelle le lien est masqué (courriels désactivés, pas de HTTPS) |

Aide (`src/Core/Aide/fr/`, vouvoiement) : nouvel article « Mot de passe oublié » ; articles « Comptes » et « Courriels » mis à jour (qui peut utiliser le lien, comptes sans adresse, alertes, invitations). Les pages publiques portent leur texte d'explication elles-mêmes : l'aide n'est lisible qu'une fois connecté.

## 9. Journal

| Type | Quand | Auteur |
|---|---|---|
| `core.journal.types.lien_mot_de_passe_envoye` | un lien est créé pour un compte | aucun (demande publique) |
| `core.journal.types.mot_de_passe_reinitialise` | mot de passe changé par le lien | le compte |
| `core.journal.types.invitation_envoyee` | invitation envoyée ou renvoyée (phase 62) | l'administrateur |
| `core.journal.types.invitation_acceptee` | invitation acceptée (phase 62) | le compte |

Les demandes sans compte correspondant ne vont pas au journal métier (pas de trace d'une saisie quelconque), seulement aux compteurs de limites.

## 10. Tests

- Unitaires : création, empreinte et expiration d'un jeton ; un seul lien actif ; réclamation atomique ; recherche par identifiant puis par adresse ; limites par compte et par IP.
- Fonctionnels :
  - demande pour un compte existant, inexistant, sans adresse, désactivé : même réponse ; un courriel programmé seulement dans le premier cas ;
  - lien valable : mot de passe changé, anciennes sessions fermées, jetons des applications révoqués, journal, alerte programmée, nouvelle session ouverte et redirection vers l'accueil ; un autre appareil précédemment connecté est déconnecté ;
  - enregistrement en échec (mot de passe refusé, transaction annulée) : aucune session ouverte ;
  - lien expiré, réutilisé, annulé par une nouvelle demande, inconnu : même message ;
  - deux envois simultanés du formulaire : un seul réussit ;
  - après l'envoi, `courriels_sortants` ne contient plus le jeton ;
  - alerte programmée pour un changement par soi-même et pour un provisoire, jamais avec le mot de passe ;
  - courriels désactivés : lien masqué, `/mot-de-passe/oublie` répond 404 ;
  - en production sans HTTPS : lien masqué ;
  - phase 62 : invitation envoyée, compte invité qui ne peut pas se connecter, acceptation, renvoi, expiration.
- Contrôle de sécurité : le jeton n'apparaît dans aucun log, aucune ligne de journal, aucune page autre que celle du lien.

## 11. Découpage en phases

Numéros après le jalon 12 (phases 57 à 59).

Identifiants depuis la réorganisation du 05/12/2026 (ADR 0048) : phase 60 = **CORE-42**, 61 = **CORE-43**, 62 = **CORE-44** (`noyau/ROADMAP.md`).

| Phase | Branche | Contenu | Critère de sortie | Version |
|---|---|---|---|---|
| 60 | `phase-60-specification-mot-de-passe-oublie` | Ce document validé, ADR 0044, `SPECIFICATION.md §17`, `SECURITY.md §1`, `DATABASE.md`, `ROADMAP.md`, `ARCHITECTURE.md §1` | Validé par Eric | doc |
| 61 | `phase-61-mot-de-passe-oublie` | Table `jetons_reinitialisation`, nature des tentatives, pages publiques, courriel du lien, lien effacé de la boîte d'envoi, alertes à chaque changement, repère « sans adresse », tâche de purge, aide | Sur le VPS : lien reçu, mot de passe changé, appareils déconnectés, alerte reçue ; un compte inconnu donne la même réponse | mineure suivante du noyau |
| 62 | `phase-62-invitations` | Choix à la création, courriel d'invitation, état et renvoi dans Comptes, aide | Un compte créé par invitation choisit son mot de passe sans que l'administrateur le connaisse | mineure suivante du noyau |

La phase 61 ne dépend pas du jalon 12 : sans lui, les courriels partent réellement, comme tous les autres courriels du noyau aujourd'hui.

## 12. Hors périmètre

- Double authentification (code à usage unique, clé de sécurité).
- Connexion par simple lien reçu par courriel, sans mot de passe.
- Modification de son adresse de courriel par la personne elle-même (aujourd'hui réservée à l'administrateur ; si elle arrive un jour, une alerte devra partir vers l'ancienne adresse).
- Réinitialisation par SMS ou questions secrètes.
- Identifiant oublié sans adresse de courriel : l'administrateur reste le recours.

## 13. Questions ouvertes

Aucune. Décisions d'Eric du 04/12/2026 : identifiant ou courriel dans un seul champ ; lien valable 1 heure ; alerte à chaque changement de mot de passe ; administrateurs compris ; connexion directe après le nouveau mot de passe ; invitations des nouveaux comptes conservées (phase 62).
