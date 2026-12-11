# ID-47 — Module « Coffre à jouets » (Version 2, adaptée aux standards Blobora Portal)

> **Origine :** cahier des charges « Coffre à jouet » (Version 2) transmis par Eric le 11/12/2026. Sa version d'origine, intégrale, reste consultable dans l'historique du dépôt : [`docs/idees/ID-47-coffre-a-jouet.md` au commit 39d770a](https://github.com/Geekmagfr/Blobora-Portal/blob/39d770a375209eb1e55de60f12caa6930eec3550/docs/idees/ID-47-coffre-a-jouet.md).
> **Adaptation :** réécrite le 11/12/2026 à la demande d'Eric. Les choix de technologies et les noms de tables de la fiche d'origine sont retirés. Ils sont remplacés par les standards de Blobora Portal (`CLAUDE.md §3`, `SPECIFICATION.md`, `docs/DEVELOPPER_UN_MODULE.md`). Le module suit la même logique d'intégration et de rôles que les modules **Stock** et **Vestiaire des enfants**, avec un vocabulaire propre au coffre à jouets. Toutes les fonctions de la fiche d'origine sont conservées.
> **Nature :** `MODULE` (module natif du portail, `modules/coffre_jouets/`). **Maturité :** `CONVERTED` — convertie le 11/12/2026 en tâche **JOU-01** (spécification, [`modules/coffre_jouets/ROADMAP.md`](../../modules/coffre_jouets/ROADMAP.md)), après arbitrage d'Eric des questions du §9. **Priorité :** fixée par Eric (réalisation lancée).
> **Lien :** prolonge et détaille l'idée historique **ID-08 Jouets** (`IDEES.md`, jalon d'idées 3).

---

## 1. Présentation et objectifs

- **Nom proposé :** « Blobora: Coffre à jouets ». L'identifiant du module (proposition : `coffre_jouets`) et le préfixe de ses tâches (proposition : `JOU`, sans ambiguïté avec `CAI`, `STK`, `VDE`…) restent à valider par Eric.
- **Nature :** **module de gestion de stock** du portail, spécialisé dans l'inventaire, la documentation et l'analyse des jouets d'une famille. Comme le Stock (vélos, pièces) et le Vestiaire des enfants (vêtements), il suit des objets, leur emplacement, leurs mouvements, leurs prêts et leurs sorties. Il réutilise tous les services communs du noyau au lieu de les réécrire.
- **Objectifs :**
  - enregistrer un jouet en quelques secondes, notamment depuis un smartphone, avec un formulaire progressif ;
  - centraliser l'identité, l'état, les médias (photos, boîtes, publicités) et les notices de chaque jouet ;
  - suivre l'historique d'affectation entre les coffres des enfants et les statuts de possession ;
  - comparer les dépenses réelles aux prix indicatifs et montrer d'un coup d'œil ce que chaque proche a offert à chaque enfant.

## 2. Intégration au portail (standards communs aux modules de stock)

### 2.1. Ce que le noyau prend en charge

Comme pour le Vestiaire des enfants (`modules/vestiaire_enfants/SPECIFICATION.md §2`), le module ne réécrit aucune fonction du noyau :

| Besoin du Coffre à jouets | Pris en charge par |
|---|---|
| Connexion, comptes, sessions, rôles | Noyau (connexion unique, rôles globaux, `Policy`) |
| Donateurs (Papa, Maman, Tonton, Papi & Mamie…) | **Tiers du noyau**, avec une qualité apportée par le module (par exemple « Donateur » ou « Proche »), comme le Stock apporte emprunteur, acquéreur et donateur (ADR 0055) |
| Occasions, catégories, états, motifs de sortie | **Listes de valeurs** du noyau : administrables, triables, désactivables, fusionnables (`SPECIFICATION.md §7.2`) |
| Champs supplémentaires propres à une famille | **Champs personnalisés** du noyau (`SPECIFICATION.md §7.1`) |
| Photos des jouets et visuels de référence | **Service de photos** du noyau : type vérifié, ré-encodage, suppression des métadonnées (dont GPS), miniature et grande taille, visionneuse plein écran |
| Notices (PDF, images) | **Service de fichiers** du noyau : stockage hors racine web, servi selon les droits |
| Historique de chaque fiche | **Journal** du noyau, en ajout seul, écrit dans la même transaction que l'opération |
| Suppression | **Corbeille** du noyau (restauration et suppression définitive réservées aux gestionnaires) |
| Démonstration | **Jeu de démonstration** du noyau, marqué comme tel et supprimable sans toucher aux données réelles |
| Accueil | **Espace** du module, **tuile**, **« À faire »**, **actions rapides** et **recherche globale** du portail |
| Installation sur smartphone | **Application installable** du portail |
| Export, sauvegarde | Export CSV des listes filtrées et sauvegarde du portail ; export autonome des données du module avec leurs fichiers : voir **ID-43** |
| Aide en ligne | Articles dans le dossier d'aide du module, au vouvoiement |

