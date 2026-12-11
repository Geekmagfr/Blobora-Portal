---
titre: Diagnostiquer la configuration Git
resume: Vérifier que la configuration du module est valide et que chaque dépôt déclaré est utilisable.
ordre: 20
role_min: admin
routes: [git.diagnostic]
mots_cles: [git, diagnostic, configuration, dépôt indisponible, erreur]
voir_aussi: [git.presentation, git.consulter-depots]
---
Ouvrez **Gestion Git**, puis **Diagnostic**. La page vérifie deux choses.

1. **La configuration du serveur.** Si elle est absente ou invalide, la page en donne la raison, sans jamais afficher de chemin. Cette configuration est un fichier géré par l'administrateur système, hors du portail : vous ne pouvez pas la modifier depuis cette page.
2. **Chaque dépôt déclaré.** Un dépôt utilisable est **Disponible** ; sinon, un code explique pourquoi.

| Code | Signification | Que faire |
|---|---|---|
| `REPOSITORY_NOT_GIT` | le dossier déclaré n'est pas un dépôt Git valide | vérifier le dépôt sur le serveur |
| `PATH_NOT_ALLOWED` | le dépôt sort des emplacements autorisés | corriger la déclaration ou les racines autorisées |
| `PATH_SYMLINK_REJECTED` | le chemin passe par un lien symbolique | déclarer le chemin réel |
| `GIT_OPERATION_FAILED` | Git a refusé l'opération ; avec la raison `repository_owner_mismatch`, le compte du serveur Web n'est pas propriétaire du dépôt | confier le dépôt à ce compte, ou ajouter `accept_foreign_owner` à sa déclaration si vous faites confiance à sa configuration |
| `OPERATION_TIMEOUT` | délai dépassé ; avec la raison `repository_locked`, le dépôt était occupé par une autre opération | réessayer |

Sur les autres pages du module, ces codes et raisons ne sont visibles que des personnes qui ont la permission **Diagnostiquer la configuration Git**.

Chaque diagnostic est inscrit au journal.
