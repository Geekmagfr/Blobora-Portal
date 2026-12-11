# Module Coffre à jouets — « Blobora: Coffre à jouets »

**Version visée :** 1.0.0 · **Identifiant :** `coffre_jouets` · **Préfixe des tâches :** `JOU` · **Statut :** spécification en revue (JOU-01), décisions d'Eric du 11/12/2026

Module de **gestion de stock familiale** des jouets. Il suit chaque jouet (identité, état, médias, notices), le coffre de l'enfant où il se trouve, les proches qui l'ont offert, ses prêts et sa sortie, et propose un tableau de bord des dépenses et des contributions des proches par enfant. Il reprend la logique d'intégration et de rôles du **Stock** (`SPECIFICATION.md §4–§14`) et du **Vestiaire des enfants** (`modules/vestiaire_enfants/SPECIFICATION.md`), avec un vocabulaire propre aux jouets.

Origine : idées **ID-47** (cahier des charges « Coffre à jouet », version 2, [`docs/idees/ID-47-coffre-a-jouet.md`](../../docs/idees/ID-47-coffre-a-jouet.md)) et **ID-08** (Jouets). Licence : AGPL-3.0-or-later, comme le portail. Module officiel, auteur Eric Fourchon.

Cette spécification décrit le comportement ; le schéma des données sera écrit dans `DATABASE.md`, avec ses migrations, dans la tâche qui le crée (JOU-02).

---

## 1. Décisions

### 1.1. Décisions d'Eric du 11/12/2026 (ouverture de JOU-01)

| Sujet | Décision |
|---|---|
| Identité | Module **`coffre_jouets`**, nom « Blobora: Coffre à jouets », tâches `JOU`, adresses `/coffre-jouets/…`, dossier `src/Modules/Coffre_jouets/` |
| Enfants | **Référentiel commun des enfants**, contrat du noyau spécifié par **CORE-64** et fourni par le module **Famille** (**FAM-01**, ADR 0056), partagé par les modules familiaux. Le module ne tient pas sa propre liste d'enfants. Le Vestiaire des enfants y sera repris plus tard (**VDE-03**) |
| Coffres | Un coffre appartient à **un enfant** ou à l'espace **« Commun »** ; pas de rattachement à un foyer |
| Proches | **Tiers du noyau** de qualité **« Proche »**, apportée par le module (`qualites_tiers`, ADR 0055) |
| Montants | Visibles du **[[contributeur]] et au-dessus** ; un Lecteur voit les jouets sans aucun montant ni le comparateur |
| Prêts | **Retenus, avec rappels** (« À faire » et courriel) |
| Ajout rapide | Fiche **« à compléter »** retenue ; « Enregistrer + un autre » **non retenu** |
| Consultation publique | **Liste minimale ouvrable** par l'administrateur, fermée par défaut |
| Export | **CSV seulement** |
| ID-08 | Convertie avec ID-47 dans JOU-01 |
| Notices PDF | Le noyau n'accepte que des images. **Nouvelle tâche noyau CORE-65** : documents PDF dans le service de fichiers ; le module l'utilise dès qu'elle est livrée |
| Plusieurs proches pour un jouet | Le prix est **réparti entre eux, à parts égales par défaut**, avec une répartition saisissable (§4.6) |
| Groupes (« Papi & Mamie », « Achat famille ») | **Personnes seulement** : on choisit chaque proche ; un achat sans proche est un **achat direct** (§4.2) |

### 1.2. Choix techniques de cette spécification (sans effet fonctionnel global)

Ces choix sont proposés par la spécification ; Eric peut les revoir à la relecture.

- Les sorties (« Donné », « Vendu », « Archivé ») et l'annulation d'une sortie sont permises au [[contributeur]], comme l'archivage du Vestiaire (le Stock les réserve au gestionnaire, pour une association).
- Durée de prêt proposée : 30 jours.
- Une fiche reste « à compléter » tant qu'elle n'a ni photo, ni catégorie, ni prix d'acquisition, ni mention « achat direct » ou proche (§4.2.3).

## 2. Ce que le noyau prend en charge

Le module ne réécrit aucune fonction du noyau.

