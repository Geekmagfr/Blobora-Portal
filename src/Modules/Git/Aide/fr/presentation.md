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

Cette première tranche pose uniquement le socle de sécurité et de configuration. **Aucune opération Git n'est encore proposée dans l'interface** : les fonctions de consultation et de gestion arriveront dans les tâches suivantes.

Le module ne fonctionne que dans les environnements de développement, de qualification, de recette et de préproduction. Il est volontairement indisponible en production.

## Configuration d'exploitation

L'administrateur système déclare les dépôts autorisés dans un fichier PHP situé hors de la racine Web et non modifiable par le compte du serveur Web. La variable d'environnement `BLOBORA_GIT_CONFIG` indique le chemin absolu de ce fichier.

Les dépôts sont identifiés par des identifiants logiques. Le navigateur ne fournit jamais de chemin, de binaire, d'argument ou de nom de dépôt distant.

## Sécurité

Le module vérifie notamment le binaire Git, les racines autorisées, les chemins canoniques des dépôts et les limites d'exécution. Il refuse les liens symboliques et les dépôts qui ne correspondent pas à la structure attendue.

Consultez la documentation d'exploitation du dépôt pour préparer cette configuration. Ne rendez jamais le fichier de configuration accessible depuis le Web et ne donnez pas au compte PHP le droit de le modifier.
