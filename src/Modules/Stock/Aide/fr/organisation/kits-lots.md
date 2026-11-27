---
titre: Kits et lots
resume: Regrouper des objets à prêter ensemble, ou à traiter pour une même opération.
ordre: 10
routes: [stock.regroupements, stock.regroupements.fiche, stock.regroupements.nouveau, stock.regroupements.edition, stock.regroupements.etiquettes]
mots_cles: [kit, ensemble, lot, regroupement, étiquettes, qr code]
---
- Un **kit** (ou ensemble, `ENS-000001`) réunit des objets prêtés ensemble : vélo enfant, casque, antivol. Un objet n'est que dans un seul kit à la fois.
- Un **lot** (`LOT-000001`) rassemble des objets pour une opération : « 10 vélos à remettre en état pour mars ». Un objet peut être dans plusieurs lots.

Chaque objet garde sa propre fiche et son historique.

## Utiliser un kit

- **Ajouter les objets** par leurs codes, tapés ou scannés ; les codes refusés sont listés avec leur motif.
- **Prêter l'ensemble** crée un seul prêt avec les objets disponibles du kit.
- **Étiquettes** imprime une planche de QR codes pour le kit et ses objets.
- **Clore** libère les objets ; **Rouvrir** si besoin.

::: gestionnaires
Créer, modifier, clore un kit ou un lot est réservé aux gestionnaires ; tout le monde peut les consulter et imprimer leurs étiquettes.
:::
