# Module Maison & Patrimoine — « Blobora: Maison & Patrimoine »

**Version visée :** 1.0.0 · **Identifiant :** `maison_patrimoine` · **Préfixe des tâches :** `MAI` · **Statut :** spécification validée par Eric le 17/12/2026 (MAI-01)

Module de **suivi d'une maison familiale** : travaux et leurs coûts, photos Avant / Après, documents importants, entretien, sinistres, charges, énergie, crédit immobilier, relevés quotidiens et maquette 3D. Il est livré par étapes ; la version 1.0.0 couvre les **pièces et les chantiers**.

Origine : idée **ID-48** (cahier des charges, [`docs/idees/ID-48-maison-patrimoine.md`](../../docs/idees/ID-48-maison-patrimoine.md)). Licence : AGPL-3.0-or-later, comme le portail. Module officiel, auteur Eric Fourchon.

Cette spécification décrit le comportement. Le schéma des données sera écrit dans `DATABASE.md`, avec ses migrations, dans chaque tâche qui le crée. Le §4 est assez détaillé pour coder la version 1.0.0 ; les sections des lots suivants (§5 à §12) fixent les règles et les calculs, et seront relues au début de leur tâche.

---

## 1. Décisions

### 1.1. Décisions d'Eric du 17/12/2026 (ouverture de MAI-01)

| Sujet | Décision |
|---|---|
| Montants (coûts, crédit, frais fixes, tarifs, indemnisations) | Visibles des **gestionnaires et administrateurs** seulement. Les autres membres voient les chantiers, les photos, le journal de la maison et les relevés, **sans aucun montant** |
| Coffre-fort | **Gestionnaires et administrateurs** : consulter, déposer, télécharger (la fiche proposait les administrateurs seuls) |
| Mutualisation | Le **coffre documentaire chiffré est un service du noyau**, réutilisable par ID-11 ; la **visionneuse 3D reste dans le module** jusqu'au lancement d'ID-45 (ADR 0060) |
| Premier lot | Version 1.0.0 = **pièces, chantiers, jalons, coûts, photos et comparateur Avant / Après**. Le coffre-fort vient ensuite |

### 1.2. Propositions de la fiche ID-48 reprises telles quelles

Eric peut les revoir à la relecture.

| Sujet | Retenu |
|---|---|
| Identité (question 1) | Module `maison_patrimoine`, tâches `MAI`, adresses `/maison-patrimoine/…`, dossier `src/Modules/Maison_patrimoine/` |
| Relevés (question 4) | Saisie assistée et import CSV d'abord, puis connecteur compatible avec Home Assistant |
| Maquette 3D (question 5) | Export OBJ + MTL de Sweet Home 3D, ou GLB |

### 1.3. Choix de cette spécification, à relire

- **Une seule maison** par portail. Une résidence secondaire ou un bien locatif demanderait une évolution.
- [[contributeur]] = « parent », comme dans les autres modules familiaux (la fiche laissait le choix avec « membre du foyer »).
- Les cinq chantiers prioritaires de la fiche sont des **modèles** proposés à la création, et non des chantiers créés d'office (§4.2.1).
- « En retard » est **calculé** à partir des dates, jamais saisi (§4.3).
- La recherche dans le coffre porte sur le titre et les métadonnées, **pas sur le texte des documents** : indexer leur contenu en clair annulerait le chiffrement (§5). C'est un écart avec la fiche, qui demandait une recherche plein texte.
- La conversion automatique OBJ vers GLB n'est pas faite par le serveur : l'hébergement mutualisé visé n'a pas d'outil pour cela (§12).
- L'import d'un échéancier commence par le **CSV** ; la lecture de PDF est une tâche séparée (§9.3).

### 1.4. Décisions d'Eric du 18/12/2026 (suite du module)

| Sujet | Décision |
|---|---|
| Ordre | MAI-07, puis MAI-09, puis les autres tâches ; **MAI-03 n'est pas traitée** pour le moment |
| MAI-08 | **Reportée** : elle attend CORE-65 et des échéanciers anonymisés fournis par Eric. MAI-07 livre l'import CSV |
| MAI-09 | Relevés au plus **journaliers**, **tous conservés** : aucun détail plus fin, aucune agrégation automatique. **Aucune donnée de démonstration** pour les compteurs et les relevés |
| MAI-11 | **Le portail interroge Home Assistant** (tâche planifiée, jeton chiffré) ; CORE-50 n'est pas nécessaire |
| MAI-12 | Rendu par **three.js** (licence MIT), embarqué dans `public/assets/vendor/` et crédité dans « À propos » |

Choix de MAI-07, sans effet sur les décisions ci-dessus : un portail peut suivre **plusieurs crédits** (prêt principal, prêt à taux zéro…) ; l'échéancier s'importe d'un fichier CSV ou d'un tableau **collé** depuis un tableur, avec le même aperçu.

## 2. Ce que le noyau prend en charge

Le module ne réécrit aucune fonction du noyau.