| Besoin | Pris en charge par |
|---|---|
| Comptes, connexion, rôles, contrôle des droits | Noyau (`Policy`, rôles Lecteur, [[Contributeur]], Gestionnaire, Administrateur) |
| Enfants | **Référentiel commun des enfants** (`EnfantsInterface`, fourni par le module Famille) : le module lit les enfants visibles, leur prénom et leur couleur par le contrat du noyau, jamais par une table ; sans module Famille, il invite à l'activer (`docs/specifications/referentiel-enfants.md §3.7`) |
| Proches | **Tiers** du noyau, qualité « Proche » ; création rapide d'un proche dans le formulaire du jouet et du prêt, avec la case d'information obligatoire et le signalement des doublons (`SPECIFICATION.md §8`) |
| Occasions, catégories, états, motifs de sortie | **Listes de valeurs** du module déclarées au noyau (`referencesListes()`), gérées par les gestionnaires : ajout, renommage, ordre, désactivation, fusion (`SPECIFICATION.md §7.2`) |
| Champs propres à une famille | **Champs personnalisés** du noyau sur la fiche du jouet (`ciblesChamps()`) |
| Photos, visuels de référence | **Service de photos** du noyau : type vérifié par le contenu, ré-encodage, suppression des métadonnées (dont GPS), grande taille et miniature, visionneuse plein écran |
| Notices PDF | **Service de fichiers** du noyau, étendu par **CORE-65** |
| Historique | **Journal** du noyau, en ajout seul, dans la même transaction que l'écriture ; mouvements nommés du module pour les transferts (ADR 0016 : le journal ne copie pas de noms) |
| Corbeille | **Corbeille** du noyau (`CorbeilleInterface`) |
| Démonstration | **Jeu de démonstration** du noyau (`JeuDemoInterface`) |
| Courriels | **Boîte d'envoi** du noyau (ADR 0042) |
| Rappels | **Planificateur** du noyau (tâche `coffre_jouets.rappels`) |
| Accueil | **Espace**, **tuile**, **« À faire »**, **actions rapides**, **recherche globale** du portail |
| Consultation publique | **Consultation publique** du noyau, réglage propre au module |
| Vues enregistrées, export CSV | Mécanismes des listes du portail (`SPECIFICATION.md §14`) |
| Installation sur smartphone | Application installable du portail |
| Aide | Dossier `Aide/fr/` du module |

## 3. Données prévues

Description fonctionnelle ; noms et colonnes dans `DATABASE.md` lors de JOU-02. Toutes les données portent la marque de démonstration ; celles qu'on édite par formulaire portent une version (verrouillage optimiste, conflit → 409 et message clair). Les références au noyau (enfant, tiers, fichier, utilisateur) passent par clé étrangère ou par le contrat du noyau.

| Donnée | Contenu |
|---|---|
| **Coffre** | nom, enfant du référentiel commun **ou** « Commun », couleur (palette contrastée, la même que le Vestiaire), ordre, actif / archivé. Un seul coffre « Commun » est créé à l'installation ; il ne s'archive pas |
| **Jouet** | code public (10 caractères aléatoires, jamais la clé interne), nom commercial, coffre actuel, coffre initial, marque, modèle, référence / code, année de fabrication, catégorie, état, mode d'acquisition (neuf / occasion), achat direct (oui / non), occasion, date d'obtention (jour, mois ou année seule), prix d'acquisition, prix indicatif, valeur actuelle estimée, adresse de la notice du fabricant, notes, marque « à compléter », sortie (type, date, motif, prix de vente, commentaire), corbeille |
| **Proche d'un jouet** | jouet, tiers, part du prix (montant) ; plusieurs par jouet |
| **Média d'un jouet** | jouet, fichier, nature (**photo** du jouet, **visuel** de référence, **notice**), légende, ordre, principal (une photo principale au plus) |
| **Mouvement** | jouet, type (création, transfert, prêt, retour, sortie, annulation de sortie), coffre d'avant, coffre d'après, date, auteur, commentaire |
| **Prêt** | jouet, emprunteur (tiers), date de début, date de retour prévue, date de retour effective, état au retour, commentaire, dernier rappel. Un seul prêt en cours par jouet (garanti par un index unique) |
| **Listes de valeurs** | occasions, catégories, états, motifs de sortie (§4.1) |
| **Réglages** | consultation publique du module (§4.8), durée de prêt proposée |

## 4. Fonctions

### 4.1. Coffres et listes — *Administration → Coffre à jouets*

- **Coffres** (permission `coffre_jouets.gerer`) : créer un coffre pour un enfant actif du référentiel commun ; le renommer, changer sa couleur, l'ordonner, l'archiver ou le réactiver. Un enfant a au plus un coffre actif. Un coffre qui contient des jouets en possession ne s'archive pas : il faut d'abord les transférer. Un coffre archivé n'est plus proposé, ses jouets sortis et son historique restent.
- Le nom proposé d'un coffre est le prénom de l'enfant (« Coffre de Léo ») ; si l'enfant est archivé dans le référentiel, son coffre reste lisible.
- **Listes de valeurs** (gestionnaires), pré-remplies à l'installation et modifiables :
  - **Occasions** : Anniversaire, Noël, Pâques, Récompense, Sans occasion ;
  - **Catégories** : Construction, Société, Figurines, Éveil, Plein air, Autre ;
  - **États** : Neuf, Très bon état, Complet, Pièces manquantes, À réparer ;
  - **Motifs de sortie** : Cassé, Perdu, Désintérêt, Trop petit, Autre.
