# SPECIFICATION.md — Cahier des charges fonctionnel : Blobora et module Stock

**Projet :** **Blobora** (anciennement « portail-asso ») — portail web libre et modulaire, composé d'un **noyau neutre** (authentification unique, utilisateurs, tiers, journal) et de modules activables qui lui donnent sa destination : association, famille, organisation… Premier module : **Stock**. Le nom du portail est un paramètre ; le vocabulaire s'adapte aux modules actifs (§17 bis).
**Version du document :** 2.1 — 15 novembre 2026
**Statut :** validé pour démarrage du jalon 1
**Première association utilisatrice :** Léognan en transition (association loi 1901)

> Ce document décrit *ce que fait* l'application. Le *comment* est dans `ARCHITECTURE.md`, le modèle de données dans `DATABASE.md`.

---

## 0. Portail et modules

Blobora est un **monolithe modulaire** : une seule application, une seule base, une seule session. Le **noyau** fournit ce que tous les modules partagent ; chaque **module** s'active indépendamment et apporte ses écrans, ses tables (préfixées), ses permissions et ses entrées de menu.

| Appartient au **noyau** (sections de ce document) | Appartient au **module Stock** |
|---|---|
| Principes généraux (§3), Tiers (§8), Champs personnalisés et listes (§7, mécanisme), Journal (§15), Photos et fichiers (§16), Utilisateurs et rôles (§17), fournisseur d'identité, groupes et événements diffusés (§17.1–§17.3), noyau neutre et vocabulaire (§17 bis), Consultation publique – cadre (§18), Corbeille – mécanisme (§19), Accueil du portail, espaces, administration et recherche globale – cadre (§20), RGPD (§21), Installation / mise à jour / maintenance (§22), Sécurité (§23), Licence (§28) | Objets (§4), Articles (§5), États et disponibilité (§6), Prêts (§9), Interventions (§10), Entrées / sorties / ventes (§11), Lieux et mouvements (§12), Regroupements (§13), Recherche et export (§14), listes publiques d'objets et plugin WordPress (§18), indicateurs, tuile et « À faire » du Stock (§20) |

Modules prévus ensuite : **Messagerie** (connexion à Nextcloud Talk, notifications ; `modules/messagerie/SPECIFICATION.md`), **Adhérents** (adhésions, cotisations) et **Dons** (dons, reçus fiscaux), chacun avec sa propre spécification (`modules/<nom>/SPECIFICATION.md`). Tant qu'un seul module existe, noyau et Stock sont décrits dans ce fichier ; la partie Stock sera déplacée dans `modules/stock/SPECIFICATION.md` à l'arrivée du deuxième module. Le module **Aide** (aide en ligne : chaque composant livre la sienne, seule celle des modules actifs est montrée) est spécifié dans `modules/aide/SPECIFICATION.md`.

Un utilisateur se connecte **une seule fois** au portail et accède à tous les modules que son rôle lui ouvre. Les rôles (§17) sont **globaux** : un utilisateur a un rôle pour tout le portail ; les permissions, elles, sont déclarées par module, ce qui permettra plus tard un rôle par module sans refonte.

## 0 bis. Changements par rapport à la version 1

| Thème | V1 | V2 |
|---|---|---|
| Périmètre | Stock de vélos uniquement | Stock unitaire **+ stock en quantité** (pièces, consommables) **+ vélos confiés** par des adhérents (atelier participatif). Adhérents et dons : modules séparés du portail, spécifiés dans `modules/<nom>/SPECIFICATION.md` (à écrire). |
| Statuts | Une liste mélangeant type, état, destination, disponibilité, sortie, corbeille | Cinq axes indépendants ; la disponibilité est **calculée**, jamais saisie (§6) |
| Personnes / associations | Notions flottantes | Entité **Tiers** unique (§8) |
| Prêts, ventes, interventions | Champs à plat sur la fiche | Entités propres, répétables, affichées sur la fiche (§9, §10, §11) |
| Champs dynamiques | Structure entièrement libre | **Noyau système** fixe + **champs personnalisés** (§7) |
| Historique / journal | Deux mécanismes | Un seul journal, deux vues (§15) |
| Rôles | 2 | 4 (§17) |
| Phasage | 16 phases | 4 jalons livrables (§25) |
| Portail | Application unique « Léognan en transition » | **Portail multi-modules** à authentification unique, nom `blobora`, premier module Stock (§0) |
| Nouveautés | — | Actions rapides mobiles, verrouillage optimiste, RGPD, mise à jour de version, export CSV dans le MVP, numéro de marquage, liste publique embarquable dans WordPress |

---

## 1. Présentation et objectifs

Le module Stock de Blobora est destiné aux associations qui collectent, stockent, réparent, prêtent, vendent ou redistribuent des vélos, des accessoires et des pièces, et qui animent un atelier de réparation ouvert à leurs adhérents.

L'application doit permettre de savoir à tout moment :

- quels vélos, accessoires et pièces sont présents, où, dans quel état, depuis quand, pour quelle destination ;
- ce qui est prêté, à qui, jusqu'à quand ;
- ce qui attend une intervention, avec quelle priorité ;
- ce qui est sorti du stock (vendu, donné, détruit, perdu, transféré) et dans quelles conditions ;
- quels vélos d'adhérents sont actuellement confiés à l'atelier et où en est leur réparation ;
- quelles pièces et consommables restent disponibles et lesquels sont à recommander ;
- tout l'historique de chaque objet.

Contraintes d'usage :

- utilisable par des **bénévoles non techniciens**, principalement **sur smartphone dans l'atelier** ;
- plusieurs utilisateurs simultanés, avec des droits selon leur rôle ;
- installable sur un **hébergement mutualisé** (Apache, PHP 8.4, MySQL/MariaDB) sans compétence système ;
- intégrable au **site WordPress existant** de l'association pour la partie publique (vélos disponibles), sans en dépendre pour le reste.

Hors périmètre de cette version : comptabilité, adhésions, dons et reçus fiscaux, qui feront l'objet des modules Adhérents et Dons (voir §24).

---

## 2. Vocabulaire

