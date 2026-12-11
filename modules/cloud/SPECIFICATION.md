# Spécification Portal — Blobora Auto Cloud

**Version :** 0.1 · **Tâche :** CLD-02 · **Source fonctionnelle :** `Blobora-Automotive/docs/components/cloud/README.md` §1 et §3, Jalon Cloud 1.

## Périmètre livré par CLD-02

- Module officiel Portal `cloud`, accessible seulement après authentification et avec la permission `cloud.acceder`.
- Page intégrée au cadre visuel Portal, avec navigation, traductions françaises et aide contextuelle.
- Maquette fonctionnelle affichant **Hello World**.
- Bouton **Mode Autoradio** ouvrant une présentation plein écran et bouton **Retour au portail** qui ferme ce mode. Si l'API plein écran est refusée ou indisponible, la présentation reste dans une boîte de dialogue accessible.
- Icône SVG unique, dessinée pour rester lisible à différentes tailles.

## Accès

Portal reste l'unique autorité d'identité. `cloud.acceder` est accordée par la matrice Portal à partir du rôle Contributeur. La route exige cette permission côté serveur ; masquer le menu ne constitue pas le contrôle d'accès.

Cette permission ne donne accès à aucune donnée véhicule. CLD-02 ne crée pas de session, d'utilisateur, de rôle de véhicule, de stockage, d'API ou d'intégration véhicule. L'accès par propriétaire/éditeur/lecteur et l'isolation véhicule définis en CLD-01 sont nécessaires avant toute future donnée ou action Cloud.

## Limites

Le Mode Autoradio livré ici est un parcours de maquette. L'UI commune avec Launcher et Companion, le simulateur, la navigation de conduite et les données simulées appartiennent aux tâches suivantes ; aucune identité d'interface commune n'est revendiquée par CLD-02.
