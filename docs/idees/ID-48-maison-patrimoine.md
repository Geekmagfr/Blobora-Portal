# ID-48 — Module « Maison & Patrimoine » (Version 1, adaptée aux standards Blobora Portal)

> **Origine :** cahier des charges « Maison & Patrimoine » (Version 1) transmis par Eric le 12/12/2026, élaboré à partir des besoins de suivi de rénovation énergétique, de budget familial, de domotique, de visualisation 3D et d'archivage patrimonial.
> **Adaptation :** structurée le 12/12/2026 selon les standards et conventions de Blobora Portal (`CLAUDE.md §3`, `SPECIFICATION.md`, `docs/DEVELOPPER_UN_MODULE.md`). Le module s'intègre au noyau du portail en réutilisant les services communs (tiers, listes de valeurs, service de photos, coffre documentaire, journal, corbeille) et en adoptant la même logique de rôles et de permissions que les modules existants.
> **Nature :** `MODULE` (module natif du portail, `modules/maison_patrimoine/`). **Maturité :** `CONVERTED` — convertie le 17/12/2026 en tâche **MAI-01** (spécification, [`modules/maison_patrimoine/`](../../modules/maison_patrimoine/ROADMAP.md)), après arbitrage des questions du §9. **Priorité :** fixée par Eric (réalisation lancée).
> **Lien :** centralise la gestion patrimoniale, énergétique, technique et documentaire du foyer au sein du portail familial.
> **Idées voisines :** **ID-45** (pilotage domotique et visualisation 3D de scénarios), **jalon d'idées 11** (visionneuse 3D paramétrique), **ID-11** (coffre-fort administratif et santé), **ID-25** (stations météo Netatmo). La visionneuse 3D et le coffre-fort documentaire devront être arbitrés avec ces idées pour éviter deux implémentations concurrentes (voir §9, question 6).

---

## 1. Présentation et objectifs

- **Nom proposé :** « Blobora: Maison & Patrimoine ». L'identifiant du module (proposition : `maison_patrimoine`) et le préfixe de ses tâches (proposition : `MAI`, sans ambiguïté avec `CAI`, `STK`, `VDE`, `JOU`…) restent à valider.
- **Nature :** **module patrimonial, énergétique et domotique** du portail, dédié à la gestion globale, technique, financière et quotidienne d'une maison familiale. Il centralise les grands chantiers de rénovation, les budgets fixes, l'historique des tarifs énergétiques, le suivi du crédit immobilier, la domotique, la maquette 3D et le coffre-fort documentaire.
- **Objectifs :**
  - piloter les grands projets et travaux de rénovation énergétique (pompe à chaleur, isolation des combles, domotique, panneaux photovoltaïques, citerne d'eau enterrée) avec jalons, suivi des coûts, historique et comparateur photo Avant / Après ;
  - suivre le budget fixe de la maison, l'historique des tarifs unitaires de l'énergie et des taxes associées, ainsi que l'amortissement précis du crédit immobilier et de son assurance (avec lecture d'échéanciers PDF) ;
  - offrir un tableau de bord quotidien (consommations eau/électricité, production solaire, journal de bord familial, entretien préventif) et un registre complet des dégâts et sinistres ;
  - intégrer une visionneuse 3D interactive compatible avec les exports **Sweet Home 3D** reliée aux données métier ;
  - sécuriser les actes notariés, contrats d'assurance, diagnostics et garanties dans un coffre-fort numérique familial.

---

## 2. Intégration au portail (standards communs aux modules)

### 2.1. Ce que le noyau prend en charge

Conformément à l'architecture de Blobora Portal (`SPECIFICATION.md §2`), le module réutilise les services transverses du noyau sans les réécrire :