- **Réglages** : durée de prêt proposée ; consultation publique du module (§4.8).

### 4.2. Jouets

#### 4.2.1. Création

Seuls deux champs sont **obligatoires** :

1. **Nom commercial** (texte, 150 caractères au plus) ;
2. **Coffre** (un coffre actif, « Commun » compris).

Tous les autres champs sont facultatifs et modifiables à tout moment. Le coffre proposé par défaut est celui du dernier jouet enregistré par le même compte.

**Formulaire sur smartphone (saisie rapide) :**
- visibles d'emblée : nom, coffre (en puces), prix d'acquisition, offert par (proches ou « Achat direct »), ajout rapide de photos (plusieurs à la fois, 10 au plus, prise directe avec l'appareil photo) ;
- tout le reste est replié dans « + Afficher tous les détails » : marque, modèle, référence, année, catégorie, état, mode d'acquisition, occasion, date d'obtention, prix indicatif, valeur actuelle, visuels de référence, notice (fichier ou adresse), notes, champs personnalisés ;
- un seul bouton d'enregistrement ; après l'enregistrement, la fiche du jouet s'affiche.

**Sur ordinateur ou tablette :** même formulaire, affiché en trois blocs dépliés, **Identité**, **Origine et finances**, **Médias et notices**.

Sans script, le formulaire reste utilisable : le volet est déplié et les puces deviennent une liste de choix.

#### 4.2.2. Champs

- **Identification :** marque, modèle, référence / code (numéro de set, référence fabricant, code-barres EAN : texte libre, 50 caractères), année de fabrication (entre 1900 et l'année en cours), catégorie, état.
- **Origine :**
  - mode d'acquisition : Neuf ou Occasion ;
  - **offert par** : un ou plusieurs proches, **ou** « Achat direct » (aucun proche). Les deux sont exclusifs ;
  - occasion et date d'obtention (date complète, mois et année, ou année seule ; jamais dans le futur).
- **Finances** (montants en euros, positifs ou nuls, deux décimales) :
  - prix d'acquisition (montant réellement payé) ;
  - prix indicatif (prix neuf du catalogue, valeur de référence) ;
  - valeur actuelle estimée (assurance, revente) ;
  - **écart** = prix indicatif − prix d'acquisition, **calculé**, jamais saisi, affiché seulement si les deux prix sont connus (positif : économie, en vert avec son pourcentage ; négatif : surcoût).
- **Répartition entre proches** (§4.6) : quand un jouet a plusieurs proches et un prix d'acquisition, la part de chacun vaut le prix divisé par leur nombre (le reste d'arrondi va au premier) ; un lien « Répartir autrement » permet de saisir les parts, dont la somme doit égaler le prix (sinon refus avec message). Changer le prix ou les proches remet les parts égales, après avertissement si une répartition saisie existait.
- **Notes** libres (5 000 caractères) : pièces manquantes, anecdotes, historique.
- **Champs personnalisés** du noyau.

#### 4.2.3. Fiche « à compléter »

Reprise de l'ajout rapide du Stock (`SPECIFICATION.md §4.6`). Une fiche est **« à compléter »** quand il lui manque **à la fois** une photo, une catégorie, un prix d'acquisition et une origine (proche ou « Achat direct »). Elle apparaît :
- dans « À faire » sur l'accueil, pour qui peut modifier les jouets ;
- dans le filtre « À compléter seulement » ;
- dans un bandeau sur sa fiche, avec le lien « Compléter ».

La marque disparaît dès que l'un de ces renseignements est fourni. Une fiche « à compléter » se prête et se transfère normalement (un jouet familial n'a pas à être contrôlé avant un prêt, au contraire du Stock).

#### 4.2.4. Statut de possession

| Statut | Origine |
|---|---|
| **En possession** | par défaut |
| **Prêté** | **déduit** d'un prêt en cours, jamais saisi |
| **Donné**, **Vendu**, **Archivé** | créés par l'action de sortie (§4.2.6) |
| Dans la corbeille | mise à la corbeille (§4.2.7) |

