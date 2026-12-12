# Roadmap — Blobora Auto Cloud dans Portal

**Préfixe :** CLD · **Progression :** 3/4

| Jalon | Objectif | Tâche | Progression |
|---|---|---|---:|
| CLD-J1 | Accès et première maquette | CLD-02 | 1/1 |
| CLD-J2 | UI commune autoradio et simulateur en ligne | CLD-03 à CLD-04 | 2/2 |

## Tâches

- ◐ **CLD-13 — Sous-navigation Auto Cloud et référence UI commune** : Vue d’ensemble, Mode Autoradio, Simulateur et Paramètres Cloud ; le Mode Autoradio ouvre la maquette de référence Automotive distribuée localement. Le contrôle simulateur injecte les observations synthétiques de sa session dans cette même maquette via un message de même origine, sans données véhicule réelles. L’ancien rendu vert reste archivé. Lien avec LCH-13 ; synchronisation par copie versionnée Automotive → Portal.

- ☑ **CLD-02 — Intégration à Blobora Portal et première maquette** : module privé `cloud`, cadre visuel, icône autoradio, aide en ligne, Hello World et aller/retour du Mode Autoradio. Tests CI et revue visuelle locale réussis.
- ☑ **CLD-03 — UI commune et Mode Autoradio** : bundle LCH-03 intégré, navigation tactile/clavier, plein écran et retour Portal ; widgets véhicule indisponibles. PR #144 fusionnée et revue visuelle Safari locale le 11/12/2026.
- ☑ **CLD-04 — Simulateur en ligne** : session propriétaire Portal, commandes synthétiques depuis un second appareil et snapshot versionné au Mode Autoradio, selon les contrats J2. Aucune donnée réelle. PR #147 fusionnée après CI verte.

La roadmap fonctionnelle complète et l'état des tâches Cloud communs sont suivis dans [Blobora-Automotive](https://github.com/Geekmagfr/Blobora-Automotive/blob/main/docs/components/cloud/ROADMAP.md).

Cette roadmap suit uniquement la livraison du module dans Portal. Les fonctions de l’UI Launcher réutilisées par le Mode Autoradio suivent la [checklist fonctionnelle Launcher](https://github.com/Geekmagfr/Blobora-Automotive/blob/main/docs/components/launcher/FEATURE_CHECKLIST.md).
