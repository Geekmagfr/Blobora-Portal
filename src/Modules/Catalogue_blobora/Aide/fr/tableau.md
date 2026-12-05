---
titre: Suivre et renouveler le catalogue
resume: Le catalogue en ligne, son expiration, le renouvellement à la main ou automatique, et la reprise d'une opération interrompue.
ordre: 10
role_min: admin
routes: [catalogue_blobora.tableau, catalogue_blobora.operation, catalogue_blobora.fichier]
mots_cles: [catalogue, expiration, renouveler, séquence, signature, github, blobora.geekmag.fr, à faire, automatique, reprendre]
voir_aussi: [core.administration.catalogue-versions]
---
**Administration → Gestion du catalogue** montre le catalogue tel que les portails le lisent, à chacune de ses adresses : `blobora.geekmag.fr`, puis la page de version de GitHub en secours.

## Lire le tableau de bord

- **Signature** : « Valide » quand le catalogue est signé par la clé du projet.
- **Séquence** : numéro croissant ; un portail refuse un catalogue plus ancien que le dernier qu'il a accepté.
- **Expiration** : en vert, puis **orange à 10 jours** de l'expiration et **rouge à 3 jours**.
- Une alerte signale quand les deux adresses ne publient pas le même catalogue.

**Actualiser** relit les deux adresses. La tâche quotidienne le fait aussi.

## Renouveler

Un catalogue expire **30 jours** après sa signature. Ensuite, les portails ne voient plus aucune mise à jour, y compris de sécurité.

**Renouveler maintenant** relit le catalogue en ligne, repousse ses dates, le signe, le dépose sur GitHub et sur le serveur du catalogue, puis vérifie les deux adresses. Les secrets que vous n'avez pas mémorisés vous sont demandés dans le formulaire.

## Renouvellement automatique

Si vous avez mémorisé, dans les Paramètres, la phrase de la clé du projet, la clé SSH (et sa phrase) et le jeton GitHub, la tâche quotidienne renouvelle le catalogue seule, **à partir de 10 jours avant son expiration**, et réessaie chaque jour en cas d'échec.

Sinon, un **« À faire »** apparaît sur l'accueil 10 jours avant l'expiration, et devient urgent à 3 jours.

::: attention
La tâche ne tourne que si quelque chose lance les tâches planifiées. Sur un poste avec `docker compose`, lancez le service **planificateur** : `docker compose --profile planificateur up -d`.
:::

## Reprendre une opération interrompue

Une publication ou un renouvellement s'arrête à la première étape qui échoue (jeton refusé, serveur injoignable…). Ouvrez l'opération : elle dit pourquoi, et **Reprendre** repart de cette étape, sans refaire ce qui est fait. Comme rien n'est gardé sans votre accord, redonnez les secrets non mémorisés. **Abandonner** l'arrête pour de bon.
