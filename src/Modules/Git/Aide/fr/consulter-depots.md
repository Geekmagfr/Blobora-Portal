---
titre: Consulter un dépôt Git
resume: Lister les dépôts déclarés sur le serveur et lire leur état, leurs branches, leur historique et leurs modifications.
ordre: 10
role_min: admin
routes: [git.liste, git.depot]
mots_cles: [git, dépôt, branche, historique, commit, modifications, état]
voir_aussi: [git.presentation, git.diagnostic]
---
Ouvrez **Gestion Git**, puis **Dépôts**. La page liste les dépôts que l'administrateur système a déclarés sur ce serveur. Un dépôt **Indisponible** ne peut pas être ouvert : la page **Diagnostic** en donne la raison.

Choisissez un dépôt pour l'ouvrir. Quatre onglets présentent ses informations :

| Onglet | Ce que vous voyez |
|---|---|
| **État** | la branche en cours, le dernier commit, la branche suivie avec l'avance ou le retard, et le nombre de fichiers modifiés, prêts à être validés, non suivis ou en conflit |
| **Branches** | les branches locales, la courante étant signalée (500 au plus) |
| **Historique** | les commits les plus récents : identifiant court, date, auteur et message |
| **Modifications** | les fichiers suivis modifiés depuis le dernier commit, avec le nombre de lignes ajoutées et supprimées ; le contenu des modifications n'est jamais affiché |

::: astuce
**Tout est en lecture seule.** Ces pages ne récupèrent rien depuis un dépôt distant et ne modifient rien : l'avance et le retard sont calculés d'après la dernière récupération faite sur le serveur.
:::

## Messages possibles

- **L'opération a dépassé le délai autorisé.** Git a mis trop de temps à répondre, ou le dépôt était occupé par une autre opération. Réessayez dans un instant.
- **Ce dépôt n'est pas déclaré sur ce serveur.** L'adresse ne correspond à aucun dépôt de la configuration.
- **Git est indisponible sur ce serveur.** La configuration du module est absente ou invalide : voyez la page **Diagnostic**.

## Traçabilité

Chaque consultation, réussie ou refusée, est inscrite au journal avec votre nom, le dépôt, l'opération, le résultat et sa durée. Le journal ne contient jamais de chemin sur le serveur ni de contenu du dépôt.
