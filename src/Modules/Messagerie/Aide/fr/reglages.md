---
titre: Régler la messagerie
resume: Relier le portail à Nextcloud Talk, l'afficher dans le portail et choisir les notifications publiées dans les conversations.
ordre: 20
role_min: admin
routes: [messagerie.reglages]
mots_cles: [nextcloud, talk, robot, notification, occ, secret, apache, affichage, fournisseur]
voir_aussi: [core.administration.groupes-applications]
---
**Administration › Messagerie** réunit tout :

1. **Adresse de Nextcloud** et connexion par le compte du portail (une application connectée est créée pour vous).
2. **Préfixe des groupes** transmis à Nextcloud.
3. **Robot Talk** : le secret est généré, affiché **une seule fois**, avec les commandes `occ` à copier sur le serveur de Nextcloud.
4. **Notifications** : pour chaque événement (par exemple l'enregistrement d'un objet confié), la conversation où publier.
5. **Affichage dans le portail** :
   - le choix « Talk s'affiche dans le portail » (recommandé) ou « le portail ouvre Nextcloud à la place de la page » ;
   - le **numéro du fournisseur** « Portail » dans Nextcloud (facultatif, donné par `occ user_oidc:provider`, colonne « id ») : avec lui, la connexion se fait d'elle-même, sans la page de connexion de Nextcloud ;
   - les **lignes Apache** à ajouter une fois côté Nextcloud, déjà remplies avec l'adresse du portail ;
   - **Vérifier l'affichage dans le portail** confirme que Nextcloud accepte d'être affiché.
6. **Message d'essai**, puis la liste des dernières notifications avec leur état et **Renvoyer**.

Une notification qui n'a pas pu partir est réessayée pendant 24 heures, puis signalée dans « À faire ». Elle ne contient jamais le nom ni les coordonnées d'une personne.
