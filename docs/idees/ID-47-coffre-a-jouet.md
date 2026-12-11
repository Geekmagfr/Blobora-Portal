# ID-47 — Application « Coffre à jouet » (Version 2)

> **Fiche originale transmise par Eric le 11/12/2026, conservée intégralement.**
> Seule la mise en forme Markdown (titres, listes) a été ajoutée ; le texte est inchangé.
> **Maturité :** cahier des charges brut, non qualifié. **Priorité :** non arbitrée.
> **Lien :** prolonge et détaille l'idée historique **ID-08 Jouets** (`IDEES.md`, jalon d'idées 3).
> Les choix techniques du §5 (React / Vue / Next.js, PostgreSQL ou SQLite…) sont ceux de la fiche d'origine ; ils devront être confrontés à `ARCHITECTURE.md` (rendu serveur + htmx, MariaDB, module `src/Modules/`) avant toute spécification.

---

Application « Coffre à jouet » (Version 2)

## 1. Présentation et objectifs du projet

* Nom de l'application : Coffre à jouet
* Nature : Application web responsive d'inventaire, de gestion documentaire et d'analyse statistique de jouets.
* Objectifs principaux :
   * Permettre un enregistrement ultra-rapide (notamment depuis un smartphone) grâce à un formulaire progressif.
   * Centraliser l'identité, l'état, les médias (photos, boîtes, publicités) et les notices de chaque jouet.
   * Suivre l'historique d'affectation entre les coffres des enfants et les statuts de possession.
   * Comparer les dépenses réelles aux prix indicatifs et visualiser en un coup d'œil les contributions financières de chaque proche par enfant.

## 2. Périmètre fonctionnel

### 2.1 Gestion des coffres à jouets, donateurs et référentiels

