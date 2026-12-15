---
titre: Ouvrir Auto Cloud
resume: Tester la maquette Launcher avec le simulateur et parcourir les réglages attendus.
ordre: 10
role_min: contributeur
routes: [cloud.accueil, cloud.packs, cloud.packs.archive, cloud.simulateur.web, cloud.autoradio, cloud.parametres, cloud.simulateur.etat, cloud.simulateur.controle, cloud.simulateur.autoradio, cloud.horloge]
mots_cles: [automobile, autoradio, cloud, simulateur]
---
Dans le menu latéral global, ouvrez **Auto Cloud**, puis choisissez **Poste de travail**, **Simuler l’ordinateur de bord**, **Interface de l’autoradio** ou **Paramètres Cloud**. Le poste de travail garde son fond sur toute la zone. L’aperçu Launcher est réduit et le simulateur s’affiche dessous ; la page défile si nécessaire. Les valeurs sont synthétiques. Ajustez la vitesse, le régime moteur, le carburant et la température extérieure pour observer la mise à jour de la maquette. La vitesse devient rouge au-delà de 130 km/h ; l’alerte de verglas apparaît en haut à droite à 3 °C ou moins, puis disparaît après 30 secondes ou au toucher. Le compte-tours change de couleur selon le régime ; sans pack, il clignote en rouge à partir de 5 200 tr/min et affiche le risque de casse moteur jusqu’à la baisse du régime. Les seuils peuvent être définis par le pack véhicule. Les unités métriques/impériales et la langue française/anglaise se règlent depuis les options du Launcher ou Paramètres Cloud. Sans véhicule chargé, aucun dessin de voiture n’est affiché. Maintenez l’appui sur la zone centrale pour choisir ou modifier le logo de marque.

La **Console d’échanges** journalise les messages du navigateur ; le **Diagramme animé** en montre le chemin jusqu’à la maquette. Le mode web fonctionne entre les onglets Auto Cloud de même origine dans ce navigateur. Les connexions vers une application Android ou un autoradio réel ne sont pas encore implémentées.

**Interface de l’autoradio** ouvre la maquette de référence, avec les commandes web pour un nouvel onglet et le plein écran. **Paramètres Cloud** inventorie les options attendues et leur état. La clé à molette de la barre inférieure ouvre le menu **Outils** : Personnaliser, Véhicule, Diagnostic et Paramètres. La clé à molette de la barre inférieure ouvre le menu **Outils** : Personnaliser, Véhicule, Diagnostic et Paramètres. Les réglages, exports et synchronisations indiqués comme non implémentés ne sont pas encore enregistrés ni transférés.

Dans la grille de l’autoradio, choisissez le widget **Voiture** pour afficher le modèle; faites-le tourner au doigt ou à la souris. La section **Garage** de la Vue d’ensemble liste les packs installés sur le serveur et permet de les charger dans la visionneuse. **Importer un pack voiture** dans la section **Modélisation véhicule 3D** reste disponible pour tester un ZIP localement dans ce navigateur. Les commandes des six ouvrants sont dans le simulateur; elles mettent à jour le widget et la visionneuse sans lire ni commander le véhicule.

Les administrateurs peuvent ajouter une archive au Garage du serveur. Les packs sont rangés sous `var/uploads/cloud/vehicle-packs/` dans le système de fichiers de l'installation Portal.

La voiture s’oriente d’elle-même selon la vitesse du simulateur : au-delà de 5 km/h, vous la voyez de l’arrière, dans le sens de la marche ; après 3 secondes sous 2 km/h, elle se présente de profil. Vous pouvez la faire tourner à tout moment ; en roulant, elle revient seule à la vue arrière 5 secondes après que vous l’avez lâchée. Touchez-la une fois (ou cliquez) pour **figer** l’orientation choisie : le badge « Figée » apparaît et la voiture ne bouge plus, même en roulant ; touchez-la de nouveau pour revenir au comportement automatique. Le double-tap garde son rôle : il passe le widget en mode déplacement. Un ouvrant ouvert reste toujours prioritaire ; à sa fermeture, la voiture reprend son orientation. La marche arrière n’est pas encore prise en compte.

