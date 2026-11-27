---
titre: Groupes et applications connectées
resume: Relier Nextcloud (ou une autre application) au portail, et organiser les membres en groupes.
ordre: 60
role_min: admin
routes: [core.groupes, core.groupes.fiche, core.groupes.nouveau, core.applications, core.applications.fiche, core.applications.nouvelle]
mots_cles: [nextcloud, connexion unique, openid, groupe, bureau]
voir_aussi: [messagerie.reglages]
---
## Applications connectées

Le portail peut servir de **compte unique** pour d'autres applications, comme Nextcloud : elles proposent alors « Se connecter avec le portail ». Pour chaque application : nom, adresses de retour, **rôle minimal** (Bénévole par défaut) et un secret **affiché une seule fois**, à recopier dans l'application.

## Groupes

Les applications reçoivent les groupes de chaque membre : un groupe par rôle, et des **groupes libres** que vous créez (Bureau, Atelier…). Le **préfixe** (les initiales de l'association par défaut) évite les confusions dans Nextcloud.

::: attention
Désactiver un compte, changer son rôle ou fermer ses sessions le déconnecte aussi des applications connectées.
:::
