# Spécification Portal — Blobora Auto Cloud

**Version :** 0.6 · **Tâches :** CLD-02 à CLD-04, CLD-13 à CLD-14 et Garage.

**Référentiels fonctionnels (Automotive) :**
- [Cahier des charges Auto Cloud](https://github.com/Geekmagfr/Blobora-Automotive/blob/main/docs/components/cloud/README.md) : rôle, parcours et comportements propres à Cloud.
- [Checklist fonctionnelle Launcher](https://github.com/Geekmagfr/Blobora-Automotive/blob/main/docs/components/launcher/FEATURE_CHECKLIST.md) : fonctions attendues et état du socle d’interface réutilisé par le Mode Autoradio.
- [Source de rendu commune](https://github.com/Geekmagfr/Blobora-Automotive/tree/main/apps/launcher/ui/) : HTML/CSS partagé.

Cette spécification décrit l’intégration propre à Portal. La roadmap Cloud Portal suit son état d’intégration ; elle ne redéfinit pas les fonctions Launcher. Toute maquette du Mode Autoradio reflète l’état indiqué par la checklist et signale clairement les fonctions encore absentes.

## Périmètre livré par CLD-02

- Module officiel Portal `cloud`, accessible seulement après authentification et avec la permission `cloud.acceder`.
- Page intégrée au cadre visuel Portal, avec navigation, traductions françaises et aide contextuelle.
- Maquette fonctionnelle affichant **Hello World**.
- Bouton **Mode Autoradio** ouvrant une présentation plein écran et bouton **Retour au portail** qui ferme ce mode. Si l'API plein écran est refusée ou indisponible, la présentation reste dans une boîte de dialogue accessible.
- Icône SVG unique, dessinée pour rester lisible à différentes tailles.

## Accès

Portal reste l'unique autorité d'identité. `cloud.acceder` est accordée par la matrice Portal à partir du rôle Contributeur. La route exige cette permission côté serveur ; masquer le menu ne constitue pas le contrôle d'accès.

Cette permission ne donne accès à aucune donnée véhicule. CLD-02 ne crée pas de session, d'utilisateur, de rôle de véhicule, de stockage, d'API ou d'intégration véhicule. L'accès par propriétaire/éditeur/lecteur et l'isolation véhicule définis en CLD-01 sont nécessaires avant toute future donnée ou action Cloud.

## Limites

CLD-03 intègre les styles et composants sémantiques communs du Launcher dans le dialogue Mode Autoradio. Les widgets véhicule restent indisponibles, sans valeur fictive ni requête vers une source véhicule. L'accès aux véhicules et leur isolation, le simulateur et les données simulées appartiennent aux jalons suivants. Le plein écran dépend du navigateur ; la boîte de dialogue native reste utilisable si son API est refusée.

## CLD-04 — Simulateur en ligne

- Le compte Portal connecté crée une session synthétique ; un autre appareil du même compte ouvre les liens Contrôle et Mode Autoradio.
- Les routes JSON sont de même origine sous `/cloud/api/v1/`, utilisent la session Portal et exigent `cloud.acceder` et le jeton CSRF pour les mutations.
- La session appartient au compte créateur. Son identifiant est un identifiant opaque, pas un secret d'accès ; propriétaire et permission sont vérifiés à chaque requête. Une session absente, expirée ou appartenant à un autre compte répond de façon privée sans révéler son existence.
- Le serveur ne stocke que les états synthétiques `speedKph`, `rpm`, `fuelPercent` avec origine `SIMULATED`. Aucune connexion au Data Hub, à un véhicule ou au matériel n'existe.
- Les commandes `setSpeed`, `setRpm` et `reset` sont validées strictement, bornées, limitées à 4 KiB et 10/s par session. Elles portent un UUID `commandId` et une révision attendue ; le rejeu retourne le résultat initial et une révision périmée retourne 409.
- La session expire après 15 minutes sans activité et au plus tard après quatre heures. Le Mode Autoradio interroge un snapshot au plus une fois par seconde quand il est visible ; réponse privée en `no-store`, arrêt en arrière-plan.
- Les réponses utilisent l'enveloppe d'erreur v1. Le client ne réessaie une commande ambiguë qu'avec le même UUID.

Le contrat normatif reste [simulator-control v1](https://github.com/Geekmagfr/Blobora-Automotive/blob/main/contracts/simulator-control/v1/README.md). CLD-04 est une démonstration ; elle ne constitue ni une télémétrie live ni une télécommande du véhicule.

## Garage Auto Cloud

La Vue d'ensemble liste les archives ZIP présentes sous `var/uploads/cloud/vehicle-packs/`. Le catalogue lit `pack.json` pour reconnaître le fabricant, le modèle, les vues du rendu, la présence d'un logo constructeur et le type de bus quand ces champs existent ; une valeur absente reste signalée comme non renseignée.

Le bouton d'une fiche récupère le ZIP et le remet à la visionneuse 3D existante. L'import local depuis la section de modélisation reste disponible pour un essai dans le navigateur. Les administrateurs peuvent ajouter un ZIP au serveur ; les archives restent sur le système de fichiers de l'installation Portal et sont accessibles seulement par les routes protégées du module.


## CLD-13 — Sous-navigation et maquette Launcher alignée

Auto Cloud conserve son entrée unique dans le menu global Portal et affiche une sous-navigation de module : Vue d’ensemble, Mode Autoradio, Simulateur, Paramètres Cloud et Entretiens et rappels. Le Mode Autoradio charge la maquette de référence de l’écran, tenue dans Portal depuis l’ADR 0058 et documentée dans [UI_REFERENCE.md](UI_REFERENCE.md). L’ancienne interface verte est archivée ; elle n’est plus rendue par la route active.

La vue autoradio d’une session de simulateur utilise le même prototype. Le parent Portal envoie les snapshots synthétiques via `postMessage` de même origine, avec `protocolVersion=1`, l’identifiant de session, la révision et l’état. Le prototype rejette les messages d’une autre origine, d’un autre type ou dont l’origine des données n’est pas `SIMULATED`. Les commandes restent sur l’API Cloud authentifiée et CSRF ; aucun message de l’iframe ne commande le véhicule.

Les Paramètres Cloud constituent un point d’entrée vers les réglages partagés Launcher/Companion. Le présent lot expose les domaines attendus, sans prétendre livrer leur stockage/synchronisation : ces règles restent le périmètre de CLD-05. Les fonctions et leur état restent reliés à la [checklist Launcher Automotive](https://github.com/Geekmagfr/Blobora-Automotive/blob/main/docs/components/launcher/FEATURE_CHECKLIST.md).


## CLD-14 — Poste de travail Auto Cloud et simulation pédagogique

La navigation Auto Cloud comprend une page de documentation VAN séparée du Poste de travail. Elle explique la chaîne trame brute → parseur VanLiveConnect → valeurs normalisées pour le Launcher, puis détaille les identifiants 0x8A4, 0x564, 0x664, 0x4FC, 0x464, 0x4DC et 0x824. Le périmètre exclut Radio et Navigation ; les états de climatisation restent inclus. Les sigles employés dans cette page sont définis dans un lexique qui donne le terme anglais original et son équivalence française. La page est documentaire : aucune trame ou donnée véhicule n’y est reçue, simulée ou persistée. Les longueurs et conversions non qualifiées sur la Peugeot 307 restent marquées comme références à confirmer.

Le statut « Code initial · non qualifié » désigne uniquement le premier parseur local Kotlin du Launcher pour le payload 0x8A4. Il n’implique ni connexion matérielle ni validation sur véhicule. Attribution et licence MIT du projet amont sont indiquées avec un lien direct vers son fichier d’identifiants.

Le raccourci Launcher **Entretien** (pictogramme voiture) ouvre le panneau de maintenance dans la maquette. Il reprend les rappels par date et/ou kilométrage, les filtres par état, l’historique, l’activation et l’ajout d’un entretien personnalisé. La page Auto Cloud **Entretiens et rappels** reste le futur point de gestion et de synchronisation bidirectionnelle ; les deux vues ne sont pas encore reliées et leurs exemples restent locaux à chaque maquette.

Le Launcher propose « Voiture » dans le sélecteur de widgets. Le widget n’affiche que le modèle; le toucher ou la souris le fait tourner, sans bouton dans la tuile. Sous le simulateur, l’utilisateur importe un ZIP format 1 et peut aussi inspecter le pack dans la visionneuse. Le pack est validé dans le navigateur, conservé dans IndexedDB local et jamais envoyé à une route Portal. Les six commandes d’ouvrants se trouvent dans le simulateur; leurs états synthétiques pilotent le widget et la visionneuse sans émettre de commande véhicule. L’attribution du pack reste affichée. Les packs sans cockpit ne proposent pas de vue intérieure. Sous l’aperçu Launcher, un widget de vues permet de basculer le widget Voiture et la visionneuse en vue du dessus ou en vue intérieure quand le pack fournit ces assets. La vue intérieure joue l’intro vidéo en plein cadre puis la fond dans l’image du tableau de bord; le retour à l’extérieur se fait en choisissant une autre vue.

**Orientation dynamique du widget Voiture (CLD-21).** Le widget Voiture et la visionneuse reçoivent la vitesse synthétique `speedKph` et appliquent, du plus prioritaire au moins prioritaire :

1. **Ouvrants** : un ouvrant ouvert impose son angle (`doorViews`) et son animation ; la rotation et le figeage sont suspendus. L’angle d’avant l’ouverture est mémorisé et retrouvé à la fermeture, puis la règle applicable reprend.
2. **Orientation figée** : un tap ou un clic sans glissement fige l’angle courant (badge « Figée », bouton Figer/Libérer et touche Entrée dans la visionneuse) ; la vitesse ne le change plus, un glissement reste possible et l’angle obtenu est conservé. Un nouveau tap libère l’orientation, qui rejoint aussitôt la cible automatique. Le tap simple attend 400 ms pour ne pas entrer en conflit avec le double-tap du Launcher (mode déplacement).
3. **En roulant** (passage au-dessus de 5 km/h) : vue arrière, dans le sens de la marche. Après une rotation manuelle, retour automatique à la vue arrière 5 s après le relâchement.
4. **À l’arrêt** (sous 2 km/h pendant 3 s, ou première vitesse reçue ≤ 5 km/h) : vue de profil ; une rotation manuelle à l’arrêt est conservée.

Vitesse inconnue : aucune orientation automatique, le widget garde `homeView`. Les changements d’angle passent image par image par le plus court chemin (600 ms au plus) et sont instantanés si `prefers-reduced-motion` est actif ou hors de la vue extérieure. Le manifeste `pack.json` accepte deux champs facultatifs, entiers ramenés dans `[0, frames)` : `config.sideView` (profil, défaut `homeView` + un sixième de tour, `homeView` étant un trois-quarts avant) et `config.rearView` (arrière, défaut `sideView` + un quart de tour) ; pour les packs à 48 images et accueil en 8, profil = 16 et arrière = 28. La marche arrière n’est pas gérée faute de signal de rapport.

**Vue de conduite côte à côte (CLD-22).** Quand la page hôte fournit un contenu de zone intérieure (élément `[data-vm-inset]` placé dans `<blobora-vehicle-model>` ; dans le Launcher, le compteur de vitesse) et que la scène du widget est au moins 1,6 fois plus large que haute, la voiture qui roule (vue arrière automatique, non figée, sans ouvrant ouvert, hors rotation manuelle) glisse contre le bord gauche pendant sa rotation vers l’arrière ; la zone intérieure occupe la partie droite libérée et apparaît en fondu à la fin du glissement. Le rangement est abandonné (zone effacée, puis voiture recentrée) à l’arrêt, à la vitesse inconnue, au figeage, à l’ouverture d’un ouvrant, hors de la vue extérieure et dès le premier glissement manuel ; en roulant, il reprend avec le retour automatique à la vue arrière, 5 s après le relâchement. Le décalage se calcule sur la silhouette mesurée de la vue arrière ; sans au moins 120 px libres pour la zone, le widget reste centré. La visionneuse du poste de travail ne fournit pas de zone intérieure et reste centrée.

**Cadrage.** La silhouette de chaque vue est mesurée au chargement du pack (fond transparent ou couleur du coin ; lignes et colonnes de moins de 4 pixels sur une image réduite à 240 px ignorées, ce qui écarte l’antenne). L’image est réduite au besoin (facteur `--vm-fit`, 0,5 au minimum) pour que l’union des silhouettes reste dans la scène avec une marge de 4 % de sa hauteur : ni bas de caisse, ni pare-chocs, ni roues ne sont tronqués ; seule l’antenne peut l’être.

L’accueil est un poste de travail pleine largeur : la maquette Launcher de référence occupe tout l’espace de contenu du Portal au format 16:9 ; le simulateur et ses outils sont placés sous l’aperçu. Les quatre destinations (Poste de travail, Simuler l’ordinateur de bord, Interface de l’autoradio et Paramètres Cloud) apparaissent dans l’arborescence Auto Cloud de la navigation latérale globale du Portal. Aucun volet de navigation bleu interne n’est ajouté. La page n’affiche pas de bouton de création de session.

La simulation web locale partage les états synthétiques avec l’iframe de même origine et les onglets Auto Cloud du même profil de navigateur. La page dédiée du simulateur permet de garder les commandes et la console visibles pendant que la maquette Launcher reste en plein écran dans l’onglet Poste de travail. Les messages réutilisent l’enveloppe visuelle `blobora.simulator.snapshot.v1`, portent `origin=SIMULATED`, et n’atteignent jamais l’API du véhicule. La console conserve un historique local limité aux derniers messages et le diagramme représente la direction réelle des messages observée par la page. Aucun accusé de réception de l’application Android n’est affiché. Le simulateur expose trois cibles : maquette web (active), application Android (non implémentée) et autoradio réel (non implémenté).

L’apparence du simulateur reprend les surfaces vitrées et les accents bleus/cyan du Launcher, indépendamment de la charte Portal. La console reste lisible et utilisable sans animation ; les animations respectent la préférence de réduction des mouvements. Un glossaire visible explique BCM, UCH, OBD-II, API, JSON et GPX.

Toutes les pages Auto Cloud utilisent un défilement vertical quand leur contenu dépasse la fenêtre. Le poste de travail garde son fond sur toute la zone ; le Launcher conserve sa taille validée et s’aligne à gauche. Sur grand écran, le simulateur s’affiche à droite ; sous 1 100 px, les deux panneaux s’empilent. Les unités métriques ou impériales et la langue française ou anglaise se règlent depuis les options du Launcher ou Paramètres Cloud, avec des préférences locales partagées. Les curseurs plafonnent par défaut à 220 km/h et 6 000 tr/min ; un pack peut remplacer ces maxima par `simulationLimits.speedKph` et `simulationLimits.rpm`. Sans véhicule chargé, aucun dessin de remplacement n’apparaît ; un widget texte Marque/Modèle reste en place et un logo de marque peut être choisi localement par appui long. La barre inférieure ouvre le menu Outils avec Personnaliser, Véhicule, Diagnostic et Paramètres. Le tableau de bord se répartit sur des bureaux horizontaux, ajoutables puis supprimables quand ils sont vides ; ses zones s’étendent à tout le cadre principal. Les widgets synthétiques comprennent vitesse analogique et numérique, compte-tours, carburant, température extérieure, marque/modèle, kilométrage total et kilométrage du trajet ; le cerclage de vitesse devient rouge au-delà de 130 km/h. À 3 °C ou moins, le Launcher affiche en haut à droite une alerte « Risque de verglas » avec un pictogramme agrandi ; elle se ferme au toucher ou après 30 secondes. Le compte-tours utilise les seuils par défaut 800/3 000/4 000/5 000/5 200 tr/min (vert/jaune/orange/rouge/rouge clignotant). Dès 5 200 tr/min, l’alerte « Risque casse moteur ! Lâcher l’accélérateur » reste visible jusqu’à ce que le régime repasse sous le seuil. Chaque pack peut remplacer ces valeurs via `rpmThresholds.greenFrom`, `yellowFrom`, `orangeFrom`, `redFrom` et `criticalFrom`. Le simulateur local permet de saisir les kilométrages total et trajet ; les alertes d’entretien attendent une règle d’échéance fournie par le pack, sans intervalle arbitraire.

La page **Interface de l’autoradio** présente les actions d’ouverture dans un nouvel onglet et en plein écran. Le bouton de fermeture par croix n’apparaît que pendant le plein écran web. Les actions de synchronisation vers la voiture et d’export local sont présentes comme objectifs ergonomiques, mais désactivées et étiquetées Non implémenté.

La page **Paramètres Cloud** inventorie les choix d’accueil, bibliothèque, widgets, affichage, thème (manuel clair/sombre ou automatique), horaires solaires/GPS, phares, apparence, marque/pack, données véhicule, entretien, export et synchronisation Companion. Chaque option indique Maquette, Non implémenté ou À préciser. Ce catalogue est un aperçu d’ergonomie ; il ne signifie ni sauvegarde, ni transfert de fichiers, ni intégration véhicule.

## CLD-24 — Simulateur lié vitesse, régime et rapport ; pack voiture complet

**État : spécification validée par Eric le 14/12/2026 (PR #184), implémentée par la PR CLD-24 suivante.** Données de référence : [fiche technique Peugeot 307 1.6 HDi](https://github.com/Geekmagfr/Blobora-Automotive/blob/main/docs/vehicles/peugeot-307-1-6-hdi-fiche-technique.md) (Automotive).

### Objectif

Le simulateur relie vitesse, régime et rapport engagé comme sur une voiture à boîte manuelle, embrayage engagé. Quand un pack voiture contenant des données techniques est importé, le simulateur et la maquette Launcher s'y adaptent : nombre de rapports, course des curseurs, graduations des cadrans, seuils du compte-tours.

### Périmètre

- Poste de travail (simulation locale) et page Contrôle de la session en ligne (CLD-04) utilisent **un seul module JavaScript pur** `public/assets/js/cloud/transmission.js`, sans DOM ni réseau, testable seul.
- Le modèle est **statique** : il calcule le régime à partir de la vitesse et du rapport. Il ne simule ni accélération, ni couple, ni masse, ni aérodynamique ; aucune donnée de ce type n'existe dans le pack.
- Le simulateur Python d'Automotive (SIM-09/10) n'est pas modifié. Les règles ci-dessous lui restent compatibles (même formule, même notion de développement).

### Valeurs par défaut sans pack

Sans pack ou sans `powertrain.json` valide, le simulateur utilise un profil **synthétique**, signalé comme tel :

| Paramètre | Valeur |
|---|---|
| Rapports | R, N, 1 à 6 |
| Développements (km/h à 1 000 tr/min) | 8,5 · 15,5 · 24,5 · 33 · 41 · 49 |
| Marche arrière | développement inconnu |
| Ralenti / coupure | 800 / 5 800 tr/min |
| Compteur / compte-tours | **220 km/h** / 6 000 tr/min (décision d'Eric du 14/12/2026 : graduation courante, réaliste) |
| Passage automatique | montée dès 1 800 tr/min sur le rapport supérieur, descente sous 1 500 tr/min |
| Couleurs du compte-tours | seuils actuels de la maquette (800 / 3 000 / 4 000 / 5 000 / 5 200) |

### Modes

- **Lié** (par défaut) : la vitesse pilote ; le régime est calculé ; le rapport est choisi automatiquement (**Auto**) ou imposé par l'utilisateur (**Manuel**).
- **Libre** : comportement actuel, curseurs vitesse et régime indépendants, pour injecter des valeurs incohérentes ; le rapport choisi est transmis tel quel sans effet sur les autres valeurs.

Le mode et l'état Auto/Manuel sont visibles en permanence et annoncés aux lecteurs d'écran.

### Règles du mode lié

Notations : `d(g)` développement du rapport `g` en km/h à 1 000 tr/min ; `régime(g) = vitesse × 1000 / d(g)`.

1. **Arrêt** : vitesse 0 → point mort, régime = ralenti.
2. **Démarrage** : `0 < vitesse < ralenti × d(1) / 1000` (≈ 7 km/h pour la 307) → 1re, régime = ralenti, état « embrayage patiné ».
3. **Auto** : le rapport candidat est le plus haut rapport `g` tel que `régime(g) ≥ montée` ; **si aucun rapport ne remplit la condition, le candidat est la 1re** (pour la 307, entre ≈ 7 et ≈ 14 km/h, où la 1re tourne sous 1 600 tr/min). Depuis le point mort (départ ou retour de la règle 1 ou 2), le rapport engagé est directement le candidat. Ensuite, on monte dès qu'un candidat plus haut existe ; on ne descend que si le régime du rapport courant passe sous `descente`, vers le candidat (donc au plus bas la 1re). Cet écart évite les oscillations quand on fait glisser le curseur.
4. **Manuel** : un clic sur un rapport le fixe ; un bouton « Auto » rend la main.
   - régime calculé inférieur au ralenti → régime = ralenti, état « embrayage » (pas de calage simulé) ;
   - régime calculé supérieur à la coupure → la vitesse est plafonnée à `coupure × d(g) / 1000`, état « coupure d'injection ».
5. **Point mort** avec vitesse > 0 : roue libre, régime = ralenti.
6. **Marche arrière** : avec un développement connu (`transmission.reverse`), même calcul qu'un rapport avant : sous le ralenti, régime = ralenti et état « embrayage patiné » ; au-delà de la coupure, vitesse plafonnée et état « coupure d'injection » ; aucun plafond propre sauf `simulation.reverseMaxKph` déclaré par le pack (décision d'Eric du 14/12/2026). Développement inconnu (profil synthétique) : vitesse limitée à 25 km/h et régime **inconnu** (cadran sans valeur), jamais 0.
7. La course du curseur de vitesse est la graduation du compteur (`instruments.speedometerMaxKph`) ; celle du régime, la graduation du compte-tours. La vitesse maximale homologuée (`performance.vmaxKph`) est seulement indiquée.
8. **Marche arrière non synchronisée** (décision d'Eric du 14/12/2026) : en mode lié, **R** ne s'engage qu'à l'arrêt, et depuis R (ou depuis le point mort en reculant) un rapport avant ou **Auto** ne s'engage qu'à l'arrêt. Sinon le rapport reste inchangé et la ligne d'état affiche « arrêtez-vous avant d'engager ou de quitter la marche arrière », annoncé aux lecteurs d'écran. Le point mort reste toujours accessible ; les rapports avant entre eux sont libres. Le mode libre n'applique pas cette règle.

Valeurs pour la 307 (montée 1 600, descente 1 400) : N à 0 ; 1re jusqu'à 26 km/h ; 2e de 26 à 43 ; 3e de 43 à 60 ; 4e de 60 à 74 ; 5e au-delà ; 130 km/h en 5e = 2 805 tr/min. Marche arrière (pignons 12 × 31 × 40, inverseur de 31 dents sans effet sur le rapport, RTA B707.5) : 9,17 km/h à 1 000 tr/min, embrayage patiné sous 7,3 km/h, 16 km/h = 1 745 tr/min, coupure à 44 km/h.

### Sélecteur de rapport

- Boutons **R · N · 1 … n** dans un groupe de type radio ; seuls les rapports déclarés par le pack apparaissent (pas de 6e pour la 307).
- Le rapport engagé est en **surbrillance nette** : fond inversé, contour épais et texte gras, perceptible sans la couleur ; `aria-checked="true"` et annonce du changement en zone `aria-live` polie.
- En Auto, la surbrillance suit le rapport choisi par le simulateur ; un badge « Auto » ou « Manuel » l'accompagne.
- Navigation au clavier par flèches ; cibles tactiles d'au moins 44 px ; icône et libellé texte pour le bouton Auto.

### Pack voiture complet

Le ZIP format 1 (`pack.json`) accepte deux fichiers **facultatifs** à sa racine, mêmes noms et même rôle que dans le [contrat de pack Automotive v1](https://github.com/Geekmagfr/Blobora-Automotive/blob/main/contracts/vehicle-profile-pack/v1/README.md) :

| Fichier | Contenu | Utilisé par |
|---|---|---|
| `vehicle.json` | identité technique : marque, modèle, phase, motorisation, réseau, sources ; aucun VIN | affichage, inspection du pack |
| `powertrain.json` | moteur, boîte, pneus, performances, instruments, règles de simulation | simulateur, cadrans de la maquette |

- `pack.json` reste au format 1 ; un pack sans ces fichiers fonctionne comme aujourd'hui.
- Validation stricte dans le navigateur : `format` = 1 ; 1 à 8 rapports avant numérotés sans trou ; dentures entières positives ; développements, régimes et graduations finis, positifs et bornés (vitesse ≤ 400 km/h, régime ≤ 12 000 tr/min) ; ralenti < coupure ≤ graduation du compte-tours ; seuils de couleur croissants ; fichier ≤ 64 Kio. Les champs inconnus sont ignorés ; `null` signifie « inconnu ».
- `transmission.reverse` : `teeth` (menant, mené), `idlerTeeth` (pignon inverseur, informatif), `kphPer1000Rpm`, `synchronized` (informatif : la règle 8 s'applique à toute marche arrière) ; tout est facultatif, `null` = inconnu.
- Le développement utilisé est calculé à partir des dentures, du pont et de la circonférence de roulement quand ils sont présents ; `kphPer1000Rpm` sert de contrôle et de repli. Un écart de plus de 1 % entre les deux est signalé dans l'état d'import.
- Un `powertrain.json` invalide **ne bloque pas** le rendu 3D : le visuel se charge, le simulateur repasse aux valeurs par défaut et l'état d'import indique la raison.
- À chaque import ou restauration du pack (IndexedDB, CLD-14), la configuration dérivée (marque, modèle, `powertrain.json` validé, limites, seuils) est écrite dans la clé `blobora.cloud.vehiclePack` du stockage local, jusque-là jamais écrite. Le simulateur s'actualise sans rechargement (événement `blobora:cloud-vehicle-config` dans l'onglet, distinct de `blobora:cloud-vehicle-pack` qui demande le chargement d'un ZIP du Garage, événement `storage` dans les autres onglets, dont la page Contrôle d'une session).

Fichiers de référence de la 307 : [`modules/cloud/packs/peugeot-307-sw-gris-fer/`](packs/peugeot-307-sw-gris-fer/). Ils sont ajoutés par Eric à son pack v2 pour former la v3 ; les images et la vidéo, sous licence CC BY 4.0, ne sont pas versionnées dans le dépôt.

### États transmis

- Snapshot local et `postMessage` vers la maquette : champs facultatifs `gear` (`"R"`, `"N"`, `1` … `8`), `gearMode` (`"auto"` ou `"manual"`), `driveStatus` (`coupled`, `slipping`, `clutch`, `cutoff`, `neutral`) et `rpm` à `null` quand il est inconnu. Origine toujours `SIMULATED`.
- **Limite connue (session sur deux appareils)** : le pack reste propre à chaque navigateur. La page Contrôle calcule l'état lié avec le pack importé sur son appareil, mais le Mode Autoradio d'un autre appareil gradue ses cadrans avec sa propre configuration : synthétique, ou celle d'un autre pack. La session ne transporte ni le pack ni ses cadrans. Les transmettre (par exemple `setInstruments`, ou un champ facultatif du snapshot) demande une évolution du contrat `simulator-control`, à planifier ; d'ici là, importez le même pack sur les deux appareils.
- La maquette reçoit dans `vehiclePack` les limites (`simulationLimits`) et seuils (`rpmThresholds`) dérivés de `powertrain.json`.
- Session en ligne : nouvelle commande atomique `setDrive` dont `value` vaut `{speedKph, rpm, gear, gearMode[, driveStatus]}`, calculée côté Contrôle ; le serveur valide strictement clés, types et bornes (0–400 km/h, comme la graduation maximale d'un pack ; 0–12 000 tr/min ou `null` ; rapport `R`, `N` ou entier 1–8 ; mode et état dans leurs énumérations). Le serveur ne connaît pas le pack et ne vérifie pas la cohérence physique. `setSpeed` et `setRpm` restent acceptées (mode Libre). L'ajout de ces champs facultatifs au contrat simulator-control v1 fait l'objet d'une PR Automotive associée (touche aussi SIM).

### Tests prévus

- Module pur : `node --test` (bibliothèque standard de Node, aucune dépendance ajoutée) sur les règles 1 à 7, l'hystérésis, les rapports masqués, les valeurs par défaut et la validation de `powertrain.json` (valide, incomplet, incohérent, champs hors bornes).
- Vecteurs 307 : régimes du tableau de la fiche technique à ± 1 %.
- PHP : `setDrive` accepté, borné, rejeté hors énumération, rejeu et révision périmée (`tests/Integration/Cloud/CloudTest.php`).
- Navigateur local : import du pack 307 v3 (5 rapports, 220 km/h), d'un pack synthétique de test à 210 km/h et 4 rapports, puis d'un pack sans `powertrain.json` ; surbrillance, clavier, 800×480.

### Hors périmètre

Accélération et freinage dynamiques, courbe de couple, consommation, conseil de changement de rapport dans le Launcher (LCH-08), boîte pilotée MCP6, données réelles du véhicule.

## CLD-25 — Galerie des widgets en mode démo

**État : spécification validée par Eric le 14/12/2026, réalisée (Cloud 0.10.0).** Choix d'Eric du 14/12/2026 : panneau du poste de travail ; vignettes en WebP animé.

### Objectif

Présenter chaque widget du Launcher sans obliger à manipuler les glissières du simulateur, placées plus haut dans la page : une carte par widget montre son apparence, son nom, sa fonction et ses gestes ; un clic le rend actif, et il s'anime seul en **mode démo** avec des valeurs fictives.

### Emplacement

- Nouveau panneau **« Galerie des widgets »** de la Vue d'ensemble (`data-workbench-panel="widget-gallery"`), géré par l'organiseur existant comme les autres panneaux : monter, descendre, afficher, masquer, réinitialiser. Position par défaut : après la visionneuse du pack voiture. Une disposition déjà enregistrée qui ne connaît pas ce panneau le reçoit à la fin, visible.
- Grille de cartes à colonnes automatiques (largeur minimale 220 px) ; une colonne sous 480 px.
- Ordre et regroupement repris des catégories du sélecteur de widgets (CLD-23) : Données véhicule, Identité, Audio, Divers. Un filtre par catégorie reprend les mêmes libellés.

### Carte d'un widget

Chaque carte contient, dans cet ordre :

1. **Vignette** : image WebP animée (voir *Vignettes*), texte alternatif décrivant le widget.
2. **Nom** (même libellé que le sélecteur, français et anglais).
3. **Fonction** : une ou deux phrases.
4. **Mini-aide des gestes** : liste des gestes disponibles, chacun avec son pictogramme, son libellé et son équivalent clavier ; un geste sans effet n'est pas listé.
5. Bouton **« Essayer »** (icône et libellé) qui active la carte.

La carte entière est cliquable ; le bouton reste l'élément focalisable et annoncé.

### Gestes documentés (comportement actuel de la maquette)

Gestes communs à tous les widgets du tableau de bord : **maintien** (480 ms) pour déplacer le widget. Les gestes du tableau de bord lui-même (maintien sur zone vide, glissement horizontal entre bureaux) ne sont pas listés sur les cartes.

| Widget | Toucher | Double toucher | Maintien | Glisser |
|---|---|---|---|---|
| Vitesse, Compte-tours, Carburant, Température, Kilométrage total, Kilométrage trajet, Marque / Modèle | — | — | déplacer | — |
| Logo de marque | choisir le logo | — | déplacer | — |
| Voiture | figer / libérer l'orientation | mode déplacement | — | faire tourner |
| Animation Pioneer | clip suivant | afficher « Choisir » | déplacer | — |
| Vu-mètre | stéréo ↔ mono | — | déplacer | — |

Équivalents clavier dans le mode vitrine : **Entrée** ou **Espace** = toucher ; **Maj + Entrée** = double toucher ; **flèches gauche/droite** = faire tourner la Voiture. Le déplacement n'a pas de sens dans une carte : la mini-aide l'indique « dans le Launcher » et le geste n'y a pas d'effet.

### Vignettes

- Une image **WebP animée** par widget, `public/assets/cloud/vitrine/<type>.webp`, qui boucle sur le cycle de démo du widget (au plus 6 s, 12 images par seconde, 320 × 200 px, **au plus 300 Ko**).
- Une image **WebP fixe** `<type>-fixe.webp` (première image du cycle), affichée à la place de l'animée quand le mouvement réduit est demandé (`<picture>` avec `media="(prefers-reduced-motion: reduce)"`) et quand l'utilisateur met la galerie en pause.
- Un bouton **Pause / Lecture des vignettes** en tête de panneau (RGAA : toute animation de plus de 5 s doit pouvoir être arrêtée) ; choix mémorisé localement.
- Les vignettes sont **produites par un script de développement** (`tools/cloud/vignettes-widgets.*`) qui ouvre la maquette en mode vitrine, joue le cycle de démo, capture les images et les assemble avec `img2webp` (libwebp). Aucune dépendance d'exécution n'est ajoutée au portail ; libwebp est crédité dans `module.json` (`composants`) comme outil de production. Le script est relancé quand le dessin d'un widget change.
- Widgets dépendant de fichiers de l'utilisateur : la vignette de la **Voiture** utilise une silhouette générique (aucun pack n'est distribué), dessinée par une page propre au script et pilotée par le même cycle ; celle de l'**Animation Pioneer** montre l'afficheur et son bouton sans clip (les clips `.lkd` ne sont pas distribués) ; celle du **Logo de marque** un logo neutre « Blobora ».

### Activation et mode démo

- Un clic sur une carte remplace sa vignette par le widget réel, rendu par la maquette de référence en **mode vitrine** : `launcher-prototype/index.html?vitrine=<type>` dans une iframe de même origine.
- **Une seule carte active à la fois** : activer une carte rend sa vignette à la précédente. Bouton **« Revenir à la vignette »** et touche **Échap**.
- La page hôte génère le **cycle de démo** et l'envoie à l'iframe par `postMessage` au format des états actuels, avec un marqueur `demo: true` ; la maquette n'invente aucune valeur. Cadence : 20 états par seconde au plus.
- Forme fixe, légère variation aléatoire (± 10 % d'amplitude ou de durée par cycle, bornée aux limites du widget) :

| Widget | Cycle de démo |
|---|---|
| Vitesse | 0 → maximum (4 s) → 0 (3 s), pause 2 s ; cerclage rouge au-delà de 130 km/h |
| Compte-tours | ralenti 800 → 5 500 tr/min (4 s) → 800 (2 s), pause 2 s ; traverse les seuils de couleur et affiche l'alerte casse moteur |
| Carburant | 100 % → 10 % (8 s), pause 1 s, retour instantané à 100 %, pause 2 s |
| Température extérieure | 12 °C → −2 °C (6 s) → 12 °C (6 s), pause 2 s ; alerte verglas sous 3 °C |
| Kilométrage total | défilement continu (+ 1 km toutes les 0,5 s) |
| Kilométrage trajet | 0 → 25 km (10 s), retour à 0, pause 2 s |
| Marque / Modèle | aucun cycle : « Marque / Modèle » d'exemple |
| Logo de marque | aucun cycle : logo neutre |
| Voiture | avec un pack importé : vitesse 0 → 90 km/h → 0 (orientation CLD-21, vue côte à côte CLD-22 si la carte est assez large), puis ouverture et fermeture des six ouvrants un par un, pause 2 s. Sans pack : message « Importez un pack voiture dans la visionneuse pour l'essayer » |
| Animation Pioneer | avec des clips importés : clip suivant toutes les 5 s. Sans clip : message renvoyant à l'import des clips |
| Vu-mètre | **signal de démo** : niveaux gauche/droite pseudo-aléatoires (rythme d'environ 120 battements par minute), sans micro ni lecteur audio ; un toucher bascule stéréo ↔ mono comme d'habitude |

- La démo **s'arrête** quand la carte sort de l'écran (`IntersectionObserver`), quand l'onglet est masqué, ou sur **Pause** (bouton de la carte active) ; elle reprend au même point. L'état de pause est transmis au widget (`pause` dans l'état de démo) : un lecteur qui anime seul, comme les clips Pioneer, se fige aussi. Les équivalents clavier ne s'appliquent pas quand le focus est sur un bouton, un champ ou un dialogue du widget (bouton « Choisir », fenêtre des clips), qui gardent leur comportement natif.
- Mouvement réduit demandé : les valeurs changent **par paliers** toutes les 2 s, sans interpolation ni transition.
- Les gestes du widget restent utilisables pendant la démo (par exemple figer l'orientation de la Voiture pendant qu'elle tourne).

### Mode vitrine de la maquette (`?vitrine=<type>`)

- Affiche **un seul widget**, en plein cadre, sans barre supérieure ni inférieure, sans bureaux, sans sélecteur ni menu Outils. Un `type` inconnu affiche un message d'erreur neutre.
- **Isolé des préférences et de l'état réels** :
  - n'écrit rien dans `localStorage` (disposition des bureaux, logo, préférences) ni dans IndexedDB ;
  - ignore le snapshot du simulateur stocké localement et ses événements `storage` : seuls les états marqués `demo: true` venant de la page parente de même origine sont appliqués ;
  - lit en lecture seule le pack voiture et les clips Pioneer déjà importés (IndexedDB) pour les widgets Voiture et Animation Pioneer ;
  - n'ouvre aucun sélecteur de fichier : le toucher du Logo de marque affiche « Disponible dans le Launcher ».
- Unités et langue : celles des préférences locales, en lecture seule.
- Le Launcher normal (sans paramètre) est inchangé.

### Fichiers prévus

- Maquette de référence : `public/assets/cloud/launcher-prototype/index.html` (mode vitrine), `stereo-vu-meter.js` (entrée « signal de démo »), `pioneer-oel.js` (clip suivant au pas de démo).
- Présentation : `src/Modules/Cloud/Domain/GalerieWidgets.php` (nouveau), `Http/CloudController.php`.
- Galerie : `src/Modules/Cloud/templates/accueil.html.twig` (panneau, entrée de l'organiseur), `public/assets/js/cloud/galerie-widgets.js` (nouveau : cartes, activation, pause), `public/assets/js/cloud/demo-widgets.js` (nouveau, pur : description des widgets et générateurs de cycles, sans DOM), `public/assets/css/cloud/workbench.css`, `public/assets/js/cloud/workbench.js` (panneau dans l'organiseur).
- Vignettes : `public/assets/cloud/vitrine/*.webp`, `logo-neutre.svg`, script `tools/cloud/vignettes-widgets.mjs`.
- `src/Modules/Cloud/translations/fr/cloud.php`, `src/Modules/Cloud/Aide/fr/` (nouvel article « Galerie des widgets »), `module.json`, `versions.json`, `modules/cloud/MODULE.md`, `UI_REFERENCE.md`, `CHANGELOG.md`.

Chaque élément de description d'un widget n'est écrit **qu'une fois** : catégorie et gestes dans `src/Modules/Cloud/Domain/GalerieWidgets.php` (rendu serveur des cartes), textes (nom, fonction, gestes, texte alternatif) dans `translations/fr/cloud.php` sous `cloud.galerie`, cycle de démo dans `demo-widgets.js`. Un test vérifie que `demo-widgets.js` et `GalerieWidgets` déclarent les mêmes types dans le même ordre. *(Réalisation : la spécification prévoyait tout dans `demo-widgets.js` ; les textes restent dans `translations/` comme toute chaîne de l'interface.)* Ce découpage préfigure le manifeste `widget.json` de l'idée ID-50.

### Sécurité

Aucune route serveur ni écriture : pages et ressources statiques existantes. `postMessage` vérifie l'origine dans les deux sens et la forme des états (types, bornes). Le mode vitrine n'écrit dans aucun stockage. Aucune nouvelle dépendance d'exécution ; CSP inchangée (images et iframe de même origine).

### Tests prévus

- `node --test` sur `demo-widgets.js` : chaque widget a nom, fonction, catégorie et gestes ; chaque cycle reste dans les bornes du widget, boucle, et respecte la variation de ± 10 % ; paliers en mouvement réduit.
- `tests/Integration/Cloud/CloudTest.php` et `tests/Unit/Modules/Cloud/GalerieWidgetsTest.php` : le panneau, les cartes et leurs vignettes sont présents sur la Vue d'ensemble ; une vignette animée et une fixe (WebP, 300 Ko au plus) existent pour chaque type déclaré ; isolement du mode vitrine ; `ContenuAideTest` (le portail n'a pas de commande `aide:verifier`).
- Navigateur local : activation et retour (clic, Échap), une seule carte active, démo de chaque widget, arrêt hors écran, pause, mouvement réduit, clavier, lecteur d'écran, 800 × 480 ; vérification que la disposition du Launcher et le logo ne sont pas modifiés après usage de la galerie.

### Hors périmètre

Store et téléchargement de widgets (ID-50), bibliothèque serveur de ressources (ID-51), nouveaux widgets, report du mode vitrine dans le Launcher Android (tâche LCH éventuelle, ADR 0058).

## CLD-27 — Écran de démarrage simulé dans la maquette

Demandée par Eric le 15/12/2026 : au chargement de la page, simuler l’écran de chargement, uniquement pour visualiser ce qu’il charge (par exemple le logo du constructeur choisi).

- **Où** : chaque chargement de la maquette (`index.html`), donc sur la Vue d’ensemble, l’Interface de l’autoradio et le Mode Autoradio d’une session. Absent du mode vitrine (`?vitrine=`).
- **Apparence** : celle de l’écran natif Android (LCH-19) : fond uni du thème, logo agrandi au maximum sans déformation, étape en cours. Une seconde ligne, propre à la maquette, nomme le logo retenu et le véhicule du pack.
- **Logo**, dans l’ordre : logo de marque choisi (`blobora.launcher.brandLogo`) ; fichier `logo`, `manufacturer-logo` ou `brand-logo` (PNG, WebP, JPEG, SVG, 4 Mio au plus) du pack voiture actif, même règle de nom que le Garage ; logo Blobora clair ou sombre. Image illisible : logo Blobora.
- **Étapes** : Démarrage, Préparation de l’affichage, Chargement de l’accueil, Accueil chargé. Durées simulées, 3 secondes au total ; l’écran attend la fin réelle du chargement, sans dépasser 10 secondes.
- **Sortie anticipée** : toucher, clic, Échap, Entrée ou Espace. Le geste n’agit pas sur l’accueil placé derrière. Sans fondu si le mouvement réduit est demandé.
- **Données** : lecture seule du stockage du navigateur ; du ZIP, seuls le répertoire, les fiches JSON et le logo sont lus. Aucune requête supplémentaire hors fichiers statiques, aucune écriture, aucune route.
- **Langue** : celle du Launcher (français ou anglais).

## CLD-28 — Menus et parcours d’apprentissage dans la maquette

Demandée par Eric le 15/12/2026 : le Launcher Android lit ce que le boîtier CAN et l’autoradio ont déjà décodé, et apprend ce qu’il ne reconnaît pas. La maquette en montre les menus et l’ergonomie (ADR 0058) ; la lecture réelle est dans Automotive (LCH-25 à LCH-27).

- **Accès** : bouton « Portes et ordinateur de bord » dans les volets Véhicule et Paramètres. Absent du mode vitrine.
- **Menu** : trois entrées avec leur durée, puis leur résultat (« Appris · 4 », « Trouvées · 2 »). Un rappel s’affiche tant qu’aucune porte n’est apprise.
- **Apprendre ma voiture** : choix 3 ou 5 portes, huit secondes au repos, puis chaque élément actionné et relâché. Avance automatique après 1,5 s stable ; « C’est fait », « Passer », « Arrêter » ; aide après 12 s. Les ouvrants du simulateur (`vehicle.*`) font avancer le parcours ; « Simuler le geste » le permet sans simulateur. Rien n’est enregistré sans « Enregistrer ».
- **Ordinateur de bord sans application** : huit valeurs recopiées. « Probable » devient « Trouvé » après un second relevé différent, ou tout de suite pour un kilométrage d’au moins 1 000 km. La recherche est simulée.
- **Ordinateur de bord de l’application véhicule** : choix d’une application fictive, capture, puis confirmation du sens de chaque valeur.
- **Données** : `blobora.launcher.apprentissage` dans le stockage du navigateur ; aucune requête, aucune route, aucune donnée véhicule réelle. Un contenu invalide est ignoré.
- **Langue** : français seulement pour ce volet ; la traduction anglaise reste à faire.


## CLD-29 — Langue du Launcher web

La préférence locale FR/EN pilote les textes de la maquette de référence : accueil, menus, paramètres, bibliothèque, widgets, accessibilité et apprentissages. Elle ne modifie ni les données utilisateur, ni les identifiants de signal, ni les unités sélectionnées. Un nom de fichier ou un nom de véhicule fourni par l’utilisateur n’est pas traduit. Le choix reste mémorisé au rechargement. Aucune traduction de l’API ou télémétrie réelle.


## CLD-30 — Diagnostic Android (maquette)

Le volet Diagnostic du menu Outils reproduit le diagnostic natif LCH-28 : version facultative, configuration privée, rapport/partage et résultats. Le bouton de diagnostic illustre la fin du parcours sans lancer une seule sonde. Seule la version saisie manuellement est reproduite en mémoire dans la page ; toutes les valeurs matérielles et les tests restent indisponibles. Les actions spécifiques à Android (paramètres, import privé, capture, export, partage) sont désactivées ; aucun appel réseau ni accès aux caractéristiques du navigateur n’est ajouté.

## CLD-31 — Apparence et thèmes du Launcher

Source fonctionnelle : [LCH-29 / ADR-0020 dans Automotive](https://github.com/Geekmagfr/Blobora-Automotive/pull/117). Préserver ADR 0058 : Portal est la référence visuelle.

- **Origin** (`blobora-origin`) désigne exactement la maquette historique, par défaut et de repli. **Horizon** (`blobora-horizon`) propose une composition originale : surfaces mates, navigation latérale, widget dashboard à gauche et colonne d’information/média/raccourcis à droite (pile sur écran étroit). Aucune ressource OpenLauncher n’est reprise.
- Les deux sélecteurs (« Personnaliser » et « Paramètres » → « Apparence et thèmes ») sont synchronisés et traduits FR/EN ; le choix clair/sombre et la disposition de bureau sont distincts.
- Le registre local `theme-engine.js` applique un identifiant autorisé au conteneur. `theme-horizon.css` modifie uniquement le rendu. Aucune duplication de widget ni de source de données ; mêmes zones, instances, paramètres, lecteurs, pack et simulateur. La bascule conserve le bureau courant et n’écrit que `blobora.launcher.interfaceTheme`. Valeur inconnue ou feuille Horizon indisponible : Origin ; la vitrine reste isolée.
- Aucun nouveau réseau, migration, API, permission ni dépendance. Le choix reste local au navigateur ; transfert vers Android, SDK, carte/météo, profils graphiques avancés et thèmes communautaires hors lot. Les widgets Android tiers restent sur l’appareil.
- Critères : tests unitaires (registre, repli, isolation, persistance, conservation de bureau), qualification Chrome à 800×480 et 1280×720 (catalogue commun et ajout de widget, FR/EN, palette, données synthétiques, recharge), validation du rendu et des gestes par Eric dans Auto Cloud local. Aucun essai autoradio.

## CLD-32 — Pulse, Heritage, Touring et Vision

Quatre alternatives supplémentaires prolongent le registre CLD-31, sans modifier Origin ni Horizon. Les identifiants sont stables, sans accent ; les noms sont communs aux langues (Heritage correspond au thème Héritage).

| Identifiant | Intention | Composition paysage (à partir de 701 px) |
| --- | --- | --- |
| `blobora-pulse` | Cockpit sportif, anthracite et corail | Navigation supérieure, instruments au centre, média et raccourcis en bas. |
| `blobora-heritage` | Instrumentation analogique, brun et ambre | Navigation à droite, média et heure au-dessus du tableau de bord. |
| `blobora-touring` | Voyage, bleu et surfaces lisibles | Média, heure et actions à gauche, tableau de bord à droite, navigation en pied. |
| `blobora-vision` | Vue technologique, indigo et violet | Navigation à gauche, zone principale centrée, widgets latéraux et média en bas. |

- Choisir une interface change exclusivement le rendu. Le grand emplacement des dispositions « grand + quatre » peut être centré par Pulse/Vision sans changer son contenu ; le choix des widgets appartient à l’utilisateur. Les autres dispositions et les bureaux restent sélectionnables.
- Deux modes lumineux indépendants, styles locaux sans bibliothèques ni assets externes ; les règles sont limitées à l’identifiant du thème. Sur écran étroit, le mode responsive commun reste disponible.
- Toute valeur inconnue ou feuille de style individuelle indisponible entraîne le repli Origin ; une feuille absente ne désactive pas les autres thèmes. La vitrine reste Origin.
- Pas de carte, de météo ou de données véhicule fictives introduites par un thème. Vision utilise le widget voiture déjà disponible et le pack véhicule de l’utilisateur, lorsqu’il existe.
- Qualification : tests du registre, navigateur 800 × 480 et 1280 × 720, mêmes instances de widgets et lecteur, instantané de simulation, bascule clair/sombre, bureau et réglages persistants, ajout via le sélecteur commun. Revue visuelle locale avant synchronisation Automotive/Android.
