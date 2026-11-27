# Modules Caisse et Adhérents, passerelle Paheko — Spécification

**Projet :** portail-asso · **Statut :** validé par Eric le 27/11/2026 (phase 31), livré en phases 32 à 35 · **Date :** 27 novembre 2026

L'association va percevoir des aides et doit **formaliser ses comptes**. Aujourd'hui, l'argent liquide circule sans suivi. Cette spécification organise trois choses :

- **Caisse** (module `caisse`) : les bénévoles enregistrent dans le portail, au moment où ils le reçoivent, chaque encaissement (cotisation, don, vente, participation). Elle sert aussi sans le module Adhérents, par exemple pour une vente de vélo.
- **Adhérents** (module `adherents`, qui dépend de Caisse) : adhésions, statut « à jour », annuaire des membres (trombinoscope).
- **Passerelle vers Paheko** (dans le module Caisse) : la **comptabilité** est tenue dans **Paheko**, logiciel libre (AGPLv3) auto-hébergé sur le VPS, **séparé** du portail. Le portail lui envoie les encaissements sous forme d'écritures, par son API.

Le portail n'est **pas** un logiciel de comptabilité : pas de plan comptable, de bilan ni de compte de résultat (ADR 0029).

## 1. Décisions (27/11/2026)

| Sujet | Décision |
|---|---|
| Comptabilité | **Paheko auto-hébergé**, sur le VPS, **séparé** du portail, sur un sous-domaine (par exemple `compta.lestransitionneurs.fr`). Le trésorier y travaille directement. Le portail ne refait aucun écran comptable. |
| Intégration | **Par l'API de Paheko**, dans **un seul sens** : le portail envoie, Paheko tient les comptes. Chaque donnée a une **seule source de vérité** (§7). |
| Liste des adhérents | **Dans le portail.** Un adhérent est un **tiers** du noyau. Paheko reçoit les écritures, avec le nom de la personne dans le libellé. |
| Période d'adhésion | **12 mois glissants** à partir de la date de début (§4.2). |
| Formules | **Individuelle** seulement. Les tarifs sont une liste réglable : un seul tarif au départ. |
| Qui encaisse | **Bénévole et plus.** Le trésorier vérifie ensuite dans Paheko et lors des remises en banque. |
| Moyens de paiement | **Espèces, chèque, virement, HelloAsso / carte.** HelloAsso est saisi à la main au départ. L'import automatique viendra plus tard (§10). |
| Adhésion et prêts | **Alerte seulement** : un prêt reste possible, mais le portail signale « cotisation expirée » et propose d'encaisser. |
| Trombinoscope | Visible par les comptes **Bénévole et plus**, jamais en public. Chacun **choisit d'y figurer** (§5). |
| Paheko | **À installer** sur le VPS. La procédure va dans `INSTALLATION.md` (§8). |
| Barre du bas (27/11/2026) | Sur téléphone : Accueil, Stock, **Messagerie**, Ajouter, Plus ; **Caisse** et **Adhérents** dans « Plus » (priorité `barre` déclarée par chaque module). |
| Choix complémentaires (validés le 27/11/2026) | Renouvellement anticipé au **lendemain de la fin** ; annulation par le bénévole lui-même pendant **15 minutes**, puis par un gestionnaire ; remise en banque demandée au-delà de **300 €** ; « expire bientôt » à **30 jours** (seuils réglables) ; ordre des phases **32 → 33 → 34 → 35**. |

## 2. Vocabulaire

| Terme | Définition |
|---|---|
| **Encaissement** | Somme reçue par l'association, avec date, montant, moyen de paiement, nature, personne qui paie (facultative pour un don anonyme) et personne qui encaisse. **Jamais modifié** : une erreur se corrige par une **annulation**, qui garde la trace. |
| **Nature** | Pourquoi on reçoit l'argent : cotisation, don, vente (objet ou article), participation à l'atelier (prix libre), autre. Chaque nature correspond à un **compte de produit** côté Paheko (§7.3). |
| **Caisse** | Endroit où l'argent liquide ou les chèques attendent d'être déposés en banque : « Caisse atelier », « Caisse fête du vélo »… Une liste réglable, avec une caisse par défaut. |
| **Remise en banque** | Dépôt d'un ensemble d'espèces ou de chèques d'une caisse vers le compte bancaire. La caisse se vide d'autant. |
| **Adhésion** | Période de 12 mois pendant laquelle un tiers est membre, payée par un encaissement de nature « cotisation ». |
| **À jour** | Le tiers a une adhésion qui couvre la date du jour. |
| **Annuaire (trombinoscope)** | Page des membres qui ont accepté d'y figurer, avec photo, nom et ce qu'ils font dans l'association. |