### 2.2. Règles d'architecture

- Le module déclare tout dans sa classe de module et son manifeste, et le résume dans son `MODULE.md`. Il ne lit jamais les données d'un autre composant : il passe par les services du noyau ou, le cas échéant, par l'API publique d'un module déclaré comme dépendance (ADR 0048).
- Les règles métier (écart de prix, statut de possession, transferts, calculs du tableau de bord) vivent dans la couche domaine du module et sont testées unitairement.
- Le **statut « Prêté »** n'est jamais saisi : il se **déduit** d'un prêt en cours, comme la disponibilité du Stock et le statut « prêté » du Vestiaire des enfants.
- Verrouillage optimiste sur toute fiche éditable : en cas de conflit, un message clair.
- Toutes les données du module portent la marque de démonstration et la colonne de version requises par les standards ; leur schéma est décrit dans `DATABASE.md` lors de la spécification, pas dans cette fiche.

### 2.3. Vocabulaire

Le noyau reste neutre ; le module propose ses propres mots :

- **[[contributeur]]** : « parent » (comme le Vestiaire des enfants) ;
- **objet suivi** : « jouet » ; **emplacement** : « coffre » ; **déplacement** : « transfert » ;
- **tiers** : « proche » ou « donateur » (libellé de la qualité à choisir) ;
- **sortie définitive** : « donné », « vendu » ; **mise de côté** : « archivé ».

### 2.4. Rôles et permissions

Permissions préfixées par l'identifiant du module, vérifiées côté serveur, sur le modèle du Stock et du Vestiaire des enfants :

| Permission (proposition) | Accordée à | Usage |
|---|---|---|
| `<module>.consulter` | Lecteur et plus | consulter, rechercher, filtrer |
| `<module>.creer` | [[Contributeur]] et plus | ajouter un jouet |
| `<module>.modifier` | [[Contributeur]] et plus | compléter une fiche, gérer ses photos et notices |
| `<module>.transferer` | [[Contributeur]] et plus | changer un jouet de coffre |
| `<module>.preter` | [[Contributeur]] et plus | prêter un jouet, enregistrer son retour |
| `<module>.sortie` | [[Contributeur]] et plus | déclarer un jouet donné, vendu ou archivé |
| `<module>.corbeille` | [[Contributeur]] et plus | mettre un jouet à la corbeille |
| `<module>.statistiques` | à arbitrer (le Stock les réserve aux gestionnaires) | tableau de bord, comparateur des donateurs, export |
| `<module>.exporter` | à arbitrer | export CSV |
| `<module>.gerer` | Gestionnaire et plus | coffres, listes de valeurs, réglages |

Les montants (prix payés, contributions des proches) sont des données familiales sensibles. Qui les voit (tous les comptes, les parents seulement, les enfants jamais…) est une question ouverte (§9).

## 3. Périmètre fonctionnel

### 3.1. Coffres à jouets, donateurs et référentiels

