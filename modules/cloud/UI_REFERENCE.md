# Référence du Mode Autoradio

**Référence visuelle unique :** le prototype Automotive [`apps/launcher/prototype/index.html`](https://github.com/Geekmagfr/Blobora-Automotive/blob/6e1be40f0c56b422c765fdf7bbbdf47a57c80e71/apps/launcher/prototype/index.html).

La copie de distribution Portal est `public/assets/cloud/launcher-prototype/index.html`. Elle provient du blob Automotive `242941d2dd8a6b1cc3dc1dabbf98291b61a408cc` (source commit `6e1be40f0c56b422c765fdf7bbbdf47a57c80e71`). Elle permet au Mode Autoradio de fonctionner sur le même domaine, sans dépendre du serveur prototype local ni du réseau.

Toute évolution de l’écran est faite sur la référence Automotive puis copiée à l’identique dans Portal dans le même lot de livraison. Seul l’adaptateur Portal injecte l’état synthétique du simulateur via `postMessage` v1, limité à la même origine et à une session authentifiée. La source visuelle ne reçoit ni secret ni commande. La CI Portal et la revue visuelle doivent confirmer le rendu du fichier distribué.

L’ancienne interface verte CLD-03 est conservée dans `templates/archives/mode-autoradio-vert-cld03.html.twig` et dans l’historique Git ; elle ne doit plus être affichée par le parcours courant. La checklist produit et le suivi de ses fonctions restent dans la [roadmap Launcher Automotive](https://github.com/Geekmagfr/Blobora-Automotive/blob/main/docs/components/launcher/FEATURE_CHECKLIST.md).

## Navigation Auto Cloud

Le menu global Portal garde une entrée Auto Cloud. La sous-navigation de son espace expose Vue d’ensemble, Mode Autoradio, Simulateur et Paramètres Cloud. Le simulateur crée une session privée comme en CLD-04. Son Mode Autoradio affiche le même fichier de référence ; les états synthétiques ne sont transmis qu’à cette session, sans données véhicule.

Les Paramètres Cloud sont un point d’entrée pour les éléments synchronisables Launcher/Companion : dispositions, applications et raccourcis, widgets, véhicule et pack, apparence, fonds et icônes. Les choix détaillés, permissions, conflits et règles de synchronisation restent à spécifier avant d’implémenter leur stockage dans CLD-05.