| Besoin | Pris en charge par |
|---|---|
| Comptes, connexion, rôles, contrôle des droits | Noyau (`Policy`, rôles Lecteur, [[Contributeur]], Gestionnaire, Administrateur) |
| Artisans, assureurs, notaires, banques, fournisseurs d'énergie | **Tiers** du noyau ; le module apporte les qualités « Artisan », « Assureur », « Notaire », « Établissement prêteur » (`qualites_tiers`, ADR 0055). « Fournisseur » existe déjà dans le noyau et sert aussi à l'énergie |
| Types de travaux, postes de dépense, types de sinistre, catégories de documents | **Listes de valeurs** du noyau |
| Champs propres à une maison | **Champs personnalisés** du noyau sur la fiche du chantier |
| Photos | **Service de photos** du noyau : type vérifié, ré-encodage, suppression des métadonnées dont le GPS, miniature, visionneuse |
| Documents PDF | **Service de fichiers** du noyau, étendu par **CORE-65** |
| Coffre chiffré | **Coffre documentaire** du noyau, **CORE-67** (ADR 0060) |
| Historique | **Journal** du noyau, en ajout seul, dans la même transaction que l'écriture |
| Suppression | **Corbeille** du noyau |
| Démonstration | **Jeu de démonstration** du noyau |
| Accueil | **Espace**, **tuile**, **« À faire »**, **actions rapides**, **recherche globale** |
| Import régulier des relevés | **Planificateur** du noyau |
| Export et sauvegarde | Export CSV des listes ; sauvegarde complète du portail. L'archive autonome du module relève d'**ID-43** |
| Aide | Dossier `Aide/fr/` du module |

Le module ne déclare **aucune dépendance** envers un autre module.

## 3. Données prévues

Description fonctionnelle. Toutes les données portent la marque de démonstration ; celles qu'on édite par formulaire portent une version (conflit → 409 et message clair). Les montants sont en euros, TTC, exacts au centime ; aucun calcul en virgule flottante.

| Donnée | Contenu | Tâche |
|---|---|---|
| **Pièce ou zone** | nom, niveau (sous-sol, rez-de-chaussée, étage, combles, toiture, extérieur), ordre, active / archivée | MAI-02 |
| **Chantier** | titre, type de travaux, description, état, dates prévues et réelles, budget prévisionnel, pièces concernées (0 à n), corbeille | MAI-02 |
| **Jalon** | chantier, libellé, ordre, date prévue, date de début réelle, date de fin réelle, commentaire | MAI-02 |
| **Ligne financière** | chantier, nature (devis, facture, avoir, paiement, aide), libellé, tiers, référence, date, montant, état propre à la nature, devis lié | MAI-02 |
| **Photo de chantier** | chantier, photo du noyau, moment (avant, pendant, après), date de prise de vue, pièce, jalon, légende | MAI-02 |
| **Cahier des charges**, **rubrique** | réglages du plan joint ; titre, texte mis en forme, photo du chantier, ordre | MAI-13 |
| **Comparaison** | chantier, photo avant, photo après, titre, ordre | MAI-02 |
| **Document** | document du coffre du noyau, titre, catégorie, dates clés, rattachements | MAI-03 |
| **Équipement**, **intervention**, **entretien** | matériel posé, garanties, historique technique, opérations récurrentes | MAI-04 |
| **Sinistre**, **entrée du journal de la maison** | dossier d'incident ; mémoire familiale | MAI-05 |
| **Frais fixe**, **tarif**, **taxe** | valeurs datées, jamais écrasées | MAI-06 |
| **Crédit**, **échéancier**, **échéance** | versions successives d'un échéancier | MAI-07 |
| **Compteur**, **relevé** | index ou consommation de période | MAI-09 |
| **Maquette**, **repère** | scène 3D et points d'intérêt | MAI-12 |

## 4. Version 1.0.0 — Pièces et chantiers (MAI-02)

### 4.1. Pièces et zones — *Administration → Maison & Patrimoine*

- Permission `maison_patrimoine.gerer`. Ajouter, renommer, changer de niveau, ordonner, archiver, réactiver.
- Aucune pièce n'est créée d'office ; un écran vide propose d'ajouter d'un coup une sélection courante (salon, cuisine, chambre, salle de bain, combles, garage, toiture, jardin…).
- Une pièce utilisée ne se supprime pas : elle s'archive. Elle n'est alors plus proposée, mais reste affichée là où elle sert.

### 4.2. Chantiers

#### 4.2.1. Création

Seul le **titre** est obligatoire (150 caractères). Tout le reste se complète plus tard.

La création propose un **modèle**, facultatif, qui remplit le type de travaux et les jalons (modifiables ensuite) :

| Modèle | Jalons proposés |
|---|---|
| Remplacement de la chaudière par une pompe à chaleur | Étude et devis · Aides · Commande · Dépose et pose · Mise en service · Réception |
| Isolation des combles | Étude et devis · Aides · Travaux · Réception |
| Domotique | Choix du matériel · Commande · Installation · Mise en service |
| Panneaux photovoltaïques | Étude et devis · Démarches d'urbanisme · Aides · Commande · Pose · Raccordement · Mise en service |
| Abri à vélos (MAI-13) | Conception et mesures · Démarches d'urbanisme · Commande · Fondations et plancher · Murs et charpente · Étanchéité et toit végétalisé · Bardage, portes et rampe · Réception ; ouvre aussi un cahier des charges avec son plan (§4.8) |
| Citerne d'eau de pluie | Étude et devis · Démarches · Terrassement · Pose · Raccordement · Mise en service |
| Chantier vide | aucun |

Un modèle ne contient ni date, ni montant, ni conseil sur les aides ou la réglementation.

#### 4.2.2. État

| État | Règle |
|---|---|
| **Envisagé** | par défaut |
| **En cours** | choisi, ou proposé quand un premier jalon commence |
| **Terminé** | choisi ; exige une date de fin réelle. Des jalons non terminés déclenchent un avertissement, pas un refus |
| **Abandonné** | choisi ; motif obligatoire. Les factures reçues et les acomptes versés restent comptés (§4.4.2) |

Un chantier terminé ou abandonné peut être rouvert ; chaque changement est journalisé.

