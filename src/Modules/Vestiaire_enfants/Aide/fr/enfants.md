---
titre: Les enfants du vestiaire (module Famille)
resume: Depuis la version 1.2.0, les enfants se gèrent dans Famille ; chacun ne voit que les vêtements des enfants qu'il voit.
ordre: 15
role_min: contributeur
routes: [vestiaire_enfants.enfants, vestiaire_enfants.enfants.ancien]
mots_cles: [enfant, ajouter, prénom, naissance, âge, archiver, supprimer, corbeille, foyer, famille, reprise, mise à jour]
voir_aussi: [vestiaire_enfants.vetements, vestiaire_enfants.reglages]
---
Depuis la version 1.2.0 du vestiaire, les enfants sont ceux du module **Famille**, partagés avec les autres modules du portail (par exemple le Coffre à jouets). Le module Famille doit donc être activé.

## Ajouter, modifier ou archiver un enfant

Tout se fait dans **Famille** : ajouter un enfant, corriger son prénom ou sa date de naissance, l'archiver, le rattacher à un autre compte (par exemple le second parent en garde alternée). Les anciennes adresses **Vestiaire des enfants → Enfants** vous y mènent.

Un enfant qui a des vêtements dans le vestiaire, même à la corbeille, ne peut pas être supprimé de Famille : archivez-le.

## Qui voit quels vêtements

Vous ne voyez que les vêtements des enfants **qui vous sont rattachés** dans Famille : listes, fiches, prêts, demandes, recherche et API. Les gestionnaires voient tous les vêtements. Si un vêtement « disparaît », vérifiez dans Famille que l'enfant vous est bien rattaché.

## Mise à jour depuis une ancienne version

En version 1.2.0, les enfants enregistrés dans le vestiaire sont passés dans Famille d'eux-mêmes (rapprochés d'un enfant déjà présent, ou créés), puis les anciennes fiches ont été vidées. Depuis la version 1.3.0, ces anciennes fiches n'existent plus du tout.

Si votre portail est encore dans une version du vestiaire **antérieure à la 1.2.0**, installez d'abord la **1.2.x** et laissez la reprise se terminer avant de passer à la 1.3.0 : sinon, la mise à jour s'arrête sur un message qui l'explique, sans rien supprimer. Restaurez alors la sauvegarde faite avant la mise à jour et suivez cet ordre.