| Besoin de Maison & Patrimoine | Pris en charge par |
|---|---|
| Connexion, comptes, sessions, rôles | **Noyau** (connexion unique, rôles globaux, `Policy`) |
| Artisans, prestataires, assureurs, notaires, banques | **Tiers du noyau**, avec qualités apportées par le module (« Artisan », « Assureur », « Notaire », « Établissement prêteur », « Fournisseur d'énergie ») |
| Types de travaux, énergies, types de sinistres, catégories de documents | **Listes de valeurs** du noyau : administrables, triables, désactivables, fusionnables (`SPECIFICATION.md §7.2`) |
| Champs supplémentaires propres à une habitation ou un équipement | **Champs personnalisés** du noyau (`SPECIFICATION.md §7.1`) |
| Photos de chantier, comparatifs Avant/Après, photos de sinistres | **Service de photos** du noyau : vérification du type, ré-encodage, nettoyage des métadonnées sensibles, miniature et grande taille, visionneuse plein écran |
| Actes notariés, contrats d'assurance, échéanciers PDF, factures, notices | **Service de fichiers** du noyau : stockage sécurisé hors racine web, servi uniquement selon les permissions |
| Modèles 3D exportés depuis Sweet Home 3D (OBJ/MTL, glTF/GLB) | **Service de fichiers** du noyau avec contrôle d'accès et cache de rendu |
| Historique de chaque fiche (chantier, sinistre, crédit, équipement) | **Journal** du noyau, en ajout seul, écrit dans la même transaction que l'opération |
| Suppression | **Corbeille** du noyau (restauration et suppression définitive réservées aux gestionnaires/administrateurs) |
| Démonstration | **Jeu de démonstration** du noyau, marqué comme tel et supprimable sans toucher aux données réelles |
| Accueil | **Espace** du module, **tuile**, **« À faire »** (jalons en retard, entretiens préventifs, échéances), **actions rapides** et **recherche globale** |
| Installation sur smartphone | **Application installable** du portail (prise de photos directe sur le chantier ou lors d'un sinistre) |
| Export, sauvegarde | Export CSV/JSON des données et sauvegarde complète du portail ; export autonome avec fichiers selon **ID-43** |
| Aide en ligne | Articles dans le dossier d'aide du module, rédigés au vouvoiement |

### 2.2. Règles d'architecture

- Le module déclare ses routes, permissions, tuiles et entrées de menu dans sa classe de module et son manifeste (`MODULE.md`). Il communique exclusivement via les services du noyau ou les API publiques des modules déclarés en dépendance.
- Les règles métier (calculs d'écarts budgétaires, retour sur investissement énergétique, interpolation des tarifs/taxes, calcul en temps réel du capital remboursé et de la durée restante du crédit immobilier) résident dans la couche domaine du module et sont couvertes par des tests unitaires.
- Les relevés domotiques (eau, électricité, solaire) sont ingérés via des connecteurs normalisés (API REST / webhooks / import CSV) sans créer de dépendance bloquante à un fournisseur matériel unique.
- Verrouillage optimiste sur toute fiche éditable (chantier, crédit, sinistre, budget).
- Toutes les entités portent le marqueur de démonstration et la colonne de version requis par le portail ; le schéma relationnel détaillé est produit lors de la spécification dans `DATABASE.md`.

### 2.3. Vocabulaire

Le noyau reste neutre ; le module définit le vocabulaire métier suivant :

- **[[contributeur]]** : « membre du foyer » ou « parent » ;
- **projet** : « chantier » ; **étape** : « jalon » ;
- **incident** : « sinistre » ;
- **charge récurrente** : « frais fixe » ;
- **tiers** : « intervenant » (artisan, assureur, banque, notaire, fournisseur).

### 2.4. Rôles et permissions

Les permissions sont préfixées par l'identifiant du module et contrôlées côté serveur :

| Permission (proposition) | Accordée à | Usage |
|---|---|---|
| `<module>.consulter` | Lecteur et plus | consulter le tableau de bord quotidien, la vue 3D, les photos de chantiers et le journal familial |
| `<module>.creer` | [[Contributeur]] et plus | créer un chantier, un relevé, une entrée de journal, un sinistre |
| `<module>.modifier` | [[Contributeur]] et plus | modifier les fiches, ajouter des photos Avant/Après, mettre à jour les jalons |
| `<module>.corbeille` | [[Contributeur]] et plus | placer un élément à la corbeille |
| `<module>.finances` | Gestionnaire et plus (à arbitrer, §9) | consulter et gérer les frais fixes, les tarifs énergétiques, le crédit immobilier et le ROI |
| `<module>.coffre` | Gestionnaire / Administrateur (à arbitrer, §9) | déposer, consulter et télécharger les actes notariés, contrats d'assurance et pièces sensibles |
| `<module>.statistiques` | [[Contributeur]] / Gestionnaire | accéder au générateur de statistiques multi-domaines et aux exports |
| `<module>.gerer` | Gestionnaire et plus | configurer les pièces/zones, importer la maquette 3D Sweet Home 3D, gérer les listes de valeurs et connecteurs domotiques |

---

## 3. Périmètre fonctionnel

### 3.1. Module 1 : Gestion de projets et travaux de rénovation

- **Fiches de chantiers dédiées (extensibles) :**
  - création et suivi d'un nombre illimité de projets de rénovation ou d'aménagement, avec pré-configuration des 5 chantiers prioritaires :
    1. **Remplacement de la chaudière gaz par une pompe à chaleur (PAC)** ;
    2. **Isolation des combles** ;
    3. **Mise en place de la domotique** (relevé des consommations d'eau, d'électricité, capteurs et automatisations) ;
    4. **Pose de panneaux photovoltaïques** ;
    5. **Enfouissement / pose d'une citerne d'eau** (récupération d'eau de pluie).
- **Jalons (milestones) :**
  - découpage de chaque chantier en étapes clés (étude / devis, démarches administratives et aides, commande matériel, travaux, mise en service, réception) ;
  - dates prévisionnelles vs dates réelles, statut (À venir, En cours, Terminé, En retard) et remontée automatique dans le bloc « À faire » du portail.
- **Suivi financier par chantier :**
  - saisie du budget prévisionnel, des devis retenus, des factures, des acomptes versés et des aides / primes perçues (MaPrimeRénov', CEE, aides locales) ;
  - calcul automatique du coût net à charge, du reste à payer et de l'écart entre le prévisionnel et le réel (par chantier et consolidé sur toute la maison).
- **Historique technique des travaux :**
  - journal chronologique des interventions réalisées, artisans / prestataires associés (tiers), références exactes du matériel posé, notices techniques et durées de garantie (constructeur, biennale, décennale) avec date de fin.
- **Photos de chantier et comparateur Avant / Après :**
  - galerie photo horodatée, classée par pièce/zone ou par jalon, avec prise de photo directe sur smartphone ;
  - **composant interactif Avant / Après :** sélection de deux clichés alignés (avant travaux / chantier terminé) avec bascule instantanée entre :
    - une **glissière interactive** (curseur de séparation horizontal ou vertical déplaçable à la souris ou au doigt) ;
    - un **curseur de fondu** (variateur d'opacité progressif de 0 % à 100 % entre les deux images).

### 3.2. Module 2 : Budget de la maison, tarifs énergétiques et crédit immobilier

- **Suivi des frais fixes (avec historisation complète) :**
  - enregistrement des charges récurrentes de la maison : assurance habitation, électricité, gaz, eau, taxe foncière, abonnement internet, contrats d'entretien ;
  - conservation de chaque changement de montant avec sa date d'effet afin d'analyser l'évolution des charges fixes année après année sans écraser le passé.
- **Historique des tarifs et de la fiscalité énergétique :**
  - référentiel historisé des prix unitaires par énergie et fluide :
    - **électricité :** prix du kWh (option Base, Heures Pleines / Heures Creuses, tarif d'obligation d'achat photovoltaïque) et prix de l'abonnement ;
    - **gaz :** prix du kWh et abonnement ;
    - **eau :** prix du litre / m³ (distribution, assainissement, redevances) ;
  - **suivi des taxes et contributions :** historisation des taux et montants de taxes sur l'énergie (accise sur l'électricité / TICFE, CTA, TVA, acheminement) pour distinguer dans les statistiques l'effet « volume consommé » de l'effet « hausse des tarifs et taxes ».
- **Suivi du crédit immobilier et de l'assurance emprunteur :**
  - **import et lecture d'échéanciers (format PDF / CSV) :** téléversement du tableau d'amortissement bancaire (et de l'échéancier d'assurance emprunteur si distinct) avec extraction structurée des lignes (numéro d'échéance, date, mensualité totale, part capital amorti, part intérêts, prime d'assurance, capital restant dû) et écran de validation avant enregistrement ;
  - **indicateurs dynamiques calculés à la date du jour :**
    - montant total déjà remboursé (décomposé en capital amorti, intérêts payés et assurance payée) ;
    - montant total encore dû à date (capital restant dû + intérêts et assurances restants) ;
    - nombre d'échéances déjà payées et nombre d'échéances restantes ;
    - **compte à rebours calendaire précis** jusqu'à la dernière échéance exprimé en **années, mois et jours restants**.
- **Calcul du retour sur investissement (ROI) énergétique :**
  - croisement automatique entre l'investissement net des travaux (PAC, isolation, solaire, citerne) et les gains constatés (baisse des kWh achetés, autoconsommation et revente photovoltaïque, m³ d'eau économisés valorisés au tarif historique).

### 3.3. Module 3 : Statistiques dynamiques et visualisations modernes

- **Tableaux de bord analytiques modulaires :**
  - rendu graphique moderne et interactif (courbes d'évolution, histogrammes empilés, graphiques en anneau, jauges de progression, comparatifs annuels) ;
  - mise à jour dynamique sans rechargement complet de la page à chaque changement de filtre.
- **Filtres combinables par domaine et période :**
  - sélecteur de domaines : **Travaux & Chantiers**, **Électricité**, **Gaz**, **Eau**, **Solaire**, **Crédit & Assurances**, **Frais fixes**, **Sinistres** ;
  - filtres temporels : mois en cours, année civile, 12 mois glissants, plage personnalisée ou « Depuis l'acquisition de la maison » ;
  - croisements analytiques prêts à l'emploi : coût global annuel de la maison par poste, évolution de la facture énergétique vs évolution du tarif du kWh et des taxes, courbe d'amortissement du crédit immobilier, rentabilité cumulée des équipements installés.
- **Accessibilité (RGAA) :**
  - chaque graphique dispose d'un titre explicite, d'une légende claire, de palettes accessibles et d'un tableau de données équivalent consultable et exportable en CSV.

### 3.4. Module 4 : Quotidien, lifestyle et tableau de bord domotique

- **Tableau de bord quotidien de la maison :**
  - vue synthétique de l'état de la maison au jour le jour : consommation d'eau (réseau et niveau/volume puisé dans la citerne), consommation d'électricité, production des panneaux photovoltaïques (autoconsommation vs injection réseau) et fonctionnement de la pompe à chaleur ;
  - indicateurs comparatifs (aujourd'hui vs hier, mois en cours vs même mois l'an passé).
- **Journal de bord « Vie de la maison » & mémoire familiale :**
  - fil chronologique convivial permettant aux membres de la famille de consigner les moments marquants, les anecdotes, les petits aménagements du jardin ou des pièces, associés à des photos.
- **Carnet d'entretien préventif :**
  - planification des opérations récurrentes liées aux équipements de la maison (entretien annuel de la PAC, nettoyage des filtres et crépines de la citerne d'eau, contrôle des onduleurs solaires, ramonage, entretien VMC) avec rappels automatiques dans « À faire ».

### 3.5. Module 5 : Historique des dégâts et sinistres

- **Registre chronologique des incidents :**
  - suivi complet des événements ayant touché la maison ou le terrain : **inondation**, **dégât des eaux**, **incendie**, **tempête / arbre tombé**, **grêle**, **panne majeure** ou autre sinistre.
- **Dossier structuré par sinistre :**
  - date et heure de survenance, zone / pièce impactée, circonstances détaillées ;
  - galerie photo dédiée (constat des dégâts initiaux puis suivi des remises en état) ;
  - suivi administratif et financier : numéro de dossier assureur, déclaration envoyée, rapport d'expertise, devis et factures de réparation, montant de l'indemnisation perçue et calcul du reste à charge réel.

### 3.6. Module 6 : Visualisation 3D (compatibilité Sweet Home 3D)

- **Visionneuse 3D interactive intégrée :**
  - moteur de rendu 3D web fluide permettant de manipuler la maquette de la maison (rotation orbitale, zoom, déplacement latéral, vue intérieure / vue aérienne) ;
  - gestion des niveaux / étages (sous-sol / citerne enterrée, rez-de-chaussée, combles, toiture solaire) et affichage/masquage des calques (toiture, murs, mobilier, équipements techniques).
- **Import depuis Sweet Home 3D :**
  - prise en charge directe des exports 3D standards générés depuis un projet **Sweet Home 3D** (`.sh3d` exporté en **OBJ + MTL** ou **glTF / GLB**).
- **Points d'intérêt interactifs (hotspots) :**
  - possibilité de placer des repères cliquables dans la scène 3D (ex. combles, local PAC, toiture photovoltaïque, emplacement de la citerne enterrée, zone d'un sinistre) ouvrant un panneau latéral avec les travaux liés, les photos Avant/Après, les relevés domotiques ou les documents du coffre-fort.

### 3.7. Module 7 : Coffre-fort numérique familial

- **Archivage centralisé et sécurisé des documents importants :**
  - espace dédié pour joindre, classer et conserver durablement les pièces patrimoniales de la maison :
    - **actes notariés** (acte d'achat, servitudes, bornage) ;
    - **contrats d'assurance** (multirisque habitation, assurance emprunteur, garantie dommage-ouvrage, attestations) ;
    - **diagnostics immobiliers** (DPE, amiante, plomb, électricité, gaz, assainissement) ;
    - **urbanisme** (permis de construire, déclarations préalables de travaux, conformité) ;
    - **finances & travaux** (offres de prêt, tableaux d'amortissement, devis signés, factures acquittées, certificats de garantie, notices).
- **Métadonnées et recherche :**
  - association d'un document à un chantier, un sinistre, un crédit, un équipement ou un tiers (notaire, assureur, artisan) ;
  - saisie de dates clés (date de signature, date d'échéance / renouvellement tacite, fin de garantie) et recherche plein texte.
- **Sécurité et cloisonnement :**
  - stockage chiffré hors racine publique, journalisation des consultations/téléchargements sensibles et contrôle d'accès strict par rôle (séparation entre la vue quotidienne familiale et l'accès administratif au coffre-fort).

---

## 4. Ergonomie : mobile d'abord et usage familial

Selon les standards d'interface du portail (mobile d'abord, icône **et** libellé sur les boutons, vouvoiement, accessibilité RGAA) :

- **Sur smartphone (usage terrain et quotidien) :**
  - ajout rapide de photos sur un chantier ou lors d'un sinistre directement depuis l'appareil photo ;
  - consultation immédiate du tableau de bord domotique quotidien et du compte à rebours du crédit ;
  - formulaires progressifs avec volets repliables pour les détails techniques.
- **Sur ordinateur / tablette (pilotage et analyse) :**
  - exploitation de la largeur d'écran pour le comparateur photo Avant / Après en grand format, la navigation 3D Sweet Home 3D, la lecture côte à côte des échéanciers PDF et le générateur de statistiques multi-domaines.

---

## 5. Exigences non fonctionnelles

- **Sécurité et confidentialité (`SECURITY.md`) :**
  - connexion obligatoire : aucune donnée de la maison, financière ou documentaire n'est publique ;
  - vérification stricte des permissions côté serveur sur chaque route et chaque téléchargement de fichier du coffre-fort ;
  - validation des formats téléversés (PDF, JPG, PNG, WebP, OBJ, MTL, GLB, glTF, CSV), contrôle du type MIME réel et limitation de taille ;
  - chiffrement au repos des pièces du coffre-fort et journalisation des accès.
- **Performance :**
  - chargement différé (lazy loading) des modèles 3D et des galeries haute définition afin de garantir une navigation instantanée sur mobile ;
  - mise en cache des agrégations statistiques et des courbes énergétiques.
- **Portabilité et sauvegarde :**
  - aucune dépendance propriétaire bloquante : exports complets des données (CSV/JSON) et sauvegarde intégrale des médias, plans 3D et documents PDF du coffre-fort (compatibilité **ID-43**).

---

## 6. Documentation et livrables attendus lors de la spécification

- `modules/maison_patrimoine/SPECIFICATION.md`, `MODULE.md` et `ROADMAP.md` ;
- schéma de base de données complet dans `DATABASE.md` avec migrations versionnées (chantiers, jalons, dépenses, médias Avant/Après, frais fixes, tarifs énergétiques et taxes, crédits et échéances, sinistres, relevés domotiques, scènes/repères 3D, documents du coffre) ;
- articles d'aide en ligne au vouvoiement pour chaque écran et assistant d'import PDF ;
- jeu de démonstration complet (maison familiale avec les 5 chantiers types, historique de tarifs kWh/eau/gaz, tableau d'amortissement de prêt, un sinistre archivé et une maquette 3D d'exemple).

---

## 7. Jalons envisagés

1. **Jalon 1 — Socle patrimonial, Coffre-fort & Chantiers :** gestion des pièces/zones, coffre-fort documentaire sécurisé (actes notariés, assurances), fiches des 5 chantiers prioritaires, jalons, suivi des coûts et comparateur photo Avant / Après (glissière et fondu).
2. **Jalon 2 — Budget fixe, Tarifs énergétiques, Crédit & Sinistres :** historisation des frais fixes, historique des tarifs (kWh, gaz, eau) et taxes, import PDF et suivi temps réel du crédit immobilier (remboursé, dû, années/mois/jours restants), registre des dégâts/sinistres et module de statistiques dynamiques.
3. **Jalon 3 — Domotique quotidienne & Maquette 3D :** tableau de bord quotidien des consommations et du solaire, carnet d'entretien préventif, journal familial et visionneuse 3D Sweet Home 3D avec points d'intérêt interactifs reliés aux fiches métier.

---

## 8. État de l'art : logiciels open source et solutions fermées étudiés

Aucun logiciel existant ne couvre à lui seul l'ensemble de ce périmètre fonctionnel (chantiers + avant/après + tarifs/taxes énergétiques + lecture d'échéanciers de crédit + sinistres + domotique + visionneuse Sweet Home 3D + coffre-fort notarié). Le tableau ci-dessous recense les solutions open source et propriétaires analysées lors de la conception :

| Logiciel / Projet | Modèle / Licence | Domaine principal | Forces clés | Limites par rapport au cahier des charges |
| :--- | :--- | :--- | :--- | :--- |
| **Home Assistant** | Open source (auto-hébergé) | Domotique & suivi énergétique | Référence pour les tableaux de bord quotidiens, capteurs eau/électricité/solaire et automatisations maison. | Ne gère ni les chantiers de rénovation, ni le crédit immobilier, ni les sinistres, ni le coffre notarié. |
| **Sweet Home 3D** | Open source (Desktop / Web) | Modélisation 2D/3D de maison | Modélisation accessible des plans de la maison, niveaux, mobilier et export 3D (OBJ/MTL) réutilisable sur le web. | Outil de dessin 3D pur, sans base de données travaux, budget, domotique ou documents. |
| **Paperless-ngx** | Open source (auto-hébergé) | Gestion électronique de documents (GED) | Numérisation, OCR automatique, classement par tags/correspondants et archivage pérenne des actes et contrats. | Aucun calcul financier (crédit, tarifs kWh, ROI), pas de suivi de chantier ni de 3D. |
| **Homebox** | Open source (auto-hébergé) | Inventaire & maintenance maison | Suivi des équipements domestiques, numéros de série, garanties, factures d'achat et lieux de stockage. | Orienté inventaire matériel ; ne couvre ni les gros travaux, ni la domotique, ni les échéanciers bancaires. |
| **HomeLogger** | Open source (auto-hébergé) | Carnet d'entretien domestique | Historisation des tâches de maintenance, interventions sur la maison et justificatifs associés. | Périmètre restreint à l'entretien courant ; pas de statistiques financières avancées ni de 3D. |
| **Firefly III** | Open source (auto-hébergé) | Gestion financière & budgets | Suivi précis des dépenses récurrentes, catégories, graphiques financiers et gestion de passifs/prêts. | Outil comptable pur : pas de lien avec les chantiers, les photos avant/après, la 3D ou la domotique. |
| **Vikunja** | Open source (auto-hébergé) | Gestion de projets & tâches | Jalons, listes de tâches, vues Kanban/Gantt utiles pour organiser un planning de travaux. | Généraliste ; ne gère pas les coûts détaillés par devis, les tarifs énergétiques ou les sinistres. |
| **Grocy** | Open source (auto-hébergé) | Gestion domestique & routines | Suivi des tâches récurrentes et de la vie pratique de la maison au quotidien. | Centré sur la logistique domestique (stocks, corvées), pas sur le patrimoine ni les travaux. |
| **Portails travaux grand public** *(ex. Travaux.com)* | Fermé / Propriétaire | Estimation & suivi de chantier | Guides de prix, mise en relation artisans et suivi basique de projet de rénovation. | Données hébergées chez un tiers, aucune personnalisation, pas de domotique ni de coffre familial. |
| **Coffres-forts numériques** *(ex. Digiposte, coffres bancaires)* | Fermé / Propriétaire | Archivage de documents sensibles | Haute sécurité légale pour actes notariés, contrats d'assurance et justificatifs officiels. | Écosystème fermé sans lien avec l'historique des travaux, les sinistres ou les statistiques maison. |
| **Suites domotiques fermées** *(ex. box constructeurs)* | Fermé / Propriétaire | Pilotage énergie & confort | Interface prête à l'emploi pour suivre la consommation et piloter le chauffage/solaire. | Dépendance au fabricant, pas d'historique détaillé des taxes/tarifs ni de gestion patrimoniale. |

---

## 9. Questions ouvertes à arbitrer avant spécification (`MAI-01`)

> **Arbitrées le 17/12/2026.** Les décisions, qui l'emportent sur les propositions ci-dessous, sont dans [`modules/maison_patrimoine/SPECIFICATION.md` §1](../../modules/maison_patrimoine/SPECIFICATION.md). Le tableau est conservé pour mémoire.

| # | Question | Options / Proposition par défaut |
|---|---|---|
| 1 | Identifiant et préfixe du module | Proposition : module **`maison_patrimoine`**, préfixe de tâches **`MAI`**. |
| 2 | Visibilité des données financières (crédit, frais fixes, coûts travaux) | Proposition : réservées aux **Gestionnaires et Administrateurs** (les Lecteurs voient la domotique, la 3D, les photos Avant/Après et le journal familial). |
| 3 | Accès au coffre-fort numérique (actes notariés, assurances) | Proposition : accès restreint aux **Administrateurs** (ou permission dédiée `<module>.coffre` attribuable nominativement). |
| 4 | Source des données domotiques | Proposition : saisie manuelle assistée + import CSV + connecteur API/webhook (compatible notamment avec un serveur **Home Assistant** existant). |
| 5 | Format privilégié pour la maquette 3D | Proposition : export **OBJ + MTL** (natif dans Sweet Home 3D) avec conversion automatique optionnelle vers **GLB** pour optimiser le chargement mobile. |
| 6 | Mutualisation avec les idées voisines | À arbitrer : visionneuse 3D commune avec **ID-45** et le jalon d'idées 11 (composant du noyau ou module partagé), coffre-fort documentaire commun avec **ID-11** (service du noyau plutôt que propre au module). |