Dans un widget Voiture nettement plus large que haut (widget unique en plein écran, grand rectangle), la voiture qui se met à rouler se range contre le bord gauche en tournant vers l’arrière, et le compteur de vitesse apparaît en fondu dans la partie droite libérée. Dès que vous la faites tourner à la main, qu’elle s’arrête, que vous la figez ou qu’un ouvrant s’ouvre, le compteur s’efface et la voiture revient au centre ; en roulant, elle se range de nouveau 5 secondes après que vous l’avez lâchée. Dans un emplacement plus carré, le widget garde le comportement habituel. Quel que soit l’emplacement, la voiture est cadrée pour rester entière.

### Boîte de vitesses du simulateur

Sous les curseurs, la zone **Boîte de vitesses** relie la vitesse, le régime et le rapport engagé, comme sur une voiture à boîte manuelle.

- En mode **Lié** (par défaut), faites glisser la vitesse : le simulateur engage le rapport adapté et le compte-tours affiche le régime correspondant. À l’arrêt, il passe au point mort ; au démarrage, l’embrayage patine au ralenti. Le curseur du régime est alors grisé, car il est calculé.
- Touchez un rapport (**R**, **N**, **1**, **2**…) pour l’imposer : le badge passe à **Manuel**. Sous le ralenti, le moteur reste au ralenti, embrayage débrayé ; à la coupure d’injection, la vitesse plafonne. Le bouton **Auto** rend le choix du rapport au simulateur.
- Le rapport engagé est mis en surbrillance (fond clair, contour épais) et annoncé aux lecteurs d’écran. Au clavier, les flèches passent d’un rapport à l’autre.
- La **marche arrière** n’est pas synchronisée, comme sur la plupart des boîtes manuelles : en mode lié, arrêtez-vous (vitesse 0) avant d’engager **R**, et de même avant de repasser en marche avant ou en **Auto**. Sinon le rapport ne change pas et la ligne d’état vous le signale. Le point mort reste toujours accessible. En **R**, le curseur de vitesse donne la vitesse de recul.
- En mode **Libre**, la vitesse et le régime redeviennent indépendants, pour tester des valeurs incohérentes.

Sans pack, le simulateur utilise un profil synthétique : 6 rapports, compteur gradué à 220 km/h, compte-tours à 6 000 tr/min ; la marche arrière y est limitée à 25 km/h, régime non affiché. Si le pack ZIP importé contient un fichier `powertrain.json`, le simulateur s’adapte : seuls les rapports de la voiture apparaissent (pas de 6e pour une boîte à 5 rapports), le régime en marche arrière est calculé (pour la 307 : 16 km/h à 1 745 tr/min, 44 km/h au plus à la coupure), la course du curseur de vitesse suit la graduation du compteur et les couleurs du compte-tours suivent le pack. Le message sous l’import indique le nombre de rapports lus, ou pourquoi les données techniques ont été ignorées : le modèle 3D reste alors utilisable. Les mêmes règles s’appliquent sur la page **Contrôle** d’une session partagée entre deux appareils ; le pack étant conservé dans chaque navigateur, importez-le aussi sur l’appareil qui affiche le Mode Autoradio pour que ses cadrans aient les mêmes graduations. Toutes ces valeurs restent synthétiques : elles ne viennent pas de la voiture.

### Écran de démarrage de l’autoradio

À chaque chargement de la page, la maquette montre pendant environ 3 secondes l’écran que l’autoradio affiche à son démarrage. C’est une **simulation** : elle sert à voir le rendu du logo et les étapes, pas à mesurer un temps de chargement.

Le logo affiché est, dans l’ordre : le **logo de marque** que vous avez choisi dans le Launcher, sinon le logo contenu dans votre pack voiture, sinon le logo Blobora. La ligne du bas indique lequel est utilisé et le véhicule du pack. Pour voir un autre logo, choisissez-le avec le widget **Logo de marque** ou dans les options du Launcher, puis rechargez la page. Touchez l’écran, ou appuyez sur Échap, pour passer directement à l’accueil.

### Apprendre les portes et l’ordinateur de bord

Dans la maquette du Launcher, ouvrez **Véhicule** ou **Paramètres**, puis touchez **Portes et ordinateur de bord**. Vous y trouvez les trois apprentissages proposés par l’autoradio :