Ordre de calcul : corbeille > sorti > prêté > en possession. Le statut est calculé par une règle du domaine, testée unitairement ; une valeur mémorisée pour les listes n'est qu'un cache recalculé à chaque événement.

#### 4.2.5. Transfert entre coffres

- Action **« Transférer »** depuis la fiche ou une sélection de la liste (100 jouets au plus) : coffre de destination (actif), commentaire facultatif.
- Le **coffre initial** (le premier bénéficiaire) ne change jamais ; le **coffre actuel** prend la destination. La fiche montre les deux (« Offert à Léo, aujourd'hui chez Emma »).
- Refusé pour un jouet sorti, à la corbeille, ou déjà dans le coffre de destination (tout ou rien pour une sélection, avec la liste des refus).
- Un jouet prêté peut être transféré : le prêt continue.
- Chaque transfert est un **mouvement** nommé (« Coffre de Léo → Coffre d'Emma ») et une ligne de journal.

#### 4.2.6. Sortie

- Action **« Sortir du coffre »** : type (**Donné**, **Vendu**, **Archivé**), date (pas dans le futur), motif (liste de valeurs, facultatif), destinataire (tiers, facultatif), prix de vente (obligatoire pour « Vendu », 0 permis), commentaire.
- Refusée tant qu'un prêt est en cours.
- Un jouet sorti quitte la liste par défaut ; les vues « Sortis » et « Tous » l'affichent. Sa fiche reste consultable ; elle n'est plus modifiable sauf pour annuler la sortie.
- **Annuler la sortie** : motif obligatoire ; le jouet revient dans son dernier coffre (ou « Commun » si ce coffre est archivé) ; la sortie annulée reste dans l'historique.

#### 4.2.7. Corbeille

- Mise à la corbeille par le [[contributeur]] ; refusée pour un jouet prêté.
- Un jouet à la corbeille disparaît des listes, de la recherche, du tableau de bord, des liens publics et de l'export.
- Restauration et suppression définitive : permissions de la corbeille du noyau (gestionnaires), avec confirmation. La suppression définitive retire médias, proches, prêts et mouvements du jouet ; les fichiers ne sont effacés que s'ils ne sont plus référencés ; le journal garde tout.

#### 4.2.8. Historique

Sur la fiche : chronologie lisible des mouvements et du journal (création, modifications avec ancienne et nouvelle valeur, transferts, prêts, retours, sortie, annulation, corbeille, restauration). Le journal ne contient que les identifiants des tiers (`T-12`), jamais leur nom (ADR 0016).

### 4.3. Médias et notices

- **Photos du jouet** : galerie de plusieurs photos (20 au plus), une **principale** (vignette des listes et des cartes), ordre modifiable, légende facultative, ajout de plusieurs photos à la fois, prise directe sur smartphone. Visionneuse plein écran du noyau (glisser, flèches du clavier, zoom, téléchargement).
- **Visuels de référence** : photo de la boîte, visuel du catalogue, page de manuel, encart publicitaire ; mêmes règles que les photos, rangés à part sur la fiche ; jamais choisis comme photo principale.
- **Notices** :
  - **adresse** de la notice du fabricant (`https://` seulement, ouverte dans un nouvel onglet avec `rel="noopener noreferrer"`) ;
  - **images** de notice (pages photographiées), comme les visuels ;
  - **fichiers PDF** dès que **CORE-65** est livrée : 20 Mo au plus par défaut (réglage du noyau), toujours servis à un compte connecté, en téléchargement, jamais en consultation publique. Avant CORE-65, le champ fichier n'accepte que des images, et l'aide l'indique.
- Formats acceptés : JPEG, PNG, WebP ; PDF avec CORE-65. Le type est vérifié par le contenu ; tout autre fichier est refusé avec un message clair.
- Les médias suivent le jouet dans la corbeille.

### 4.4. Consultation, recherche et filtres

- **Deux vues**, la dernière choisie étant mémorisée pour le compte :
  - **Grille** : cartes avec photo principale, nom, badge du coffre (couleur et prénom), badge neuf / occasion, prix d'acquisition (masqué pour qui ne voit pas les montants) ;
  - **Liste** : tableau (nom, coffre, marque, catégorie, état, statut, origine, prix, date d'obtention), triable.
- **Recherche** sur le nom, la marque, le modèle et la référence, mise à jour pendant la frappe (après une courte pause), et en **recherche globale** du portail.
- **Filtres combinables** : **ET** entre critères différents, **OU** entre les valeurs d'un même critère (Enfant A ET (Noël OU Anniversaire)) :
  - coffre / enfant, proche (« offert par », « Achat direct » compris), neuf / occasion, occasion, marque, modèle, année de fabrication, référence, catégorie, état, statut, année d'obtention ;
  - fourchettes de prix d'acquisition, de prix indicatif et de valeur actuelle (pour qui voit les montants) ;
  - présence d'une notice, présence d'une photo ;
  - « À compléter seulement » ;
  - champs personnalisés filtrables.
- **Compteur** de résultats, bouton **« Réinitialiser les filtres »**, filtres reflétés dans l'adresse (lien partageable entre comptes, qui appliquent chacun leurs propres droits).
- **Vues enregistrées**, personnelles ou partagées (`SPECIFICATION.md §14`).
- 24 jouets par page.

### 4.5. Prêts

Reprise du prêt du Stock (`SPECIFICATION.md §9`), simplifiée pour une famille :

- **Prêter** depuis la fiche ou une sélection : emprunteur (tiers ; création rapide possible), date de début (aujourd'hui par défaut, jamais dans le futur : pas de réservation), date de retour prévue (durée proposée : réglage, 30 jours par défaut), commentaire. Un prêt par jouet ; pour une sélection, tout ou rien.
- Refusé pour un jouet sorti, à la corbeille ou déjà prêté (index unique, même en concurrence).
- **Retour** : date (aujourd'hui par défaut), état au retour (liste des états, facultatif ; s'il est indiqué, il devient l'état du jouet), commentaire.
- **Prolonger** : nouvelle date prévue, journalisée.
- **Prêts en retard** : date prévue dépassée sans retour ; visibles dans la liste « Prêts » (onglets En cours, En retard, Rendus), sur l'accueil de l'espace et dans « À faire ».
- **Rappels** : la tâche planifiée `coffre_jouets.rappels` envoie chaque jour **un courriel par auteur de prêt** (le compte qui a enregistré le prêt) listant ses prêts en retard, au plus une fois par semaine pour un même prêt. L'emprunteur, simple tiers, ne reçoit rien.
- Le Lecteur voit qu'un jouet est prêté, jamais à qui.

### 4.6. Tableau de bord et comparateur

Page d'accueil de l'**espace** Coffre à jouets, réservée à `coffre_jouets.montants` ([[contributeur]] et plus). Le Lecteur voit à sa place une page de l'espace sans montants (nombre de jouets par coffre, derniers jouets).

#### 4.6.1. Critères à cocher

Une barre de critères, en tête, filtre **tout** le tableau de bord, mis à jour **sans recharger la page entière** ; sans script, un bouton « Appliquer » recharge la page avec les mêmes critères. Les critères sont reflétés dans l'adresse.

- **Coffre / enfant** : une case par coffre actif (Commun compris) ; deux cases cochées affichent les deux enfants côte à côte.
- **Année d'obtention** : une ou plusieurs années, ou « Toutes » ; les jouets sans date sont comptés dans « Date inconnue ».
- **Occasion** : Noël, Anniversaire, Autres occasions, Hors occasion (« Sans occasion » ou non renseignée).
- **Mode d'acquisition** : Neuf, Occasion (et « Non renseigné »).
- **Statut** : « En possession seulement » (en possession et prêtés, par défaut) ou « Y compris donnés, vendus et archivés ».

Chaque changement recalcule les indicateurs, les classements et les graphiques. Les jouets à la corbeille ne sont jamais comptés.

#### 4.6.2. Règles de calcul

Règles du domaine, testées unitairement :
- **Dépensé** d'un jouet : son prix d'acquisition ; un jouet sans prix d'acquisition compte dans les nombres, pas dans les montants, et le tableau de bord indique combien de jouets n'ont pas de prix.
- **Valeur indicative** : son prix indicatif, avec la même règle.
- **Contribution d'un proche** : la somme de ses **parts** (§4.2.2). Un jouet en « Achat direct » est compté dans la ligne **« Achat direct »** ; un jouet sans origine dans **« Origine inconnue »**.
- **Nombre de jouets d'un proche** : un jouet offert par trois proches compte pour 1 chez chacun.
- **Écart global** = somme des prix indicatifs − somme des prix d'acquisition, sur les seuls jouets qui ont **les deux** prix ; **remise moyenne** = écart global / somme de leurs prix indicatifs, en pourcentage.
- Montants arrondis au centime, pourcentages à l'unité.

#### 4.6.3. Indicateurs (bandeau du haut)

- nombre de jouets retenus ;
- somme dépensée ;
- valeur indicative totale ;
- économie / écart global, en vert si positif, avec la remise moyenne.

#### 4.6.4. Vue « Coup d'œil » : comparateur des proches par enfant

- **Podium et duel des contributeurs** :
  - premier proche de tous les coffres retenus et premier proche de chaque enfant coché, en montant et en nombre de jouets ;
  - **écart direct** de chaque proche avec le premier, en euros et en pourcentage du montant de l'autre proche (« Tonton : 340 € — soit +95 € (+39 %) par rapport à Maman (245 €) pour Léo ») ;
  - **duel** : choisir deux proches pour afficher leur écart, enfant par enfant.
- **Graphique en barres groupées ou empilées (proches × enfants)** :
  - un groupe par proche (plus « Achat direct »), une barre par enfant de couleur propre (couleur du coffre) ; le total par proche ;
  - **bascule** : montant dépensé (€) / valeur indicative (€) / nombre de jouets ;
  - bascule groupées / empilées.

#### 4.6.5. Autres graphiques

- **Dépensé / prix indicatif** : barres côte à côte par proche, par enfant ou par mode d'acquisition (au choix).
- **Anneau** : répartition des dépenses par occasion, et proportion neuf / occasion.
- **Courbe chronologique** : montants dépensés et nombre de jouets obtenus par enfant, par mois ou par année.

**Accessibilité (RGAA)** pour chaque graphique : titre, légende textuelle, couleurs contrastées et jamais seule porteuse de l'information (motifs ou libellés directs), et un **tableau des valeurs** équivalent, affichable sous le graphique. Les graphiques sont dessinés avec les moyens d'affichage du portail ; tout composant tiers éventuel est justifié dans la PR qui l'ajoute et crédité dans « À propos ».

**Export** : le tableau des valeurs de chaque graphique s'exporte en CSV.

### 4.7. Accueil du portail et de l'espace

- **Espace « Coffre à jouets »** (icône du module) : tableau de bord (§4.6) pour qui voit les montants ; sinon coffres, nombre de jouets, derniers jouets.
- **Tuile** de l'accueil : nombre de jouets en possession par coffre, derniers jouets ajoutés.
- **« À faire »** : fiches à compléter (pour qui peut modifier) ; prêts en retard (pour qui voit les prêts).
- **Actions rapides** : « Ajouter un jouet », « Prêter un jouet ».
- **Recherche globale** : nom, marque, modèle, référence ; résultats selon les droits.

### 4.8. Consultation publique minimale

- Désactivée par défaut. Elle exige la consultation publique du portail **et** le réglage du module (administrateur, journalisé).
- L'administrateur choisit **quels statuts** sont publiés : aucun par défaut ; au choix « Jouets marqués à donner ou à vendre » (case « Proposer au public » sur la fiche, réservée au [[contributeur]] et plus).
- Fiche publique minimale, par liste blanche : **photo principale, nom commercial, catégorie, état**. **Jamais** : aucun montant (prix d'acquisition, prix indicatif, valeur, prix de vente), coffre, enfant, proches, notes, notices, historique, prêts, visuels (décision 7 d'Eric, §1.1).
- Liens courts stables `/cj/j/{code}` ; sans consultation publique, ils mènent à la connexion.
- Indexation par les moteurs de recherche interdite par défaut (`noindex`), comme le reste du portail.

### 4.9. Export

- **Export CSV** de toute liste filtrée (jouets, prêts), encodage UTF-8, séparateur du portail, avec les colonnes de la vue Liste ; les montants n'y figurent que pour qui les voit. Permission `coffre_jouets.exporter`.
- Export du tableau des valeurs de chaque graphique (§4.6.5).
- **Sauvegarde complète** : sauvegarde du portail (`SPECIFICATION.md §22.4`). L'archive autonome des données du module avec ses médias relève de l'idée **ID-43**, hors de ce module.

## 5. Droits

| Permission | Accordée à | Usage |
|---|---|---|
| `coffre_jouets.consulter` | Lecteur et plus | coffres, jouets, recherche, filtres (sans montants) |
| `coffre_jouets.montants` | [[Contributeur]] et plus | voir prix, valeurs, écarts, parts, filtres de prix, tableau de bord et comparateur |
| `coffre_jouets.creer` | [[Contributeur]] et plus | ajouter un jouet |
| `coffre_jouets.modifier` | [[Contributeur]] et plus | compléter une fiche, gérer médias et notices, proposer au public |
| `coffre_jouets.transferer` | [[Contributeur]] et plus | changer de coffre |
| `coffre_jouets.preter` | [[Contributeur]] et plus | prêter, enregistrer un retour, prolonger ; voir les emprunteurs |
| `coffre_jouets.sortir` | [[Contributeur]] et plus | donner, vendre, archiver, annuler une sortie |
| `coffre_jouets.corbeille` | [[Contributeur]] et plus | mettre à la corbeille |
| `coffre_jouets.exporter` | [[Contributeur]] et plus | export CSV |
| `coffre_jouets.gerer` | Gestionnaire et plus | coffres, listes de valeurs, réglages, consultation publique du module |

- Chaque permission est vérifiée **côté serveur** par `Policy` avant toute lecture sensible ou écriture ; masquer un bouton n'est jamais une protection.
- Sans `coffre_jouets.montants`, aucun montant ne sort du serveur : ni dans les pages, ni dans les fragments mis à jour, ni dans l'export, ni dans la recherche globale. Un filtre de prix passé dans l'adresse par un Lecteur est ignoré.
- Restaurer et supprimer définitivement : permissions de la corbeille du noyau.
- Gérer les proches (tiers) : droits des tiers du noyau ; la création rapide dans le formulaire suit ces droits.

## 6. Courriels (ADR 0042)

Programmés dans la transaction, seulement si l'envoi est activé et pour des données réelles :

| Événement | Destinataire |
|---|---|
| Rappel des prêts en retard (tâche quotidienne, au plus une fois par semaine par prêt) | compte qui a enregistré le prêt ; à défaut d'adresse, aucun envoi (le retard reste dans « À faire ») |

## 7. Vocabulaire et textes

- Manifeste : `vocabulaire` propose [[contributeur]] = « parent » / « parents » / « un parent » (comme le Vestiaire) ; `qualites_tiers` apporte `proche` (« Proche »).
- Écrans du module : « jouet », « coffre », « transférer », « proche », « achat direct ». Toutes les chaînes dans `translations/fr/coffre_jouets.php`, vouvoiement.
- Le module n'emploie jamais « association » ni « bénévole ».

## 8. Aide

`src/Modules/Coffre_jouets/Aide/fr/`, au vouvoiement, un article par écran (`ContenuAideTest`) :
présentation ; ajouter un jouet (saisie rapide sur smartphone) ; fiche d'un jouet et fiche « à compléter » ; photos, visuels et notices ; transférer un jouet ; prêter et rendre ; sortir et annuler une sortie ; corbeille ; rechercher et filtrer ; tableau de bord et comparateur ; consultation publique ; réglages (coffres, listes) ; nouveautés.

## 9. Démonstration

Jeu de démonstration (`is_demo`, supprimable sans toucher aux données réelles), refusé sur une base qui contient des données réelles (règle du noyau) : deux enfants de démonstration du module Famille (sa démonstration est chargée avant celle du Coffre), leurs coffres et « Commun », cinq proches (Papa, Maman, Tonton, Papi, Mamie), une trentaine de jouets sur deux années, neufs et d'occasion, dont certains offerts à plusieurs, un transfert, un prêt en retard, une sortie et deux fiches « à compléter » ; photos d'illustration fournies par l'application.

## 10. Sécurité (`SECURITY.md`)

- Toutes les routes exigent une connexion, sauf les pages publiques du §4.8 (liste blanche de colonnes, photos publiques servies par une route qui vérifie que le jouet et la photo sont publics).
- Routes d'écriture : `Policy`, refus de GET, jeton CSRF (formulaires et requêtes de mise à jour partielle), validation serveur de chaque champ (longueurs, années, dates, montants, appartenance des valeurs aux listes, coffre actif, somme des parts).
- Requêtes préparées uniquement ; aucune sortie non échappée.
- Téléversements par le service de fichiers du noyau uniquement ; PDF seulement après CORE-65, et selon ses règles.
- Adresse de notice : `https://` seulement, longueur limitée, jamais chargée par le serveur.
- Code public aléatoire dans les adresses, jamais la clé interne.
- Toute écriture produit sa ligne de journal dans la même transaction ; aucune donnée personnelle de tiers dans le journal.
- Actions irréversibles (suppression définitive) avec confirmation.
- Chaque route couverte par le test « Lecteur → 403 sur les écritures et les montants, anonyme → 401 / connexion ».

## 11. Données personnelles (`PRIVACY.md`)

- **Enfants** : traités par le module Famille (référentiel commun) ; le module n'affiche que le prénom, jamais en public. Photographier le jouet seul, sans l'enfant (rappel dans l'aide et sous le champ photo).
- **Proches** : tiers du noyau ; information obligatoire à la création d'une personne, durée de conservation réglable pour la qualité « Proche » (3 ans par défaut après la dernière interaction), anonymisation, export de leurs données. Le module déclare par `LiensTiersInterface` ce que la fiche du tiers montre (jouets offerts, prêts) et les engagements qui retardent l'anonymisation (prêt en cours).
- **Montants** : donnée familiale, réservée aux comptes qui ont `coffre_jouets.montants`.
- `PRIVACY.md` reçoit une section « Coffre à jouets » dans la tâche JOU-02 (texte proposé : traitement des proches et des montants, absence de publication par défaut).

## 12. Dépendances et découpage

| Tâche | Contenu | Dépend de |
|---|---|---|
| **CORE-64** | Référentiel commun des enfants : spécification et ADR 0056 | — |
| **FAM-01** | Module Famille 1.0.0 et contrat du noyau des enfants | CORE-64 |
| **CORE-65** | Documents PDF dans le service de fichiers du noyau | — |
| **JOU-02** | Module 1.0.0 : coffres, listes, jouets (création rapide, fiche, « à compléter », champs, parts), photos, visuels, notices (adresse et images ; PDF si CORE-65 est livrée), transfert, sortie, corbeille, historique, liste Grille / Liste avec recherche simple, espace, tuile, « À faire », actions rapides, recherche globale, démonstration, aide, `PRIVACY.md` | JOU-01, FAM-01 |
| **JOU-03** | Filtres complets ET / OU, fourchettes de prix, vues enregistrées, export CSV | JOU-02 |
| **JOU-04** | Tableau de bord : critères à cocher, indicateurs, comparateur, graphiques accessibles, export des valeurs | JOU-03 |
| **JOU-05** | Prêts avec rappels, consultation publique minimale, notices PDF (si CORE-65 n'était pas livrée avant JOU-02) | JOU-02 (et CORE-65 pour les PDF) |

Le module ne déclare **aucune dépendance** envers un autre module : il n'utilise que des contrats du noyau.

## 13. Critères d'acceptation

**JOU-02**
- [ ] Un jouet se crée avec son seul nom et son coffre ; sans l'un des deux, refus avec message ; la fiche est « à compléter » et apparaît dans « À faire ».
- [ ] Sur un écran de 375 px, seuls nom, coffre, prix, origine et photos sont visibles ; le reste est replié ; le formulaire marche sans script.
- [ ] Un jouet offert par trois proches à 60 € donne trois parts de 20 € ; une répartition saisie dont la somme diffère du prix est refusée.
- [ ] « Achat direct » et proches sont exclusifs.
- [ ] L'écart est calculé, jamais saisi ; il n'apparaît que si les deux prix existent.
- [ ] Un transfert garde le coffre initial, crée un mouvement et une ligne de journal ; il est refusé vers le même coffre ou pour un jouet sorti.
- [ ] Une sortie est refusée pour un jouet prêté ; son annulation exige un motif et ramène le jouet dans son coffre.
- [ ] Un fichier autre que JPEG, PNG, WebP (et PDF avec CORE-65) est refusé ; les métadonnées des photos sont retirées.
- [ ] Un Lecteur ne voit aucun montant, ni dans les pages, ni dans la recherche globale ; ses écritures sont refusées (403).
- [ ] Le module ne lit aucune table d'un autre composant ; les enfants viennent du contrat `EnfantsInterface` (module Famille).
- [ ] La démonstration se charge et se supprime sans toucher aux données réelles.
- [ ] Chaque écran a son article d'aide (`ContenuAideTest`).

**JOU-03**
- [ ] « Enfant A ET (Noël OU Anniversaire) » renvoie exactement les jouets attendus ; le compteur suit ; « Réinitialiser » vide tous les filtres.
- [ ] Un filtre de prix passé par un Lecteur est ignoré.
- [ ] L'export CSV suit les filtres et les droits.

**JOU-04**
- [ ] Cocher ou décocher un critère recalcule indicateurs, podium et graphiques ; sans script, « Appliquer » donne le même résultat.
- [ ] Sur un jeu d'essai connu, les totaux par proche, l'écart direct (€ et %) et la remise moyenne sont exacts au centime et à l'unité.
- [ ] Chaque graphique a son tableau des valeurs et reste lisible sans les couleurs.
- [ ] Un Lecteur reçoit 403 sur le tableau de bord et ses fragments.

**JOU-05**
- [ ] Un second prêt du même jouet est refusé, même en concurrence.
- [ ] Un prêt en retard apparaît dans « À faire » et donne au plus un courriel par semaine à son auteur.
- [ ] Publication publique désactivée : toute adresse publique mène à la connexion ; activée : seuls photo principale, nom, catégorie et état des jouets proposés sont visibles, sans aucun montant.
