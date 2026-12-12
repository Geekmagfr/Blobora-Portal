---
titre: Gérer les coffres, les listes et les prêts
resume: Créer un coffre par enfant, renommer, colorer, archiver ; gérer catégories, états, occasions et motifs.
ordre: 60
role_min: gestionnaire
routes: [coffre_jouets.reglages]
mots_cles: [coffre, réglages, couleur, archiver, liste, catégorie, état, occasion, motif]
voir_aussi: [coffre_jouets.presentation]
---
**Administration → Coffre à jouets** (ou **Coffre à jouets → Réglages**).

## Coffres

- **Créer un coffre** : choisissez un enfant de la liste commune (module Famille). Un enfant a **un seul coffre actif**. Le nom par défaut est « Coffre de <prénom> » ; la couleur proposée est celle de l'enfant ou une couleur encore libre.
- Pour chaque coffre : nom, couleur, ordre d'affichage.
- **Archiver** : décochez **Coffre actif**. Un coffre qui contient encore des jouets ne s'archive pas : transférez-les d'abord. Le coffre **Commun** ne s'archive jamais.

Un enfant qui a un coffre ne peut pas être supprimé dans le module Famille : archivez-le plutôt.

## Listes de valeurs

Occasions, catégories, états et motifs de sortie sont des listes du portail : les liens ouvrent leur page de gestion (ajouter, renommer, ordonner, désactiver, fusionner deux valeurs).

## Prêts et consultation publique

**Durée proposée pour un prêt** : date de retour prévue proposée à la création d'un prêt (30 jours par défaut, de 1 à 365). La modification est notée dans le journal.

La **consultation publique** des jouets est fermée par défaut. Pour l'ouvrir, un administrateur active la consultation publique du portail (**Administration → Consultation publique**) et coche « Jouets marqués Proposer au public ». Seuls les jouets dont la fiche porte **Proposer au public** sont montrés, avec quatre informations : photo principale, nom, catégorie et état. Jamais de montant, de coffre, d'enfant, de proche, de note, de notice, d'historique ni de prêt.

Le lien court d'un jouet, `/cj/j/` suivi de son code, mène à la fiche pour un compte connecté, à la fiche publique si le jouet est publié, sinon à la page de connexion.
