# API.md — API du portail

Préfixe `/api/v1`. Réponses JSON (`application/json; charset=utf-8`), encodées en UTF-8 sans échappement des caractères accentués. Décisions : `ARCHITECTURE.md §9`, ADR 0007 et 0020.

## 1. API publique (lecture seule)

Elle sert le plugin WordPress (phase 19) et tout site qui veut afficher le catalogue de l'association. Aucune écriture, aucun compte.

### 1.1. Accès

| Consultation publique (Paramètres → Consultation publique) | Visiteur anonyme | Compte connecté |
|---|---|---|
| **désactivée** (par défaut) | `401` | réponse normale (aperçu), `Cache-Control: private, no-store` |
| **activée** | réponse normale, mise en cache | réponse normale, `Cache-Control: private, no-store` |

### 1.2. En-têtes

- `Cache-Control: public, max-age=300` et `ETag` pour les anonymes ; une requête avec `If-None-Match` égal à l'`ETag` reçoit `304` sans corps. Aucun cookie n'est posé sur ces réponses.
- `Access-Control-Allow-Origin` : seulement si l'en-tête `Origin` de la requête figure parmi les sites autorisés (réglage « Sites autorisés à appeler l'API depuis le navigateur »). `Vary: Origin` est toujours présent. Les en-têtes `X-Total-Count`, `Link` et `ETag` sont exposés au navigateur. Seules les requêtes `GET` simples sont prévues (pas de requête de pré-vérification `OPTIONS`).
- `X-Robots-Tag: noindex, nofollow`.

### 1.3. Erreurs

```json
{ "erreur": { "code": "404", "message": "Page introuvable" } }
```

`401` consultation désactivée ; `404` objet inconnu ou non public (on ne distingue pas les deux) ; `405` méthode autre que `GET`.

### 1.4. Ce qui est public

Un objet est public s'il appartient à l'association (pas un objet confié), s'il est **disponible** (ni réservé, ni prêté, ni en intervention, ni sorti, ni dans la corbeille), si sa **destination** est publiée (Prêt et Vente par défaut ; l'administrateur choisit) et si sa famille et sa catégorie sont actives.

Champs : code, famille, catégorie, destination, puis les champs fixes marqués « Visible en public » dans Champs personnalisés (désignation, marque, modèle, couleur, taille, état, prix de vente envisagé ; un champ fixe non public est **absent** de la réponse, un champ public vide vaut `null`), les champs personnalisés publics renseignés (`caracteristiques`) et les photos.

**Jamais publics** : tiers (propriétaire, provenance, champs de type tiers), numéros de série et de marquage, lieux (et champs de type lieu), commentaires, dates, interventions, prêts, légendes des photos, identifiants internes.

### 1.5. `GET /api/v1/public/objets`

Paramètres facultatifs : `famille`, `categorie` (codes), `destination` (code : `pret`, `vente`…), `taille` (valeur exacte), `page` (défaut 1), `par_page` (défaut 24, maximum 100).

En-têtes : `X-Total-Count` (nombre total), `Link` (`first`, `prev`, `next`, `last`).

```json
{
  "donnees": [
    {
      "code": "VELO-000101",
      "url": "https://portail.mon-asso.fr/public/objets/VELO-000101",
      "famille": { "code": "velo", "libelle": "Vélo" },
      "categorie": { "code": "ville", "libelle": "Ville" },
      "destination": { "code": "vente", "libelle": "Vente" },
      "designation": "Vélo de ville Gitane rouge",
      "marque": "Gitane",
      "modele": "Ville 3V",
      "couleur": "Rouge",
      "taille": "M",
      "etat": "Bon",
      "prix_vente_envisage": "95.00",
      "caracteristiques": [
        { "code": "taille_roues", "libelle": "Taille de roues", "valeur": "28\" / 700C" }
      ],
      "photos": [
        {
          "url": "https://portail.mon-asso.fr/public/objets/VELO-000101/photos/2f1c…",
          "miniature": "https://portail.mon-asso.fr/public/objets/VELO-000101/photos/2f1c…/miniature"
        }
      ]
    }
  ],
  "pagination": { "page": 1, "par_page": 24, "total": 1, "pages": 1 }
}
```

