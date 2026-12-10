# Module Blobora Auto Cloud

**Identifiant :** `cloud` · **Préfixe de tâche :** `CLD` · **Version initiale :** 0.1.0
**Dépôt fonctionnel :** [Blobora-Automotive](https://github.com/Geekmagfr/Blobora-Automotive), `docs/components/cloud/README.md`

## Rôle

Fournir le point d'entrée privé de Blobora Auto Cloud dans Portal. CLD-02 livre uniquement une maquette Hello World et son parcours Mode Autoradio. Le module ne lit, ne stocke et ne transmet aucune donnée véhicule.

## Contrats Portal

- L'identité et la session viennent exclusivement du noyau Portal.
- La route `cloud.accueil` (`/cloud`) exige `cloud.acceder`, vérifiée côté serveur.
- La matrice accorde cette permission à Contributeur et aux rôles supérieurs du portail.
- Le module déclare l'espace et le menu **Auto Cloud** ; le noyau filtre ces entrées selon la permission.
- L'aide contextuelle est livrée dans `src/Modules/Cloud/Aide/fr/`.

## Hors périmètre de CLD-02

Aucun compte Cloud distinct, rôle propriétaire/éditeur/lecteur de véhicule, données privées, stockage, simulateur, API véhicule ou interaction CAN/VAN/OBD. Le modèle d'accès véhicule reste défini par CLD-01 dans Blobora-Automotive ; son application arrivera avec les futures routes et données.