- **Coffres à jouets :** création, modification et archivage des coffres. Un coffre est associé à un enfant ou à un espace **Commun / Partagé**.
- **Historique d'affectation :** un jouet peut être **transféré** d'un coffre à un autre (par exemple de l'aîné au cadet). Le module garde la trace du bénéficiaire initial et du bénéficiaire actuel ; chaque transfert est un mouvement nommé de l'historique de la fiche, comme les déplacements du Vestiaire des enfants.
- **Donateurs / Sources :** référentiel évolutif de personnes ou de groupes (Papa, Maman, Tonton, Tata, Papi, Mamie, Achat famille…), qui permet de regrouper les variantes d'orthographe (fusion de tiers ou de valeurs) et d'analyser les contributions de chaque personne.
- **Occasions :** liste de valeurs personnalisable (Anniversaire, Noël, Pâques, Récompense, Sans occasion…).

### 3.2. Fiche d'un jouet (saisie minimale et progressive)

#### Champs obligatoires

Seuls deux champs sont requis pour créer et enregistrer un jouet :

1. **Nom commercial du jouet** (texte) ;
2. **Coffre à jouets / enfant associé** (choix, option « Commun » comprise).

Tous les autres champs sont facultatifs à la création et peuvent être ajoutés, complétés ou modifiés à tout moment. Comme dans l'ajout rapide du Stock (`SPECIFICATION.md §4.6`), une fiche peu renseignée peut être signalée « à compléter » (à arbitrer, §9).

#### Champs facultatifs (modifiables ensuite)

- **Identification et caractéristiques :**
  - marque ;
  - modèle ;
  - référence / code (numéro de set de briques, référence fabricant, code-barres EAN) ;
  - année de fabrication ;
  - catégorie / type de jouet (Construction, Société, Figurines, Éveil, Plein air…) — liste de valeurs ;
  - état général et complétude (Neuf, Très bon état, Complet, Pièces manquantes, À réparer) — liste de valeurs.
- **Origine et cycle de vie :**
  - mode d'acquisition : Neuf ou Occasion ;
  - offert par : un ou plusieurs donateurs (tiers), ou achat direct ;
  - occasion (Noël, Anniversaire…) et date ou année d'obtention ;
  - statut de possession : En possession (actif), Prêté (déduit d'un prêt en cours), Donné, Vendu, Archivé.
- **Données financières :**
  - prix d'acquisition (montant réellement payé) ;
  - prix indicatif (prix neuf catalogue / valeur de référence) ;
  - valeur actuelle / de revente estimée (utile pour l'assurance ou la revente) ;
  - **calcul automatique :** écart acquisition / indicatif = prix indicatif − prix d'acquisition. Cette valeur est calculée, jamais saisie.
- **Pièces jointes et documentation :**
  - photos réelles du jouet (galerie de plusieurs photos, photo principale, prise directe depuis le smartphone) ;
  - illustrations / visuels de référence (photo de la boîte, visuel du catalogue, manuel ou encart publicitaire) ;
  - notices / plans de montage (fichiers PDF ou images, et/ou adresse de la notice du fabricant) ;
  - notes libres (pièces manquantes, anecdotes, historique).

### 3.3. Ergonomie : mobile d'abord

Selon les standards d'interface du portail (mobile d'abord, icône **et** libellé sur les boutons, vouvoiement, accessibilité RGAA, fonctionnement sans script pour l'essentiel) :

- **Sur smartphone (saisie rapide) :**
  - par défaut, seuls les champs essentiels sont visibles : nom du jouet, enfant (coffre), prix d'acquisition, offert par, et ajout rapide de photos ;
  - tous les autres critères (marque, modèle, référence, année, prix indicatif, valeur de revente, notice, visuels boîte / publicité, état, notes…) sont regroupés dans un volet replié par défaut (« + Afficher tous les détails »), dépliable d'un geste, comme « Plus de détails » dans l'ajout rapide du Stock ;
  - « Enregistrer + un autre » pour enchaîner les saisies (à arbitrer, §9).
- **Sur ordinateur / tablette :**
  - affichage en blocs logiques (Identité, Origine et finances, Médias et notices), pour une saisie complète sans navigation superflue.

### 3.4. Consultation, recherche et filtres

- **Vues :** bascule entre une vue **Grille** (cartes avec photo principale, nom, badge enfant, badge neuf / occasion, prix) et une vue **Liste** (tableau synthétique).
- **Recherche instantanée** sur le nom commercial, la marque, le modèle et la référence ; les jouets apparaissent aussi dans la **recherche globale** du portail.
- **Filtres combinables :**
  - logique **ET** entre critères différents, logique **OU** au sein d'un même critère (exemple : Enfant A ET (Noël OU Anniversaire)) ;
  - filtres sur chaque champ : enfant / coffre, donateur (« offert par »), neuf / occasion, occasion, marque, modèle, année, référence, catégorie, état, statut de possession, fourchettes de prix, présence d'une notice ou d'une photo ; les champs personnalisés filtrables s'y ajoutent ;
  - compteur de résultats mis à jour et bouton « Réinitialiser les filtres » ;
  - **vues enregistrées**, personnelles ou partagées, comme pour les listes du Stock (`SPECIFICATION.md §14`).

## 4. Tableau de bord statistique et visualisations

Le tableau de bord forme l'accueil de l'**espace** du module, comme celui du Stock (`SPECIFICATION.md §20.2`).

### 4.1. Pilotage par critères cochés

Tout le tableau de bord réagit aux critères choisis :

- une barre de critères à cocher et de sélecteurs rapides inclut ou exclut des segments de données **sans recharger toute la page** (mise à jour partielle, selon les standards d'interface du portail) ;
- critères proposés :
  - **par enfant / coffre :** une case par enfant (Enfant 1, Enfant 2, Commun…) pour isoler un enfant ou en comparer deux côte à côte ;
  - **par période / année :** une ou plusieurs années d'acquisition (2025, 2026, Tout) ;
  - **par occasion :** Noël, Anniversaire, Autres occasions, Achats hors occasion ;
  - **par mode d'acquisition :** Neuf / Occasion ;
  - **par statut :** seulement les jouets en possession, ou aussi les jouets donnés ou vendus ;
- chaque case cochée ou décochée recalcule tous les compteurs, classements et graphiques.

### 4.2. Vue « Coup d'œil » : comparateur des donateurs par enfant

Pour savoir immédiatement qui a le plus dépensé pour chaque enfant (par exemple comparer ce que Tonton a offert à ses neveux et nièces avec ce qu'ont offert les parents ou les grands-parents) :

- **bloc « Podium et duel des contributeurs » :**
  - en tête, le premier donateur de tous les enfants et le premier donateur de l'enfant choisi (en montant total et en nombre de jouets) ;
  - **écart direct :** la différence en euros et en pourcentage entre chaque contributeur et le premier (ou entre deux proches choisis), par exemple « Tonton : 340 € — soit +95 € (+39 %) par rapport à Maman (245 €) pour Léo » ;
- **graphique en barres groupées ou empilées (donateurs × enfants) :**
  - axe horizontal : chaque donateur (Tonton, Papa, Maman, Papi & Mamie…) ;
  - une barre par enfant, d'une couleur propre à chaque enfant : on voit d'un regard ce que chaque personne a dépensé pour chaque enfant, et le total par personne ;
  - bascule en un clic : montant réellement dépensé (€) / valeur indicative (€) / nombre de jouets.

### 4.3. Autres visualisations

- **Indicateurs clés (bandeau du haut) :**
  - nombre de jouets filtrés ;
  - somme dépensée (prix d'acquisition) ;
  - valeur indicative totale ;
  - économie / écart global (en vert si le prix payé est inférieur au prix indicatif, avec le pourcentage de remise moyen).
- **Graphique « Dépensé / Prix indicatif »** (barres côte à côte ou jauge) : écart entre le budget réel et la valeur catalogue, par donateur, par enfant ou par mode d'achat (neuf / occasion).
- **Anneau — répartition par occasion et par mode d'achat :** part des dépenses entre Noël, Anniversaire et les autres occasions, et proportion neuf / occasion.
- **Courbe chronologique — évolution des dépenses et des entrées :** montants investis et nombre de jouets acquis par enfant, mois par mois ou année par année.

Chaque graphique est **accessible** (RGAA) : titre, libellés lisibles et équivalent textuel (tableau des valeurs) ; la couleur n'est jamais la seule information. Les graphiques sont produits avec les moyens d'affichage retenus par le portail. Tout composant tiers éventuel est justifié dans la PR qui l'ajoute et crédité dans « À propos ».

### 4.4. Accueil du portail

- **Tuile** : nombre de jouets par enfant, derniers jouets ajoutés.
- **« À faire »** : fiches à compléter, prêts en retard (si les prêts sont retenus, §9).
- **Actions rapides** : « Ajouter un jouet », éventuellement « Prêter un jouet ».

## 5. Prêts, transferts et sorties

Repris de la logique commune du Stock et du Vestiaire des enfants, adaptée aux jouets :

- **Transfert entre coffres :** mouvement historisé (coffre d'avant → coffre d'après), qui conserve le bénéficiaire initial ; possible pour un jouet seul ou une sélection.
- **Prêt :** un jouet prêté à un proche (tiers) ; statut « Prêté » déduit du prêt en cours ; date de retour prévue et retour enregistré. Rappels et prêts en retard comme dans les autres modules (à arbitrer, §9).
- **Sortie :** Donné, Vendu, Archivé, avec date, motif et, pour une vente, le montant. Un jouet sorti reste consultable et compte dans les statistiques selon le critère « statut » du tableau de bord. L'encaissement d'une vente par la Caisse n'a pas d'objet dans un usage familial et n'est pas prévu.

## 6. Exigences non fonctionnelles

- **Mobile d'abord :** interface tactile fluide sur smartphone (boutons larges, accès direct à l'appareil photo, volets repliables) et écran large exploité sur ordinateur.
- **Médias :** photos compressées à l'envoi par le service de photos du noyau, avec une miniature légère pour les listes et les filtres et une grande version pour la consultation ; visionneuse intégrée pour les images et les notices PDF.
- **Sécurité et confidentialité** (`SECURITY.md`) :
  - connexion obligatoire : les données familiales et financières ne sont **jamais** publiées par défaut ; la consultation publique du noyau reste fermée pour ce module, sauf décision contraire (§9) ;
  - chaque écriture est contrôlée côté serveur (permission, protection contre la falsification de requête, validation de toute entrée) et journalisée ;
  - téléversements limités aux formats JPG, PNG, WebP et PDF, type réellement vérifié, taille limitée ;
  - données personnelles des proches (tiers) traitées selon `PRIVACY.md` : information, durée de conservation, anonymisation, export des données d'une personne.
- **Sauvegarde et portabilité :**
  - export CSV des listes filtrées ou complètes (bilan pour l'assurance ou la revente), comme les autres listes du portail ; un export tableur reste à arbitrer (§9) ;
  - sauvegarde complète : sauvegarde du portail, et export autonome des données du module avec leurs photos et notices, dans le cadre de **ID-43**.

## 7. Documentation et livrables attendus lors de la spécification

- `modules/<id>/SPECIFICATION.md`, `MODULE.md` et `ROADMAP.md` ; une ligne dans le tableau des composants de `ROADMAP.md` ;
- schéma décrit dans `DATABASE.md` avec ses migrations, dans la séquence propre au module ;
- articles d'aide au vouvoiement pour chaque écran ;
- traductions de toutes les chaînes ; vocabulaire déclaré dans le manifeste ;
- jeu de démonstration (deux enfants, un coffre commun, quelques proches, jouets variés) pour illustrer le tableau de bord.

## 8. Jalons envisagés

1. **Jalon 1 — Inventaire mobile :** coffres, création rapide (nom + coffre obligatoires, volet replié sur mobile), photos et notices, fiche, liste, intégration au portail (espace, tuile, recherche globale, corbeille, démonstration, aide).
2. **Jalon 2 — Recherche et filtres complets :** recherche, filtres combinés ET / OU, vues Grille / Liste, vues enregistrées.
3. **Jalon 3 — Tableau de bord et comparateur :** critères à cocher, comparateur des donateurs par enfant avec calcul des écarts, graphiques.
4. **Jalon 4 — Export et finitions :** export CSV, historique des transferts entre coffres, prêts et sorties, optimisations.

## 9. Arbitrages d'Eric (11/12/2026)

Les dix questions ouvertes de la fiche ont été tranchées par Eric le 11/12/2026, au moment d'ouvrir la tâche de spécification **JOU-01**. Ces décisions priment sur les propositions des sections précédentes.

| # | Question | Décision |
|---|---|---|
| 1 | Origine des enfants | **Référentiel commun au noyau**, partagé par les modules familiaux. Tâche noyau dédiée **CORE-64** (contrat du noyau), préalable à JOU-02 ; le Vestiaire des enfants y sera repris plus tard (**VDE-03**, sans perte de données). |
| 2 | Coffres et foyers | Un coffre appartient à **un enfant ou à l'espace « Commun »** seulement, pas à un foyer. |
| 3 | Donateurs | **Tiers du noyau** avec une qualité apportée par le module, libellée **« Proche »** (distincte de « Donateur » du Stock et du module Dons). |
| 4 | Visibilité des montants | **[[Contributeur]] (« parent »), Gestionnaire, Administrateur.** Un Lecteur (par exemple un enfant qui a un compte) voit les jouets sans aucun montant ni le comparateur. |
| 5 | Prêts | **Retenus, avec rappels** : prêt à un proche, date de retour prévue, retour, « Prêté » déduit, retards dans « À faire » et rappel par courriel. |
| 6 | Mécanismes de l'ajout rapide | **Fiche « à compléter » retenue.** « Enregistrer + un autre » **non retenu**. |
| 7 | Consultation publique | **Liste minimale ouvrable** par l'administrateur, fermée par défaut : photo, nom, état des jouets choisis (par exemple à donner ou à vendre) ; jamais l'enfant, les prix ni les proches. |
| 8 | Export | **CSV seulement**, comme les autres listes du portail. |
| 9 | Identifiant et préfixe | Module **`coffre_jouets`**, tâches **`JOU`**. |
| 10 | Lien avec ID-08 | **ID-08 est convertie avec ID-47** dans la tâche JOU-01. |

La suite est dans la spécification du module : [`modules/coffre_jouets/SPECIFICATION.md`](../../modules/coffre_jouets/SPECIFICATION.md).