- **Apprendre ma voiture** : choisissez 3 ou 5 portes, ne touchez à rien pendant huit secondes, puis ouvrez et refermez chaque élément demandé. Actionnez les ouvrants du simulateur ou touchez **Simuler le geste**. **Passer** ignore un élément que votre voiture n’a pas.
- **Ordinateur de bord sans application** : recopiez les valeurs du tableau de bord. Une valeur **Probable** devient **Trouvée** après un second relevé, fait quand elle a changé.
- **Ordinateur de bord de l’application véhicule** : choisissez l’application, touchez **Capturer**, puis vérifiez le sens de chaque valeur.

C’est une **démonstration** : la page ne lit aucun autoradio ni aucune voiture. Vos essais restent dans ce navigateur et ne sont pas transmis à l’autoradio, où l’apprentissage se refait dans la voiture.

### Choisir une interface

Dans **Interface de l’autoradio**, ouvrez le menu **Outils** (clé à molette), puis **Personnaliser** ou **Paramètres**. Dans **Apparence et thèmes**, sélectionnez **Blobora Origin** (interface par défaut), **Blobora Horizon** (dock à droite), **Blobora Pulse** (cockpit sportif), **Blobora Heritage** (instruments analogiques), **Blobora Touring** (voyage, dock à gauche) ou **Blobora Vision** (panneaux technologiques). Fermez le volet pour comparer le rendu ; vos bureaux et widgets restent en place, ainsi que les valeurs du simulateur et le lecteur audio. Vous pouvez revenir à Origin sans réinitialiser vos réglages. Le choix est conservé dans ce navigateur et reste distinct du mode clair/sombre. Il ne se synchronise pas encore avec l’autoradio Android.

### Heure, musique et widgets de l’autoradio

Pour ajouter un widget, faites un appui long sur une zone vide du tableau de bord. La fenêtre **Choisir un widget** s’ouvre en grand. Les boutons en haut filtrent la liste par catégorie (**Données véhicule**, **Identité**, **Audio**…) et indiquent combien de widgets chacune contient ; la fenêtre rouvre sur la dernière catégorie choisie. Touchez une tuile pour placer le widget ; la mention **Déjà sur ce bureau** signale un widget déjà présent sur le bureau affiché. La catégorie **Android** concerne les widgets des applications installées sur l’autoradio : ils ne s’affichent que sur l’appareil, pas dans le portail.

L’heure affichée par l’autoradio est celle du serveur du portail ; elle se met à jour à chaque minute. Le lecteur audio lit les fichiers que vous choisissez avec le bouton de la carte musique : ils restent dans votre navigateur.

Le widget **Vu-mètre stéréo** suit la musique en cours de lecture : touchez-le une fois pour autoriser la mesure du son (aiguilles gauche et droite séparées), une seconde fois pour passer en mono. Le témoin PEAK s’allume quand le niveau approche de la saturation.

Le widget **Animation Pioneer** ne contient aucune animation livrée avec le portail. Touchez-le deux fois, puis **Choisir**, et importez vos fichiers `.lkd` avec **Importer des clips .lkd** (100 clips, 16 Mo chacun au plus). Ils sont conservés dans ce navigateur et ne sont jamais envoyés au portail ; **Retirer les clips importés** les efface. Une touche brève sur l’animation passe au clip suivant.

### Légende des acronymes

- **BCM** : *Body Control Module*, calculateur de carrosserie.
- **UCH** : Unité Centrale d’Habitacle.
- **OBD-II** : *On-Board Diagnostics*, diagnostic embarqué normalisé.
- **API** : interface de programmation entre composants.
- **JSON** : format de données textuelles structurées.
- **GPX** : format d’échange de traces GPS.

L’accès exige une session Blobora Portal et la permission `cloud.acceder`. La maquette n’interroge ni le bus CAN/VAN, ni OBD-II, et ne commande pas le véhicule.


### Choisir la langue de la maquette

Dans le Launcher de démonstration, ouvrez **Outils → Paramètres → Langue**. Sélectionnez Français ou English pour changer la langue des volets, des widgets et des trois parcours « Portes et ordinateur de bord ». Votre choix est mémorisé dans ce navigateur ; les données apprises ne sont pas modifiées.


### Essayer le diagnostic de l’autoradio

Dans le Launcher de démonstration, choisissez **Outils → Diagnostic**. Vous pouvez saisir une version Android fictive et lancer la démonstration. Les mesures resteront indisponibles. Les boutons d’import et de partage sont désactivés : aucun fichier ni renseignement privé n’est collecté. Vous pouvez comparer les thèmes clair/sombre et la langue via Paramètres.