## 3. Caisse

### 3.1. Encaisser (Bénévole et plus)

Le formulaire est pensé pour le téléphone, dans l'esprit de l'ajout rapide de la phase 29. On y accède par :
- l'action rapide « Encaisser » de l'accueil et de la page Ajouter ;
- un bouton sur la fiche d'un tiers ;
- les parcours « Adhérer » (§4) et « Vendre » (§3.5).

| Champ | Règle |
|---|---|
| Montant | Obligatoire, > 0, deux décimales au plus. |
| Nature | Obligatoire. « Don » par défaut depuis l'action rapide ; imposée par le parcours (cotisation, vente). |
| Moyen | Obligatoire : espèces (par défaut), chèque, virement, HelloAsso / carte. |
| Chèque | Numéro et banque facultatifs, utiles pour la remise. |
| Caisse | Pour les espèces et les chèques uniquement. La caisse par défaut est présélectionnée, ou la dernière choisie par ce bénévole. |
| Qui paie | Un tiers, à retrouver par la recherche ou à créer en deux champs (prénom, nom). **Obligatoire** pour une cotisation et une vente ; **facultatif** pour un don ou une participation (anonyme). |
| Date | Le jour même par défaut. Une date passée est possible jusqu'à 30 jours, pour rattraper un oubli. Jamais une date future. |
| Commentaire | Facultatif. |

À l'enregistrement :
- le portail attribue un **numéro de pièce** séquentiel par année (`ENC-2026-0042`) ;
- il écrit le journal dans la même transaction ;
- il dépose l'envoi vers Paheko dans la boîte d'envoi (§7) ;
- il affiche un écran de confirmation avec « Encaisser un autre ».

Il n'y a pas de reçu imprimé à ce stade. Les reçus fiscaux viendront avec Paheko (§10).

### 3.2. Annuler (Gestionnaire et plus)

Un encaissement **ne se modifie jamais et ne se supprime jamais**. Pour corriger :
1. on l'annule, avec un **motif obligatoire** ; il reste visible, barré, avec son motif ;
2. si besoin, on saisit le bon encaissement.

Si l'écriture était déjà dans Paheko, le portail envoie une **contre-écriture**, avec la même référence suivie de `-ANNUL` (§7.4).

Une annulation est refusée si l'encaissement fait partie d'une remise en banque déjà enregistrée : il faut d'abord annuler la remise. L'annulation d'une cotisation annule aussi l'adhésion qui en dépend (§4.3).

Un bénévole peut annuler **son propre** encaissement dans les 15 minutes, pour une faute de frappe. Au-delà, l'annulation revient au gestionnaire.

### 3.3. Consulter

- **Un bénévole** voit ses propres encaissements, et le solde des caisses qu'il utilise.
- **Le gestionnaire** voit tout. La liste se filtre par période, nature, moyen, caisse, personne qui encaisse, état d'envoi vers Paheko, et annulés oui ou non. On peut l'exporter en CSV.
- **Tuile de l'espace Caisse** : total du mois par nature ; solde de chaque caisse ; envois en erreur (gestionnaire).
- **« À faire » de l'accueil** (gestionnaire) :
  - une caisse dont le solde dépasse un seuil réglable (300 € par défaut), signalée par « Remise en banque à faire » ;
  - des envois vers Paheko en erreur.

### 3.4. Remettre en banque (Gestionnaire et plus)

1. On choisit une caisse.
2. Le portail liste les espèces et les chèques **non encore remis**. On coche ce qu'on dépose, les chèques un par un, avec leur numéro.
3. On saisit la date de la remise et une référence facultative (numéro du bordereau).
4. Le portail enregistre la remise, la journalise et envoie à Paheko un **virement interne**, de la caisse ou des chèques à encaisser vers la banque (§7.3).

Une remise s'annule par le gestionnaire, avec un motif. Les encaissements redeviennent « non remis », et Paheko reçoit une contre-écriture.

**Solde d'une caisse** = espèces et chèques encaissés, non annulés et non remis. Ce solde est **calculé**, jamais saisi.

