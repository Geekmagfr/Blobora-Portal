# Module Vestiaire des enfants — « Blobora: Vestiaire des enfants »

**Version visée :** 1.0.0 · **Identifiant :** `vestiaire_enfants` · **Tables :** `vestiaire_enfants_*` · **Statut :** décisions d'Eric du 03/12/2026 et du 04/12/2026 (phase 55)

Reprise **à l'identique des fonctions métier** de l'application **Garde-Robe** (version bêta 1.0.0, Eric Fourchon, GPLv3, dossier `garde-robe-spec/`), devenue un **module officiel de Blobora** qui respecte les standards du portail (`CLAUDE.md §3`). Garde-Robe gère la garde-robe des enfants quand les vêtements circulent entre plusieurs foyers (garde alternée, familles recomposées) : savoir où est chaque vêtement, le prêter, le demander, le regrouper, le partager par lien ou QR code.

Licence : le module est publié sous **AGPL-3.0-or-later** comme le portail ; l'auteur de Garde-Robe (Eric Fourchon) en est le seul titulaire, il peut donc la changer.

---

## 1. Décisions du 03/12/2026

| Sujet | Décision |
|---|---|
| Nom (04/12) | « vêtement » est trop générique : d'autres modules vestimentaires suivront (garde-robe adulte…). Le module porte un nom qui dit sa fonction : partager la garde-robe d'un enfant entre ses foyers en garde alternée. Adresses `/vestiaire-enfants/…`, liens courts `/ve/…`. Dossier `src/Modules/Vestiaire_enfants/` (le noyau impose dossier en minuscules = identifiant). |
| Nom | **Blobora: Vestiaire des enfants** (identifiant `vestiaire_enfants`), version **1.0.0**, module **officiel** (auteur Eric Fourchon → geekmag.fr) |
| Parents (« personnes » de Garde-Robe) | Ce sont des **comptes du portail** : ils profitent de la connexion unique et peuvent recevoir **n'importe quel rôle**, jusqu'à Administrateur (ils gèrent aussi les futurs modules familiaux). Le module ne garde d'eux que leur **couleur** et le fait qu'ils sont un **foyer** de la garde-robe |
| Enfants | Vivent **dans le module** (`vestiaire_enfants_enfants`) — **remplacé en 1.2.0 (VDE-03)** : enfants du module Famille, voir `docs/specifications/reprise-enfants-vestiaire.md` |
| Droits | Les **rôles de Blobora** remplacent les droits cochés compte par compte (§5) |
| Courriels | Envoyés par le **noyau** (phase 54, ADR 0042) |
| Données existantes | **Aucune reprise** : le module part d'une base vide (avec sa démonstration) |

## 2. Ce que le noyau prend en charge (fonctions de Garde-Robe retirées du module)

| Garde-Robe | Blobora |
|---|---|
| Assistant d'installation, migrations, verrou | Installateur et migrateur du noyau (`src/Modules/Vestiaire_enfants/migrations/`) |
| Comptes, connexion, sessions, limitation des tentatives, « Mon compte », réinitialisation du mot de passe par l'administrateur | Noyau (utilisateurs, rôles, sessions en base). La réinitialisation **par e-mail** n'existe pas dans le noyau (SPECIFICATION.md §17) : l'administrateur attribue un mot de passe provisoire |
| Réglages SMTP, e-mail de test | **Paramètres généraux → Courriels** (phase 54) |
| Adresse du site, lien du projet, page À propos, changelog | `app.url`, page À propos et Modules du noyau (notes de version : `versions.json`) |
| Journal `events` | **Journal du noyau** (`JournalWriter`, ajout seul) + table `vestiaire_enfants_mouvements` pour les déplacements nommés (ADR 0016 : le journal ne copie pas de noms) |
| Registre `files`, photos, miniatures, contrôleur `/files` | `PhotoService` / `FichierService` du noyau (EXIF retiré, ré-encodage, miniatures), `/media/{uuid}` pour les comptes connectés |
| Corbeille, rétention 7/30/90 jours ou illimitée | **Corbeille du noyau** (`CorbeilleInterface`) : même choix de durées (Paramètres → Données) |
| Consultation publique, réglage « sans authentification » | **Consultation publique du noyau** (Administration → Consultation publique), désactivée par défaut comme tout Blobora |
| Mode démonstration, bandeau, désactivation, réinitialisation | **Démonstration du noyau** (`JeuDemoInterface`, `is_demo`) |
| Maintenance (orphelins, sauvegardes, diagnostic), tâches `loans:remind` | Écran Maintenance et planificateur du noyau ; tâche `vestiaire_enfants.rappels` |
| PWA (manifest, service worker) | PWA du noyau |
| Tableau de bord d'administration | Accueil de l'espace **Vestiaire des enfants** (chiffres, prêts, demandes) et tuile de l'accueil du portail |