| Terme | Définition |
|---|---|
| **Objet** | Un vélo ou un accessoire suivi **individuellement**, avec son propre identifiant, sa fiche et son historique. |
| **Article** | Une référence suivie **en quantité** (chambres à air 26", câbles de frein, patins…), sans fiche individuelle par unité. |
| **Tiers** | Toute personne physique ou organisation en relation avec les utilisateurs du portail. Notion du noyau (§8) ; ce sont les modules qui lui donnent un rôle : emprunteur ou propriétaire d'un objet confié (Stock), adhérent (Adhérents), donateur (Dons)… |
| **Lieu** | Un emplacement physique de stockage. |
| **Prêt** | Mise à disposition temporaire d'un ou plusieurs objets à un tiers. |
| **Intervention** | Travail de contrôle, réparation ou entretien sur un objet (de l'association ou confié). |
| **Mouvement** | Événement de stock : entrée, changement de lieu, sortie définitive (objets) ; entrée, consommation, sortie, ajustement (articles). |
| **Regroupement** | Ensemble (kit cohérent) ou lot (groupe de travail) référençant des objets existants. |
| **Journal** | Trace horodatée et attribuée de tout événement significatif. |

---

## 3. Principes généraux

### 3.1. Consultation par défaut, édition explicite

Toute fiche s'ouvre en **mode consultation** : les valeurs sont affichées comme du texte, rien n'est modifiable. Un bouton **Modifier** passe la fiche en **mode édition** ; apparaissent alors **Enregistrer** et **Annuler**.

À l'enregistrement : validation serveur → écriture en base → écriture du journal → retour automatique en consultation avec confirmation. En cas d'erreur, la fiche reste en édition et chaque champ fautif est signalé.

**Verrouillage optimiste :** chaque fiche porte un numéro de version. Si un autre utilisateur a enregistré entre-temps, l'enregistrement est refusé avec un message clair et la possibilité de recharger ; aucune modification n'est écrasée silencieusement.

### 3.2. Actions rapides

Le mode édition sert à *corriger une fiche*. Les opérations courantes de l'atelier sont des **actions dédiées**, accessibles en un geste depuis la fiche (et depuis la liste sur mobile) :

- **Prêter** · **Enregistrer le retour** · **Déplacer** · **Signaler un problème** (crée une intervention) · **Vendre / Sortir** · **Rendre au propriétaire** (vélo confié) · **Ajouter une photo**.

Chaque action ouvre un formulaire court, crée les enregistrements correspondants (prêt, mouvement, intervention…) et alimente le journal. Un bénévole ne doit jamais avoir à écrire « prêté à Jean » dans un commentaire libre.

### 3.3. Rien n'est effacé

Les fiches supprimées vont dans la **corbeille** ; les objets sortis restent **consultables en archives** ; le journal n'est jamais purgé ; la suppression d'un compte ou d'un tiers **anonymise** sans effacer l'historique.

### 3.4. Interface

Boutons avec **icône + libellé texte** (pas d'émojis seuls : rendu variable et non accessible). Les actions irréversibles demandent une confirmation. Référence d'accessibilité : RGAA 4.

---

## 4. Objets (suivi unitaire)

### 4.1. Familles et catégories

Deux familles au départ : **Vélo** et **Accessoire**. Chaque objet appartient à une **catégorie** de sa famille. Les familles et les catégories sont gérées par les gestionnaires (décision du 20/11/2026) ; une famille peut être ajoutée (ex. « Trottinette ») et n'est jamais supprimée.

- Vélo : ville, VAE, VTT, enfant, cargo, route, pliant, randonnée, draisienne, tandem, autre…
- Accessoire : casque, antivol, éclairage, pompe, porte-bagages, panier, sacoche, remorque, siège enfant, béquille, roue, selle, pédales, matériel d'atelier, autre…

> « À réparer », « destiné à la vente », « destiné au prêt » ne sont **pas** des types : ce sont un état ou une destination (§6).

L'architecture doit permettre d'ajouter une famille (ex. « Trottinette ») sans refonte.

### 4.2. Identifiant et URL

- Code unique, stable, lisible : préfixe par famille + numéro séquentiel sur 6 chiffres : `VELO-000123`, `ACC-000456`. Le préfixe est configurable par famille.
- URL unique : `/objets/VELO-000123` (les alias `/velo/…` et `/accessoire/…` redirigent). Partage par copie de l'URL ou **QR code**.

### 4.3. Propriété : objets de l'association et objets confiés

Chaque objet porte une **nature de détention** :

- **Propriété de l'association** (le cas général) ;
- **Confié** : l'objet appartient à un tiers (adhérent) et passe par l'atelier pour une intervention. Il n'entre pas dans le stock disponible, n'est ni prêtable ni vendable, et son cycle est : *déposé → en attente / en cours d'intervention → prêt à récupérer → rendu*.

Un objet confié a obligatoirement un **propriétaire** (tiers). Le mode d'entrée « Confié » n'est donc proposé qu'à partir de la phase 9, avec les tiers et le flux complet (décision du 20/11/2026). Il se choisit à la création seulement ; il ne se change pas ensuite par la correction de la fiche.

Décisions du 20/11/2026 (phase 9) :
- **Avancement** : tant que les interventions n'existent pas (phase 11), l'étape avance par des boutons de la fiche : « Commencer la réparation », « Prêt à récupérer », « Rendre au propriétaire ». Les interventions la feront ensuite avancer.
- **Retour d'un objet déjà rendu** : bouton « Nouveau dépôt » sur la même fiche (même code, historique complet des passages), avec le lieu de rangement.
- **Droits** : le bénévole dépose, fait avancer, rend et **propose le don** ; un **gestionnaire** accepte ou refuse la proposition (ou enregistre directement le don).
- **Don** : l'objet devient propriété de l'association ; l'ancien propriétaire en devient la **provenance**, le mode d'entrée devient « Don », daté du jour du don ; le dépôt reste dans l'historique. Un objet rendu ne peut plus être donné (il faut d'abord un nouveau dépôt). La fiche d'un objet confié met en avant le propriétaire, la demande et l'avancement de l'intervention. Un objet confié peut, sur décision explicite, devenir propriété de l'association (don par le propriétaire) : l'historique est conservé.

### 4.4. Champs du noyau système (fixes)

Ces champs existent toujours, car la logique métier en dépend. Ils sont renommables, réordonnables, masquables au public, mais ni supprimables ni retypables.

| Champ | Vélo | Accessoire |
|---|---|---|
| Code, famille, catégorie | ✔ | ✔ |
| Désignation (libellé libre court) | ✔ | ✔ |
| Marque, modèle, couleur | ✔ | ✔ |
| Numéro de série | ✔ | ✔ |
| **Numéro de marquage** (Bicycode / FNUCI) | ✔ | — |
| Taille (cadre) | ✔ | option |
| État physique (liste §6) | ✔ | ✔ |
| Destination prévue (§6) | ✔ | ✔ |
| Nature de détention + propriétaire | ✔ | ✔ |
| Lieu actuel | ✔ | ✔ |
| Date et mode d'entrée, provenance (tiers) | ✔ | ✔ |
| Prix de vente envisagé | ✔ | ✔ |
| Commentaire libre (long) | ✔ | ✔ |
| Photos | ✔ | ✔ |

Les champs calculés (disponibilité, prêt en cours, interventions ouvertes, sortie) sont affichés mais jamais saisis.

### 4.5. Champs personnalisés suggérés par défaut (modifiables par l'administrateur)

Vélo : taille de roues, nombre de vitesses, transmission, freins, motorisation, batterie (capacité, état, chargeur fourni), kilométrage, poids.
Accessoire : référence fabricant, compatibilité, dimensions.

Les champs personnalisés peuvent être rattachés à une **famille** ou à une **catégorie** précise (les champs « batterie » n'apparaissent que pour les VAE).

### 4.6. Ajout rapide (phase 29, ADR 0027)

**Aucun champ n'est obligatoire** pour ajouter un objet ou une pièce. Ce qui reste vide prend une valeur qui dit qu'on ne sait pas encore :

| Champ laissé vide | Objet | Pièce |
|---|---|---|
| Catégorie | « Autre » | « Autre » |
| État | **« À vérifier »** (valeur système) | « Neuf » |
| Destination | « Indéterminée » (hors catalogue public) | — |
| Mode d'entrée | « Don » | — |
| Date d'entrée | Aujourd'hui | — |
| Unité | — | « Pièce » |
| Lieu | Celui du dernier objet enregistré par ce bénévole, sinon le premier atelier | Idem, avec une quantité de 1 proposée |
| Désignation | Famille, catégorie, marque, modèle et couleur (« Vélo VTT Rockrider noir »), sinon « Vélo à décrire » | Catégorie, marque et référence, sinon « Pièce à décrire » |

**Seule exception :** un objet **confié** exige son propriétaire.

**Fiche « à compléter » :** une fiche qui reçoit une valeur « je ne sais pas » (état « À vérifier », catégorie « Autre » non choisie, désignation « à décrire ») est marquée « à compléter ». Elle apparaît :
- dans « À faire » sur l'accueil, pour qui peut corriger les objets ; pour les pièces, pour qui peut les gérer ;
- dans le filtre « À compléter seulement » des listes ;
- dans un bandeau sur sa fiche.

La première correction retire la marque, sauf si l'état reste « À vérifier ».

**Une fiche « à compléter » ne se prête pas** (décision du 26/11/2026) :
- pas de bouton « Prêter » sur sa fiche, qui l'explique ;
- elle n'est pas proposée dans le formulaire de prêt ;
- un code saisi est refusé avec le motif.

Elle redevient prêtable dès qu'elle est complétée.

**Formulaire :**
- les photos d'abord (plusieurs à la fois, 10 au plus) ;
- le type et la catégorie en puces ;
- un bloc « Déjà rempli pour vous » (lieu, mode et date d'entrée, état, destination), modifiable ;
- « Plus de détails » replié : modèle, taille, numéros, caractéristiques, provenance, prix, commentaire ;
- « Enregistrer + un autre » pour enchaîner les arrivées.

Le champ « Propriétaire » n'apparaît qu'en mode « Confié » (avec script ; sans script, il reste affiché avec son aide).

**Photos de la fiche :**
- une grande photo avec flèches, compteur « 2 / 5 » et vignettes ;
- **Agrandir** ouvre une visionneuse plein écran : glisser ou flèches du clavier, pincer pour zoomer, télécharger ;
- la gestion (principale, ordre, retrait) est repliée sous « Gérer les photos » ;
- on ajoute plusieurs photos à la fois.

---

## 5. Articles (suivi en quantité)

Pour les pièces détachées et consommables, l'unité n'a pas d'identité propre ; on suit une **quantité** par article et par lieu.

Fiche article : code `ART-000012`, désignation, catégorie (pneus, chambres, freinage, transmission, visserie, lubrifiants, consommables atelier…), marque/référence, **unité** (pièce, mètre, litre…), **quantité en stock**, **seuil d'alerte**, prix unitaire indicatif, lieu, état (neuf / récupération), commentaire, photos, champs personnalisés.

Mouvements d'article (§12.2) : entrée (achat, don, récupération sur un vélo démonté), **consommation par une intervention**, sortie (vente, don, rebut), ajustement d'inventaire, transfert entre lieux.

Alertes : un article sous son seuil apparaît sur le tableau de bord (« à recommander »).

Un article **ne se prête pas**. Si un élément doit être prêté individuellement (ex. une pompe d'atelier), c'est un objet.

Décisions du 20/11/2026 (phase 12) :
- **Droits** : le bénévole crée et corrige les articles et fait entrées, sorties, **ajustements d'inventaire (motif obligatoire)** et transferts ; tout est journalisé.
- **Pièces utilisées** : à tout moment sur une intervention ouverte (« Ajouter une pièce », choix de l'article et du lieu où elle est prise) ; le stock baisse aussitôt ; une pièce saisie par erreur peut être retirée (le stock remonte).
- **Récupération** sur un vélo de l'association (« Récupérer des pièces » sur sa fiche) : article existant, ou créé sur place à l'état « Récupération » ; l'entrée est liée au vélo. Pas de récupération sur un vélo confié.
- Une quantité ne devient jamais négative : le mouvement est refusé (« Stock insuffisant »). L'ajustement se saisit en quantité comptée ; l'écart est calculé.

---

## 6. États, destinations et disponibilité

Cinq axes **indépendants** :

| Axe | Valeurs | Saisie / calcul |
|---|---|---|
| **Catégorie** | voir §4.1 | saisie |
| **État physique** | Neuf · Très bon · Bon · Moyen · À réparer · Pour pièces · Hors service (liste administrable) | saisie, mise à jour lors des contrôles, retours et interventions |
| **Destination prévue** | Prêt · Vente · Don · Pièces · Indéterminée | saisie |
| **Disponibilité** | Disponible · Réservé · Prêté · En intervention · Confié (déposé / en cours / à récupérer) · Sorti · Dans la corbeille | **calculée** à partir des prêts, interventions, détention, mouvements |
| **Sortie définitive** | Vendu · Donné · Détruit · Perdu/volé · Transféré · Rendu au propriétaire | créée par l'action de sortie |

Règles de calcul de la disponibilité (ordre de priorité) : corbeille > sorti > confié > prêté (une ligne de prêt active) > réservé (prêt à date de début future) > en intervention (une intervention ouverte marquée *bloquante*) > disponible.

Toute modification d'état ou de destination est journalisée avec ancienne et nouvelle valeur.

---

## 7. Champs personnalisés et listes de valeurs

### 7.1. Définition des champs

L'administrateur peut créer, modifier, réordonner, désactiver et (sous condition) supprimer des champs personnalisés sur les objets et les articles.

Propriétés d'un champ : code technique, libellé, aide, famille (et catégorie optionnelle), type, obligatoire, ordre, actif, **visible en consultation publique**, options (valeurs de liste, min/max, unité).

Types : texte court · texte long · nombre · montant · date · date-heure · oui/non · liste déroulante · sélection multiple · tiers · lieu · URL.

Règles :

- le **type ne peut plus changer** dès qu'une valeur existe ;
- la **suppression** n'est possible que si aucune valeur n'est enregistrée ; sinon, désactivation (les valeurs restent en base et dans l'historique) ;
- un champ rendu obligatoire ne bloque pas la consultation des fiches existantes incomplètes, seulement leur prochain enregistrement ;
- les champs personnalisés sont recherchables en texte intégral ; les champs de type liste, nombre, date et oui/non sont filtrables.

Décisions du 20/11/2026 (phase 14) :
- **Droits** : seul l'administrateur crée, modifie, désactive et supprime les champs ; les bénévoles les remplissent sur les fiches.
- **Champs fournis** : les champs suggérés au §4.5 sont créés à l'installation (ou à la mise à jour), modifiables, désactivables et supprimables tant qu'aucune fiche ne les porte.
- Le montant est filtrable comme le nombre (par intervalle) ; un champ d'une catégorie n'apparaît dans le formulaire que pour cette catégorie, sa valeur est conservée si la fiche change de catégorie.
- Les champs fixes de la fiche objet susceptibles d'être publics sont déclarés comme champs système (visibilité publique réglable) ; numéro de série, lieu, tiers, commentaire et prix d'achat ne sont jamais déclarés publics (§18).

### 7.2. Listes de valeurs

Les gestionnaires (et l'administrateur) gèrent les valeurs de : états, destinations, catégories, types d'intervention, modes d'entrée, types de sortie, qualités de tiers, priorités. Une valeur utilisée ne peut être supprimée, seulement désactivée ou **fusionnée** dans une autre (fusion journalisée).

Lecteurs et bénévoles choisissent dans les listes sans les modifier.

---

## 8. Tiers

Un tiers est une **personne physique** ou une **organisation** (association, collectivité, entreprise, école, événement).

Champs : type, nom, prénom (personne), e-mail, téléphone, adresse, **qualités** (liste de valeurs, plusieurs possibles ; voir ci-dessous), identifiant externe (pour un futur lien avec un outil d'adhésion), compte utilisateur lié (optionnel), notes, consentement et date de collecte, date d'anonymisation.

Le noyau ne connaît aucun usage particulier du tiers : ce sont les **modules actifs** qui le référencent (clé étrangère vers `tiers`) et qui déclarent, par le contrat `LiensTiersInterface`, ce que sa fiche en montre et les engagements en cours qui retardent son anonymisation (§21). Avec le module Stock, par exemple : provenance d'une entrée, propriétaire d'un objet confié, emprunteur, demandeur d'une intervention, acquéreur, destinataire d'un don ou d'un transfert. Un module désactivé ne montre plus ses références, sans que les données disparaissent.

**Qualités (CORE-62, décisions du 11/12/2026, ADR 0055) :** le noyau ne propose que des qualités neutres, **partenaire** et **fournisseur** ; chaque module actif ajoute les siennes (champ `qualites_tiers` de son manifeste) : Stock apporte emprunteur, acquéreur et donateur, Adhérents apporte adhérent et bénévole, Dons apportera donateur. Une qualité dont le module est désactivé n'est plus proposée à la saisie, mais elle reste sur les fiches qui la portent, figure dans l'export des données et compte toujours pour la durée de conservation (§21). L'administrateur peut renommer, désactiver ou fusionner une qualité apportée par un module, pas la supprimer ; il peut aussi créer les siennes.

**Droits (décision du 20/11/2026) :** le **contributeur** (« bénévole » quand un module associatif est actif, §17 bis) consulte, recherche, crée et modifie les tiers (il accueille les personnes, par exemple à l'atelier) ; le **gestionnaire** peut en plus les **anonymiser** et les **exporter** ; le **lecteur** n'y a pas accès. Lier un compte à un tiers est réservé à l'administrateur (gestion des comptes).

**Information RGPD (décision du 20/11/2026) :** à la création d'une **personne**, la case « La personne a été informée de l'usage de ses données » est **obligatoire** ; sa date est enregistrée (`consentement_le`). Elle est facultative pour une organisation.

**Doublons :** un tiers non anonymisé de même nom et prénom, ou de même e-mail, est signalé avant l'enregistrement ; la création reste possible après confirmation.

**RGPD :** les données des tiers sont des données personnelles. Voir §21. Le journal identifie un tiers par son numéro (`T-12`) et note qu'une coordonnée a changé sans en conserver la valeur (ADR 0016).

---

## 9. Prêts

Un prêt concerne **un tiers** et **une ou plusieurs lignes** (un objet par ligne), ce qui permet de prêter un ensemble (§13) en une seule opération.

Prêt : emprunteur, date de début (peut être future → *réservation*), date de retour prévue, caution éventuelle (montant, mode, rendue le), commentaire, utilisateur ayant enregistré, statut (réservé · en cours · clos · annulé).
Ligne : objet, état au départ, date de retour effective, état au retour, commentaire de retour.

Règles :

- un objet ne peut avoir qu'une ligne de prêt active (réservée ou en cours) ; le système le refuse sinon ;
- un objet confié, sorti, ou en intervention bloquante n'est pas prêtable ;
- le retour peut être partiel (ligne par ligne) ; le prêt est clos quand toutes les lignes sont revenues ;
- au retour, si l'état est dégradé, l'application **propose de créer une intervention** ;
- une **prolongation** modifie la date prévue et est journalisée ;
- les prêts en retard sont visibles sur le tableau de bord ; les rappels par e-mail sont une évolution (§24).
- un objet d'une famille non prêtable n'est pas prêtable.

Décisions du 20/11/2026 (phase 10) :
- **Réservation** : elle passe « en cours » par l'action **« Remettre à l'emprunteur »** (pas automatiquement à la date) ; l'état au départ est noté à ce moment. Les réservations dont la date est arrivée apparaissent « à remettre » sur le tableau de bord. Seule une réservation s'annule ; un prêt parti se termine par un retour.
- **Retour dégradé** : tant que les interventions n'existent pas (phase 11), l'état de l'objet prend l'état au retour et un avis signale la dégradation ; le bouton « Créer une intervention » arrivera en phase 11.
- **Caution** : forme choisie dans une liste administrable (« Modes de caution ») ; « Caution rendue » datée.
- **Emprunteur absent des tiers** : création rapide dans le formulaire de prêt (nom, prénom, téléphone, e-mail, case d'information obligatoire, doublons signalés).
- **Droits** : comme les tiers, les prêts (qui nomment l'emprunteur) sont réservés au bénévole et au-dessus ; le lecteur voit seulement qu'un objet est prêté ou réservé.
- Durée proposée par défaut : 14 jours.

---

## 10. Interventions

Une intervention porte sur un objet (de l'association ou confié).

Champs : objet, type (liste), description, priorité (Urgent · Important · À prévoir · Faible), statut (À faire · En cours · Terminée · Annulée), **bloquante** (oui/non : l'objet est-il indisponible pendant l'intervention ?), date de création, date prévue, date de réalisation, intervenant (utilisateur), demandeur (tiers, pour un objet confié), temps passé, commentaire de clôture, **pièces consommées** (lignes article + quantité, qui décrémentent le stock).

À la clôture, l'application propose de mettre à jour l'état physique de l'objet. Pour un objet confié, la clôture de la dernière intervention ouverte le passe en *à récupérer*.

Vue « Atelier » : toutes les interventions ouvertes triées par priorité puis date, filtrables par lieu et type, utilisable sur tablette au mur de l'atelier.

Décisions du 20/11/2026 (phase 11) :
- **Objet confié** : ouvrir une intervention le passe « en cours » ; clôturer la dernière intervention ouverte le passe « à récupérer ». Les boutons manuels de la fiche restent pour une petite réparation faite sans intervention. Le propriétaire est noté comme demandeur.
- **« Signaler un problème »** : l'intervention est **bloquante par défaut** (case « L'objet ne peut pas être utilisé en attendant » cochée, décochable pour un détail).
- **Retour de prêt dégradé** : la fiche du prêt propose **« Créer l'intervention »** pour chaque objet revenu en moins bon état ; le formulaire est prérempli (remarque au retour, priorité « Important ») et l'intervention est rattachée à la ligne de prêt.
- **Droits** : le bénévole signale, prend en charge (« Je m'en occupe »), corrige, clôture et annule ; le lecteur consulte la vue Atelier et les fiches (tablette au mur), sans le nom du demandeur.
- Temps passé saisi en minutes ou en heures (« 45 », « 1h30 »).

---

## 11. Entrées, sorties et ventes

### 11.1. Entrée d'un objet

Date, mode (don, achat, récupération, déchèterie, confié, transfert reçu), provenance (tiers, facultatif pour une récupération anonyme), lieu initial, état constaté, utilisateur. La création d'une fiche *est* son entrée.

### 11.2. Sortie définitive

Type (vendu, donné, détruit, perdu/volé, transféré, rendu au propriétaire), date, tiers destinataire (obligatoire pour vente, don, transfert, retour propriétaire), prix (vente), commentaire. L'objet devient *Sorti*, sa fiche passe dans les **archives** (toujours consultable, non modifiable sauf par un gestionnaire).

Une vente conserve le prix envisagé et le prix réel, pour les statistiques.

Décisions du 20/11/2026 (phase 13) :
- **Droits** : « Vendre / Sortir », l'annulation d'une sortie et la correction d'une fiche archivée (photos comprises) sont réservées au gestionnaire.
- **Blocages** : sortie refusée tant qu'un prêt ou une réservation est en cours ; les interventions ouvertes sont annulées avec le motif « Objet sorti ». Un objet confié ne « sort » pas : il est rendu à son propriétaire ou devient un don.
- **Annulation** : une sortie faite par erreur s'annule (motif obligatoire) ; l'objet revient en stock dans son dernier lieu ; la sortie annulée reste dans l'historique.
- **Archives** : la liste Stock masque les objets sortis ; les vues « Archives (sortis) » et « Tous » les affichent, avec le type et la date de sortie, le prix, un filtre par type et par période de sortie, et le total des ventes. L'export suit la vue choisie.
- Le prix est obligatoire pour une vente (0 pour une vente symbolique) ; la date de sortie ne peut pas être future.

### 11.3. Changement de lieu

Action « Déplacer » : nouveau lieu, commentaire. Ancien et nouveau lieu sont journalisés ; un objet a toujours exactement un lieu actuel.

---

## 12. Lieux et mouvements

### 12.1. Lieux

Nom, type (atelier, local, garage, conteneur, véhicule, chez un bénévole, chez un partenaire), adresse, tiers rattaché (pour « chez… »), actif. Un lieu utilisé ne peut être supprimé, seulement désactivé.

### 12.2. Mouvements

Objets : entrée, changement de lieu, sortie définitive, retour au propriétaire.
Articles : entrée (avec quantité et provenance), consommation (liée à une intervention), sortie, ajustement d'inventaire (avec motif), transfert entre lieux.

Chaque mouvement est horodaté, attribué, commenté, et journalisé.

### 12.3. Inventaire (jalon 3)

Mode « Inventaire d'un lieu » : liste des objets attendus, pointage (manuel ou par **scan de QR code**), écarts constatés → mouvements d'ajustement ou passage en *Perdu*.

Décisions du 20/11/2026 (phase 17) :
- **Droits** : le bénévole ouvre un inventaire, pointe (caméra du téléphone, douchette, saisie ou bouton « Trouvé ») et compte les pièces ; le gestionnaire clôt ou annule.
- **Objets attendus** : ceux du lieu à l'ouverture, hors objets prêtés, sortis, à la corbeille ou rendus à leur propriétaire. Un objet d'un autre lieu pointé ici est signalé.
- **Clôture, objet par objet** : un manquant est déclaré « Perdu ou volé » (sortie), déplacé vers le lieu où il est, ou laissé à revérifier (choix par défaut) ; un objet confié ne passe pas en perdu ; un objet trouvé ici venant d'un autre lieu y est rangé ou laissé. Tout est appliqué en une fois et journalisé.
- **Pièces** : l'inventaire compte aussi les articles du lieu ; à la clôture, chaque quantité comptée différente devient un ajustement d'inventaire. Les pièces non comptées ne changent pas.
- **Scan** : lecture des QR codes par la caméra avec la bibliothèque libre jsQR (Apache 2.0), livrée avec le portail ; un seul inventaire en cours par lieu.

---

## 13. Regroupements : ensembles et lots

- **Ensemble** : kit cohérent destiné à être prêté ou vendu ensemble (« Kit vélo enfant » = vélo + casque + antivol + éclairage).
- **Lot** : groupe de travail temporaire (« 10 vélos pour l'opération de remise en état de mars »).

Un regroupement **référence** des objets existants, sans dupliquer leurs données ; chaque objet garde sa fiche et son historique. Un objet peut appartenir à plusieurs lots, mais à un seul ensemble actif. Un regroupement a une URL et un QR code. Prêter un ensemble crée un prêt multi-lignes.

Décisions du 20/11/2026 (phase 15) :
- **Droits** : le gestionnaire crée, compose (ajout par codes saisis ou scannés, ou depuis la fiche d'un objet), retire, clôt et rouvre ; tous consultent et impriment les étiquettes ; le bénévole prête un ensemble.
- **Kit incomplet** : « Prêter l'ensemble » choisit les objets disponibles du kit et **signale** ceux qui ne partent pas (prêtés, en intervention…) ; le prêt reste lié à l'ensemble.
- **Étiquettes** : planche imprimable (trois par ligne sur A4) : le regroupement puis chacun de ses objets ; ou l'étiquette d'un objet, en un ou plusieurs exemplaires. Chaque QR code donne l'adresse de la fiche.
- Un objet sorti ou dans la corbeille ne rejoint pas un regroupement. Clore un ensemble libère ses objets. La vente d'un ensemble en une opération est reportée (chaque objet se vend sur sa fiche).

---

## 14. Recherche, filtres, listes et export

- **Recherche globale** (barre unique) : code, désignation, marque, modèle, numéro de série, numéro de marquage, tiers, commentaire, champs personnalisés texte.
- **Filtres combinables** : famille, catégorie, état, destination, disponibilité, lieu, détention, période d'entrée, période de sortie, prêts en retard, interventions ouvertes, champs personnalisés filtrables.
- **Vues enregistrées** : un utilisateur peut sauvegarder une combinaison de filtres (« VAE disponibles à la vente »). Décision du 20/11/2026 : vues personnelles, ou partagées avec toute l'équipe (retirées par leur auteur ou un gestionnaire) ; sur les listes Stock, Pièces, Prêts, Atelier et Tiers.
- **Export CSV** de toute liste filtrée (objets, articles, prêts, interventions, tiers selon droits), encodage UTF-8, séparateur configurable. Dans le MVP : indispensable pour l'assurance, l'AG et les inventaires.
- **Import CSV** : évolution (§24), l'association n'ayant pas de fichier existant.

---

## 15. Journal et historique

Un **journal unique** enregistre tout événement significatif : entité concernée, utilisateur, horodatage, type d'événement, champ, ancienne valeur, nouvelle valeur, commentaire.

Deux vues :

- **Historique d'une fiche** : chronologie lisible des événements de cet objet, article, tiers, prêt… (« 20/11/2026 — Sophie — Prêt à Jean Dupont, retour prévu le 04/12 »).
- **Journal d'administration** : vue globale filtrable par utilisateur, type, période, entité.

Le journal est en **ajout seul** : jamais modifié, jamais supprimé par l'application (archivage éventuel par l'administrateur, documenté). Il ne contient aucun secret. Il survit à la suppression définitive d'une fiche (l'identifiant et les événements restent) et à l'anonymisation d'un tiers ou d'un compte.

---

## 16. Photos et fichiers

- Plusieurs photos par objet et par article ; une photo principale ; ordre modifiable.
- Capture directe depuis l'appareil photo sur mobile.
- Traitement serveur : contrôle réel du type (pas seulement l'extension), **redimensionnement** (grande taille max 1600 px, miniature), **correction de l'orientation EXIF puis suppression de toutes les métadonnées** (dont GPS), nom de fichier unique, limite de taille.
- Stockage **hors de la racine web**, servi par un contrôleur qui applique les droits (une photo d'un objet non public n'est pas accessible publiquement).
- Les photos suivent la fiche dans la corbeille et ne sont effacées qu'à la suppression définitive, si plus aucune fiche ne les référence.
- **Purge des orphelins** (maintenance) : recherche des fichiers non référencés, rapport, délai de grâce, suppression journalisée.

---

## 17. Utilisateurs et rôles

| Rôle | Peut |
|---|---|
| **Lecteur** | consulter tout ce qui n'est pas réservé aux gestionnaires (fiches, listes, historique) ; pas de modification |
| **Contributeur** (« Bénévole » avec un module associatif, §17 bis) | tout ce que fait le lecteur + créer/modifier objets et articles, actions rapides (prêts, retours, déplacements, interventions, consommations), ajouter photos et commentaires, exporter les listes d'objets |
| **Gestionnaire** | tout ce que fait le contributeur + tiers (anonymisation et export ; le contributeur les crée et les modifie, décision du 20/11/2026), sorties définitives et ventes, corbeille (restaurer / supprimer définitivement), regroupements, listes de valeurs et lieux, exports complets, vues publiques |
| **Administrateur** | tout + comptes utilisateurs et rôles, champs personnalisés, paramètres, journal d'administration, mode démo, maintenance, mise à jour |

Les rôles sont **globaux au portail** (§0). Chaque module déclare ses permissions (`stock.objet.modifier`, `stock.pret.creer`…) et la matrice rôle → permissions du module. Un module désactivé ne donne aucune permission.

Règles : toute permission est **vérifiée côté serveur** ; cacher un bouton n'est pas une protection. Un compte peut être désactivé (connexion impossible, historique intact). La suppression d'un compte l'anonymise (« Utilisateur supprimé #12 ») sans toucher au journal. Un compte peut être lié à un tiers (le bénévole est aussi un adhérent). Mots de passe hachés (algorithme moderne de PHP, `password_hash`), 12 caractères minimum. En cas d'oubli, l'administrateur attribue un **mot de passe provisoire** qu'il communique lui-même ; la personne doit le remplacer à sa connexion suivante, et ses appareils sont déconnectés (décision du 19/11/2026). **Mot de passe oublié par courriel** (phases 60 à 62, décisions du 04/12/2026) : quand les courriels sont actifs, la personne saisit son identifiant ou son adresse et reçoit un lien valable 1 heure, à usage unique ; après avoir choisi son nouveau mot de passe, elle est connectée directement et ses autres appareils sont déconnectés ; administrateurs compris. Un courriel d'alerte, sans lien, part à chaque changement de mot de passe. L'administrateur peut aussi créer un compte par **invitation** : la personne choisit elle-même son premier mot de passe. Le mot de passe provisoire reste le recours pour un compte sans adresse. Détail : `docs/specifications/mot-de-passe-oublie.md` (ADR 0044).

**Sessions** (décision du 19/11/2026) : par défaut, un utilisateur **reste connecté** tant qu'il ne se déconnecte pas. L'administrateur peut imposer une déconnexion automatique après 12 heures, 7 jours ou 30 jours d'inactivité (*Paramètres*), recommandée si les appareils de l'atelier sont partagés. Le bouton « Se déconnecter » est présent sur toutes les pages ; l'administrateur peut déconnecter tous les appareils d'un compte. Désactiver un compte ou lui attribuer un mot de passe provisoire ferme ses sessions.

### 17.1. Fournisseur d'identité et applications connectées (jalon 5)

*Décisions du 21/11/2026, à valider avec la PR `phase-23-specification-messagerie`.*

Le portail peut servir de **fournisseur d'identité OpenID Connect** à des applications de l'association (au départ Nextcloud pour Talk, plus tard un wiki, Paheko…) : un membre s'y connecte avec son compte du portail, sans second mot de passe.

- **Paramètres → Applications connectées** (administrateur) : ajouter une application (nom, adresses de retour autorisées, adresse de déconnexion back-channel), afficher **une seule fois** son identifiant et son secret, choisir les **rôles autorisés** (par défaut Contributeur et plus), activer ou suspendre, révoquer le secret, **supprimer définitivement** une application suspendue (confirmation explicite ; ajout du 26/11/2026). Chaque changement est journalisé.
- **Connexion** : flux « code d'autorisation » avec PKCE, adresses de retour comparées à l'identique, code à usage unique et de courte durée (60 s), jetons signés par une clé de l'installation. Si la personne n'est pas connectée au portail, l'écran de connexion habituel s'affiche (mêmes protections : limitation des tentatives, mot de passe provisoire à remplacer). Un rôle non autorisé reçoit une page claire, sans retour vers l'application.
- **Informations transmises** : identifiant opaque et stable par application (jamais le numéro interne ni l'identifiant de connexion), nom affiché, adresse e-mail si le compte en a une, groupes (§17.2). Rien d'autre.
- **Fin d'accès** : désactiver un compte, lui retirer un rôle autorisé, fermer ses sessions ou l'anonymiser **prévient chaque application** (déconnexion back-channel) et refuse toute nouvelle connexion. Les comptes créés dans l'application restent sous la responsabilité de son administrateur.
- **Pas de consentement à l'écran** : les applications sont déclarées par l'administrateur, elles font partie de l'association.
- **Application proposée par un module** (CORE-53, ADR 0049) : un module (Wiki pour BookStack…) déclare le profil de l'application qu'il relie et peut en proposer la création ; l'administrateur voit d'abord ce qui sera créé (adresses, informations transmises, forme des groupes, déconnexion gérée ou non), valide, puis reçoit une seule fois le secret et la configuration à recopier. L'application porte la mention « Créée par le module … » ; si ce module est désactivé, la connexion continue avec le comportement par défaut et la liste affiche « Profil indisponible ».
- Exige le **HTTPS**. L'installation génère la clé de signature ; « Renouveler la clé » garde l'ancienne publiée le temps que les jetons en cours expirent.

### 17.2. Groupes (jalon 5)

- Un **groupe par rôle**, automatique (Lecteurs, Contributeurs — « Bénévoles » avec un module associatif —, Gestionnaires, Administrateurs ; un rôle inclut les rôles inférieurs : un gestionnaire est aussi dans « Contributeurs » et « Lecteurs »).
- Des **groupes libres** créés par l'administrateur (Bureau, Atelier, Bourse aux vélos…), auxquels il ajoute ou retire des comptes. Un compte désactivé ou anonymisé sort de tous les groupes.
- Chaque groupe est transmis avec un identifiant **stable** (« role-contributeur », « groupe-12 » ; « role-benevole » avant la version 1.15) et un nom affiché préfixé : renommer un groupe ou changer le préfixe renomme le groupe dans l'application, sans en créer un autre (phase 25). Un groupe libre peut être **archivé** : il n'est plus transmis, ses membres sont conservés.
- Les groupes sont transmis aux applications connectées avec un **préfixe** propre à l'installation, réglable par l'administrateur (par exemple « LET — » pour Léognan en transition) ; quand le module Messagerie est actif, ce réglage figure aussi sur sa page Paramètres → Messagerie, qui réunit toutes les options de la messagerie, pour ne jamais se confondre avec ceux d'autres communautés.
- Les groupes ne donnent **aucune permission dans le portail** (les permissions restent celles du rôle, §17) ; ils servent aux applications connectées et, plus tard, aux modules.

### 17.3. Événements diffusés (jalon 5)

Un module peut **déclarer des événements** (« Objet confié », plus tard « Prêt en retard »…) et un autre module peut **les diffuser** (au départ, Messagerie vers Talk). Le noyau enregistre chaque événement dans une **boîte d'envoi**, dans la même transaction que l'écriture métier ; l'envoi est tenté juste après, puis réessayé par la tâche planifiée (au plus 24 h, puis abandon signalé à l'administrateur). Aucun événement n'est émis pour une ligne de démonstration. Un événement ne porte pas de donnée personnelle : un code, un libellé, un lien vers la fiche. Les lignes de la boîte d'envoi sont purgées après 30 jours.

### 17.4. Courriels (phase 54, décision du 03/12/2026)

Le noyau sait **envoyer des courriels** pour le compte des modules (rappels, demandes, retours à valider ; ADR 0042). L'administrateur règle l'envoi dans **Paramètres généraux → Courriels** : activation, expéditeur, serveur SMTP (STARTTLS ou TLS, identifiant, mot de passe conservé chiffré et jamais réaffiché) ou fonction d'envoi de l'hébergement, et un **courriel de test** envoyé tout de suite à sa propre adresse. Si la configuration du serveur (`var/config.php`, variables `PORTAIL_COURRIEL_*`) fixe ces réglages, l'écran les montre en lecture seule.

Comme les événements diffusés (§17.3), un courriel passe par une **boîte d'envoi** écrite dans la transaction de l'écriture métier ; il part juste après la réponse, puis la tâche planifiée réessaie pendant 24 h avant de l'abandonner (visible, renvoyable). Rien n'est programmé quand l'envoi est désactivé, ni pour une donnée de démonstration. Texte brut, un destinataire par courriel. Les envois sont effacés après 30 jours. La réinitialisation du mot de passe par courriel reste hors périmètre (décision à prendre).

---

## 17 bis. Noyau neutre et vocabulaire du portail (phase 45, décisions du 28/11/2026)

Blobora n'est pas réservé aux associations : ce sont les modules qui donnent sa destination au portail. Le noyau n'emploie donc **aucun terme propre à un milieu**.

- **Nom du portail** (et non plus « nom de l'association ») : réglage de l'installateur et de Paramètres › Nom et logo. Il s'affiche dans l'en-tête, la page de connexion, la mention d'information des tiers et l'export RGPD.
- **Rôle Contributeur** : le rôle entre Lecteur et Gestionnaire s'appelle *contributeur* (identifiant `contributeur`, auparavant `benevole` ; migration `core/0016`). Le groupe transmis aux applications connectées devient `role-contributeur` : Nextcloud le voit comme un nouveau groupe à la prochaine connexion de chacun.
- **Vocabulaire adaptable** : deux termes du noyau varient, *contributeur* et *personne*, chacun sous trois formes (singulier, pluriel, avec « un/une »). Les textes de l'interface et de l'aide portent des jetons : `[[contributeur]]`, `[[contributeur:pluriel]]`, `[[contributeur:un]]`, une majuscule initiale donnant `Contributeur`.
  - Un module **propose** ses mots dans son manifeste (`vocabulaire`). Adhérents, Stock et Caisse proposent *bénévole* et *membre*. Quand plusieurs modules actifs proposent un terme, le premier dans l'ordre d'activation l'emporte.
  - L'administrateur peut **choisir ses propres mots** dans **Paramètres › Vocabulaire** (par exemple *parent*, *proche* pour un portail familial), ou revenir à l'automatique. Chaque choix est journalisé (paramètres `vocabulaire.<terme>`).
  - Ordre de priorité : choix de l'administrateur, puis proposition des modules actifs, puis mot neutre du noyau.
  - Seul l'affichage change : identifiants, données, journal et qualités des tiers (listes de valeurs) ne dépendent pas du vocabulaire. L'aide est recompilée quand le vocabulaire change.
- Les modules d'un milieu gardent leur propre vocabulaire dans leurs écrans (le Stock parle d'atelier et de bénévoles).
- **Identité visuelle** (phase 46) : le logo de Blobora (fichiers dans `docs/marque/`) sert d'icône au noyau, d'icône à l'appli et à l'onglet quand le portail n'a pas de logo, et figure sur la page de connexion (sans logo du portail), l'installateur et la page À propos. Le logo du portail, quand il existe, reste prioritaire. Le nom et le logo sont hors licence du code (`TRADEMARKS.md`) : un fork choisit les siens.

## 18. Consultation publique et intégration WordPress

- Paramètre global : consultation publique **activée / désactivée** (désactivée par défaut à l'installation ; l'administrateur l'active en connaissance de cause).
- Ce qui est public : les objets dont la **destination** est Prêt ou Vente, **disponibles**, propriété de l'association ; uniquement les champs marqués *visibles en public* (§7.1) et les photos. Jamais : tiers, numéros de série, prix d'achat, commentaires internes, lieux précis, interventions.
- Pages publiques : `/public/objets` (liste filtrable par famille, catégorie, taille) et `/public/objets/VELO-000123`.
- **API publique JSON** en lecture seule : `GET /api/v1/public/objets`, `GET /api/v1/public/objets/{code}` ; mêmes règles de masquage ; cache HTTP.
- Phase 18 (décisions du 21/11/2026) : l'administrateur **choisit les destinations publiées** (Prêt et Vente par défaut) dans Paramètres → Consultation publique ; les objets **réservés restent masqués** (seuls les disponibles sont publics) ; un **texte de contact** libre (horaires, adresse, e-mail) figure en bas des pages publiques ; l'**indexation** par les moteurs de recherche est réglable et **interdite par défaut** (`noindex`). Un champ de type tiers ou lieu n'est jamais publiable ; les légendes des photos ne sont pas publiées. Consultation désactivée : les comptes connectés voient un aperçu. Détail : `API.md`, ADR 0020.
- **Plugin WordPress** `portail-asso-wp` (dossier `wp-plugin/` du dépôt, GPLv2+) : shortcode et bloc `[pa_stock liste="vente" categorie="vae"]` qui interroge l'API et affiche une grille responsive, avec cache côté WordPress et lien vers la fiche publique. Aucune écriture, aucun compte partagé.
- Phase 19 (décisions du 21/11/2026) : un clic sur un objet ouvre sa **fiche dans WordPress**, sur la même page (photos, caractéristiques, prix, lien « Voir sur le portail ») ; les **filtres** Catégorie et Taille pour le visiteur sont **en option** (`filtres="oui"`) ; la suite de la liste s'affiche par **pages numérotées** (`par_page`, 12 par défaut).

---

## 19. Corbeille et archives

- **Archives** : objets sortis. Consultables, filtrables, non modifiables sauf correction par un gestionnaire (journalisée).
- **Corbeille** : fiches supprimées par erreur (objets, articles, tiers, regroupements). Marquage `supprimé le`, rien n'est détruit. Restauration par un gestionnaire ; suppression définitive après confirmation explicite, journalisée ; durée de rétention automatique configurable (7, 30, 90 jours, illimitée). Un objet dans la corbeille ne peut avoir de prêt actif (le système refuse la suppression ou l'avertit).

Décisions du 20/11/2026 (phase 16) :
- **Mise à la corbeille** : par le bénévole pour les objets et les articles (une fiche archivée : gestionnaire), par le gestionnaire pour les kits et lots. Refusée pour un objet prêté ou réservé, ou portant une intervention ouverte.
- **Tiers** : pas de corbeille ; leur suppression reste l'anonymisation (§8, §21).
- **Suppression définitive** : tout ce qui dépend de la fiche est supprimé (photos, lignes de prêt — un prêt sans autre ligne disparaît —, interventions et leurs pièces, mouvements, composition des kits) ; les quantités d'articles ne changent pas ; le journal garde tout.
- Purge automatique par la tâche planifiée ; rétention par défaut 30 jours.

---

## 20. Accueil du portail, espaces et tableau de bord

### 20.1. Le portail (noyau) — phase 27, ADR 0026

Le portail est organisé en **espaces** : un par module actif qui en déclare un (Stock et atelier, Messagerie…), plus l'espace **Tiers** du noyau. La navigation montre, selon les droits de chacun : **Accueil**, les **Espaces**, puis **Administration**. Les entrées d'un espace (Objets, Pièces, Prêts…) ne se déplient que dans cet espace ; un espace « externe » (Messagerie) ouvre une autre application et le signale.

**Accueil du portail** (`/`), pour tout compte connecté :
- la date et un bonjour ;
- des **actions rapides** déclarées par les modules (Enregistrer un objet, Nouveau prêt, Ouvrir la messagerie) et le noyau (Nouveau tiers), selon les permissions ;
- **À faire** : ce qui attend une action, tous espaces confondus, le plus urgent d'abord (au plus 3 éléments par source, 8 au total), chaque ligne avec une étiquette, un texte et un lien pour agir ; le rappel RGPD des tiers à anonymiser (§21) y figure pour les gestionnaires ;
- une **tuile** par espace qui en déclare une (chiffres clés, dernières notifications) ;
- l'**activité récente** (6 dernières actions du journal, sans les connexions ni le détail champ par champ), réservée à qui peut consulter le journal (administrateurs).

**Tableau de bord d'un espace** (`/espaces/<module>`) : les widgets détaillés du module (§20.2 pour le Stock), page d'arrivée de l'espace.

**Administration** (`/admin`), à partir de **Gestionnaire** (`core.administration.acceder`) : tous les réglages regroupés en cartes — *Personnes et accès* (utilisateurs, groupes, applications connectées, tiers à anonymiser), *Réglages des espaces* (déclarés par les modules : référentiels du Stock, Messagerie), *Données* (listes, champs, corbeille, journal), *Portail* (paramètres, consultation publique, maintenance, démonstration). Chaque carte garde sa propre permission.

**Recherche globale** (en-tête) : objets, pièces et tiers, selon les droits (un lecteur ne cherche pas dans les tiers) ; au moins deux caractères ; un code complet (`VELO-000015`, majuscules ou non) qui désigne une seule fiche l'ouvre directement.

**En-tête** : nom et logo de l'association, recherche, menu du compte (mot de passe, à propos, déconnexion). **Fil d'Ariane** sur toute page d'un espace ou de l'administration (Accueil › Espace › Page).

**Installer l'app** (phase 28) : sur l'accueil, au téléphone, un bandeau « L'app de l'asso sur votre smartphone » propose d'installer le portail (application installable, §20.2 phase 22). **Installer** ouvre la fenêtre d'installation du téléphone quand le navigateur l'offre (Android : Chrome, Edge, Samsung Internet), sinon la marche à suivre — sur iPhone et iPad, Safari ne permet pas de bouton direct : Partager → Sur l'écran d'accueil → Ajouter. Le bandeau disparaît une fois le portail installé ou après **Plus tard** (choix gardé dans ce navigateur). La page **Installer le portail** (`/app`) reste accessible depuis **Plus**, et fonctionne sans script.

**Téléphone** (moins de 48rem de large) : la colonne de navigation laisse place à une **barre en bas** — Accueil, les deux premiers espaces, **Ajouter** (actions rapides en grand, `/ajouter`) et **Plus** (`/menu` : toute la navigation dépliée et le compte). L'accueil s'affiche dès l'ouverture, sans menu à faire défiler. Aucun script n'est nécessaire.

### 20.2. Tableau de bord du Stock

Indicateurs : vélos en stock (par disponibilité), accessoires, objets confiés en attente / à récupérer, prêts en cours et **en retard**, interventions ouvertes par priorité, articles **sous le seuil**, objets à vendre, éléments dans la corbeille.

Listes : dernières entrées, derniers prêts et retours, interventions urgentes, dernières sorties, derniers événements du journal.

Statistiques simples (jalon 4) : entrées/sorties par mois, ventes (nombre, montant), taux de réemploi, interventions réalisées, pièces consommées. Le reste des statistiques est une évolution (§24).

Phase 22 (décisions du 21/11/2026) : la page **Statistiques** et son export CSV sont réservés aux **gestionnaires et administrateurs** (`stock.statistiques.consulter`). Le **taux de réemploi** vaut (objets vendus + donnés) / objets sortis de l'année, tous motifs confondus. L'application installable (PWA) porte le **nom et le logo de l'association** ; elle n'offre pas de mode hors ligne : sans réseau, une page l'indique, et aucune page connectée n'est gardée sur l'appareil.

Phase 27 : ces widgets forment le **tableau de bord de l'espace Stock** (`/espaces/stock`). Sur l'accueil du portail, le Stock apporte une **tuile** (disponibles par famille, prêts en cours pour qui peut voir les prêts, objets à l'atelier), ses **« À faire »** (prêts en retard, réservations à remettre, toutes les interventions ouvertes — urgentes ou bloquantes en premier —, pièces sous le seuil — chacun réservé à qui peut voir la liste correspondante) et ses **actions rapides** (Enregistrer un objet, Nouveau prêt). Ses référentiels sont rangés en Administration.

---

## 21. Protection des données personnelles (RGPD)

- Les données personnelles concernent les **tiers** et les **utilisateurs**. Finalité : celle des modules actifs, que chacun décrit (avec le module Stock, par exemple : gestion des prêts, dons, ventes et interventions de la structure qui exploite le portail) ; base légale selon le traitement (avec Stock : exécution du contrat pour un prêt ou un dépôt, intérêt légitime pour la traçabilité du matériel). Le registre des traitements tient compte des modules activés (`PRIVACY.md`).
- **Minimisation** : seuls nom, prénom, e-mail, téléphone, adresse sont prévus ; l'administrateur peut masquer les champs inutiles.
- **Durées de conservation** paramétrables par qualité de tiers (par défaut : 3 ans après la dernière interaction), avec liste des tiers « à anonymiser » sur le tableau de bord des gestionnaires.
- **Anonymisation** : remplace les données identifiantes par « Tiers anonymisé #n » ; les prêts, ventes et l'historique restent cohérents.
- **Droit d'accès** : export de toutes les données d'un tiers en un clic (gestionnaire).
- Mention d'information affichée à la création d'un tiers ; `PRIVACY.md` fournit un modèle de mention et de registre des traitements.
- Phase 17 : durées réglables par qualité (1, 2, 3, 5 ou 10 ans ; la plus longue des qualités d'un tiers s'applique ; sans qualité : 3 ans) ; la page « Tiers à anonymiser » propose l'anonymisation (jamais automatique, confirmation exigée) et met à part les tiers encore engagés : compte actif (noyau) et engagements déclarés par les modules actifs (`LiensTiersInterface`), par exemple prêt ou réservation, objet confié, intervention ouverte avec le Stock ; l'export des données est un fichier JSON (fiche, qualités, liens, historique), journalisé.
- Les photos sont débarrassées de leurs métadonnées (§16) ; les journaux ne contiennent pas d'adresse IP au-delà de la détection d'abus de connexion (conservation 30 jours).

---

## 22. Installation, mise à jour, maintenance

### 22.1. Installation

1. Téléversement des fichiers par FTP/SFTP ; 2. ouverture de l'URL ; 3. assistant :
   - **vérification des prérequis** : PHP ≥ 8.2 (cible 8.4), extensions `pdo_mysql`, `mbstring`, `fileinfo`, `gd` ou `imagick`, `json`, droits d'écriture sur les répertoires de données, HTTPS détecté (avertissement sinon), `mod_rewrite` ;
   - connexion SQL (hôte, port, base, utilisateur, mot de passe) avec **Tester la connexion** ;
   - compte administrateur ; nom de l'association ; fuseau horaire ;
   - option « charger les données de démonstration » ;
   - exécution : création des tables par migrations, valeurs par défaut, administrateur, répertoires, démo éventuelle, vérification finale, affichage pas à pas.
4. **Verrouillage de l'installateur** (fichier `installed.lock`) ; toute nouvelle tentative est refusée.

Alternative pour le développement et les tests : `docker compose up` (voir `INSTALLATION.md`).

### 22.2. Mise à jour

Après remplacement des fichiers par une nouvelle version, l'application détecte l'écart de version, affiche un écran **Mettre à jour**, recommande une sauvegarde, exécute les migrations en attente et journalise. Les migrations sont rejouables en sécurité, jamais destructrices sans migration explicite documentée dans `CHANGELOG.md`.

**Jalon 9 (phases 49 à 53)** : le portail et chacun de ses modules se mettent à jour **depuis l'interface**, d'un clic de l'administrateur, jamais automatiquement : archives authentifiées par le catalogue signé, sauvegarde de la base et du code, retour arrière automatique en cas d'échec et possible pendant 7 jours. Les modules officiels sont publiés séparément du noyau ; l'assistant d'installation télécharge ceux que l'on choisit. Détail : `docs/specifications/mises-a-jour.md` (ADR 0040, 0041). La procédure manuelle ci-dessus reste valable (installation par Git, mises à jour désactivées par la configuration).

### 22.3. Tâches planifiées

L'hébergement mutualisé n'offre pas toujours de cron. Les tâches (purge de la corbeille, orphelins, calculs de retard, futurs rappels) sont déclenchées soit par un **cron externe** appelant `/cron/{jeton}`, soit de manière **paresseuse** à la connexion d'un gestionnaire si la dernière exécution date de plus de 24 h. Chaque exécution est journalisée.

### 22.4. Sauvegarde et restauration

`INSTALLATION.md` documente la sauvegarde (base SQL + répertoire de données + fichier de configuration) et la restauration, avec un **contrôle de cohérence** (fichiers référencés absents, fichiers orphelins) lancé depuis l'écran de maintenance.

Phase 21 (décisions du 21/11/2026) : écran **Paramètres → Maintenance** (administrateur). Les fichiers orphelins sont recherchés chaque jour et supprimés **par l'administrateur, d'un clic**, une fois le délai de grâce de 7 jours écoulé (journalisé). Les caches recalculables (disponibilité des objets, quantités de pièces, compteurs d'utilisation des fichiers) sont **corrigés automatiquement** chaque jour. Les photos dont le fichier a disparu sont **signalées et retirées d'un clic** (journalisé), l'écran conseillant d'abord de restaurer `var/uploads`.

### 22.5. Mode démo

Activable **uniquement à l'installation sur une base vide**, ou par l'administrateur si la base ne contient aucune donnée réelle. Toutes les lignes de démonstration portent un marqueur `is_demo` ; les images sont des SVG génériques. Bannière sur toutes les pages. La désactivation supprime exclusivement les lignes et fichiers marqués, et ne touche jamais aux comptes réels ni à la structure. Jeu de données : ≥ 30 objets variés, ≥ 15 articles, 6 lieux, 10 tiers, prêts en cours et en retard, interventions ouvertes, objets confiés, vendus, ensembles, lots, 4 utilisateurs (un par rôle).

Phase 20 (décisions du 21/11/2026) :
- Les **4 comptes de démo** (`demo-lecteur`, `demo-benevole`, `demo-gestionnaire`, `demo-admin`) ont des **mots de passe aléatoires**, affichés **une seule fois** à l'administrateur qui charge la démo (page Démonstration, résultat de l'assistant ou `bin/console`).
- **Tout ce que crée un compte de démo est une donnée de démo** et part avec elle ; ce que créent les comptes réels est toujours conservé.
- « Donnée réelle » qui interdit le chargement : tiers, objets, pièces, prêts, interventions, kits et lots, inventaires non marqués. Les comptes utilisateurs, lieux, familles et listes n'en sont pas.
- La suppression est **refusée** tant qu'une fiche réelle est liée à la démo (objet réel rangé dans un lieu de démo, prêt réel à une personne de démo, ligne de prêt ou de kit mêlant les deux…) ; la page Démonstration liste ces liens. Un lieu de démo encore cité par l'historique d'une fiche réelle est conservé, désactivé.
- Les comptes de démo sont **anonymisés** (jamais supprimés : le journal, en ajout seul, garde leurs lignes, marquées `is_demo` dès l'écriture). Un compte de démo ne peut pas supprimer la démo.
- Les illustrations sont des PNG dessinés par le portail (pas de SVG servi : risque de script). La numérotation des objets reprend après le dernier objet réel.

---

### 22.6. Environnement du portail (phase 57, décisions du 04/12/2026)

Chaque portail déclare dans `var/config.php`, jamais dans la base, s'il est la **production** ou une copie d'essai : **pré-production**, **recette**, **qualification** ou **développement** (identifiants sans accent). Hors production, le noyau ne laisse partir aucun effet réel : courriels redirigés vers une adresse de contrôle, écritures vers Paheko et messages Talk retenus, documents officiels marqués « SPÉCIMEN », pages publiques non indexées ; un bandeau permanent rappelle l'environnement (orange en pré-production, bleu en recette et qualification, violet en développement). Les modules ne testent pas le nom de l'environnement : ils demandent au noyau si un type d'effet est permis. L'environnement ne se change pas depuis l'interface ; un portail installé avant cette fonction le déclare une seule fois à l'écran **Mettre à jour**, avec un message d'information, et reste considéré comme production si le fichier ne peut pas être écrit. Il est distinct du mode d'exécution technique (`app.env`). Détail : `docs/specifications/environnements.md` (ADR 0043).

### 22.7. Modules réservés à certains environnements et Gestion du catalogue (phase 63, décisions du 04/12/2026)

Un module peut déclarer dans `module.json` les environnements où il fonctionne (champ `environnements`) ; ailleurs, le noyau le marque **Indisponible** et n'en charge rien, sans toucher à ses données. Aucun module existant n'est restreint. Le premier module concerné est **Gestion du catalogue** (`catalogue_blobora`), outil du mainteneur disponible partout sauf en production et absent des archives distribuées : il publie le catalogue officiel sur GitHub et `blobora.geekmag.fr`, le renouvelle automatiquement avant son expiration si les clés et accès ont été mémorisés (option, jamais par défaut, jamais en base), et contresigne les modules d'autres auteurs avec une **clé de revue** distincte de la clé du projet (niveau « Vérifié par Blobora »). Détail : `docs/specifications/catalogue-blobora.md` (ADR 0045 à 0047).

## 23. Sécurité

Mots de passe hachés ; sessions sécurisées (`HttpOnly`, `Secure`, `SameSite`), régénération à la connexion, expiration ; protection CSRF sur toute écriture ; échappement systématique en sortie (XSS) ; requêtes préparées exclusivement ; validation serveur de toutes les entrées ; contrôle des permissions côté serveur à chaque requête ; contrôle du contenu réel des fichiers téléversés et stockage hors racine web ; configuration et données hors racine web ou protégées par `.htaccess` ; limitation des tentatives de connexion ; en-têtes de sécurité (CSP, `X-Content-Type-Options`, `Referrer-Policy`) ; installateur verrouillé ; jeton de cron ; journalisation des opérations sensibles sans secret ; dépendances suivies pour les vulnérabilités. Détail dans `SECURITY.md`.

---

## 24. Évolutions prévues (hors MVP)

**Caisse et Adhérents** : spécifiés en phase 31 dans `modules/adherents/SPECIFICATION.md`, avec la comptabilité tenue dans **Paheko** (ADR 0029 et 0030). Module **Dons** (dons, reçus fiscaux numérotés et immuables sur le modèle Cerfa, exports comptables), spécifiés dans `modules/adherents/SPECIFICATION.md` et `modules/dons/SPECIFICATION.md`, en s'appuyant sur l'entité Tiers du noyau. Avant de l'écrire, comparer avec Paheko (libre, AGPL, conçu pour les associations loi 1901) : une passerelle pourrait suffire.

Autres : rappels de retour par e-mail · contrat de prêt et fiche d'intervention en PDF · étiquettes QR imprimables · import CSV · statistiques avancées et indicateurs environnementaux (kg réemployés, CO₂ évité) · caisse · multi-sites avancé · multi-associations · API d'écriture authentifiée · PWA hors ligne (uniquement avec un comportement défini) · notifications · internationalisation.

L'architecture doit permettre ces ajouts sans refonte (voir `ARCHITECTURE.md`).

---

## 25. Jalons de développement

Chaque jalon livre une version **utilisable** par les bénévoles, avec tests, migrations, documentation et revue de sécurité. Les règles de travail avec Claude Code (une phase à la fois, validation avant la suivante) restent celles de la V1 et sont détaillées dans `CLAUDE.md`.

### Jalon 1 — Le portail et le stock existent (MVP minimal)
**Noyau** : socle technique, système de modules, migrations, installation + verrouillage, mise à jour, authentification unique et 4 rôles, journal, fichiers, paramètres, tableau de bord cadre. **Module Stock** : lieux, catégories et listes de valeurs, **objets** (noyau fixe, consultation/édition, verrouillage optimiste, photos), déplacement, journal + historique, recherche et filtres de base, export CSV, tableau de bord minimal.

### Jalon 2 — L'atelier travaille
**Tiers**, nature de détention et **objets confiés**, **prêts** multi-lignes avec réservations et retours, **interventions** avec vue Atelier, **articles en quantité** avec mouvements et consommation par intervention, sorties définitives et ventes, archives, actions rapides mobiles complètes.

### Jalon 3 — L'association s'organise
**Champs personnalisés**, regroupements (ensembles, lots), QR codes, vues enregistrées, corbeille avec rétention, inventaire par lieu, RGPD (durées, anonymisation, export d'un tiers).

### Jalon 4 — Le portail s'ouvre
Consultation publique, API publique, **plugin WordPress**, mode démo complet, maintenance (orphelins, cohérence, cron), statistiques simples, PWA installable, accessibilité RGAA, performances, documentation finale, publication de la version 1.0 (noyau + Stock).

### Jalon 5 — Le portail se connecte
**Noyau** : fournisseur d'identité OpenID Connect et applications connectées, groupes, événements diffusés. **Module Messagerie** : connexion à Nextcloud Talk par le portail, notification des objets confiés (`modules/messagerie/SPECIFICATION.md`). Version 1.1.0.

### Jalons suivants — Nouveaux modules
Adhérents et Caisse livrés (jalon 7) ; Dons à spécifier (DON-01, `modules/dons/ROADMAP.md`). État de chaque composant : `ROADMAP.md`.

---

## 26. Critères d'acceptation

Les critères détaillés sont dans `ACCEPTANCE_TESTS.md`. Résumé par jalon :

**Jalon 1** : installation sur un hébergement mutualisé Apache/PHP 8.4 en moins de 10 minutes sans ligne de commande ; installateur verrouillé ensuite ; mise à jour par remplacement de fichiers ; chaque rôle ne voit et ne fait que ce que §17 autorise, vérifié par tests automatisés côté serveur ; un objet se crée, se consulte, se modifie selon §3.1, se déplace ; deux modifications concurrentes ne s'écrasent pas ; chaque modification apparaît dans l'historique avec ancienne et nouvelle valeur ; une photo de smartphone est acceptée, redimensionnée, débarrassée de ses métadonnées ; l'export CSV d'une liste filtrée s'ouvre dans LibreOffice.

**Jalon 2** : un vélo d'adhérent est déposé, suivi, réparé en consommant des pièces (stock décrémenté), rendu ; un ensemble se prête en une opération ; un second prêt sur le même objet est refusé ; un retour dégradé propose une intervention ; une vente archive la fiche avec prix et acquéreur ; un article sous seuil apparaît sur le tableau de bord.

**Jalon 3** : un champ ajouté par l'administrateur apparaît sur les fiches ciblées, se filtre, s'exporte ; son type est verrouillé dès qu'une valeur existe ; une fiche supprimée est restaurée avec photos et historique ; un tiers anonymisé ne casse ni les prêts ni l'historique.

**Jalon 4** : la liste publique n'expose aucun champ non marqué public ni aucune donnée de tiers (test automatisé) ; le shortcode WordPress affiche les vélos à vendre du site de l'association ; la désactivation de la démo ne supprime que les lignes `is_demo` (test avec données réelles mêlées) ; l'application est installable comme PWA ; aucune vulnérabilité connue dans les dépendances.

---

## 27. Documentation du dépôt

`CLAUDE.md` (point d'entrée pour Claude Code) · `README.md` · `SPECIFICATION.md` (ce document : noyau + module Stock) · `ARCHITECTURE.md` · `DATABASE.md` · `SECURITY.md` · `PRIVACY.md` · `INSTALLATION.md` · `API.md` · `UI.md` · `ROADMAP.md` · `ACCEPTANCE_TESTS.md` · `CHANGELOG.md` · `CONTRIBUTING.md` · `LICENSE` · `docs/adr/` (décisions d'architecture) · `modules/<nom>/SPECIFICATION.md` (modules futurs).

## 28. Licence et crédits

Portail et modules : **GNU AGPLv3**. Plugin WordPress : **GPLv2 ou ultérieure**. Créateur : Eric Fourchon. Première association utilisatrice : Léognan en transition. Dépôt : `github.com/Geekmagfr/Blobora-Portal`. La rubrique « À propos » affiche nom, version du portail et de chaque module, description, association, créateur, changelog et licence.
