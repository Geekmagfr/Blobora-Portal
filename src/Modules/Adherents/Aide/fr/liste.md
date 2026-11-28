---
titre: La liste des adhérents et leur statut
resume: Qui est à jour, qui doit renouveler, et l'export de la liste.
ordre: 20
role_min: contributeur
routes: [adherents.liste, adherents.fiche, adherents.export]
mots_cles: [à jour, expirée, renouveler, statut, liste, export]
---
Le **statut** de chaque personne est calculé :

| Statut | Signification |
| --- | --- |
| À jour | L'adhésion couvre la date du jour. |
| Expire bientôt | Fin dans moins de 30 jours (seuil réglable). |
| Expirée | Fin passée, avec sa date. |
| Pas encore adhérent | Aucune adhésion enregistrée. |

Il s'affiche dans la liste, sur la fiche de l'adhérent, sur la fiche du tiers et au moment d'un prêt.

La liste se filtre par statut et par nom. **À renouveler** regroupe les adhésions qui expirent bientôt ou depuis moins de trois mois : c'est la liste d'appel pour les relances.

::: gestionnaires
L'export CSV de la liste, qui contient des données personnelles, est réservé aux gestionnaires.
:::
