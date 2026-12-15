# Référence du Mode Autoradio

**Référence visuelle unique :** la copie Portal `public/assets/cloud/launcher-prototype/index.html`, avec ses scripts et feuilles de style, telle que l’affiche le Mode Autoradio d’Auto Cloud (ADR 0058, décision d’Eric du 14/12/2026).

Toute évolution visuelle de l’écran se fait d’abord ici, dans une tâche CLD, et se relit sur le portail local. La synchronisation va de Portal vers Automotive, jamais l’inverse : Automotive reporte les évolutions communes dans sa maquette locale `apps/launcher/prototype/` et dans l’adaptation Android, sans jamais recopier un de ses fichiers sur la copie Portal. Une évolution web d’Auto Cloud n’est donc jamais écrasée par une évolution du Launcher Android. Les exigences fonctionnelles restent dans Automotive (checklist et roadmap du Launcher, cahier des charges Auto Cloud).

Le fichier fonctionne sur le même domaine, sans dépendre du serveur de la maquette locale ni du réseau. Seul l’adaptateur Portal injecte l’état synthétique du simulateur via `postMessage` v1, limité à la même origine et à une session authentifiée. La page ne reçoit ni secret ni commande. La CI Portal et la revue visuelle confirment son rendu.

L’ancienne interface verte CLD-03 est conservée dans `templates/archives/mode-autoradio-vert-cld03.html.twig` et dans l’historique Git ; elle ne doit plus être affichée par le parcours courant. La checklist produit et le suivi de ses fonctions restent dans la [roadmap Launcher Automotive](https://github.com/Geekmagfr/Blobora-Automotive/blob/main/docs/components/launcher/FEATURE_CHECKLIST.md).

## Navigation Auto Cloud et simulateur pédagogique

Le menu latéral global Portal présente Auto Cloud comme un espace arborescent, avec quatre destinations : Poste de travail, Simuler l’ordinateur de bord, Interface de l’autoradio et Paramètres Cloud. Les pages Cloud n’ajoutent pas de seconde colonne de navigation.

Le fond du poste de travail occupe toute la zone de contenu Portal. L’aperçu Launcher conserve le rapport 16:9 et sa taille actuelle ; sur écran large, il est aligné à gauche et le simulateur est placé à droite. En dessous de 1 100 px, le simulateur passe sous le Launcher ; la page défile si son contenu dépasse. Les pages Simulateur, Interface de l’autoradio et Paramètres défilent elles aussi selon leur contenu. Les curseurs de simulation sont limités à 220 km/h et 6 000 tr/min par défaut ; le pack véhicule peut définir `simulationLimits.speedKph` et `simulationLimits.rpm`. Le simulateur suit l’aperçu et dispose aussi de sa propre destination dans le menu latéral pour garder ses commandes, sa console et son diagramme directement accessibles. Le parcours web local ne demande aucune création de session : le panneau transmet les signaux synthétiques directement à l’iframe de même origine et diffuse l’état aux autres onglets Auto Cloud du même navigateur via `BroadcastChannel` et l’événement de stockage de même origine. Le navigateur garde le dernier état synthétique localement pour permettre à un nouvel onglet de le reprendre.

La console montre les messages effectivement envoyés. Le diagramme anime le trajet simulateur → message JSON → maquette. La version web ne prétend pas fournir d’accusé de réception de l’application Android ; l’état local indique seulement que le message a été transmis au rendu. Les cibles Android et autoradio réel restent Non implémentées et n’envoient aucune commande véhicule.

Le panneau de simulation reprend les couleurs bleu/cyan, les surfaces vitrées et les contrastes de la maquette de référence ; il garde une présentation autonome vis-à-vis de Portal. Ses signaux comprennent une température extérieure synthétique. Le Launcher affiche vitesse, régime, carburant, température, Marque/Modèle, kilométrage total et kilométrage du trajet ; le simulateur local permet de saisir les deux kilométrages en kilomètres. Les alertes d’entretien attendent des intervalles fiables configurés par pack, conformément au besoin de provenance des échéances ; le cadran vitesse passe au rouge au-delà de 130 km/h. L’alerte verglas apparaît en haut à droite à 3 °C ou moins, avec un pictogramme agrandi ; elle disparaît après 30 secondes ou au toucher. Le cerclage du compte-tours passe au vert de 800 à 3 000 tr/min, au jaune de 3 000 à 4 000, à l’orange de 4 000 à 5 000 et au rouge dès 5 000. À partir de 5 200 tr/min, le cerclage clignote et l’alerte « Risque casse moteur ! Lâcher l’accélérateur » reste visible jusqu’à la baisse du régime. Ces seuils sont les valeurs par défaut et le pack véhicule peut les remplacer (`rpmThresholds.greenFrom`, `yellowFrom`, `orangeFrom`, `redFrom`, `criticalFrom`). Sans véhicule chargé, aucun dessin de remplacement n’apparaît ; un widget texte Marque/Modèle reste visible et un logo peut être choisi localement par appui long. Le tableau de bord se répartit sur des bureaux horizontaux ; un bureau vide peut être supprimé, tandis qu’un bureau contenant des widgets doit d’abord être vidé. Le menu Outils de la barre inférieure regroupe Personnaliser, Véhicule, Diagnostic et Paramètres. Les options Launcher et le formulaire Paramètres Cloud partagent les choix d’unités (métrique ou impérial) et de langue (français ou anglais) enregistrés localement. Les réglages Cloud/Launcher sont listés sur la page Paramètres et leur état est explicite. Le stockage, l’export JSON/ZIP et les transferts authentifiés sont des tâches distinctes.

Le Launcher propose le widget « Voiture » dans la grille, sans commandes intégrées et rotatif au toucher ou à la souris. L’import du pack et la visionneuse sont placés sous le simulateur; le fichier reste dans IndexedDB du navigateur. Les commandes d’ouvrants sont intégrées au simulateur et mettent à jour le widget ainsi que la visionneuse.

## Historique : synchronisations depuis Automotive (jusqu’à CLD-20)

La copie est synchronisée depuis le `main` Automotive `473598a744c4605f3524ad353a185f40df0332cb` (horloge du host, widgets Animation Pioneer et vu-mètre stéréo, lecteur audio howler.js). Elle s’en écarte volontairement sur ces points :

- **Ajouts Portal conservés** : widget Voiture (`vehicle-model.js`), import du pack voiture dans IndexedDB, applications injectées par gabarit, transmission de `speedKph` au widget Voiture pour son orientation dynamique (CLD-21), compteur de vitesse placé dans le widget Voiture comme zone intérieure de la vue de conduite côte à côte (CLD-22), mode vitrine `?vitrine=<type>` de la galerie des widgets avec signal de démo du vu-mètre et clip suivant de l'Animation Pioneer pilotés par la page parente (CLD-25), aperçu de l’écran de démarrage au chargement (`ecran-demarrage.js`, `ecran-demarrage.css`, CLD-27), qui imite l’écran natif Android et n’a pas à être reporté dans Automotive.
- **Apprentissages** (`apprentissage.js`, `apprentissage.css`, CLD-28) : référence visuelle des écrans natifs LCH-26 et LCH-27. La maquette simule la détection ; Automotive porte la lecture réelle et peut reprendre ces fichiers dans sa maquette locale.
- **Heure** : la maquette interroge `/cloud/api/v1/clock` (route Portal authentifiée) au lieu de `/api/clock`, réservé au serveur local Automotive ; `/api/` est l’espace de l’API du noyau Portal.
- **Clips Pioneer** : `pioneer-oel-clips.json` et `oel-clips/` ne sont pas copiés, leur licence n’étant pas déterminée. `pioneer-oel.js` accepte une source locale (`window.BloboraPioneerOelSource`) fournie par `pioneer-oel-local.js` : l’utilisateur importe ses `.lkd` (100 clips, 16 Mo chacun au plus, signature vérifiée), conservés dans IndexedDB du navigateur. Sans clip, le widget affiche « Aucun clip importé ».

Avant l’ADR 0058, la copie était tirée de la maquette Automotive. La dernière reprise dans ce sens est CLD-23 (14/12/2026) : le sélecteur de widgets de LCH-21, appliqué par fusion à trois voies (`git merge-file`) des seuls changements Automotive `dccef15..6532d78`, en gardant les ajouts Portal ci-dessus ; le widget Voiture y est rangé dans la catégorie Identité. Plus aucune synchronisation ne va désormais d’Automotive vers Portal.


## CLD-29 — Langue

La préférence locale FR/EN de la maquette est appliquée aux libellés, messages et contrôles accessibles, y compris les écrans d’apprentissage. Les noms et valeurs provenant de l’utilisateur restent inchangés. Report vers Automotive selon ADR 0058, sans copie inverse.


## CLD-30 — Diagnostic simulé

Le menu Outils / Diagnostic affiche une maquette du diagnostic natif Automotive LCH-28, avec la même hiérarchie, palette et contrôles arrondis. Aucun rapport réel n’est produit ; la version saisie est éphémère.

## CLD-31 — Interfaces Origin et Horizon

La référence unique Portal devient multi-thèmes. Origin ne reçoit aucune règle de style Horizon ; les mêmes éléments du DOM et le même catalogue sont utilisés dans les deux interfaces. `theme-engine.js` et `theme-horizon.css` sont des ressources locales à reporter depuis Portal vers Automotive après validation (voir [LCH-29](https://github.com/Geekmagfr/Blobora-Automotive/pull/117)). Ne pas recopier le JS dans le WebView Android script-free. Le mode vitrine CLD-25 ne lit ni n’écrit le choix de thème. La mise en page Horizon est volontairement distincte d'OpenLauncher ; seul le principe d'organisation est une inspiration.

## CLD-32 — Quatre variantes supplémentaires

Les feuilles `theme-pulse.css`, `theme-heritage.css`, `theme-touring.css` et `theme-vision.css` sont isolées par `data-interface-theme`. Les thèmes modifient la composition du même DOM, jamais le catalogue, les zones logiques, les données de simulation ou les événements. Le moteur vérifie la disponibilité de chaque feuille. Origin reste le rendu de référence pour la vitrine et le repli. La revue web porte sur six interfaces, deux résolutions paysage et les deux modes lumineux. Aucun report Android avant validation explicite.