* Coffres à jouets : création, édition et archivage des coffres associés à un enfant ou à un espace Commun / Partagé.
* Historique d'affectation : possibilité de transférer un jouet d'un coffre à un autre (ex. de l'aîné au cadet) tout en conservant la trace du bénéficiaire initial et actuel.
* Donateurs / Sources : référentiel évolutif de personnes ou groupes (Papa, Maman, Tonton, Tata, Papi, Mamie, Achat famille…) permettant de regrouper les orthographes et d'analyser les contributions par personne.
* Occasions : liste personnalisable (Anniversaire, Noël, Pâques, Récompense, Sans occasion…).

### 2.2 Fiche d'inventaire d'un jouet (saisie minimale et progressive)

#### Champs obligatoires (validation immédiate)

Seuls deux champs sont requis pour créer et enregistrer un jouet :

1. Nom commercial du jouet (texte obligatoire)
2. Coffre à jouet / Enfant associé (sélection obligatoire, incluant l'option « Commun »)

Tous les autres champs sont strictement facultatifs lors de la création et peuvent être ajoutés, complétés ou modifiés à tout moment.

#### Champs facultatifs (éditables ultérieurement)

* Identification & caractéristiques :
   * Marque
   * Modèle
   * Référence / Code (ex. N° de set Lego, référence fabricant, code-barres EAN)
   * Année de fabrication
   * Catégorie / Type de jouet (Construction, Société, Figurines, Éveil, Plein air…)
   * État général & complétude (Neuf, Très bon état, Complet, Pièces manquantes, À réparer)
* Origine & cycle de vie :
   * Mode d'acquisition : Neuf ou Occasion
   * Offert par (sélection d'un ou plusieurs donateurs / achat direct)
   * Occasion (Noël, Anniversaire, etc.) et date/année d'obtention
   * Statut de possession : En possession (actif), Prêté, Donné, Vendu, Archivé
* Données financières :
   * Prix d'acquisition (montant réellement payé)
   * Prix indicatif (prix neuf catalogue / valeur de référence)
   * Valeur actuelle / de revente estimée (utile pour assurance ou revente)
   * Calcul automatique : $\text{Écart acquisition vs indicatif} = \text{Prix indicatif} - \text{Prix d'acquisition}$
* Pièces jointes & documentation :
   * Photos réelles du jouet (galerie multi-photos, prise de photo directe sur mobile)
   * Illustrations / Visuels de référence (photo de boîte, visuel catalogue, manuel ou encart publicitaire)
   * Notices / Plans de montage (fichiers PDF/images et/ou lien URL externe vers la notice fabricant)
   * Notes libres (liste de pièces manquantes, anecdotes, historique)

### 2.3 Ergonomie adaptative Mobile vs Desktop

* Sur Smartphone (mode saisie rapide) :
   * Par défaut, seuls les champs essentiels sont visibles à l'écran : Nom du jouet, Enfant (coffre), Prix d'acquisition, Offert par, et Ajout rapide de photo(s).
   * L'ensemble des autres critères (marque, modèle, référence, année, prix indicatif, valeur revente, notice, visuels boîte/pub, état, notes…) est regroupé dans un volet accordéon fermé par défaut (« + Afficher tous les détails »), dépliable d'un geste.
* Sur Ordinateur / Tablette :
   * Affichage structuré en blocs logiques (Identité, Origine & Finance, Médias & Notices) permettant une saisie complète sans navigation superflue.

### 2.4 Consultation, recherche et filtrage multicritère

* Vues : bascule entre vue Grille (cartes visuelles avec photo principale, nom, badge enfant, badge neuf/occasion, prix) et vue Liste (tableau synthétique).
* Recherche instantanée : sur le nom commercial, la marque, le modèle et la référence.
* Moteur de filtres combinables :
   * Logique ET entre critères différents, logique OU au sein d'un même critère (ex. Enfant A ET (Noël OU Anniversaire)).
   * Filtrage disponible sur chaque champ : enfant/coffre, donateur (« offert par »), neuf/occasion, occasion, marque, modèle, année, référence, catégorie, état, statut de possession, fourchettes de prix, et présence de notice ou photo.
   * Compteur dynamique de résultats et bouton « Réinitialiser les filtres ».

## 3. Tableau de bord statistique et visualisations dynamiques

### 3.1 Principe de dynamisme (pilotage par critères cochés)

L'intégralité du tableau de bord est dynamique et réactive :

* Une barre de critères cochables / sélecteurs rapides permet d'inclure ou d'exclure instantanément des segments de données sans recharger la page.
* Critères cochables proposés :
   * Par Enfant / Coffre : cases à cocher par enfant (Enfant 1, Enfant 2, Commun…) pour isoler un enfant ou comparer deux enfants côte à côte.
   * Par Période / Année : sélection d'une ou plusieurs années d'acquisition (ex. 2025, 2026, Tout).
   * Par Occasion : cases à cocher (Noël, Anniversaire, Autres occasions, Achats hors occasion).
   * Par Mode d'acquisition : Neuf / Occasion.
   * Par Statut : Inclure uniquement les jouets en possession / Inclure les jouets donnés ou vendus.
* Chaque case cochée ou décochée recalcule en temps réel tous les compteurs, classements et graphiques.

### 3.2 Vue « Coup d'œil » : Comparateur des donateurs par enfant

Pour répondre au besoin de savoir immédiatement qui a dépensé le plus pour chaque enfant (ex. comparer ce que Tonton a mis pour ses neveux/nièces par rapport aux parents ou grands-parents) :

* Bloc « Podium & Duel des contributeurs » :
   * Affiche en tête le Top donateur global et le Top donateur pour l'enfant sélectionné (en montant total et en nombre de jouets).
   * Indicateur d'écart direct : affiche automatiquement la différence en euros (€) et en pourcentage (%) entre chaque contributeur et le contributeur n°1 (ou entre deux proches sélectionnés, ex. « Tonton : 340 € — soit +95 € (+39 %) par rapport à Maman (245 €) pour Léo »).
* Graphique en barres groupées ou empilées (Donateurs × Enfants) :
   * Axe horizontal : chaque donateur (Tonton, Papa, Maman, Papi & Mamie…).
   * Barres par enfant (code couleur distinct par enfant) : permet de voir d'un seul regard le montant dépensé par chaque personne pour chaque enfant, ainsi que le cumul total par personne.
   * Bascule d'affichage en un clic : Montant réel dépensé (€) / Valeur indicative (€) / Nombre de jouets.

### 3.3 Autres visualisations visuelles proposées

* Cartes KPI (bandeau supérieur) :
   * Nombre total de jouets filtrés.
   * Somme totale dépensée (Prix d'acquisition).
   * Valeur totale indicative.
   * Économie / Écart global (affiché en vert si le prix payé est inférieur au prix indicatif, avec pourcentage de remise moyenne).
* Graphique comparatif « Dépensé vs Prix indicatif » (Barres côte à côte ou jauge) :
   * Visualisation de l'écart entre le budget réel et la valeur catalogue par donateur, par enfant ou par mode d'achat (Neuf vs Occasion).
* Anneau (Donut chart) — Répartition par Occasion & Mode d'achat :
   * Part des dépenses entre Noël, Anniversaire, et autres occasions, ainsi que le ratio Neuf vs Occasion.
* Courbe chronologique — Évolution des dépenses et entrées :
   * Suivi mois par mois ou année par année des montants investis et du volume de jouets acquis par enfant.

## 4. Exigences non fonctionnelles et techniques

* Mobile-First & Responsive : interface tactile fluide sur smartphone (boutons larges, accès direct à l'appareil photo, tiroirs accordéons) et écran large optimisé sur ordinateur.
* Performance & Médias : compression automatique des photos à l'envoi (conservation d'une miniature légère pour les listes/filtres et d'une version haute définition pour la consultation), visionneuse intégrée pour les PDF (notices) et images.
* Sécurité & Confidentialité : authentification requise pour protéger les données familiales et financières, isolation des données, contrôle des formats de fichiers téléversés (JPG, PNG, WebP, PDF).
* Sauvegarde & Portabilité : export des données filtrées ou complètes au format CSV / Excel (pour bilan assurance ou revente) et sauvegarde complète (archive ZIP comprenant base JSON + médias).

## 5. Architecture et jalons de réalisation

* Frontend : application web moderne réactive (React / Vue / Next.js) couplée à une bibliothèque de graphiques interactifs (ex. Recharts, Chart.js ou ApexCharts).
* Backend & Base de données : base relationnelle (PostgreSQL ou SQLite) modélisant les tables `Enfants_Coffres`, `Jouets`, `Donateurs`, `Occasions`, `Medias_Notices` et `Historique_Affectation`.
* Jalons :
   1. Phase 1 (MVP Mobile & Inventaire) : gestion des coffres enfants, création rapide (Nom + Enfant obligatoire, accordéon mobile), upload photos/notices.
   2. Phase 2 (Filtrage complet) : moteur de recherche et filtres multicritères combinés.
   3. Phase 3 (Dashboard & Comparateur) : critères dynamiques cochables, comparateur des donateurs par enfant avec calcul des écarts, et graphiques interactifs.
   4. Phase 4 (Export & Finitions) : export CSV/ZIP, historique des transferts entre coffres et optimisations.

---

*Question finale figurant dans la fiche d'origine :*

> Souhaites-tu passer à l'étape suivante : concevoir le schéma de base de données détaillé, dessiner les maquettes des écrans (fiche mobile + dashboard comparateur), ou générer directement un premier prototype fonctionnel de l'application ?
