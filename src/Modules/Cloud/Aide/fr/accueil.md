---
titre: Ouvrir Auto Cloud
resume: Tester la maquette Launcher avec le simulateur et parcourir les réglages attendus.
ordre: 10
role_min: contributeur
routes: [cloud.accueil, cloud.simulateur.web, cloud.autoradio, cloud.parametres, cloud.simulateur.etat, cloud.simulateur.controle, cloud.simulateur.autoradio]
mots_cles: [automobile, autoradio, cloud, simulateur]
---
Dans le menu latéral global, ouvrez **Auto Cloud**, puis choisissez **Poste de travail**, **Simuler l’ordinateur de bord**, **Interface de l’autoradio** ou **Paramètres Cloud**. Le poste de travail garde son fond sur toute la zone. L’aperçu Launcher est réduit et le simulateur s’affiche dessous ; la page défile si nécessaire. Les valeurs sont synthétiques. Ajustez la vitesse, le régime moteur, le carburant et la température extérieure pour observer la mise à jour de la maquette. La vitesse devient rouge au-delà de 130 km/h ; l’alerte de verglas apparaît en haut à droite à 3 °C ou moins, puis disparaît après 30 secondes ou au toucher. Le compte-tours change de couleur selon le régime ; à partir de 5 200 tr/min, il clignote en rouge et affiche le risque de casse moteur jusqu’à la baisse du régime. Les seuils peuvent être définis par le pack véhicule. Les unités métriques/impériales et la langue française/anglaise se règlent depuis les options du Launcher ou Paramètres Cloud. Sans véhicule chargé, aucun dessin de voiture n’est affiché. Maintenez l’appui sur la zone centrale pour choisir ou modifier le logo de marque.

La **Console d’échanges** journalise les messages du navigateur ; le **Diagramme animé** en montre le chemin jusqu’à la maquette. Le mode web fonctionne entre les onglets Auto Cloud de même origine dans ce navigateur. Les connexions vers une application Android ou un autoradio réel ne sont pas encore implémentées.

**Interface de l’autoradio** ouvre la maquette de référence, avec les commandes web pour un nouvel onglet et le plein écran. **Paramètres Cloud** inventorie les options attendues et leur état. La clé à molette de la barre inférieure ouvre le menu **Outils** : Personnaliser, Véhicule, Diagnostic et Paramètres. La clé à molette de la barre inférieure ouvre le menu **Outils** : Personnaliser, Véhicule, Diagnostic et Paramètres. Les réglages, exports et synchronisations indiqués comme non implémentés ne sont pas encore enregistrés ni transférés.

Dans la grille de l’autoradio, choisissez le widget **Voiture** pour afficher le modèle; faites-le tourner au doigt ou à la souris. Importez le pack ZIP dans la section **Modélisation véhicule 3D** sous le simulateur. Il est conservé dans ce navigateur et n’est pas envoyé au Portal. Les commandes des six ouvrants sont dans le simulateur; elles mettent à jour le widget et la visionneuse sans lire ni commander le véhicule.

### Légende des acronymes

- **BCM** : *Body Control Module*, calculateur de carrosserie.
- **UCH** : Unité Centrale d’Habitacle.
- **OBD-II** : *On-Board Diagnostics*, diagnostic embarqué normalisé.
- **API** : interface de programmation entre composants.
- **JSON** : format de données textuelles structurées.
- **GPX** : format d’échange de traces GPS.

L’accès exige une session Blobora Portal et la permission `cloud.acceder`. La maquette n’interroge ni le bus CAN/VAN, ni OBD-II, et ne commande pas le véhicule.