### Écarts assumés (standards Blobora)

- **Purge de la corbeille** : Garde-Robe ne supprimait rien sans confirmation (décision n° 7) ; le noyau purge automatiquement après la durée choisie. Pour garder le comportement de Garde-Robe, l'administrateur choisit « Illimitée ».
- **Restauration** : réservée aux gestionnaires (CLAUDE.md §3), alors que le droit « corbeille » de Garde-Robe la permettait aux parents.
- **Création pendant la démo** : la règle du noyau s'applique (tout ce que crée un compte de démo part avec la démo) au lieu du blocage des créations.
- **Une photo par vêtement, ensemble ou lot**, comme Garde-Robe : choisir une nouvelle photo remplace l'ancienne.

## 3. Données (`DATABASE.md §20`)

| Table | Rôle |
|---|---|
| `vestiaire_enfants_foyers` | Compte du portail inscrit comme foyer : couleur (palette contrastée), actif |
| `vestiaire_enfants_enfants`, `vestiaire_enfants_enfants_foyers` | Enfant (prénom, date de naissance jamais publique, actif) et ses foyers |
| `vestiaire_enfants_valeurs` | Listes administrées : catégorie (avec sa grille de tailles), taille (grille vêtements ou pointures), âge indicatif, marque, couleur, état d'usure |
| `vestiaire_enfants_vetements` | Vêtement : code public, nom, enfant, propriétaire, localisation, valeurs, description, statut (`actif`, `perdu`, `archive`), perte, archivage, corbeille (`supprime_le`) |
| `vestiaire_enfants_prets` | Prêt d'un vêtement (un seul actif, garanti par un index unique), lot de prêt, retour signalé, rappel |
| `vestiaire_enfants_mouvements` | Déplacements (création, prêt, retour, déplacement, demande apportée, retrouvé) avec foyer d'avant et d'après |
| `vestiaire_enfants_regroupements`, `vestiaire_enfants_regroupements_vetements` | Ensembles et lots ; un vêtement dans un seul lot (index unique) |
| `vestiaire_enfants_demandes`, `vestiaire_enfants_demandes_vetements` | Demandes entre foyers et vêtements demandés (détenteur et propriétaire au moment de la demande) |

Toutes les tables ont `is_demo` ; celles éditées par formulaire ont `version` (verrouillage optimiste, 409). Les références vers le noyau passent par clé étrangère (`utilisateurs`).

**Code public** : 10 caractères aléatoires (lettres et chiffres), jamais la clé SQL (`/ve/v/{code}`, `/ve/e/{code}`, `/ve/l/{code}`).

## 4. Fonctions (identiques à Garde-Robe)

### 4.1. Foyers, enfants, listes — *Administration → Vestiaire des enfants* (gestionnaire)

