---
titre: Groupes et applications connectées
resume: Relier Nextcloud (ou une autre application) au portail, et organiser les membres en groupes.
ordre: 60
role_min: admin
routes: [core.groupes, core.groupes.fiche, core.groupes.nouveau, core.applications, core.applications.fiche, core.applications.nouvelle, core.applications.proposee]
mots_cles: [nextcloud, bookstack, wiki, connexion unique, openid, groupe, bureau, profil]
voir_aussi: [messagerie.reglages]
---
## Applications connectées

Le portail peut servir de **compte unique** pour d'autres applications, comme Nextcloud : elles proposent alors « Se connecter avec le portail ». Pour chaque application : nom, adresses de retour, **rôle minimal** (Bénévole par défaut) et un secret **affiché une seule fois**, à recopier dans l'application.

### Application proposée par un module

Un module peut **proposer** de créer l'application qu'il relie, par exemple le module Wiki pour BookStack. Un écran récapitule alors ce qui sera créé : adresses de retour (déduites de l'adresse de l'application), informations transmises, forme des groupes attendue par l'application, et si elle sait déconnecter une session à distance. **Rien n'est créé avant votre validation.** Vous choisissez le nom et le rôle minimal ; le secret et le bloc de configuration à recopier dans l'application s'affichent ensuite **une seule fois**.

L'application porte la mention « Créée par le module … ». Si ce module est désactivé plus tard, la connexion continue, mais avec le comportement par défaut (groupes au format Nextcloud) : la liste affiche « Profil indisponible ».

## Groupes

Les applications reçoivent les groupes de chaque compte : un groupe par rôle, et des **groupes libres** que vous créez (Bureau, Atelier…). Le **préfixe** (les initiales de l'association par défaut) évite les confusions dans Nextcloud.

::: attention
Désactiver un compte, changer son rôle ou fermer ses sessions le déconnecte aussi des applications connectées.
:::