#### 4.2.3. Liste et fiche

- **Liste** : cartes (photo principale, titre, état, avancement, prochain jalon) ou tableau. Filtres : état, type de travaux, pièce, année, « avec jalon en retard ». Recherche sur le titre et la description. Filtres reflétés dans l'adresse, 24 chantiers par page.
- **Fiche** : résumé, **Jalons**, **Photos**, **Comparaisons**, **Coûts** (seulement avec la permission `finances`), **Historique**.
- **Avancement** = jalons terminés / jalons du chantier, affiché en nombre et en barre. Sans jalon, rien n'est affiché.
- **Corbeille** : un chantier à la corbeille disparaît des listes, de la recherche, de « À faire » et des totaux. Restauration et suppression définitive : permissions de la corbeille du noyau. La suppression définitive retire jalons, lignes, photos et comparaisons ; un fichier n'est effacé que s'il n'est plus référencé ; le journal reste.

### 4.3. Jalons

- Ajouter, modifier, ordonner (boutons « Monter » / « Descendre », utilisables au clavier), supprimer.
- Actions directes : **« Commencer »** et **« Terminer »**, qui posent la date du jour, modifiable.
- État **calculé**, dans cet ordre :
  1. **Terminé** si la date de fin réelle est renseignée ;
  2. **En retard** si la date prévue est passée (strictement avant aujourd'hui) ;
  3. **En cours** si la date de début réelle est renseignée ;
  4. **À venir** sinon.
- La date de fin ne peut précéder la date de début ; une date réelle n'est jamais dans le futur.
- Les jalons en retard, et ceux prévus dans les 7 jours, figurent dans « À faire » pour qui peut modifier, sauf si le chantier est terminé, abandonné ou à la corbeille.

### 4.4. Coûts d'un chantier

Réservés à `maison_patrimoine.finances`, en lecture comme en écriture.

#### 4.4.1. Lignes

| Nature | États | Remarque |
|---|---|---|
| **Devis** | Reçu, Retenu, Refusé ; case « Soldé » | « Soldé » : plus aucune facture n'est attendue pour ce devis |
| **Facture** | — | peut être liée à un devis retenu |
| **Avoir** | — | se déduit des factures ; peut être lié à un devis |
| **Paiement** | — | acompte ou solde ; peut être lié à un devis |
| **Aide** | Demandée, Accordée, Perçue, Refusée | prime, subvention |

Chaque montant saisi est strictement positif ; c'est la nature qui donne le sens du calcul. Le tiers, la référence et la date sont facultatifs, sauf la date d'un paiement et d'une aide perçue.

#### 4.4.2. Calculs

Règles du domaine, testées unitairement :

- **Facturé** = factures − avoirs.
- **Coût attendu** = pour chaque devis retenu : le facturé lié si le devis est soldé, sinon le plus grand du montant du devis et du facturé lié ; plus le facturé sans devis.
- **Payé** = somme des paiements.
- **Reste à payer** = coût attendu − payé. Un résultat négatif s'affiche « Trop-perçu par l'artisan ».
- **Aides perçues** = aides à l'état Perçue ; **aides attendues** = aides à l'état Accordée. Une aide seulement demandée n'entre dans aucun calcul.
- **Coût net à charge** = coût attendu − aides perçues. Le coût net après aides attendues est affiché à part, jamais confondu avec lui.
- **Écart** = coût attendu − budget prévisionnel, en euros et en pourcentage, seulement si un budget est saisi.
- Pour un chantier **abandonné**, les travaux prévus mais non facturés ne comptent plus ; **les factures reçues restent dues**. Le coût attendu est la somme, pour chaque devis puis pour les lignes sans devis, du facturé s'il existe au moins une facture, sinon du payé (acompte versé sans facture). Le reste à payer et le coût net suivent les règles ci-dessus.

Exemple de contrôle : budget 12 000 € ; devis retenu 11 500 €, non soldé ; facture liée 4 000 € ; facture sans devis 300 € ; paiements 4 300 € ; aide perçue 2 000 € ; aide accordée 1 500 €. Coût attendu 11 800 €, reste à payer 7 500 €, coût net 9 800 € (8 300 € après aides attendues), écart −200 € (−1,7 %).

Exemple d'abandon : devis A retenu 10 000 €, facture liée 4 000 €, paiement lié 1 000 € ; devis B retenu 3 000 €, sans facture, acompte lié 500 €. Après abandon : coût attendu 4 500 €, payé 1 500 €, reste à payer 3 000 €.

#### 4.4.3. Vue consolidée

Page « Coûts des travaux » : mêmes totaux pour l'ensemble des chantiers, filtrables par état, type et année, avec le détail par chantier et l'export CSV. Les chantiers envisagés sont présentés à part : ils ne s'ajoutent pas aux dépenses engagées.

#### 4.4.4. Pièces jointes financières

Avant CORE-65, le module n'accepte ni devis ni facture en fichier, et l'aide l'indique. Le dépôt arrive avec le coffre (MAI-03).

### 4.5. Photos et comparateur Avant / Après

#### 4.5.1. Photos

- Ajout de plusieurs photos à la fois (10 par envoi, 100 par chantier), prise directe sur smartphone. Formats JPEG, PNG, WebP.
- Pour chaque photo : moment (**Avant**, **Pendant**, **Après** ; « Pendant » par défaut, choisi une fois pour tout l'envoi), date de prise de vue (date du jour par défaut : les métadonnées de la photo sont effacées par le noyau), pièce, jalon, légende.
- Galerie classée par date, filtrable par moment, pièce et jalon. Une photo principale illustre le chantier.
- Rappel sous le champ et dans l'aide : ne pas photographier un devis ou une facture ici, car **tous les membres voient les photos**.

#### 4.5.2. Comparateur

- Une **comparaison** associe deux photos du même chantier. Le formulaire propose d'abord une photo « Avant » et une photo « Après » de la même pièce.
- Deux modes, changés d'un bouton sans recharger la page :
  - **Glissière** : séparation déplaçable à la souris, au doigt ou au clavier, horizontale ou verticale ;
  - **Fondu** : opacité de 0 à 100 %.
- Les deux images occupent le même cadre, celui de la photo « Après » ; l'autre est recadrée au centre. Si leurs proportions diffèrent de plus de 10 %, un message le signale.
- **Accessibilité** : chaque réglage est un curseur natif (`input type="range"`) avec libellé et valeur annoncée ; textes de remplacement issus des légendes.
- **Sans script** : les deux photos s'affichent côte à côte, ou l'une sous l'autre sur smartphone, avec leurs titres.
- Le composant est écrit dans le module, sans bibliothèque tierce ni script en ligne (CSP).
- Une photo utilisée dans une comparaison ne se supprime qu'après confirmation, qui retire aussi la comparaison.

### 4.6. Accueil et espace

- **Espace « Maison & Patrimoine »** : chantiers en cours, jalons à venir et en retard, dernières photos ; le résumé des coûts seulement avec `finances`.
- **Tuile** : nombre de chantiers en cours et prochain jalon.
- **Actions rapides** : « Ajouter un chantier », « Ajouter des photos ».
- **Recherche globale** : titre et description des chantiers. Jamais un montant ni une référence de facture.

### 4.7. Historique et montants

Le journal ne doit pas révéler un montant à qui n'y a pas droit :

- les lignes financières et le budget prévisionnel ont leur propre type d'entité dans le journal (`maison_patrimoine.finance`), distinct de celui du chantier ;
- l'historique affiché sur la fiche n'inclut ce type que pour un compte qui a `finances` ;
- le journal ne contient que l'identifiant d'un tiers (`T-12`), jamais son nom (ADR 0016).

### 4.8. Cahier des charges (MAI-13)

Demandé par Eric le 21/12/2026. Un cahier au plus par chantier, ouvert à la demande ou par le modèle « Abri à vélos ».

- **Droits** : lecture, planches et PDF avec `consulter`, écriture avec `modifier`. Le cahier est lu par tous et remis à des artisans : il ne contient **aucun montant**, et l'écran le rappelle à qui l'écrit.
- **Rubriques** : 40 au plus, ordonnées ; titre (150 caractères), texte (10 000 caractères), une photo du même chantier. Mise en forme légère : ligne vide, `- ` liste, `# ` sous-titre, `| a | b |` tableau de 6 colonnes au plus. Tout est échappé à l'affichage. Une rubrique vide n'est pas imprimée.
- **Plan paramétrable** : abri en ossature bois sur plots, porte large, rampe, toit végétalisé à une pente. Seize réglages bornés côté serveur (dimensions, porte, pente, substrat, neige, plancher, rampe, plots, deux engins). Sept planches A3 : plan au sol, plots et plancher, façades, coupe, murs à plat, toiture, débit et fournitures. Échelle normalisée choisie selon les dimensions et indiquée sur chaque vue.
- **Prédimensionnement** : chevrons, linteau, poutres, solives et plots sont choisis dans les sections courantes, en contrainte et en flèche. Si aucune ne convient, le plan est refusé avec le réglage à changer. Il ne remplace pas une note de calcul : l'avertissement figure à l'écran, dans le PDF et sur les planches.
- **PDF** : rubriques et photos en A4, planches en A3, calculé à chaque demande et jamais enregistré. Écrit sans dépendance ; CORE-65 le remplacera s'il convient.
- **Maquette 3D (MAI-14, demandée par Eric le 21/12/2026)** : tirée des mêmes cotes que les planches, 11 calques, calculée à chaque demande et jamais enregistrée. Visionneuse dans la page (three.js, chargé au clic) et fichier COLLADA (`.dae`) pour SketchUp. Même droit que les planches (`consulter`).
- **Historique** : sur le chantier, un événement par réglage ou champ changé.
- **Abri sur cuve enterrée et abri renforcé (MAI-15, demandée par Eric le 22/12/2026)** : trois réglages s'ajoutent au plan, sans migration ; un cahier existant garde les plots.
  - *Fondations* : « plots » ou « pieux au-dessus d'une cuve enterrée ». La cuve est saisie : longueur, largeur, hauteur, couverture de terre, diamètre et position du regard ; la 4rain PROMO 4100 L (3250 × 1240 × 1380, regard Ø 580 à 578 du bout) est proposée. La cuve est centrée sous l'abri. Deux files de pieux acier Ø 114 à 1 m au moins du flanc de la cuve portent des poutres IPE (180 au moins, choisies en contrainte et en flèche) ; rien ne s'appuie sur la cuve. Le regard est sous une trappe du plancher, entre deux poutres. Le plan est refusé, avec le réglage à changer, si les pieux sortent de plus de 300 de l'ossature, si la fouille touche les appuis de la rampe, si le regard sort de la cuve ou tombe sur une poutre (la trappe laisse au moins 100 de solive coupée jusqu'à la poutre suivante), ou s'il reste moins de 80 sous l'acier.
  - *Situation* (avec la cuve) : côté de la maison face à la porte (gauche ou droite) et distance entre la façade et le bardage de l'abri, de 1 à 15 m. Elle donne le tracé de l'arrivée d'eau et du trop-plein et les points à contrôler sur place.
  - *Abri renforcé contre le vol* (oui ou non, avec plots comme avec cuve) : OSB 18 au lieu de 12, tôle d'acier dans les vantaux, battue en cornière, serrure 3 points, pentures anti-dégondage, deux ancrages au sol pour les antivols.
  - Avec la cuve, neuf planches : plan, pieux et plancher, cuve et fouille, façades, coupe, murs, toiture, débit, situation. La maquette 3D montre pieux, poutres, cuve, trappe et façade de la maison. Le cahier ne contient toujours aucun montant : l'annexe de prix du plan local n'est pas reprise.

## 5. Coffre-fort de la maison (MAI-03)

- S'appuie sur **CORE-65** (PDF) et **CORE-67** (coffre chiffré). Le module ne chiffre rien lui-même et n'écrit aucun document hors du service du noyau.
- **Permission** `maison_patrimoine.coffre` : sans elle, ni l'existence, ni le titre, ni le nombre des documents ne sont révélés.
- **Catégories** (liste de valeurs) : Acte notarié, Assurance, Diagnostic, Urbanisme, Prêt, Devis, Facture, Garantie, Notice, Autre.
- **Métadonnées** : titre (obligatoire), catégorie, tiers, date du document, date d'échéance ou de fin de garantie, reconduction tacite, notes, rattachement facultatif à un chantier ; puis à un équipement, un sinistre ou un crédit quand ces lots existent.
- **Formats** : PDF, JPEG, PNG, WebP.
- **Recherche** sur le titre, la catégorie, le tiers, les dates et les notes.
- **Accès journalisé** : dépôt, consultation, téléchargement, remplacement et suppression, avec le compte et la date.
- **« À faire »** : échéances dans les 60 jours, pour qui a `coffre` seulement.
- Devis et factures d'un chantier sont des documents du coffre, ouverts depuis la ligne financière.
- L'aide et l'écran préviennent que le portail ne remplace **ni l'original papier ni un coffre-fort à valeur probante**.

## 6. Équipements, interventions et entretien (MAI-04)

- **Équipement** : nom, pièce, chantier d'origine, marque, modèle, numéro de série, date de pose, garanties (nature, début, durée en mois ; la **fin est calculée**).
- **Intervention** : date, équipement ou chantier, tiers, description, photos. Un coût éventuel suit la permission `finances`.
- **Entretien préventif** : opération, équipement, fréquence en mois, dernière réalisation, **prochaine date calculée**. « Fait » crée une intervention et recalcule la date à partir de la réalisation réelle.
- **« À faire »** : entretiens dus dans les 15 jours ou en retard ; garanties qui finissent dans les 60 jours.

## 7. Sinistres et journal de la maison (MAI-05)

- **Sinistre** : type (inondation, dégât des eaux, incendie, tempête ou arbre tombé, grêle, panne majeure, autre), date et heure, pièces, circonstances, photos du constat puis de la remise en état, état (Ouvert, Déclaré, Expertisé, Indemnisé, Clos).
- Le **suivi d'assurance** (numéro de dossier, expertise, dépenses, indemnisation) est réservé à `finances`. **Reste à charge** = dépenses de réparation − indemnisations perçues.
- **Journal de la maison** : entrées datées avec texte et photos, visibles de tous les membres. L'auteur modifie et supprime les siennes ; un gestionnaire peut toutes les mettre à la corbeille. Il est distinct du journal technique du noyau et porte toujours son nom complet à l'écran.

## 8. Frais fixes et tarifs de l'énergie (MAI-06)

Tout ce lot est réservé à `finances`.

- **Frais fixe** : libellé, catégorie, tiers, périodicité, montants successifs avec leur **date d'effet**. Un nouveau montant n'écrase jamais l'ancien. Total d'une période = somme des échéances qui y tombent.
- **Tarif** : énergie (électricité, gaz, eau, rachat solaire), option (Base, Heures pleines, Heures creuses), prix unitaire TTC (kWh ou m³), abonnement mensuel, date d'effet. Pour une même énergie et une même option, un tarif court jusqu'au suivant : pas de trou ni de chevauchement.
- **Taxes** : détail facultatif du prix TTC (accise, CTA, TVA, acheminement, redevances), pour information. Le module ne fournit aucun taux : l'utilisateur recopie sa facture.
- **Effet volume et effet prix** entre deux périodes, pour un volume V et un prix moyen P : effet volume = (V₁ − V₀) × P₀ ; effet prix = (P₁ − P₀) × V₁. Leur somme égale exactement l'écart de dépense.

Décisions d'Eric du 17/12/2026 (ouverture de MAI-06) :
- **Échéances** déduites de la date de la première échéance, de la périodicité (mensuelle, bimestrielle, trimestrielle, semestrielle, annuelle) et d'une date de fin facultative (résiliation). Une échéance du 31 tombe le dernier jour des mois plus courts.
- **Catégories** des frais fixes : liste de valeurs du portail, modifiable par les gestionnaires, comme les types de travaux.
- **Effets volume et prix** : calcul écrit et testé dans MAI-06 ; l'écran qui l'utilise vient avec les relevés (MAI-09, MAI-10), qui fournissent les volumes. Au centime, l'effet volume est arrondi et l'effet prix en est le complément : la somme reste exacte.
- **Aucun rappel** dans « À faire » pour les frais fixes.

## 9. Crédit immobilier (MAI-07, MAI-08)

Tout ce lot est réservé à `finances`.

### 9.1. Saisie et import

- **Crédit** : établissement (tiers), libellé, capital emprunté, date de début, assurance comprise ou séparée.
- **Échéancier** importé d'un **CSV** : choix des colonnes (numéro, date, capital, intérêts, assurance, capital restant dû), aperçu, puis validation explicite. Rien n'est enregistré avant.
- **Contrôles** : dates croissantes ; somme du capital amorti égale au capital emprunté et capital restant dû cohérent ligne à ligne, à 1 € près. Un écart est montré et doit être confirmé.
- L'échéancier d'assurance séparé s'importe de la même façon ; les deux s'additionnent par date.
- Un remboursement anticipé ou une renégociation s'enregistre par un **nouvel échéancier avec sa date d'effet** ; l'ancien est conservé et sert pour les échéances antérieures.

### 9.2. Indicateurs à la date du jour

- **Échéances payées** : celles dont la date est passée ou du jour. Le module suppose qu'elles ont été payées, et l'écran le dit.
- **Déjà remboursé** : capital, intérêts et assurance des échéances payées, puis total.
- **Encore dû** : capital, intérêts et assurance des échéances restantes, puis total.
- **Échéances** payées et restantes, en nombre.
- **Compte à rebours** jusqu'à la dernière échéance en années, mois et jours calendaires ; « Crédit terminé » ensuite.

Ces indicateurs sont une aide de suivi. Le décompte de la banque fait foi, et l'écran l'indique.

### 9.3. Lecture d'un échéancier PDF (MAI-08)

Les tableaux d'amortissement diffèrent d'une banque à l'autre et peuvent être de simples images. La tâche commence par évaluer une bibliothèque PHP (licence, poids, sécurité, fonctionnement sans commande système) sur des échéanciers anonymisés fournis par Eric. Le résultat passe **toujours** par l'écran de validation du §9.1. Un PDF non reconnu ramène à l'import CSV, avec un message clair. La reconnaissance de caractères est hors périmètre.

## 10. Relevés, statistiques et rentabilité (MAI-09, MAI-10)

### 10.1. Relevés (MAI-09)

- **Compteur** : énergie ou fluide, unité (kWh, m³), type (**index** cumulé ou **consommation** de période). Compteurs solaires distincts : production, injection.
- Saisie manuelle ou import CSV (aperçu, doublons signalés, tout ou rien). Un index inférieur au précédent est refusé, sauf « Changement de compteur ».
- **Tableau de bord quotidien** : eau, électricité, production solaire, **autoconsommation** = production − injection ; aujourd'hui et hier, mois en cours et même mois de l'an passé. Une donnée absente s'affiche « Pas de relevé », jamais zéro.
- Les **volumes** sont visibles de tous ; leur valeur en euros exige `finances`.

### 10.2. Statistiques (MAI-10)

- Domaines : travaux, électricité, gaz, eau, solaire, crédit et assurances, frais fixes, sinistres. Périodes : mois, année, 12 mois glissants, plage libre, depuis l'acquisition.
- Les domaines chiffrés en euros n'apparaissent que pour `finances` ; un filtre passé dans l'adresse sans ce droit est ignoré.
- **Accessibilité** : chaque graphique a un titre, une légende, des couleurs jamais seules porteuses de l'information et un tableau de valeurs équivalent, exportable en CSV. Mise à jour sans rechargement, et bouton « Appliquer » sans script.

### 10.3. Rentabilité énergétique (MAI-10)

- **Investissement** = coût net à charge du chantier (§4.4.2).
- **Gain d'économie** = (consommation de référence − consommation observée) × tarif de la période observée. La référence est la consommation des 12 mois qui précèdent la mise en service.
- **Gain solaire** = autoconsommation × tarif d'achat + injection × tarif de rachat.
- **Durée d'amortissement** = investissement ÷ gain annuel moyen ; non calculée si le gain est nul ou négatif, ou s'il manque 12 mois de référence ou 12 mois d'observation.
- Présentée comme une **estimation** : elle ne corrige ni la météo, ni les changements d'usage, ni l'effet croisé de deux chantiers.

## 11. Connecteur domotique (MAI-11)

- Compatible avec **Home Assistant** en premier, derrière une interface du module qui permet d'autres sources.
- Deux sens possibles, à trancher au début de la tâche : le portail interroge Home Assistant (il doit pouvoir le joindre), ou Home Assistant envoie ses relevés au portail (demande **CORE-50**, API d'écriture authentifiée). Pour un portail hébergé et une maison derrière une box, seul le second évite d'exposer Home Assistant sur Internet.
- **Lecture seule** : le module ne pilote aucun équipement. Le pilotage relève d'ID-45.
- Jeton chiffré par le `Chiffreur` du noyau, jamais réaffiché ni journalisé. Adresse saisie par un administrateur, délai et taille de réponse limités. Effet déclaré dans `module.json`, retenu hors production.

## 12. Maquette 3D (MAI-12)

- **Formats** : GLB, ou archive ZIP contenant OBJ, MTL et textures JPEG ou PNG. Le fichier `.sh3d` n'est pas lu : l'aide explique comment l'exporter depuis Sweet Home 3D.
- **ZIP** : liste blanche d'extensions, nombre de fichiers et taille décompressée limités, chemins absolus ou contenant `..` refusés.
- **Visionneuse** : rotation, zoom, déplacement, niveaux et calques affichables ; chargée seulement à l'ouverture, avec le poids annoncé sur mobile. La bibliothèque de rendu est choisie, justifiée et créditée dans la PR de la tâche ; elle est embarquée, jamais chargée d'un autre site.
- **Repères** vers une pièce, un chantier, un équipement ou un sinistre. Le panneau ouvert applique les droits du compte ; un repère vers un document du coffre n'apparaît qu'avec `coffre`.
- **Équivalent accessible** : la liste des repères donne les mêmes liens, sans la 3D.

## 13. Droits

| Permission | Accordée à | Usage | Tâche |
|---|---|---|---|
| `maison_patrimoine.consulter` | Lecteur et plus | chantiers, jalons, photos, comparaisons ; puis équipements, sinistres, journal de la maison, volumes relevés, maquette ; jamais de montant | MAI-02 |
| `maison_patrimoine.creer` | [[Contributeur]] et plus | ajouter un chantier ; puis un sinistre, un relevé, une entrée du journal | MAI-02 |
| `maison_patrimoine.modifier` | [[Contributeur]] et plus | fiches, jalons, photos, comparaisons | MAI-02 |
| `maison_patrimoine.corbeille` | [[Contributeur]] et plus | mettre à la corbeille | MAI-02 |
| `maison_patrimoine.finances` | Gestionnaire et plus | voir et gérer tous les montants, et leur export | MAI-02 |
| `maison_patrimoine.gerer` | Gestionnaire et plus | pièces, listes de valeurs, réglages | MAI-02 |
| `maison_patrimoine.coffre` | Gestionnaire et plus | documents du coffre | MAI-03 |

- La permission `statistiques` de la fiche n'est pas reprise : `consulter` et `finances` suffisent à dire ce que chacun voit.
- Chaque permission est vérifiée **côté serveur** par `Policy`, avant toute lecture sensible et toute écriture.
- Sans `finances`, **aucun montant ne sort du serveur** : ni page, ni fragment, ni export, ni recherche, ni historique, ni « À faire ». Le formulaire du chantier n'affiche pas le budget prévisionnel ; s'il est envoyé malgré tout, il est refusé (403).
- Mettre à la corbeille un chantier qui porte des lignes financières exige aussi `finances` ; le refus invite à s'adresser à un gestionnaire, sans donner de montant.
- Les droits nominatifs relèvent d'ID-52. Les permissions ci-dessus n'auront pas à changer.

## 14. Vocabulaire, aide et démonstration

- **Vocabulaire** : [[contributeur]] = « parent » / « parents » / « un parent ». Écrans : « chantier », « jalon », « pièce », « intervenant », « sinistre », « frais fixe ». Chaînes dans `translations/fr/maison_patrimoine.php`, au vouvoiement.
- **Aide** (`src/Modules/Maison_patrimoine/Aide/fr/`), un article par écran. Pour MAI-02 : présentation ; créer un chantier ; suivre les jalons ; ajouter des photos ; comparer avant et après ; suivre les coûts ; qui voit quoi ; corbeille ; réglages (pièces et listes).
- **Démonstration** de MAI-02 : huit pièces ; un chantier par modèle, aux états variés ; un jalon en retard ; des lignes de chaque nature ; deux comparaisons ; photos d'illustration fournies par l'application. Chaque lot complète la démonstration avec ses données.

## 15. Sécurité (`SECURITY.md`)

- Toutes les routes exigent une connexion. **Aucune consultation publique**, ni lien court public.
- Écritures : `Policy`, refus de GET, jeton CSRF, validation serveur de chaque champ (dates, montants, appartenance aux listes, photo et jalon du même chantier).
- Photos servies par une route du module qui vérifie `consulter` et le rattachement au chantier.
- Code aléatoire dans les adresses, jamais la clé interne.
- Imports CSV : taille et nombre de lignes limités, encodage vérifié, aperçu avant écriture. Exports CSV : valeurs commençant par `=`, `+`, `-` ou `@` neutralisées dans les champs de texte.
- Écriture métier et ligne de journal dans la même transaction.
- Tests de droits sur chaque route : anonyme → connexion, Lecteur → 403 en écriture, Lecteur et [[contributeur]] → 403 sur les montants et le coffre.

## 16. Données personnelles (`PRIVACY.md`)

- **Intervenants** : tiers du noyau (information, conservation, export, anonymisation). Le module déclare par `LiensTiersInterface` les chantiers liés ; un chantier en cours retarde l'anonymisation.
- **Finances et documents** : données familiales sensibles, réservées à `finances` et `coffre`.
- **Photos** : position GPS effacée par le noyau ; l'aide conseille d'éviter les visages, les plaques et les documents.
- **Relevés** : des consommations fines révèlent la présence au domicile. Le tableau quotidien montre des totaux par jour, et MAI-09 fixera une durée de conservation du détail.
- `PRIVACY.md` reçoit une section « Maison & Patrimoine » dans MAI-02, complétée à chaque lot.

## 17. Dépendances et découpage

| Tâche | Contenu | Dépend de |
|---|---|---|
| **MAI-02** | Version 1.0.0 : pièces, chantiers, jalons, coûts, photos, comparateur, intégration au portail, démonstration, aide (§4) | MAI-01 |
| **MAI-03** | Coffre-fort de la maison, devis et factures en fichier (§5) | MAI-02, CORE-65, CORE-67 |
| **MAI-04** | Équipements, garanties, interventions, entretien (§6) | MAI-02 |
| **MAI-05** | Sinistres et journal de la maison (§7) | MAI-02 |
| **MAI-06** | Frais fixes, tarifs et taxes (§8) | MAI-02 |
| **MAI-07** | Crédit immobilier, import CSV, indicateurs (§9.1, §9.2) | MAI-02 |
| **MAI-08** | Lecture d'un échéancier PDF (§9.3) | MAI-07, CORE-65 |
| **MAI-09** | Compteurs, relevés, tableau de bord quotidien (§10.1) | MAI-02 |
| **MAI-10** | Statistiques et rentabilité énergétique (§10.2, §10.3) | MAI-05, MAI-06, MAI-07, MAI-09 |
| **MAI-11** | Connecteur domotique (§11) | MAI-09 ; CORE-50 selon le sens retenu |
| **MAI-12** | Maquette 3D et repères (§12) | MAI-02 |
| **MAI-13** | Cahier des charges d'un chantier, plan d'abri paramétrable, PDF (§4.8) | MAI-02 |
| **MAI-14** | Maquette 3D du plan d'abri, visionneuse et export SketchUp (§4.8) | MAI-13 |
| **MAI-15** | Abri sur cuve enterrée, situation par rapport à la maison, abri renforcé (§4.8) | MAI-13, MAI-14 |

Hors du module : **CORE-65** (documents PDF) et **CORE-67** (coffre documentaire chiffré), tâches du noyau à placer. MAI-04 à MAI-07, MAI-09 et MAI-12 n'en dépendent pas et peuvent passer avant MAI-03 si Eric le décide.

## 18. Critères d'acceptation

**MAI-02**
- [ ] Un chantier se crée avec son seul titre ; un modèle ajoute ses jalons, sans date ni montant.
- [ ] L'état d'un jalon est calculé ; un jalon prévu hier et non terminé est « En retard » et figure dans « À faire » ; il en sort si le chantier est terminé, abandonné ou à la corbeille.
- [ ] Les deux exemples du §4.4.2 donnent exactement les montants indiqués ; devis soldé, avoir et trop-perçu sont testés.
- [ ] Abandonner un chantier n'efface pas une facture non réglée : elle reste dans le reste à payer, le coût net et les totaux consolidés.
- [ ] Un Lecteur et un [[contributeur]] ne reçoivent aucun montant : pages, fragments, export, recherche, historique, « À faire » ; l'accès direct à une route de coûts renvoie 403.
- [ ] Glissière et fondu fonctionnent à la souris, au doigt et au clavier ; sans script, les deux photos s'affichent.
- [ ] Une photo ne peut être associée au jalon ni à la comparaison d'un autre chantier.
- [ ] Un fichier autre que JPEG, PNG ou WebP est refusé ; la position GPS est retirée.
- [ ] Une pièce utilisée s'archive et ne se supprime pas.
- [ ] Deux modifications simultanées d'un chantier donnent un conflit 409 et un message clair.
- [ ] La démonstration se charge et se supprime sans toucher aux données réelles.
- [ ] Chaque écran a son article d'aide (`ContenuAideTest`) et reste utilisable à 375 px de large.

**MAI-13** — [ ] Les valeurs du plan 3 × 3 m d'origine sont retrouvées. [ ] Aucune pièce retenue ne dépasse sa limite. [ ] Un plan impossible n'est jamais enregistré. [ ] Aucun montant du chantier dans le cahier. [ ] Une photo ou une rubrique d'un autre chantier est refusée.

**MAI-14** — [ ] La maquette suit les cotes des planches. [ ] Le fichier `.dae` s'importe dans SketchUp à la bonne taille. [ ] La visionneuse ne charge rien avant le clic, ni d'un autre site.

**MAI-15** — [ ] Avec la cuve 4rain proposée, l'abri 3 × 3 m retrouve le plan local : 6 pieux à 3500 entre axes, IPE 180 de 3600, 99 sous l'acier, regard sous la trappe. [ ] Aucune cuve ni aucun regard impossible n'est enregistré. [ ] Un cahier existant garde ses plots et ses sept planches. [ ] L'abri renforcé change l'OSB, la porte et les fournitures, avec plots comme avec cuve. [ ] Planches et maquette suivent le côté et la distance de la maison.

**MAI-03** — [ ] Sans `coffre`, aucun titre ni nombre de documents n'est révélé. [ ] Le fichier stocké est illisible hors du portail. [ ] Chaque consultation et téléchargement est journalisé.

**MAI-04** — [ ] Fin de garantie et prochaine date d'entretien sont calculées, fins de mois comprises. [ ] « Fait » crée l'intervention et replanifie.

**MAI-05** — [ ] Le reste à charge est exact ; le suivi d'assurance est absent des réponses sans `finances`.

**MAI-06** — [ ] Un nouveau montant ou tarif ne change aucun total passé. [ ] Effet volume + effet prix = écart total, au centime.

**MAI-07** — [ ] Sur un échéancier connu, remboursé, dû, nombres d'échéances et compte à rebours sont exacts la veille, le jour et le lendemain d'une échéance. [ ] Rien n'est enregistré avant validation. [ ] Un nouvel échéancier ne modifie pas le passé.

**MAI-08** — [ ] Un PDF non reconnu n'enregistre rien et propose le CSV.

**MAI-09** — [ ] Un index en baisse est refusé sans changement de compteur ; une absence de relevé n'est jamais affichée comme zéro.

**MAI-10** — [ ] Chaque graphique a son tableau équivalent. [ ] La durée d'amortissement n'est pas affichée sans 12 mois de référence et 12 mois d'observation.

**MAI-11** — [ ] Le jeton n'est ni réaffiché ni journalisé ; une source injoignable n'empêche pas l'utilisation du portail.

**MAI-12** — [ ] Un ZIP piégé (chemin `..`, taille décompressée excessive, extension inconnue) est refusé. [ ] Les repères respectent les droits et existent aussi en liste.