- **Foyers** : inscrire un compte du portail comme foyer, avec sa couleur (palette de 10 teintes, contraste ≥ 4,5:1 avec le texte blanc ; la première libre est proposée) ; archiver / réactiver. Un compte désactivé reste un foyer (un grand-parent sans connexion).
- **Enfants** : prénom, date de naissance complète (âge exact affiché : « 8 mois », « 2 ans »), foyers liés (0 à n), actif / archivé.
- **Listes** : catégories (grille : tailles vêtements, pointures, sans taille), tailles (par grille), âges indicatifs, marques, couleurs, états d'usure. Vides à l'installation. **Ajout par lot** : plusieurs valeurs séparées par des virgules (espaces normalisés, doublons ignorés sans tenir compte de la casse ni des accents, 100 au plus, 80 caractères chacune, rien n'est ajouté si une valeur est trop longue). Renommer, monter / descendre, masquer / réafficher, supprimer si inutilisée.


**Évolution 1.1.0 (phase 56, décision d'Eric du 04/12/2026)** : les enfants se gèrent depuis l'espace du module (`/vestiaire-enfants/enfants`). Permission `vestiaire_enfants.enfants` (Contributeur et plus) : un parent ajoute, modifie, archive ou met à la corbeille les enfants **liés à son foyer**, qui reste toujours coché ; les autres enfants lui sont introuvables. `vestiaire_enfants.gerer` (Gestionnaire) donne accès à tous les enfants. **Corbeille** seulement pour un enfant sans aucun vêtement (corbeille comprise) ; restauration et suppression définitive par la Corbeille du portail. Raccourcis **Enfants** et **Réglages** sur l'accueil et dans le menu du vestiaire.

**Évolution 1.2.0 (VDE-03, décisions d'Eric du 12/12/2026)** : les enfants sont ceux du module **Famille** (dépendance déclarée, accès par les contrats du noyau). Les anciens enfants sont repris automatiquement (rapprochement ou création, foyers devenus comptes rattachés) ; la permission `vestiaire_enfants.enfants`, les écrans et la corbeille des enfants sont retirés (redirection vers Famille). Après la reprise, un compte ne voit que les vêtements des enfants qu'il voit dans Famille ; les gestionnaires voient tout. Les réglages montrent l'avancement de la reprise et permettent de la relancer. Détail : `docs/specifications/reprise-enfants-vestiaire.md`.
### 4.2. Vêtements

- **Fiche** : nom court facultatif (titre = nom, sinon catégorie), enfant et catégorie obligatoires, propriétaire, localisation (par défaut le propriétaire), taille (de la grille de la catégorie, contrôlé côté serveur), âge, marque, couleur, état d'usure, description, photo (JPEG, PNG ou WebP).
- **Statut** système (`actif`, `perdu`, `archive`) distinct de l'**état d'usure** ; « prêté » se déduit d'un prêt actif.
- **Liste** : recherche (nom, description, catégorie, marque, couleur, prénom), filtres enfant, catégorie, taille, propriétaire, localisation (« chez moi » / « ailleurs » pour un foyer), couleur, prêt (en cours, en retard), ensemble, lot, statut ; 24 par page ; sélection multiple → Prêter, Demander, Ensemble ou lot.
- **Modifier** : la localisation n'est plus modifiable tant qu'un prêt est en cours ; chaque changement est historisé.
- **Perte** : un vêtement actif est déclaré perdu (commentaire) ; un prêt en cours est clos « perdu » ; dernière localisation, dernier emprunteur et dernier prêt restent visibles. **Retrouvé** : redevient actif chez le foyer indiqué.
- **Archivage** : motif d'une liste fixe (Trop petit, Usé, Donné, Revendu, Hors service, Autre) + commentaire ; impossible tant qu'il est prêté ; désarchivage.
- **Corbeille** : impossible tant qu'il est prêté ; disparaît des listes, recherches, regroupements, liens et de l'API ; restauration à l'identique (statut, regroupements, historique, photo) ; suppression définitive : prêts, mouvements, appartenances, vêtements demandés et photo (le journal garde la trace).
- **Historique** : déplacements nommés (« Maman → Papa ») et journal (création, modifications, prêt, retour signalé ou contesté, perte, retrouvé, archivage, regroupements, demandes, corbeille).

### 4.3. Prêts

- **Prêt groupé** : un ou plusieurs vêtements, même destinataire (un foyer actif), même date prévue de retour, même commentaire ; un prêt par vêtement relié par un **lot de prêt**. Prêteur = foyer chez qui se trouve le vêtement ; refusé si le vêtement n'est pas actif, déjà prêté, ou déjà chez le destinataire (tout ou rien, 100 au plus). Un seul prêt actif par vêtement, même en concurrence (index unique).
- **Retour en deux temps** : l'**emprunteur** « signale comme rendu » (choix des vêtements, commentaire) ; le **propriétaire** valide (le vêtement revient chez le prêteur) ou répond « **Pas reçu** » (le prêt redevient ordinaire, commentaire). Un gestionnaire peut toujours valider ; le propriétaire peut enregistrer un retour non signalé. Un retour signalé n'est plus « en retard ».
- **Page Prêts** : onglets Tous, En retard, En attente de validation ; regroupés par lot de prêt.
- **Rappels** : chaque jour, un courriel par propriétaire listant ses prêts en retard ; un même prêt au plus une fois par semaine.

### 4.4. Ensembles et lots

- **Ensemble** : association fonctionnelle (tenue de ski), un vêtement peut être dans plusieurs. **Lot** : contenant physique (sac, valise, carton), un vêtement n'est que dans **un seul** lot : y ranger un vêtement le sort de son lot précédent (prévenu, historisé).
- Nom, description, photo ; composer depuis la liste, la fiche ou le regroupement ; retrait par cases à cocher ; créer à la volée.
- **Prêter tout l'ensemble / le lot** (formulaire pré-rempli des vêtements disponibles, décochables) ; **Déplacer tout le lot** chez un foyer (seuls les vêtements actifs et non prêtés bougent).
- Pas de corbeille : un regroupement s'**archive** (plus d'ajout) et se désarchive.

### 4.5. Demandes entre foyers

- « Demander ce vêtement » (fiche) et « Demander » (sélection) : date souhaitée (pas dans le passé), message (500 caractères). Exige d'être un **foyer**.
- **Destinataires** : le foyer qui **détient** chaque vêtement (l'emprunteur s'il est prêté) et son **propriétaire**, jamais le demandeur ; prévenus par courriel et dans leurs « À faire ».
- **Suivi** : En attente → « Je l'apporte » (acceptée) ou « Impossible » (refusée) → « Apporté » (localisé chez le demandeur, sauf s'il est prêté ; demande close). Le demandeur annule tant qu'elle est ouverte. Chaque réponse prévient l'autre partie. Badge « Date dépassée ».
- Ne sont pas demandés : un vêtement perdu, archivé, à la corbeille ou déjà chez le demandeur.

### 4.6. Partage

- Liens courts stables `/ve/v/{code}`, `/ve/e/{code}`, `/ve/l/{code}` (adresse du portail).
- Bloc **Partager** : QR code, lien, bouton Copier, **étiquette imprimable** (nom, QR, lien).
- **Consultation publique** (si l'administrateur l'ouvre pour le vestiaire) : liste et recherche (nom, catégorie, taille, couleur), fiche **minimale** (photo, nom ou catégorie, taille, couleur), ensembles et lots actifs. **Jamais** : enfant, localisation, propriétaire, prêts, historique, description, vêtements perdus, archivés ou à la corbeille. Sans consultation publique, les liens courts mènent à la connexion.
- **API en lecture** pour les comptes connectés : `/api/v1/vestiaire-enfants/vetements[/{code}]`, `/api/v1/vestiaire-enfants/ensembles[/{code}]`, `/api/v1/vestiaire-enfants/lots[/{code}]`.

### 4.7. Accueil de l'espace et du portail

- **Espace Vestiaire des enfants** : recherche, raccourcis, chiffres (vêtements, chez moi, ailleurs, prêts en cours, en retard, perdus, archivés, corbeille), répartition par foyer, prêts en cours, demandes reçues, derniers vêtements, ensembles, lots.
- **Accueil du portail** : tuile ; « À faire » : demandes reçues, retours à valider, prêts en retard (pour le propriétaire) ; actions rapides Ajouter un vêtement, Prêter ; recherche globale.

## 5. Droits

| Permission | Accordée à | Garde-Robe |
|---|---|---|
| `vestiaire_enfants.consulter` | Lecteur et plus | consulter, rechercher |
| `vestiaire_enfants.creer` | [[Contributeur]] et plus | créer (toujours permis à un parent) |
| `vestiaire_enfants.modifier` | [[Contributeur]] et plus | droit « modifier », composer les regroupements, déplacer un lot |
| `vestiaire_enfants.preter` | [[Contributeur]] et plus | droit « prêt » (le retour reste au propriétaire, §4.3) |
| `vestiaire_enfants.perte` | [[Contributeur]] et plus | droit « perte » |
| `vestiaire_enfants.archiver` | [[Contributeur]] et plus | droit « archivage » |
| `vestiaire_enfants.corbeille` | [[Contributeur]] et plus | droit « corbeille » (mettre à la corbeille) |
| ~~`vestiaire_enfants.enfants`~~ | — | retirée en 1.2.0 (VDE-03) : les enfants se gèrent dans Famille |
| `vestiaire_enfants.demander` | [[Contributeur]] et plus | demandes (si le compte est un foyer) |
| `vestiaire_enfants.superviser` | Gestionnaire et plus | ce que l'administrateur de Garde-Robe pouvait toujours : valider tout retour, répondre à toute demande ou l'annuler, voir toutes les demandes |
| `vestiaire_enfants.gerer` | Gestionnaire et plus | foyers, listes, tous les enfants |

Restaurer et supprimer définitivement : permissions de la corbeille du noyau (gestionnaires). Vocabulaire proposé : « parent » pour [[contributeur]].

## 6. Courriels (ADR 0042)

Programmés dans la transaction de l'opération, seulement si l'envoi est activé et pour des données réelles ; adressés au compte du foyer s'il a une adresse :

| Événement | Destinataires |
|---|---|
| Nouvelle demande | détenteurs et propriétaires (hors demandeur) |
| Demande acceptée, refusée, apportée | demandeur |
| Demande annulée | détenteurs et propriétaires |
| Retour signalé | propriétaire ; à défaut d'adresse, les gestionnaires |
| Retour contesté (« Pas reçu ») | emprunteur |
| Rappel de retard (tâche quotidienne, une fois par semaine par prêt) | propriétaire |

## 7. Aide

`src/Modules/Vestiaire_enfants/Aide/fr/` : présentation, accueil, vêtements, prêts, demandes, ensembles et lots, partage et consultation publique, perte / archivage / corbeille, réglages (foyers, enfants, listes), nouveautés.
