# Roadmap — Blobora Auto Cloud dans Portal

**Préfixe :** CLD · **Progression :** 2/7 jalons clôturés · 5 tâches fusionnées (CLD-02, 03, 04, 20, 21) · CLD-25, CLD-27 et CLD-28 en revue · CLD-22 et CLD-23 en revue · CLD-24 en cours · CLD-29 en revue · CLD-30 en revue

Cette roadmap pilote l’intégration Auto Cloud dans Portal. Le cahier des charges produit est dispatché entre le [cahier des charges Cloud Automotive](https://github.com/Geekmagfr/Blobora-Automotive/blob/main/docs/components/cloud/README.md), la [checklist fonctionnelle Launcher](https://github.com/Geekmagfr/Blobora-Automotive/blob/main/docs/components/launcher/FEATURE_CHECKLIST.md), la source visuelle commune [`apps/launcher/prototype/`](https://github.com/Geekmagfr/Blobora-Automotive/tree/main/apps/launcher/prototype/) et l’aperçu Portal de test `http://127.0.0.1:8091/cloud`. Les aperçus servent à valider le parcours et le rendu ; les documents Automotive portent les exigences détaillées.

## Jalons

| Jalon | Objectif | PR / tâches | Progression |
|---|---|---|---:|
| CLD-J1 | Accès et première maquette | CLD-02 | 1/1 |
| CLD-J2 | UI commune et simulateur synthétique | CLD-03 à CLD-04 | 2/2 |
| CLD-J3 | Navigation Cloud et référence Launcher unique | CLD-13, CLD-20, CLD-23 | 2/3 |
| CLD-J4 | Poste de travail de simulation et validation ergonomique | CLD-14, CLD-21, CLD-22, CLD-24, CLD-25, CLD-27, CLD-28, CLD-29, CLD-30 | 5/9 |
| CLD-J5 | Configuration persistée et exports | CLD-15 à CLD-16 | 0/2 |
| CLD-J6 | Données Cloud et échanges de production | CLD-17 à CLD-18 | 0/2 |
| CLD-J7 | Canal de test Android | CLD-19 | 0/1 — non bloquant pour la version UX Auto Cloud |

## Découpage des PR

- ◐ **CLD-13 — Navigation Auto Cloud et référence commune** : arborescence Auto Cloud dans le menu latéral global Portal, noms définitifs, Interface de l’autoradio utilisant la copie versionnée de la maquette Launcher, conservation de l’ancien thème comme archive. La référence et les règles de copie sont dans [`UI_REFERENCE.md`](UI_REFERENCE.md). Dépend de CLD-03, CLD-04 et LCH-13.
- ◐ **CLD-14 — Poste de travail et maquette UX complète** : accueil pleine largeur avec Launcher en 16:9, page dédiée au simulateur et échanges web directs entre onglets de même origine, console de messages, diagramme animé et identité visuelle du Launcher. Comprend les pages Interface de l’autoradio et Paramètres Cloud avec toutes les options attendues marquées Maquette, Non implémenté ou À préciser. Le parcours web local ne crée pas de session serveur ; toute valeur est synthétique. La grille du Launcher propose un widget Voiture rotatif sans commandes; l’import ZIP et la visionneuse sont sous le simulateur, où les six commandes d’ouvrants pilotent aussi le widget.
- ☑ **CLD-20 — Synchronisation de la maquette Launcher** : copie Portal alignée sur le `main` Automotive après LCH-17 (heure du serveur par `/cloud/api/v1/clock`, widgets Animation Pioneer et vu-mètre stéréo, lecteur audio local) ; clips Pioneer importés localement par l’utilisateur, jamais distribués. Écarts dans [`UI_REFERENCE.md`](UI_REFERENCE.md). Dépend de LCH-17 (Automotive).
- ☑ **CLD-21 — Orientation dynamique du widget Voiture** : le widget s’oriente selon la vitesse synthétique `speedKph`. En roulant (> 5 km/h), vue arrière dans le sens de la marche ; à l’arrêt (< 2 km/h pendant 3 s), vue de profil. Une rotation manuelle en roulant revient seule à la vue arrière 5 s après le relâchement. Un tap ou un clic fige l’angle choisi, un nouveau tap rend le comportement automatique. Les ouvrants restent prioritaires sur tout le reste. Champs facultatifs `rearView` et `sideView` dans `pack.json` (à défaut : profil = `homeView` + un sixième de tour, arrière = un quart de tour après le profil). Transitions image par image par le plus court chemin, sautées si le mouvement réduit est demandé. Marche arrière non gérée faute de signal de rapport. Dépend de CLD-14.
- ☑ **CLD-22 — Widget Voiture : vue de conduite côte à côte** : dans un widget Voiture au moins 1,6 fois plus large que haut (widget unique plein écran, grand rectangle), quand la voiture se met à rouler et tourne vers la vue arrière, elle glisse en même temps contre le bord gauche du widget ; la partie droite libérée fait apparaître en fondu une zone de widget intérieure qui affiche le compteur de vitesse. À l’arrêt, en rotation libre ou figée, la voiture reste centrée et la zone est masquée ; une rotation manuelle en roulant recentre la voiture, qui repart à gauche avec la vue arrière 5 s après le relâchement. Les ouvrants restent prioritaires (recentrage). Dans un format plus carré, comportement CLD-21 inchangé. La voiture n’est jamais tronquée (seule l’antenne peut l’être), au besoin légèrement dézoomée. Le choix d’un autre widget dans la zone intérieure fera l’objet d’une tâche suivante. Dépend de CLD-21.
- ☑ **CLD-23 — Sélecteur de widgets dans la maquette de référence** : report dans la copie Portal du sélecteur livré par LCH-21 dans Automotive, par fusion à trois voies (dernière reprise Automotive → Portal, ADR 0058). Fenêtre à 96 % de l’écran, catégories filtrantes (Tous, Données véhicule, Identité, Audio, Divers, Android) avec compteurs et dernier filtre mémorisé, tuiles de même largeur calée sur le nom le plus long, grille à colonnes automatiques, vignettes ; mention répétée « Ajouter un widget » remplacée par « Déjà sur ce bureau » quand elle s’applique. Le widget Voiture propre à Portal est rangé dans Identité. Demandé et autorisé par Eric le 14/12/2026. Dépend de : CLD-20, LCH-21.
- ◐ **CLD-24 — Simulateur lié vitesse, régime et rapport ; pack voiture complet** : en mode lié, la vitesse engage le rapport adapté et donne le régime ; sélecteur R · N · 1 … n avec rapport engagé en surbrillance ; mode libre conservé. Le pack ZIP format 1 accepte `vehicle.json` et `powertrain.json` : le simulateur et la maquette s'adaptent (rapports, courses des curseurs, cadrans, seuils). Sans pack : 6 rapports synthétiques, 220 km/h, 6 000 tr/min. Spécification d'abord. Dépend de CLD-04, CLD-14, CLD-21 ; touche aussi SIM.
- ☑ **CLD-25 — Galerie des widgets en mode démo** : sur la page Vue d'ensemble d'Auto Cloud, une galerie présente chaque widget du sélecteur sous forme de carte : vignette statique, nom, fonction et mini-aide des gestes (toucher, double toucher, maintien, glisser, avec leur équivalent clavier). Un clic rend la vignette active : le widget se comporte comme dans le Launcher, ses gestes restent utilisables, et il s'anime seul **en mode démo**, sans les glissières du simulateur (éviter les allers-retours avec l'ascenseur). Chaque widget a un cycle de démo propre, de forme fixe avec une légère variation aléatoire (ex. vitesse de 0 au maximum puis retour, pause de 2 s, et ainsi de suite ; compte-tours traversant ses seuils de couleur et l'alerte casse moteur ; carburant qui baisse puis refait le plein ; température passant sous 3 °C pour l'alerte verglas ; kilométrages qui défilent ; Voiture qui roule puis ouvre ses ouvrants ; clips Pioneer importés qui s'enchaînent ; vu-mètre alimenté par un signal de démo). Valeurs fictives propres à la carte, jamais transmises au simulateur ni au Launcher du haut de page. Un seul widget actif à la fois ; démo arrêtée hors de l'écran ou onglet masqué ; bouton Pause/Lecture ; paliers sans animation si le mouvement réduit est demandé. Widget rendu par un mode vitrine de la maquette de référence (`index.html?vitrine=<type>` : un seul widget, plein cadre, sans barre), alimenté par des états au format `postMessage` v1 marqués démo. Présentation (catégorie, gestes) dans `GalerieWidgets.php`, textes dans les traductions, cycles dans `demo-widgets.js`, chacun écrit une seule fois. Widgets sans donnée ni fichier (Marque/Modèle, logo ; Voiture sans pack ; Pioneer sans clip) : vignette active avec un message qui renvoie à l'import. Arbitré : panneau du poste de travail, vignettes WebP animées produites par script, logo de marque (toucher : choisir le logo ; maintien : déplacer). Report éventuel dans Automotive par une tâche LCH (ADR 0058). Spécification d'abord. Proposée et autorisée par Eric le 14/12/2026 ; panneau du poste de travail et vignettes WebP animées (choix d'Eric). Spécification : [`SPECIFICATION.md` § CLD-25](SPECIFICATION.md). Dépend de : CLD-14, CLD-23.
- ☑ **CLD-27 — Écran de démarrage simulé dans la maquette** : au chargement de la page, la maquette montre environ 3 secondes l’écran de démarrage du Launcher Android (LCH-19, Automotive) pour visualiser ce qu’il charge, dont le logo constructeur. Logo de marque choisi, sinon logo du pack voiture, sinon logo Blobora. Durées simulées, contenu réel, lecture seule. Demandée par Eric le 15/12/2026. Spécification : [`SPECIFICATION.md` § CLD-27](SPECIFICATION.md). Dépend de : CLD-14, CLD-25, LCH-19 (Automotive).
- ☑ **CLD-28 — Menus et parcours d’apprentissage dans la maquette** : volet « Portes et ordinateur de bord » ouvert depuis Véhicule et Paramètres, avec les trois apprentissages du Launcher Android, en démonstration. Demandée par Eric le 15/12/2026. Spécification : [`SPECIFICATION.md` § CLD-28](SPECIFICATION.md). Dépend de : CLD-14, CLD-27 ; référence pour LCH-25 à LCH-27 (Automotive).
- ◐ **CLD-29 — Maquette Launcher intégralement bilingue** : choix FR/EN commun aux volets, interactions, libellés accessibles, états et trois parcours d’apprentissage. Les identifiants et les données enregistrées demeurent indépendants de la langue. Contrôles Node et navigateur (800×480), sans donnée véhicule réelle. Demandée par Eric le 15/12/2026. Dépend de CLD-28.
- ◐ **CLD-30 — Diagnostic Android simulé dans la maquette** : reproduit les sections et styles du diagnostic Android LCH-28 (clair/sombre, contrôles et saisie) ; aucune sonde, mesure, import privé, export ou partage réel. FR/EN via CLD-29. Demandée par Eric le 15/12/2026. Dépend de CLD-29 et LCH-28 (Automotive).
- ☐ **CLD-15 — Contrat de configuration et persistance** : schéma versionné, stockage des préférences Launcher/Companion et règles de compatibilité. Préserver les données Cloud et véhicule selon leurs politiques distinctes.
- ☐ **CLD-16 — Exports locaux** : export JSON et inclusion maîtrisée dans l’archive véhicule. Préserver l’intégrité des ressources signées. Un téléchargement local ne prétend pas écrire directement sur une clé USB.
- ☐ **CLD-17 — Transfert authentifié et données Cloud** : appairage, synchronisation vers les appareils, accusés de réception et erreurs ; puis parcours de trajets, énergie, statistiques et entretien selon le cahier des charges Automotive et les jalons partagés. Définir les contrats avant les échanges réels.
- ☐ **CLD-18 — Contrats de communication** : API, format, versionnement, provenance, sécurité, reprise, idempotence et fonctionnement réseau intermittent pour simulateur, Cloud, Launcher et Companion. Prérequis aux transferts réels.
- ☐ **CLD-19 — Canal de test application Android** : adaptateur explicite pour émulateur ou appareil Android local, appairage et affichage des états. Jalon de faible priorité, hors critères de fin de la version UX Auto Cloud.

## Tâches fusionnées

- ☑ **CLD-02 — Intégration à Blobora Portal et première maquette** : module privé `cloud`, cadre visuel, icône autoradio, aide en ligne, Hello World et aller/retour du Mode Autoradio.
- ☑ **CLD-03 — UI commune et Mode Autoradio** : interface Launcher partagée, navigation tactile/clavier, plein écran et retour Portal ; widgets véhicule indisponibles.
- ☑ **CLD-04 — Simulateur en ligne** : session propriétaire Portal, commandes synthétiques multi-appareils et snapshot versionné. Aucune donnée réelle ni commande véhicule.

## Acronymes

| Acronyme | Signification |
|---|---|
| BCM | *Body Control Module*, calculateur de carrosserie |
| UCH | Unité Centrale d’Habitacle |
| OBD-II | *On-Board Diagnostics*, diagnostic embarqué normalisé |
| API | Interface de programmation entre composants |
| JSON | Format de données textuelles structurées |
| GPX | Format d’échange de traces GPS |
| IHM / UI | Interface Homme-Machine / *User Interface* |
| PR | *Pull Request*, proposition de modification à relire |

## Référentiels

- [Cahier des charges Auto Cloud (Automotive)](https://github.com/Geekmagfr/Blobora-Automotive/blob/main/docs/components/cloud/README.md)
- [Checklist fonctionnelle Launcher](https://github.com/Geekmagfr/Blobora-Automotive/blob/main/docs/components/launcher/FEATURE_CHECKLIST.md)
- [Référence visuelle Launcher](https://github.com/Geekmagfr/Blobora-Automotive/tree/main/apps/launcher/prototype/)
- [Référence UI embarquée dans Portal](UI_REFERENCE.md)
