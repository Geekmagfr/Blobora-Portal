---
titre: Présentation du module Gestion Git
resume: Périmètre actuel, disponibilité et précautions du module Git.
ordre: 95
role_min: admin
routes: []
mots_cles: [module, git, dépôt, administration, présentation]
---
Le module **Gestion Git** prépare les opérations d'administration des dépôts du projet Blobora.

## État actuel

Le socle de sécurité, la configuration et les opérations de consultation (état d'un dépôt, branches, historique, résumé des modifications) sont prêts côté serveur. **Aucune page n'est encore proposée dans l'interface** : elle arrivera dans la tâche suivante.

Le module ne fonctionne que dans les environnements de développement, de qualification, de recette et de préproduction. Il est volontairement indisponible en production.

## Configuration d'exploitation

L'administrateur système déclare les dépôts autorisés dans un fichier PHP situé hors de la racine Web et non modifiable par le compte du serveur Web. La variable d'environnement `BLOBORA_GIT_CONFIG` indique le chemin absolu de ce fichier.

Git 2.32 ou plus récent est nécessaire. Si le compte du serveur Web n'est pas propriétaire d'un dépôt, Git le refuse par prudence : confiez le dépôt à ce compte ou, si vous faites confiance à sa configuration, ajoutez `accept_foreign_owner => true` à sa déclaration.

Les dépôts sont identifiés par des identifiants logiques. Le navigateur ne fournit jamais de chemin, de binaire, d'argument ou de nom de dépôt distant.

## Sécurité

Le module vérifie notamment le binaire Git, les racines autorisées, les chemins canoniques des dépôts et les limites d'exécution. Il refuse les liens symboliques et les dépôts qui ne correspondent pas à la structure attendue.

Consultez la documentation d'exploitation du dépôt pour préparer cette configuration. Ne rendez jamais le fichier de configuration accessible depuis le Web et ne donnez pas au compte PHP le droit de le modifier.
