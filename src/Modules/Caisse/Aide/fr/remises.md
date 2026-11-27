---
titre: Remettre en banque
resume: Enregistrer le dépôt des espèces et des chèques d'une caisse à la banque.
ordre: 40
role_min: gestionnaire
routes: [caisse.remises, caisse.remises.fiche, caisse.remises.nouvelle]
mots_cles: [banque, dépôt, bordereau, chèques, espèces, remise]
---
1. **Remises en banque › Nouvelle remise en banque**, puis choisissez la caisse.
2. Le portail liste les espèces et les chèques pas encore remis : **décochez ce que vous ne déposez pas**.
3. Indiquez la date du dépôt et, si vous l'avez, la référence du bordereau.
4. **Enregistrer la remise** : elle reçoit un numéro (`REM-2026-0007`) et la caisse se vide d'autant.

Une remise se **annule** avec un motif : ses encaissements redeviennent « en caisse ».

::: astuce
L'accueil des gestionnaires signale **Remise en banque à faire** quand une caisse dépasse le seuil réglé (300 € par défaut).
:::
