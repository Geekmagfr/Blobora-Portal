# GIT-01A — Socle sécurisé du module Gestion Git

## État

GIT-01A a posé le socle (configuration, résolution des dépôts). GIT-01B ajoute l'exécuteur Git sans shell et les opérations de lecture (service `ConsultationGit`, détail dans `modules/git/SPECIFICATION.md` §8). Aucune page n'est encore exposée : l'interface, la vérification des permissions, le journal et les verrous arrivent avec GIT-01C.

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
            // Seulement si le compte PHP n'est pas propriétaire du dépôt (sinon Git le refuse).
            'accept_foreign_owner' => true,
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

Git 2.32 ou plus récent est requis. Quand le compte qui exécute PHP n'est pas propriétaire d'un dépôt, Git le refuse par défaut (« dubious ownership »), parce que la configuration d'un tel dépôt pourrait lancer des programmes. Préférez donner le dépôt au compte PHP ; à défaut, `accept_foreign_owner => true` lève ce refus pour ce dépôt seulement. Le module neutralise de toute façon pager, hooks, fsmonitor, diff externe et filtres de conversion de texte.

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

`tests/Unit/Modules/Git/` couvre aussi l'analyse des sorties Git, la validation des requêtes et les bornes de l'exécuteur (délai, plafond de sortie, entrée fermée, arguments sans shell, environnement sans héritage). `tests/Integration/Git/ConsultationGitTest.php` exécute les cinq opérations sur de vrais dépôts temporaires, dont un dépôt piégé (fsmonitor, pager, diff externe, hook) : aucun programme ne doit être lancé.