### 3.5. Lien avec le Stock

- La **vente d'un objet** (Stock §11.2, réservée au gestionnaire) propose une case « Encaisser maintenant ». Elle est cochée par défaut, pour un prix supérieur à 0. On choisit alors le moyen et la caisse, et le portail crée l'encaissement de nature « vente », lié à la sortie (`entite_type = 'stock.sortie'`), avec l'acquéreur comme tiers. Si la case est décochée, la sortie reste « à encaisser » : un lien sur la fiche archivée permet de l'encaisser plus tard.
- L'annulation d'une vente encaissée **n'annule pas** l'encaissement automatiquement : le portail rappelle qu'il faut l'annuler, ou rembourser.
- Le Stock passe par un **service** du module Caisse, jamais par ses tables (règle d'architecture). Sans le module Caisse, la vente se comporte comme aujourd'hui.

## 4. Adhérents

### 4.1. Adhérer ou renouveler (Bénévole et plus)

Le parcours « Adhérer » part :
- de l'action rapide ;
- de la fiche d'un tiers ;
- de l'alerte d'un prêt ;
- de la liste « à renouveler ».

Étapes :
1. Choisir ou créer la personne : prénom, nom, e-mail ou téléphone facultatifs. L'accord pour les données personnelles est rappelé, comme pour tout tiers (`SPECIFICATION.md` §21).
2. Choisir le tarif. Le montant du tarif est proposé et peut être modifié, par exemple pour un geste de solidarité.
3. Choisir le moyen de paiement, comme en §3.1.
4. Enregistrer : l'encaissement de nature « cotisation » et l'adhésion sont créés **dans la même transaction**. Le tiers reçoit la qualité « adhérent », avec `depuis_le` renseigné la première fois.

Le formulaire indique ensuite « Valable jusqu'au 26/11/2027 ».

### 4.2. Période (12 mois glissants)

- **Début** : la date de l'encaissement.
- **Renouvellement anticipé** : si l'adhésion en cours est encore valable, la nouvelle commence **le lendemain** de sa fin. On ne perd aucun jour.
- **Fin** : début + 12 mois − 1 jour. Une adhésion commencée le 27/11/2026 finit le 26/11/2027. Pour un début le 29 février, la fin est le 28 février de l'année suivante.
- **Statut**, calculé et jamais saisi :
  - **à jour** ;
  - **expire bientôt** (moins de 30 jours, seuil réglable) ;
  - **expirée** (depuis le … ) ;
  - **jamais adhérent**.
- Le statut est affiché sur la fiche du tiers, dans la recherche, sur l'annuaire et dans le prêt.

### 4.3. Annulation

L'annulation de l'encaissement de cotisation (§3.2) annule l'adhésion. Les adhésions qui avaient été enchaînées après elle sont **recalculées** et commencent plus tôt. La qualité « adhérent » reste : elle signifie « a été adhérent ».

### 4.4. Tarifs (Administrateur)

La liste `adherents_tarifs` contient : libellé, montant, actif. Il y a un tarif « Adhésion individuelle » au départ, montant à saisir à l'activation. Un tarif utilisé ne se supprime pas, il se désactive.

### 4.5. Listes et accueil

- **Liste des adhérents** (Bénévole et plus) :
  - filtres : statut, date de fin, tarif ;
  - export CSV réservé au gestionnaire, parce qu'il contient des données personnelles.
- **« À renouveler »** : les adhésions qui expirent bientôt ou sont expirées depuis moins de 3 mois. C'est un « À faire » de l'accueil pour les gestionnaires, et la liste est consultable par les bénévoles.
- **Tuile** : nombre d'adhérents à jour, et nouveaux adhérents du mois.
- **Relances par e-mail** : hors périmètre, faute de serveur d'e-mail configuré dans le portail (§10). La liste « à renouveler » sert de liste d'appel.

### 4.6. Prêts (alerte seulement)

Au moment de choisir l'emprunteur d'un prêt, si le module Adhérents est actif et que l'emprunteur n'est pas à jour :
- le portail affiche un bandeau « Cotisation expirée le … » ou « Pas encore adhérent » ;
- le bandeau propose le bouton **Adhérer maintenant**, qui ouvre §4.1 puis revient au prêt ;
- le prêt reste possible sans adhérer. Le journal du prêt note « emprunteur non à jour ».

Le Stock interroge un **service** du module Adhérents (`StatutAdhesion`), sans lire ses tables.

## 5. Annuaire des membres (trombinoscope)

### 5.1. Qui y figure

Une personne figure dans l'annuaire seulement si :
- elle **a donné son accord** pour y apparaître. C'est un accord **distinct** de celui pour les données personnelles, et il couvre aussi le droit à l'image si elle met une photo ;
- et elle est **adhérente à jour**, ou elle a un **compte actif** du portail lié à son tiers.

L'accord se donne de deux façons :
- **par la personne elle-même**, depuis « Mon compte → Ma fiche dans l'annuaire », si elle a un compte ;
- **par un gestionnaire**, qui coche « Accord recueilli » avec la date et la manière (formulaire papier, oral devant témoin). Ce cas sert aux adhérents sans compte. Il est journalisé.

L'accord se retire à tout moment, par la personne ou par un gestionnaire. La fiche disparaît alors immédiatement de l'annuaire, et la photo d'annuaire est supprimée.

### 5.2. Ce qui est montré

| Information | Règle |
|---|---|
| Photo | Facultative. Elle passe par le service de fichiers : ré-encodage, EXIF et GPS retirés, carré recadré. Ce n'est pas la photo d'un objet. Une vignette de lettres s'affiche sinon. |
| Prénom et nom | Le nom peut être réduit à l'initiale, au choix de la personne. |
| Ce que je fais | Texte court, 140 caractères : « Atelier vélo le samedi », « Trésorière »… |
| Groupes | Les groupes libres du portail auxquels la personne appartient (Bureau, Atelier…), si elle accepte de les montrer. |
| Contact | E-mail ou téléphone, **chacun seulement s'il est coché** par la personne. Rien par défaut. |

### 5.3. Écran

- Une grille de vignettes, triée par prénom, avec une recherche et un filtre par groupe.
- Un toucher ouvre une fiche agrandie.
- Sur téléphone, deux colonnes.
- Chaque vignette a un texte alternatif, pour l'accessibilité.
- On y accède par Adhérents → Annuaire.
- Visible par les comptes **Bénévole et plus**, jamais par les Lecteurs, jamais en public, ni par l'API publique.

### 5.4. Avatar dans Nextcloud (écarté en phase 34)

Pas réalisé : la donnée `picture` d'OpenID Connect est une adresse d'image que Nextcloud irait chercher sans la session du portail. Il faudrait donc publier la photo à une adresse publique, même difficile à deviner, ce qui contredit « jamais public ». La personne peut mettre elle-même sa photo dans Nextcloud.

_Texte initial :_

Si `user_oidc` le permet, la photo d'annuaire pourrait être transmise comme avatar Nextcloud à la connexion, par la donnée `picture` d'OpenID Connect. Ce point est à vérifier en phase 34. Sans accord de la personne pour l'annuaire, rien n'est transmis.

## 6. Permissions

| Permission | Lecteur | Bénévole | Gestionnaire | Administrateur |
|---|:-:|:-:|:-:|:-:|
| `caisse.encaisser` (et voir ses encaissements, annuler les siens dans les 15 min) | | ✓ | ✓ | ✓ |
| `caisse.voir_tout` (liste complète, export, soldes) | | | ✓ | ✓ |
| `caisse.annuler` | | | ✓ | ✓ |
| `caisse.remettre` (remises en banque) | | | ✓ | ✓ |
| `caisse.configurer` (caisses, natures, comptes Paheko, passerelle) | | | | ✓ |
| `adherents.voir` (liste, statut, à renouveler) | | ✓ | ✓ | ✓ |
| `adherents.adherer` | | ✓ | ✓ | ✓ |
| `adherents.exporter` | | | ✓ | ✓ |
| `adherents.annuaire.voir` | | ✓ | ✓ | ✓ |
| `adherents.annuaire.gerer` (accord recueilli pour autrui, retrait) | | | ✓ | ✓ |
| `adherents.configurer` (tarifs, seuils) | | | | ✓ |

Chacun gère toujours sa **propre** fiche d'annuaire, quel que soit son rôle s'il a un compte, sauf le Lecteur, qui ne voit pas l'annuaire. Toutes les permissions sont vérifiées côté serveur par `Policy`.

## 7. Passerelle vers Paheko

### 7.1. Principe

- **Un seul sens** : le portail écrit dans Paheko des **écritures** (encaissements, remises, annulations) et ne lit que ce dont il a besoin pour vérifier : exercices, comptes, écritures déjà créées. Il n'écrit **pas** les membres dans Paheko (§10).
- **Sources de vérité** :
  - le portail fait référence pour les tiers, les adhésions, les encaissements, les remises et l'annuaire ;
  - Paheko fait référence pour la comptabilité : écritures, rapprochements, exercices, budgets, comptes rendus de subvention, bilan. Une écriture corrigée dans Paheko par le trésorier **n'est pas** répercutée dans le portail.
- **Envois fiables** : chaque envoi passe par la **boîte d'envoi** du noyau (`evenements_sortants`, ADR 0024), avec ses réessais. Si Paheko est en panne ou en mise à jour, l'encaissement est quand même enregistré, et l'envoi part plus tard.
- **Jamais de doublon** : chaque écriture porte la référence unique de la pièce du portail (`reference = ENC-2026-0042`, `REM-2026-0007`). Avant de créer une écriture, le portail vérifie qu'aucune écriture de l'exercice ne porte déjà cette référence. S'il en trouve une, il l'enregistre comme envoyée. La vérification passe par la route `sql` de l'API (confirmé en phase 35).
- **Adaptateur** : la passerelle passe par une interface `ComptabiliteExterne`. Paheko est la première implémentation. Un export CSV (§7.6) en est une seconde, sans connexion. Le reste du module n'en dépend pas, comme pour Talk (ADR 0025).

### 7.2. Réglages (Administration → Caisse → Comptabilité)

- **Adresse de Paheko**, en HTTPS obligatoire, sauf en développement.
- **Identifiant et mot de passe d'API** : à créer dans Paheko, menu Configuration → Fonctions avancées → API, avec le droit le plus restreint qui permette de créer des écritures. Le mot de passe est stocké **chiffré** (`Chiffreur`, comme le secret du robot Talk) et n'est jamais réaffiché ni journalisé.
- **Correspondance des comptes** (§7.3).
- **Exercice** : le portail choisit l'exercice Paheko ouvert qui couvre la date de l'encaissement (`accounting/years`). S'il n'y en a pas, l'envoi attend, et l'administrateur est alerté par « Ouvrir l'exercice 2027 dans Paheko ».
- **Projet analytique** (facultatif, `id_project`) : il sert à suivre une **action subventionnée**. Une nature ou une caisse peut y être rattachée, par exemple la caisse « Fête du vélo » au projet du même nom.
- **Date de début** : les encaissements antérieurs ne sont pas envoyés. Cela évite d'envoyer les essais.
- Le bouton **Vérifier la connexion** contrôle trois choses : l'adresse est joignable, l'identifiant est accepté, et chaque compte configuré existe.
- **État des envois** : en attente, envoyés, en erreur, avec le message de Paheko. **Renvoyer** est possible.

### 7.3. Correspondance des comptes

Elle est réglable. Les valeurs proposées viennent du plan comptable associatif, et **le trésorier doit les confirmer** avant le premier envoi : le portail refuse d'envoyer tant que la correspondance n'est pas validée.

| Élément | Compte proposé |
|---|---|
| Espèces (par caisse) | 530 Caisse, ou un sous-compte par caisse (5301, 5302…) |
| Chèques en attente de remise | 5112 Chèques à encaisser |
| Virement | 512 Banque |
| HelloAsso / carte | Un compte de banque propre à HelloAsso, ou un compte d'attente, à définir avec le trésorier |
| Cotisation | 756 Cotisations |
| Don | 754 Ressources liées à la générosité du public (dons manuels) |
| Vente d'objet ou d'article | 707 Ventes de marchandises |
| Participation à l'atelier | 706 Prestations de services |
| Autre | Compte choisi par le trésorier |

### 7.4. Écritures envoyées

On utilise des **écritures simplifiées** (route `accounting/transaction`) :

| Opération | Type | Débit | Crédit | Libellé |
|---|---|---|---|---|
| Encaissement | `REVENUE` | Compte du moyen (ou de la caisse) | Compte de la nature | « Cotisation — Prénom Nom », « Vente V-0123 — Prénom Nom », « Don » (sans nom si anonyme) |
| Remise en banque | `TRANSFER` | 512 Banque | 530x ou 5112 | « Remise REM-2026-0007 » |
| Annulation | Inverse de l'écriture d'origine | | | « Annulation ENC-… — motif » |

Pour chaque écriture :
- **Date** : celle de l'encaissement.
- **Référence** : le numéro de pièce.
- **`payment_reference`** : le numéro du chèque, s'il y en a un.
- **Notes** : « Saisi dans le portail par Prénom N. ».

**Vérifié en phase 35** contre un vrai Paheko 1.3.19, avec le plan comptable associatif révision 2025 :
- pour une écriture simplifiée `REVENUE`, le champ `debit` reçoit le compte de trésorerie (530, 5112, 512) et `credit` le compte de produit ;
- une contre-écriture inverse les deux ;
- la référence se retrouve par la route `sql` (droit « lire et modifier » suffisant) : une pièce renvoyée n'est jamais recréée.

### 7.5. Ce que voit le trésorier

Dans Paheko, il retrouve chaque encaissement avec sa pièce, la caisse et la remise. Il rapproche les remises avec le relevé de banque, et produit le compte rendu financier (Cerfa 15059) et les comptes de l'exercice. Paheko s'ouvre depuis Administration → Caisse → « Ouvrir la comptabilité », dans un nouvel onglet. L'affichage dans le portail, comme pour Talk en phase 30, reste possible plus tard.

### 7.6. Sans Paheko

Tant que la passerelle n'est pas configurée, la caisse fonctionne seule : les envois restent « non configuré », sans erreur. **L'export comptable CSV** (gestionnaire) produit une ligne par écriture : date, pièce, libellé, compte au débit, compte au crédit, montant, moyen, caisse. Ce format s'importe dans Paheko ou dans un tableur.

## 8. Installation de Paheko (à documenter dans `INSTALLATION.md`, phase 35)

- Un sous-domaine dédié, en HTTPS, par exemple `compta.lestransitionneurs.fr`.
- Paheko, version stable la plus récente (au moins 1.3.6 pour les routes utilisées), sur le PHP du VPS.
- Paheko stocke ses données dans un fichier SQLite, à **sauvegarder** avec le reste : la procédure de sauvegarde du portail (`INSTALLATION.md`) est complétée.
- Un compte Paheko local pour le trésorier, et la création de l'identifiant d'API.
- La connexion au portail par OpenID Connect est **facultative** et à évaluer selon ce que Paheko permet. Elle ne conditionne rien.
- Mises à jour : à suivre comme pour Nextcloud. Le bouton « Vérifier la connexion » sert après chaque mise à jour.

## 9. Données (modèles, détail dans `DATABASE.md` §16)

**Module Caisse** (`caisse_`) :
- `caisse_caisses` : libellé, compte, projet, actif, défaut ;
- `caisse_natures` : code, libellé, compte, projet, système ;
- `caisse_encaissements` :
  - champs : numéro, date, montant en centimes, nature, moyen, chèque (numéro, banque), caisse, tiers, encaissé par ;
  - lien polymorphe (`entite_type`, `entite_id`) ;
  - remise ;
  - annulation : `annule_le`, `annule_par`, motif ;
  - envoi : `envoi_etat`, `envoi_reference_externe` ;
  - **ajout seul**, sans `version` : seules les colonnes d'annulation, de remise et d'envoi changent ;
- `caisse_remises` : numéro, date, caisse, référence du bordereau, total, annulation, envoi ;
- `caisse_sequences` : compteur par année et par type de pièce, incrémenté sous verrou.

**Module Adhérents** (`adherents_`) :
- `adherents_tarifs` ;
- `adherents_adhesions` : tiers, tarif, encaissement, début, fin, annulée le ;
- `adherents_annuaire` : tiers, accord donné le, par qui (`soi` ou un gestionnaire, et comment), photo (FK `fichiers`), texte, nom abrégé, montrer les groupes, montrer l'e-mail, montrer le téléphone, `version`.

Les montants sont stockés en **centimes entiers**, sans nombre à virgule. Les numéros de pièce sont **uniques et sans trou** dans l'année, une pièce annulée gardant son numéro.

## 10. Hors périmètre (évolutions)

- **Import HelloAsso** par son API, avec un encaissement créé automatiquement pour chaque paiement en ligne. Il existe déjà un connecteur libre HelloAsso → Paheko, à étudier avant d'en écrire un.
- **Relances par e-mail**, quand un serveur d'e-mail sera configuré dans le portail.
- **Reçus fiscaux** (dons) : à produire **dans Paheko**, qui sait le faire. Ils supposeraient d'envoyer les donateurs comme membres Paheko. C'est à décider avec le futur module Dons.
- **Copie des adhérents vers Paheko** (`user/new`) : seulement si le trésorier en a besoin, par exemple pour les cartes de membre ou les reçus.
- **Adhésion familiale, tarifs réduits, prix libre, personnes morales** : la structure des tarifs le permettra, sans changer les adhésions.
- **Dépenses** : une note de frais ou une dépense payée en liquide se saisit dans Paheko, pas dans le portail. Un « décaissement » de caisse viendra peut-être plus tard.

## 11. Vie privée

- Encaissements et adhésions sont des **données comptables** : ils sont conservés selon la durée légale (10 ans pour les pièces comptables). **L'anonymisation** d'un tiers garde les montants et les dates, mais remplace le nom.
- Les libellés déjà envoyés à Paheko contiennent le nom. Leur anonymisation se fait **dans Paheko**, et le portail le rappelle à l'écran d'anonymisation.
- L'annuaire repose sur un **accord séparé et retirable**. Le retrait supprime la photo d'annuaire, et vérifie `nb_references` avant de supprimer le fichier.
- L'export de données d'un tiers (`SPECIFICATION.md` §21) inclut ses adhésions, ses encaissements et sa fiche d'annuaire.
- `PRIVACY.md` est mis à jour à chaque phase concernée.

## 12. Phases prévues (jalon 7)

| Phase | Contenu | Version |
|---|---|---|
| 32 — Caisse | Encaissements, natures, moyens, caisses, annulation, remises, soldes, lien vente Stock, export comptable CSV, tuiles et À faire | 1.5.0 |
| 33 — Adhérents | Tarifs, adhésion et renouvellement (12 mois glissants), statut, liste et « à renouveler », alerte dans le prêt | 1.6.0 |
| 34 — Annuaire | Accord, fiche d'annuaire, grille et fiche agrandie, retrait ; avatar Nextcloud si possible | 1.7.0 |
| 35 — Passerelle Paheko | Installation documentée, réglages, correspondance des comptes, envoi par la boîte d'envoi, références uniques, contre-écritures, état des envois ; recette contre un vrai Paheko | 1.8.0 |

On peut avancer la phase 35 juste après la 32 si les aides arrivent vite : la caisse et la comptabilité suffisent pour les comptes rendus.

## 13. Critères d'acceptation

- **Caisse** :
  - un bénévole encaisse 5 € en espèces au téléphone en moins de 20 secondes ;
  - l'encaissement ne se modifie pas ;
  - une annulation garde la ligne et le motif ;
  - le solde de la caisse est exact après encaissements, annulations et remise ;
  - les numéros de pièce sont sans trou, y compris en cas d'encaissements simultanés ;
  - un Lecteur reçoit 403 sur toute route d'écriture.
- **Vente** : une vente d'objet avec « Encaisser maintenant » crée un seul encaissement lié à la sortie, avec l'acquéreur.
- **Adhésion** :
  - adhérer le 27/11/2026 donne une adhésion valable jusqu'au 26/11/2027 ;
  - renouveler le 01/11/2027 donne une adhésion du 27/11/2027 au 26/11/2028 ;
  - l'annulation de la cotisation annule l'adhésion et recalcule celles qui suivent.
- **Prêt** : un emprunteur non à jour déclenche l'alerte et le bouton « Adhérer maintenant » ; le prêt reste possible ; le journal le note.
- **Annuaire** :
  - aucune fiche sans accord ;
  - un Lecteur reçoit 403 ;
  - le retrait de l'accord retire la fiche et supprime la photo ;
  - l'EXIF et le GPS sont absents de la photo ;
  - e-mail et téléphone sont absents par défaut.
- **Paheko** (recette contre un vrai Paheko) :
  - un encaissement crée exactement une écriture, avec la bonne référence, les bons comptes et le bon exercice ;
  - Paheko arrêté : l'encaissement est enregistré, puis l'écriture est créée au redémarrage, sans doublon, même si l'envoi est rejoué ;
  - une annulation crée la contre-écriture ;
  - une remise crée le virement interne ;
  - un mauvais mot de passe d'API est signalé par « Vérifier la connexion », sans jamais apparaître dans les journaux.
