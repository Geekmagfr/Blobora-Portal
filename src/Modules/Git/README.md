# GIT-01A — Socle sécurisé du module Gestion Git

## État

Cette tranche prépare le module officiel `git` sans encore exposer d'opération dans l'interface. Les opérations Git seront ajoutées dans GIT-01B, puis l'interface et l'audit fonctionnel dans GIT-01C.

## Environnement autorisé

Le manifeste `src/Modules/Git/module.json` exige le noyau `>=1.26 <2` et déclare uniquement :

- `preproduction`
- `recette`
- `qualification`
- `developpement`

La production est volontairement absente. Le module ne lit pas le nom de l'environnement et ne contient pas de garde locale : le noyau applique ADR 0045 avant son activation.

## Configuration d'exploitation

L'administrateur système crée un fichier PHP **hors de la racine Web**, non modifiable par le compte PHP (pas d'écriture groupe/autres), puis définit la variable d'environnement serveur `BLOBORA_GIT_CONFIG` avec son chemin absolu.

Exemple :

```php
<?php
return [
    'git_binary' => '/usr/bin/git',
    'allowed_roots' => [
        '/srv/blobora/git',
    ],
    'repositories' => [
        'blobora-portal' => [
            'path' => '/srv/blobora/git/Blobora-Portal',
        ],
        'blobora-local-manager' => [
            'path' => '/srv/blobora/git/Blobora-Local-Manager',
        ],
    ],
    'execution' => [
        'timeout_seconds' => 10,
        'max_stdout_bytes' => 262144,
        'max_stderr_bytes' => 16384,
        'max_history_entries' => 100,
        'max_diff_files' => 100,
    ],
];
```

La configuration est une source de confiance administrée côté serveur. Aucun chemin, binaire, argument ou identifiant de remote n'est fourni par le navigateur.

## Validations déjà présentes

- Binaire Git absolu, présent et exécutable.
- Racines autorisées absolues, existantes et sans lien symbolique.
- Dépôts déclarés explicitement par identifiant logique ; chemins absolus, canoniques, existants et contenus dans une racine autorisée.
- Limites d'exécution entières et bornées.
- Résolution d'un dépôt uniquement depuis son identifiant logique.
- Revalidation du chemin au moment de son utilisation et refus des liens symboliques ou des répertoires qui ne contiennent pas un dossier `.git` standard.

Les chemins réels et détails de configuration ne doivent pas être renvoyés à l'interface.

## Tests

`tests/Unit/Modules/Git/ConfigurationGitTest.php` vérifie la configuration valide, l'identifiant inconnu, la sortie de racine, les liens symboliques, les dépôts non Git, le binaire non exécutable et les limites invalides.

Aucun processus Git n'est lancé par cette tranche de tests.
