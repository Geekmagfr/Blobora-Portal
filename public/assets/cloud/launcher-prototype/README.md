# Référence du Mode Autoradio

**Référence visuelle unique :** ce fichier, `public/assets/cloud/launcher-prototype/index.html` (ADR 0058, décision d’Eric du 14/12/2026). Le détail de ses écarts avec la maquette Automotive est dans [`modules/cloud/UI_REFERENCE.md`](../../../../modules/cloud/UI_REFERENCE.md).

Toute évolution de l’écran se fait d’abord ici, puis Automotive la reporte dans sa maquette locale et dans le Launcher Android. Aucun fichier d’Automotive n’est recopié sur celui-ci. Seul l’adaptateur Portal injecte l’état synthétique du simulateur via `postMessage` v1, limité à la même origine et à une session authentifiée. La page ne reçoit ni secret ni commande. La CI Portal et la revue visuelle confirment son rendu.

Le raccourci **Entretien** avec pictogramme voiture ouvre l’écran de maintenance de la maquette. La page Auto Cloud **Entretiens et rappels** reste distincte en vue de la future synchronisation bidirectionnelle ; les deux écrans ne partagent pas encore leurs saisies.

L’ancienne interface verte CLD-03 est conservée dans `templates/archives/mode-autoradio-vert-cld03.html.twig` et dans l’historique Git ; elle ne doit plus être affichée par le parcours courant. La checklist produit et le suivi de ses fonctions restent dans la [roadmap Launcher Automotive](https://github.com/Geekmagfr/Blobora-Automotive/blob/main/docs/components/launcher/FEATURE_CHECKLIST.md).

## Navigation Auto Cloud

Le menu global Portal garde une entrée Auto Cloud. La sous-navigation de son espace expose Vue d’ensemble, Mode Autoradio, Simulateur et Paramètres Cloud. Le simulateur crée une session privée comme en CLD-04. Son Mode Autoradio affiche le même fichier de référence ; les états synthétiques ne sont transmis qu’à cette session, sans données véhicule.

Les Paramètres Cloud sont un point d’entrée pour les éléments synchronisables Launcher/Companion : dispositions, applications et raccourcis, widgets, véhicule et pack, apparence, fonds et icônes. Les choix détaillés, permissions, conflits et règles de synchronisation restent à spécifier avant d’implémenter leur stockage dans CLD-05.


CLD-29 : les textes FR/EN suivent la préférence du Launcher. La qualification `tests/js/cloud/launcher-language.test.mjs` utilise Chrome et Node 22, sans dépendance npm ; aucun autoradio réel n’est sollicité.

### CLD-31 — Thèmes de présentation

Outils → Personnaliser (ou Paramètres) → Apparence et thèmes : Blobora Origin (défaut) ou Blobora Horizon. La bascule ne recrée pas les widgets et conserve leurs positions, le bureau courant, le média et les données de simulation. Le choix est enregistré dans le navigateur indépendamment du mode clair/sombre ; identifiant inconnu ou style indisponible → Origin. La vitrine est indépendante. Test ciblé : `node --test tests/js/cloud/theme-engine.test.mjs tests/js/cloud/launcher-themes.test.mjs` (Chrome installé, `CHROME_BIN` configurable). La qualification visuelle par Eric se fait dans Auto Cloud, pas dans Android.

### CLD-32 — Interfaces supplémentaires

Le même sélecteur propose Pulse (cockpit sportif), Heritage (rétro analogique), Touring (voyage, dock à gauche) et Vision (panneaux techniques et emplacement central). Identifiants stables `blobora-pulse`, `blobora-heritage`, `blobora-touring`, `blobora-vision`. Chaque feuille est locale et isolée. Aucun thème ne réserve un widget à son usage ni ne préconfigure le bureau. Vérifier les six rendus dans Auto Cloud en clair/sombre et aux formats 800 × 480 / 1280 × 720. La CI navigateur utilise le test CLD-31 étendu ; la revue visuelle reste manuelle.
