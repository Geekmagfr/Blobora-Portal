# ADR 0058 — La maquette de référence du Launcher est dans Portal

- **Statut :** accepté (décision d'Eric du 14/12/2026)
- **Date :** 14 décembre 2026
- **Remplace :** la règle « référence unique dans Automotive » de LCH-13 (Blobora-Automotive, `docs/components/launcher/UI_SOURCE_OF_TRUTH.md`) ; décision miroir : ADR-0018 de Blobora-Automotive.

## Contexte

LCH-13 avait fait du prototype Automotive `apps/launcher/prototype/index.html` la seule maquette de référence : toute évolution de l'écran partait d'Automotive, puis était copiée à l'identique dans Portal (`public/assets/cloud/launcher-prototype/index.html`).

Dans les faits, les évolutions récentes de l'écran (CLD-14, CLD-20 à CLD-22 : widget Voiture, import du pack, vue de conduite, horloge du portail, import local des clips Pioneer) ont été faites dans Portal. Depuis CLD-20, la copie Portal n'est plus une copie mais une fusion à trois voies qui garde ces ajouts. La règle écrite et la pratique se contredisaient, avec un risque : qu'une synchronisation depuis Automotive écrase une évolution faite dans Portal.

## Options

1. **La référence passe dans Portal.** L'écran est conçu et relu dans l'application web Auto Cloud ; Automotive reprend ce qui est commun.
2. **La référence reste dans Automotive**, et les évolutions communes repartent toutes d'Automotive ; Portal ne garde que ses adaptations par fusion à trois voies.

## Décision

Option 1 (Eric, 14/12/2026).

- **Référence visuelle unique :** `public/assets/cloud/launcher-prototype/index.html` dans Portal, avec ses scripts et feuilles de style (`public/assets/js/cloud/`, `public/assets/css/cloud/`), tel que l'affiche le Mode Autoradio d'Auto Cloud.
- **Toute évolution visuelle de l'écran se fait d'abord dans Portal**, dans une tâche `CLD`, relue sur le portail local. Une adaptation Android qui en découle est une tâche `LCH` dans Automotive.
- **Sens de synchronisation : Portal → Automotive, jamais l'inverse.** Automotive reporte les évolutions communes dans sa maquette locale (`apps/launcher/prototype/`) et dans l'adaptation Android sans script (`apps/launcher/ui/index.html`, vues natives). Aucun fichier d'Automotive n'est recopié sur la copie Portal.
- **Une évolution web d'Auto Cloud n'est jamais écrasée par une évolution du Launcher Android.**
- Restent propres à chaque dépôt : dans Portal, l'adaptateur du simulateur, le widget Voiture, les imports dans IndexedDB et la route d'horloge ; dans Automotive, le serveur local de la maquette (`/api/clock`, clips embarqués) et tout ce qui est natif Android.
- Les exigences fonctionnelles ne changent pas de dépôt : la checklist du Launcher, sa roadmap et le cahier des charges Auto Cloud restent dans Automotive.

## Conséquences

- `modules/cloud/UI_REFERENCE.md`, `public/assets/cloud/launcher-prototype/README.md` et `modules/cloud/SPECIFICATION.md` désignent Portal comme référence.
- Côté Automotive, `UI_SOURCE_OF_TRUTH.md`, la roadmap et la checklist du Launcher sont alignés (ADR-0018).
- **Transition :** LCH-21 (sélecteur de widgets), fusionnée dans Automotive le 14/12/2026 avant cette décision, est reportée une dernière fois d'Automotive vers Portal par fusion à trois voies (base `473598a744c4605f3524ad353a185f40df0332cb`), sans toucher aux ajouts Portal. Ensuite, le sens Portal → Automotive s'applique.
- La maquette locale d'Automotive devient une copie de travail ; un écart avec Portal se corrige dans Automotive.
