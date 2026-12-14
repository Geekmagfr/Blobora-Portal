# Spécification Portal — Blobora Auto Cloud

**Version :** 0.5 · **Tâches :** CLD-02 à CLD-04 et CLD-13 à CLD-14.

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


## CLD-13 — Sous-navigation et maquette Launcher alignée

Auto Cloud conserve son entrée unique dans le menu global Portal et affiche une sous-navigation de module : Vue d’ensemble, Mode Autoradio, Simulateur et Paramètres Cloud. Le Mode Autoradio charge la maquette de référence de l’écran, tenue dans Portal depuis l’ADR 0058 et documentée dans [UI_REFERENCE.md](UI_REFERENCE.md). L’ancienne interface verte est archivée ; elle n’est plus rendue par la route active.

La vue autoradio d’une session de simulateur utilise le même prototype. Le parent Portal envoie les snapshots synthétiques via `postMessage` de même origine, avec `protocolVersion=1`, l’identifiant de session, la révision et l’état. Le prototype rejette les messages d’une autre origine, d’un autre type ou dont l’origine des données n’est pas `SIMULATED`. Les commandes restent sur l’API Cloud authentifiée et CSRF ; aucun message de l’iframe ne commande le véhicule.

Les Paramètres Cloud constituent un point d’entrée vers les réglages partagés Launcher/Companion. Le présent lot expose les domaines attendus, sans prétendre livrer leur stockage/synchronisation : ces règles restent le périmètre de CLD-05. Les fonctions et leur état restent reliés à la [checklist Launcher Automotive](https://github.com/Geekmagfr/Blobora-Automotive/blob/main/docs/components/launcher/FEATURE_CHECKLIST.md).


## CLD-14 — Poste de travail Auto Cloud et simulation pédagogique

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
- À chaque import ou restauration du pack (IndexedDB, CLD-14), la configuration dérivée (marque, modèle, `powertrain.json` validé, limites, seuils) est écrite dans la clé `blobora.cloud.vehiclePack` du stockage local, jusque-là jamais écrite. Le simulateur s'actualise sans rechargement (événement `blobora:cloud-vehicle-pack` dans l'onglet, événement `storage` dans les autres onglets, dont la page Contrôle d'une session).

Fichiers de référence de la 307 : [`modules/cloud/packs/peugeot-307-sw-gris-fer/`](packs/peugeot-307-sw-gris-fer/). Ils sont ajoutés par Eric à son pack v2 pour former la v3 ; les images et la vidéo, sous licence CC BY 4.0, ne sont pas versionnées dans le dépôt.

### États transmis

- Snapshot local et `postMessage` vers la maquette : champs facultatifs `gear` (`"R"`, `"N"`, `1` … `8`), `gearMode` (`"auto"` ou `"manual"`), `driveStatus` (`coupled`, `slipping`, `clutch`, `cutoff`, `neutral`) et `rpm` à `null` quand il est inconnu. Origine toujours `SIMULATED`.
- La maquette reçoit dans `vehiclePack` les limites (`simulationLimits`) et seuils (`rpmThresholds`) dérivés de `powertrain.json`.
- Session en ligne : nouvelle commande atomique `setDrive` dont `value` vaut `{speedKph, rpm, gear, gearMode[, driveStatus]}`, calculée côté Contrôle ; le serveur valide strictement clés, types et bornes (0–400 km/h, comme la graduation maximale d'un pack ; 0–12 000 tr/min ou `null` ; rapport `R`, `N` ou entier 1–8 ; mode et état dans leurs énumérations). Le serveur ne connaît pas le pack et ne vérifie pas la cohérence physique. `setSpeed` et `setRpm` restent acceptées (mode Libre). L'ajout de ces champs facultatifs au contrat simulator-control v1 fait l'objet d'une PR Automotive associée (touche aussi SIM).

### Tests prévus

- Module pur : `node --test` (bibliothèque standard de Node, aucune dépendance ajoutée) sur les règles 1 à 7, l'hystérésis, les rapports masqués, les valeurs par défaut et la validation de `powertrain.json` (valide, incomplet, incohérent, champs hors bornes).
- Vecteurs 307 : régimes du tableau de la fiche technique à ± 1 %.
- PHP : `setDrive` accepté, borné, rejeté hors énumération, rejeu et révision périmée (`tests/Integration/Cloud/CloudTest.php`).
- Navigateur local : import du pack 307 v3 (5 rapports, 220 km/h), d'un pack synthétique de test à 210 km/h et 4 rapports, puis d'un pack sans `powertrain.json` ; surbrillance, clavier, 800×480.

### Hors périmètre

Accélération et freinage dynamiques, courbe de couple, consommation, conseil de changement de rapport dans le Launcher (LCH-08), boîte pilotée MCP6, données réelles du véhicule.
