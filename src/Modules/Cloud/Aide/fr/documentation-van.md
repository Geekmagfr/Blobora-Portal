---
titre: Lire la documentation VAN
resume: Comprendre comment les messages du bus VAN deviennent des valeurs affichables par le Launcher.
ordre: 40
role_min: contributeur
routes: [cloud.van]
mots_cles: [VAN, IDEN, trame, parseur, climatisation, lexique]
---
L’écran **Documentation VAN** est une page de référence. Le bus VAN (*Vehicle Area Network*) relie les équipements électroniques de certains véhicules ; chaque message y porte un identifiant, appelé **IDEN**. La page ne lit aucune donnée de votre véhicule et ne lui envoie aucune commande.

## Se repérer dans la page

Le sommaire donne accès à quatre parties :

- **Trame et décodage** : le trajet d’une information, de la trame brute reçue sur le bus jusqu’à la valeur préparée pour le Launcher ;
- **Les 35 IDEN** : un tableau avec le nom de chaque message, les données qu’il contient, sa longueur et son état côté Launcher, puis une fiche détaillée par message ;
- **Climatisation** : les deux messages qui décrivent l’état de la climatisation ;
- **Lexique** : les sigles de la page, en anglais et en français.

## Connaître les limites

- Les définitions viennent du projet libre VanLiveConnect, testé sur un autre véhicule. Elles restent à vérifier sur la Peugeot 307.
- Cinq IDEN sont seulement déclarés : leur contenu n’est pas décodé.
- La navigation est documentée, mais le Launcher ne l’utilise pas.

Pour essayer des valeurs fictives, ouvrez **Simuler l’ordinateur de bord** : la partie **Signaux IDEN** y propose des commandes pour les 21 IDEN décodés.

Les liens **Définitions IDEN** et **Code du parseur**, en haut de la page, ouvrent le code source du projet dans un nouvel onglet.
