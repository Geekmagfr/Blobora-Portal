---
titre: Ouvrir Auto Cloud
resume: Ouvrir la maquette Cloud et parcourir son interface commune au Launcher.
ordre: 10
role_min: contributeur
routes: [cloud.accueil, cloud.autoradio, cloud.parametres, cloud.simulateur.etat, cloud.simulateur.controle, cloud.simulateur.autoradio]
mots_cles: [automobile, autoradio, cloud, simulateur]
---
Depuis la navigation, ouvrez **Auto Cloud**. La vue d'ensemble donne accès au Mode Autoradio, au Simulateur et aux Paramètres Cloud. La maquette n'est associée à aucun véhicule et n'affiche aucune mesure réelle.

Choisissez **Mode Autoradio** pour afficher la maquette commune au Launcher. Ouvrez **Simulateur** pour créer une session de valeurs synthétiques ; elle met à jour le tableau de bord Mode Autoradio dans l'autre appareil. **Paramètres Cloud** présente les familles de réglages prévues et leur état d'avancement.

Les commandes de navigation secondaires permettent de passer entre Vue d'ensemble, Mode Autoradio, Simulateur et Paramètres Cloud.

L'accès à cette page exige une session Blobora Portal et la permission `cloud.acceder`. Cette maquette ne lit aucune donnée véhicule et ne se connecte ni au bus CAN/VAN ni à OBD.


## Simulateur multi-appareils (CLD-04)

Dans Auto Cloud, créez une session de simulation puis partagez les liens **Contrôle** et **Mode Autoradio** avec vos deux appareils. Les deux doivent être connectés au même compte Portal. Les valeurs sont exclusivement synthétiques et marquées `SIMULATED`. La session s'arrête après 15 minutes d'inactivité ou quatre heures au maximum. Ce parcours ne lit ni ne commande le véhicule.
