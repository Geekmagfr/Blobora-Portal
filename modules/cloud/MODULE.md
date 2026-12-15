# Module Blobora Auto Cloud

**Identifiant :** `cloud` · **Préfixe de tâche :** `CLD` · **Version :** 0.17.0
**Dépôt fonctionnel :** [Blobora-Automotive](https://github.com/Geekmagfr/Blobora-Automotive), `docs/components/cloud/README.md`
**Fonctions d’interface Launcher partagées :** [checklist fonctionnelle](https://github.com/Geekmagfr/Blobora-Automotive/blob/main/docs/components/launcher/FEATURE_CHECKLIST.md) · [source UI](https://github.com/Geekmagfr/Blobora-Automotive/tree/main/apps/launcher/ui/)

## Rôle

Fournir le point d'entrée privé de Blobora Auto Cloud dans Portal. Le Garage catalogue les packs voiture stockés avec l'installation Portal et les charge dans la visionneuse 3D existante. Le simulateur reste synthétique ; aucune télémétrie véhicule n'est lue ou transmise.

## Contrats Portal

- L'identité et la session viennent exclusivement du noyau Portal.
- La route `cloud.accueil` (`/cloud`) exige `cloud.acceder`, vérifiée côté serveur.
- La matrice accorde cette permission à Contributeur et aux rôles supérieurs du portail.
- Le module déclare l'espace et le menu **Auto Cloud** ; le noyau filtre ces entrées selon la permission.
- L'aide contextuelle est livrée dans `src/Modules/Cloud/Aide/fr/`.

## CLD-04 — Simulateur synthétique

- Les routes `/cloud/api/v1/simulator/` réutilisent l'identité Portal, la permission `cloud.acceder` et le contrôle CSRF.
- Les commandes et snapshots suivent `contracts/simulator-control/v1/README.md` ; chaque session est limitée à son compte propriétaire.
- Les états gardent l'origine `SIMULATED`, avec révision, déduplication, limites et expiration.
- Les pages de contrôle et d'affichage fonctionnent entre deux appareils, sans service externe ni canal persistant.

## Hors périmètre de CLD-02

Aucun compte Cloud distinct, rôle propriétaire/éditeur/lecteur de véhicule, données privées, stockage, simulateur, API véhicule ou interaction CAN/VAN/OBD. Le modèle d'accès véhicule reste défini par CLD-01 dans Blobora-Automotive ; son application arrivera avec les futures routes et données.

## CLD-03 — Interface commune

- `public/assets/css/cloud/launcher-ui.css` reprend les styles de `apps/launcher/ui/ui.css` ; les classes de l'interface partagée restent communes et l'enveloppe est limitée au dialogue Cloud.
- La maquette affiche l'état Cloud et les widgets véhicule comme indisponibles jusqu'à l'existence d'une source autorisée.
- L'ouverture du Mode Autoradio reste déclenchée par l'utilisateur ; la boîte de dialogue propose le plein écran quand il est pris en charge et un retour clavier/tactile au portail.
- L'interface Portal n'appelle aucune API véhicule et ne présente aucune mesure comme réelle.


## CLD-14 — Poste web de simulation

Le Launcher propose un widget « Voiture » sans commandes intégrées, rotatif au toucher et à la souris. L’import du pack ZIP et la visionneuse restent sous le simulateur; le fichier est conservé dans IndexedDB du navigateur et n’est ni transmis ni stocké côté serveur. Les six commandes d’ouvrants du simulateur pilotent l’aperçu et le widget en simulation locale.


- L’accueil donne à la maquette Launcher toute la largeur de contenu Portal au format 16:9 ; le simulateur suit l’aperçu et dispose aussi d’une page dédiée dans l’arborescence Auto Cloud de la navigation latérale globale.
- Les pages Cloud n’ajoutent pas de colonne de navigation propre au thème bleu.
- Le chemin web local n’exige aucune création de session utilisateur ; seul un état synthétique est diffusé au navigateur et aux onglets de même origine.
- La console et le diagramme exposent les échanges de démonstration ; aucune donnée réelle n’est lue et aucune commande véhicule n’est envoyée.
- Les connexions à une vraie application Android et à un autoradio sont futures et explicitement indisponibles dans cette version.

## CLD-20 — Synchronisation de la maquette Launcher

- Route `cloud.horloge` (`GET /cloud/api/v1/clock`, permission `cloud.acceder`, réponse privée sans cache) : heure du serveur dans le fuseau du portail, au format de l’`/api/clock` du serveur de la maquette Automotive. Elle ne lit aucune donnée personnelle ni véhicule.
- La copie `public/assets/cloud/launcher-prototype/` embarque les widgets Animation Pioneer et vu-mètre stéréo et le lecteur audio (howler.js 2.2.4, MIT). Les fichiers audio choisis restent dans le navigateur.
- Les clips Pioneer `.lkd` ne sont pas distribués (licence non déterminée) : `pioneer-oel-local.js` permet à chacun d’importer ses clips, conservés dans IndexedDB du navigateur et jamais envoyés au serveur.

## CLD-24 — Simulateur lié et pack voiture complet

- `public/assets/js/cloud/transmission.js` : module pur (sans DOM ni réseau) qui relie vitesse, régime et rapport et valide `powertrain.json` ; testé par `node --test tests/js/cloud/`.
- `public/assets/js/cloud/drive-controls.js` et `templates/_commandes-conduite.html.twig` : modes lié/libre et sélecteur R · N · 1 … n, partagés par le poste de travail et la page Contrôle.
- Le ZIP format 1 accepte `vehicle.json` et `powertrain.json` ; la configuration dérivée est publiée dans le stockage local du navigateur (`blobora.cloud.vehiclePack`). Rien n'est envoyé au Portal.
- Commande de session `setDrive` (CLD-04 étendu) : état lié synthétique `speedKph`, `rpm` (ou `null`), `gear`, `gearMode`, `driveStatus`, validé et borné par le serveur.
- Fichiers de référence de la Peugeot 307 1.6 HDi : `modules/cloud/packs/peugeot-307-sw-gris-fer/`.

## CLD-25 — Galerie des widgets en mode démo

- Panneau « Galerie des widgets » de la Vue d'ensemble (`cloud.accueil`), géré par l'organiseur du poste de travail. Aucune route, permission, table ni service nouveaux ; la présentation des widgets (catégorie, gestes) vient de `Domain/GalerieWidgets.php`, les cycles de démo de `public/assets/js/cloud/demo-widgets.js` (module pur).
- La maquette de référence accepte le paramètre `?vitrine=<type>` : un seul widget en plein cadre, stockage local remplacé par une copie en mémoire (aucune écriture, snapshot du simulateur ignoré), aucun sélecteur de fichier, seuls les états `demo: true` de la page parente de même origine sont appliqués.
- Vignettes WebP produites hors portail par `tools/cloud/vignettes-widgets.mjs` (navigateur Chromium sans fenêtre et `img2webp`, crédité dans `module.json`).

CLD-31 ajoute un registre local de thèmes de présentation au prototype : Origin et Horizon, préférence navigateur indépendante des widgets. CLD-32 étend ce registre avec Pulse, Heritage, Touring et Vision, chacun avec sa propre composition et les mêmes widgets. Aucun contrat serveur ni dépendance supplémentaire.
