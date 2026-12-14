# ADR 0059 — Stockage des téléversements par module

**Statut :** accepté · **Date :** 14/12/2026

## Contexte

Les photos partagées dans le noyau étaient toutes rangées sous le même répertoire `var/uploads/AAAA/MM/`. Les autres modules ont besoin d'y conserver des archives et documents sans écrire dans la racine web ou hors de l'installation Portal.

## Décision

- Tout nouvel upload, photo ou autre fichier, est rangé sous `<racine-Portal>/var/uploads/<id-module>/...` et sur le même système de fichiers que l'installation.
- Les photos utilisent `PhotoService`/`FichierService`. Les autres fichiers utilisent `StockageModuleService`, qui valide l'identifiant, les chemins réels et le périphérique (`stat`).
- Les noms de stockage sont générés par le serveur ; le nom fourni par le navigateur ne devient jamais un chemin.
- Les modules valident les formats, protègent les routes et appliquent CSRF avant l'enregistrement ou le service du fichier.
- Les chemins des fichiers déjà enregistrés restent valides. Aucun déplacement de fichiers et aucun script de migration ne sont prévus ; tous les nouveaux uploads suivent la règle.

## Conséquences

- Les nouveaux fichiers du module Stock sont sous `var/uploads/stock/`, ceux d'Adhérents sous `var/uploads/adherents/`, ceux du Vestiaire sous `var/uploads/vestiaire_enfants/`. Le logo Portal utilise `var/uploads/core/`.
- Les packs du Garage Auto Cloud sont sous `var/uploads/cloud/vehicle-packs/`.
- Les sauvegardes et outils de maintenance continuent de parcourir tout `var/uploads/`.

