---
titre: Voir l'abri en 3D et l'ouvrir dans SketchUp
resume: Faire tourner la maquette 3D de l'abri dans le portail, ou la télécharger pour SketchUp, Blender ou FreeCAD.
ordre: 34
role_min: lecteur
routes: [maison_patrimoine.cahier.maquette, maison_patrimoine.cahier.sketchup]
mots_cles: [maquette, 3D, SketchUp, COLLADA, dae, Blender, FreeCAD, abri, visionneuse]
voir_aussi: [maison_patrimoine.plan-abri, maison_patrimoine.cahier-des-charges]
---
Quand un cahier des charges contient un plan d'abri à vélos, la partie **Maquette 3D** suit les planches : elle reprend les mêmes cotes et se met à jour à chaque réglage du plan.

## Afficher la maquette dans le portail

1. Ouvrez le cahier des charges du chantier, puis **Maquette 3D**.
2. Choisissez **Afficher la maquette 3D**. La visionneuse ne se charge qu'à ce moment-là : environ 750 Ko la première fois, puis elle reste en mémoire du navigateur.
3. Faites tourner la maquette :
   - à la souris : glisser pour tourner, molette pour le zoom, clic droit glissé pour déplacer ;
   - au doigt : glisser pour tourner, pincer pour le zoom, deux doigts pour déplacer ;
   - au clavier, la maquette sélectionnée : flèches pour tourner, touches **+** et **−** pour le zoom.
4. Les boutons **Ensemble**, **Avant**, **Côté**, **Arrière** et **Dessus** replacent la vue.
5. Décochez des **calques** pour voir l'intérieur : sans le bardage, l'OSB, la porte et la toiture, il reste l'ossature, la charpente et l'encombrement des engins à ranger. Sur une cuve enterrée, les calques **Cuve enterrée** et **Façade de la maison et tuyaux** montrent la cuve sous le terrain, les pieux, l'arrivée d'eau, le filtre et le trop-plein.

Si votre navigateur ne gère pas la 3D, un message le dit : le fichier pour SketchUp reste disponible.

## Ouvrir la maquette dans SketchUp

1. Choisissez **Télécharger pour SketchUp (.dae)**.
2. Dans SketchUp : menu **Fichier**, **Importer**, puis le type **COLLADA (*.dae)**.

Le fichier est en millimètres, l'axe vertical vers le haut : l'abri arrive à la bonne taille. Chaque calque devient un groupe et chaque pièce porte son nom, par exemple « Chevron 45×195 ». Blender et FreeCAD ouvrent le même fichier.

## Limites

Chaque pièce est un volume simple : vis, sabots et ferrures ne sont pas dessinés, et les engins sont des boîtes d'encombrement. Les cotes qui font foi sont celles des planches.
