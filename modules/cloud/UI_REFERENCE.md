# Référence du Mode Autoradio

**Référence visuelle unique :** le prototype Automotive [`apps/launcher/prototype/index.html`](https://github.com/Geekmagfr/Blobora-Automotive/blob/516c0f1cb53c7ccdf1a7027116b10875dd399dfe/apps/launcher/prototype/index.html).

La copie de distribution Portal est `public/assets/cloud/launcher-prototype/index.html`. Elle provient du blob Automotive `16cc2a22d4590e367e18bada6c7ab9d05727b632` (source commit `516c0f1cb53c7ccdf1a7027116b10875dd399dfe`). Elle permet au Mode Autoradio de fonctionner sur le même domaine, sans dépendre du serveur prototype local ni du réseau.

Toute évolution de l’écran est faite sur la référence Automotive puis copiée à l’identique dans Portal dans le même lot de livraison. Seul l’adaptateur Portal injecte l’état synthétique du simulateur via `postMessage` v1, limité à la même origine et à une session authentifiée. La source visuelle ne reçoit ni secret ni commande. La CI Portal et la revue visuelle doivent confirmer le rendu du fichier distribué.

L’ancienne interface verte CLD-03 est conservée dans `templates/archives/mode-autoradio-vert-cld03.html.twig` et dans l’historique Git ; elle ne doit plus être affichée par le parcours courant. La checklist produit et le suivi de ses fonctions restent dans la [roadmap Launcher Automotive](https://github.com/Geekmagfr/Blobora-Automotive/blob/main/docs/components/launcher/FEATURE_CHECKLIST.md).

## Navigation Auto Cloud et simulateur pédagogique

Le menu latéral global Portal présente Auto Cloud comme un espace arborescent, avec quatre destinations : Poste de travail, Simuler l’ordinateur de bord, Interface de l’autoradio et Paramètres Cloud. Les pages Cloud n’ajoutent pas de seconde colonne de navigation.

L’accueil donne à la maquette Launcher tout l’espace de contenu disponible dans Portal au rapport 16:9. Le simulateur suit l’aperçu et dispose aussi de sa propre destination dans le menu latéral pour garder ses commandes, sa console et son diagramme directement accessibles. Le parcours web local ne demande aucune création de session : le panneau transmet les signaux synthétiques directement à l’iframe de même origine et diffuse l’état aux autres onglets Auto Cloud du même navigateur via `BroadcastChannel` et l’événement de stockage de même origine. Le navigateur garde le dernier état synthétique localement pour permettre à un nouvel onglet de le reprendre.

La console montre les messages effectivement envoyés. Le diagramme anime le trajet simulateur → message JSON → maquette. La version web ne prétend pas fournir d’accusé de réception de l’application Android ; l’état local indique seulement que le message a été transmis au rendu. Les cibles Android et autoradio réel restent Non implémentées et n’envoient aucune commande véhicule.

Le panneau de simulation reprend les couleurs bleu/cyan, les surfaces vitrées et les contrastes de la maquette de référence ; il garde une présentation autonome vis-à-vis de Portal. Les réglages Cloud/Launcher sont listés sur la page Paramètres et leur état est explicite. Le stockage, l’export JSON/ZIP et les transferts authentifiés sont des tâches distinctes.