Dans la liste, `photos` ne contient que la photo principale. Tri : entrée la plus récente d'abord. `prix_vente_envisage` est une chaîne décimale à deux chiffres (`"95.00"`).

### 1.6. `GET /api/v1/public/objets/{code}`

`{ "donnees": { …même forme… } }`, avec toutes les photos (principale d'abord).

### 1.7. `GET /api/v1/public/categories`

Valeurs pour construire les filtres, limitées aux objets publics :

```json
{
  "donnees": {
    "categories": [
      { "famille_code": "velo", "famille": "Vélo", "categorie_code": "ville", "categorie": "Ville", "nombre": 2 }
    ],
    "destinations": [ { "code": "pret", "libelle": "Prêt" }, { "code": "vente", "libelle": "Vente" } ],
    "tailles": [ "M", "S" ]
  }
}
```

### 1.8. `GET /api/v1/public/sante`

```json
{ "application": "blobora", "api": "v1", "version": "0.3.0", "publications": ["stock.objets"] }
```

Pour vérifier la connexion depuis le plugin WordPress (401 si la consultation est désactivée).

### 1.9. Pages publiques

Mêmes règles, en HTML : `/public/objets` (filtres destination, catégorie, taille ; 24 par page) et `/public/objets/{code}`. Les photos : `/public/objets/{code}/photos/{uuid}` et `…/miniature`. Le texte de contact réglé par l'administrateur figure en bas de chaque page. `<meta name="robots" content="noindex, nofollow">` tant que l'indexation n'est pas autorisée.

## 2. Fournisseur d'identité OpenID Connect

Pour les **applications connectées** déclarées par un administrateur (Paramètres → Applications connectées ; SPECIFICATION.md §17.1, ADR 0023). HTTPS obligatoire en production.

| Point | Rôle |
|---|---|
| `GET /.well-known/openid-configuration` | Découverte (émetteur = `app.url`) |
| `GET /oidc/cles` | Clés publiques (JWKS, RS256, `kid`) |
| `GET /oidc/autoriser` | Autorisation : `response_type=code`, `scope` avec `openid` (+ `profile`, `email`), `redirect_uri` identique à une adresse déclarée, `state`, `nonce`, **`code_challenge` + `code_challenge_method=S256` obligatoires**, `prompt=none` accepté |
| `POST /oidc/jeton` | Échange du code (`client_secret_basic` ou `client_secret_post`, `code_verifier`) → `access_token` (10 min), `id_token` ; pas de `refresh_token` |
| `GET` ou `POST /oidc/utilisateur` | `Authorization: Bearer <access_token>` → `sub`, `name`, `email`, `email_verified` (toujours `false`), `groups` selon les portées |

Portée `groups` (phase 25) : revendication `groups` = liste de `{"gid": "role-benevole" | "groupe-<id>", "displayName": "<préfixe><nom>"}`, dans le jeton d'identité et `userinfo`. Pour une application créée avec un **profil** de module au format `noms` (ADR 0049, CORE-53), la même revendication est la liste des seuls `displayName` (`["LET — Contributeurs", …]`), attendue par BookStack et la plupart des applications. **Déconnexion back-channel** (`backchannel_logout_supported`) : le portail envoie `logout_token` en POST à l'adresse de déconnexion déclarée pour l'application (OpenID Connect Back-Channel Logout 1.0, par `sub`, sans `sid`).

Le `sub` est propre à chaque application : deux applications ne peuvent pas recouper leurs comptes. Erreurs au format OAuth 2 (`invalid_request`, `invalid_grant`, `invalid_client`, `invalid_scope`, `login_required`).

## 3. API authentifiée (évolution)

Non disponible. Jetons personnels (`Authorization: Bearer`) rattachés à un utilisateur et à ses permissions, quand un besoin réel se présentera (`ARCHITECTURE.md §9`).
