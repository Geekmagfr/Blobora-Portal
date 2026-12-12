---
titre: Les enfants du vestiaire (module Famille)
resume: Depuis la version 1.2.0, les enfants se gèrent dans Famille ; chacun ne voit que les vêtements des enfants qu'il voit.
ordre: 15
role_min: contributeur
routes: [vestiaire_enfants.enfants, vestiaire_enfants.enfants.ancien]
mots_cles: [enfant, ajouter, prénom, naissance, âge, archiver, supprimer, corbeille, foyer, famille, reprise]
voir_aussi: [vestiaire_enfants.vetements, vestiaire_enfants.reglages]
---
Depuis la version 1.2.0 du vestiaire, les enfants sont ceux du module **Famille**, partagés avec les autres modules du portail (par exemple le Coffre à jouets). Le module Famille doit donc être activé.

## Ajouter, modifier ou archiver un enfant

Tout se fait dans **Famille** : ajouter un enfant, corriger son prénom ou sa date de naissance, l'archiver, le rattacher à un autre compte (par exemple le second parent en garde alternée). Les anciennes adresses **Vestiaire des enfants → Enfants** vous y mènent.

Un enfant qui a des vêtements dans le vestiaire, même à la corbeille, ne peut pas être supprimé de Famille : archivez-le.

## Qui voit quels vêtements

Vous ne voyez que les vêtements des enfants **qui vous sont rattachés** dans Famille : listes, fiches, prêts, demandes, recherche et API. Les gestionnaires voient tous les vêtements. Si un vêtement « disparaît », vérifiez dans Famille que l'enfant vous est bien rattaché.

## La reprise des anciens enfants

À la mise à jour, les enfants enregistrés dans le vestiaire passent dans Famille d'eux-mêmes, en tâche de fond :

- un enfant déjà présent dans Famille (même prénom et même date de naissance, rattaché à l'un de ses foyers) est **rapproché** : il reçoit les foyers qui lui manquaient, sans en perdre ;
- les autres sont **créés** dans Famille avec leurs foyers, leur état (archivé, corbeille) et la première couleur libre ;
- les vêtements suivent leur enfant ; le journal garde la trace de chaque reprise, sans le prénom.

Tant que la reprise n'est pas terminée, le vestiaire fonctionne comme avant. Un gestionnaire suit son avancement dans **Administration → Vestiaire des enfants** et peut la **relancer** ; un administrateur peut aussi lancer `bin/console vestiaire_enfants:reprendre-enfants`. Une fois terminée, les anciennes fiches des enfants du vestiaire sont vidées : faites une sauvegarde du portail avant la mise à jour si vous voulez pouvoir revenir en arrière.
