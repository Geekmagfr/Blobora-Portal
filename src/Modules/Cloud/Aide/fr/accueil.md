---
titre: Ouvrir Auto Cloud
resume: Ouvrir la maquette Cloud et parcourir son interface commune au Launcher.
ordre: 10
role_min: contributeur
routes: [cloud.accueil, cloud.simulateur.etat, cloud.simulateur.controle, cloud.simulateur.autoradio]
mots_cles: [automobile, autoradio, cloud, hello world]
---
Depuis la navigation, ouvrez **Auto Cloud**. La page d'accueil présente la maquette Cloud. Elle n'est associée à aucun véhicule et n'affiche aucune mesure réelle.

Choisissez **Mode Autoradio** pour afficher le tableau de bord commun au Launcher. Les tuiles de vitesse, carburant et ouvrants restent **Indisponible** tant qu'aucune source autorisée n'est connectée. La configuration du Launcher et le diagnostic Android ne sont pas encore disponibles dans Portal.

Le bouton portant la marque **Blobora Automotive** ferme le mode et revient à la page Auto Cloud. Le clavier permet d'activer ce bouton ; **Échap** ferme aussi la boîte de dialogue. Si le navigateur refuse le plein écran, l'interface reste utilisable dans cette boîte de dialogue.

L'accès à cette page exige une session Blobora Portal et la permission `cloud.acceder`. Cette maquette ne lit aucune donnée véhicule et ne se connecte ni au bus CAN/VAN ni à OBD.


## Simulateur multi-appareils (CLD-04)

Dans Auto Cloud, créez une session de simulation puis partagez les liens **Contrôle** et **Mode Autoradio** avec vos deux appareils. Les deux doivent être connectés au même compte Portal. Les valeurs sont exclusivement synthétiques et marquées `SIMULATED`. La session s'arrête après 15 minutes d'inactivité ou quatre heures au maximum. Ce parcours ne lit ni ne commande le véhicule.
