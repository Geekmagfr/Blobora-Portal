# Module Famille — « Blobora: Famille »

**Version visée :** 1.0.0 · **Identifiant :** `famille` · **Préfixe des tâches :** `FAM` · **Statut :** spécification en revue (CORE-64), décisions d'Eric du 11/12/2026

Le module Famille tient la **liste commune des enfants** du portail et la fournit aux autres modules familiaux (Coffre à jouets, puis Vestiaire des enfants et les idées familiales) par le contrat du noyau `EnfantsInterface`. Contrat, règles de visibilité et références : [`docs/specifications/referentiel-enfants.md`](../../docs/specifications/referentiel-enfants.md) ; décision : ADR 0056.

Il ne fait rien d'autre : pas d'inventaire, pas de planning. D'autres fonctions familiales pourront s'y ajouter plus tard, sur décision d'Eric.

---

## 1. Décisions d'Eric (11/12/2026)

| Sujet | Décision |
|---|---|
| Rôle | Fournir le référentiel des enfants derrière un contrat du noyau |
| Gestion | Les parents gèrent leurs enfants ; le gestionnaire les gère tous |
| Rattachement | 0 à n comptes rattachés par enfant |
| Données | Prénom, date de naissance (facultative), couleur, photo, compte de l'enfant (facultatif) |

## 2. Ce que le noyau prend en charge

Comptes, rôles et `Policy` ; journal ; service de photos (ré-encodage, métadonnées retirées) ; corbeille ; démonstration ; événements diffusés ; aide ; recherche globale. Le module ne gère pas les comptes : il les **rattache**.

## 3. Données prévues

Schéma dans `DATABASE.md` avec les migrations, à FAM-01.

| Donnée | Contenu |
|---|---|
| **Enfant** | prénom (60 caractères), date de naissance (facultative, jamais dans le futur), couleur (palette de 10 teintes, contraste ≥ 4,5:1 avec le texte blanc, la première libre proposée — reprise du Vestiaire), photo (facultative), ordre, actif / archivé, corbeille, démonstration, version |
| **Rattachement** | enfant, compte du portail ; unique par couple |
| **Compte de l'enfant** | enfant, compte du portail ; un compte au plus par enfant, un enfant au plus par compte |

## 4. Fonctions

### 4.1. Espace « Famille » — *Mes enfants*

- Liste des enfants visibles (règle du contrat, `referentiel-enfants.md §3.3`) : photo ou pastille de couleur, prénom, âge, comptes rattachés ; « Afficher les archivés ».
- **Ajouter un enfant** (`famille.enfants`) : prénom obligatoire ; date de naissance, couleur, photo facultatives. Le compte qui crée l'enfant y est **toujours rattaché** (case cochée et verrouillée pour un parent).
- **Modifier** un enfant visible : prénom, date de naissance, couleur, photo, ordre.
- **Rattacher d'autres comptes** à un de ses enfants (co-parent, beau-parent), choisis parmi les comptes actifs ; un parent ne peut pas se détacher lui-même (un gestionnaire le peut).
- **Archiver / réactiver** : un enfant archivé n'est plus proposé par les modules, mais reste lisible (événements `famille.enfant.archive` / `reactive`).
- **Fiche de l'enfant** : ses informations et ce que les modules y rattachent (`LiensEnfantsInterface`).

### 4.2. Administration — *Administration → Famille* (`famille.gerer`)

- Tous les enfants, rattachements de n'importe quel compte.
- **Compte de l'enfant** : choisir le compte que l'enfant utilise lui-même (souvent Lecteur) ; le module rappelle de ne pas lui donner de rôle plus élevé que nécessaire.

### 4.3. Corbeille et suppression

- Mise à la corbeille par un parent pour ses enfants, **refusée tant qu'un module actif déclare une utilisation** (`utilisations()`), avec la liste des utilisations.
- Restauration et suppression définitive : corbeille du noyau (gestionnaires), avec confirmation ; la suppression définitive retire photo, rattachements et compte de l'enfant, diffuse `famille.enfant.supprime` ; le journal garde la trace (identifiant seul).

### 4.4. Comptes désactivés ou anonymisés

Un compte désactivé reste rattaché (un grand-parent sans connexion). Un compte **anonymisé** perd ses rattachements et son lien de compte d'enfant, dans la même transaction, journalisée.

### 4.5. Accueil

- **Tuile** : les enfants visibles, avec leur âge.
- **Action rapide** : « Ajouter un enfant ».
- **Recherche globale** : prénom, pour les enfants visibles.

## 5. Droits

| Permission | Accordée à | Usage |
|---|---|---|
| `famille.consulter` | Lecteur et plus | voir les enfants visibles (règle du contrat) |
| `famille.enfants` | [[Contributeur]] et plus | ajouter un enfant, modifier, rattacher, archiver et mettre à la corbeille ses enfants |
| `famille.gerer` | Gestionnaire et plus | tous les enfants, tous les rattachements, compte de l'enfant |

Vocabulaire proposé (`module.json`) : [[contributeur]] = « parent », comme le Vestiaire.

## 6. Sécurité et données personnelles

- Toutes les pages exigent une connexion ; aucune consultation publique, aucune API publique.
- Écritures : `Policy`, CSRF, refus de GET, validation serveur (prénom, date, couleur de la palette, compte actif), verrouillage optimiste ; journal dans la même transaction, enfant désigné par `E-12`.
- Photo : service de photos du noyau (JPEG, PNG, WebP, métadonnées et GPS retirés), servie seulement à qui voit l'enfant.
- `PRIVACY.md` : section « Famille » à FAM-01 — données d'enfants (prénom, date de naissance, photo), finalité, visibilité limitée aux comptes rattachés et aux gestionnaires, suppression définitive. Le Vestiaire y renverra après VDE-03.

## 7. Aide

`src/Modules/Famille/Aide/fr/` : présentation ; ajouter et modifier un enfant ; rattacher un compte ; compte de l'enfant ; archiver, corbeille et suppression.

## 8. Démonstration

Deux enfants de démonstration (prénoms et couleurs distincts, l'un avec date de naissance), rattachés aux comptes de démonstration. Ils servent aux démonstrations des modules qui utilisent le contrat ; le chargement de la démonstration du module Famille précède le leur (ordre à régler à FAM-01 : le fournisseur d'un contrat d'abord).

## 9. Critères d'acceptation (FAM-01)

- [ ] Un parent ajoute un enfant : il y est rattaché d'office ; il ne voit ni ne trouve les enfants des autres foyers (403 ou absent).
- [ ] Un gestionnaire voit et gère tous les enfants et choisit le compte de l'enfant ; un compte ne peut être le compte de deux enfants.
- [ ] La mise à la corbeille est refusée quand un module déclare une utilisation ; la suppression définitive diffuse `famille.enfant.supprime`.
- [ ] L'anonymisation d'un compte retire ses rattachements.
- [ ] La photo n'est servie qu'aux comptes qui voient l'enfant ; métadonnées retirées.
- [ ] Le journal ne contient aucun prénom.
- [ ] Démonstration chargée et supprimée sans toucher aux données réelles ; aide complète (`ContenuAideTest`).
