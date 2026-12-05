---
titre: Clés et accès de publication
resume: Serveur du catalogue, dépôt GitHub, et ce que le portail garde de vos clés et accès.
ordre: 30
role_min: admin
routes: [catalogue_blobora.reglages]
mots_cles: [clé, phrase secrète, mémoriser, ssh, sftp, jeton, github, empreinte, sauvegarde, oublier]
---
Les Paramètres de la Gestion du catalogue disent où publier, et ce que le portail garde de vos secrets. Chaque modification demande votre mot de passe et est notée dans le journal, sans le secret.

## Serveur du catalogue et dépôt

- **Serveur, port, compte et dossier** du serveur du catalogue (`blobora.geekmag.fr`, dossier `/var/www/blobora-catalogue`).
- **Clé publique du serveur** : sur votre poste, `ssh-keyscan -t ed25519 blobora.geekmag.fr`, puis collez la ligne. Comparez l'empreinte affichée avec `ssh-keygen -lf /etc/ssh/ssh_host_ed25519_key.pub` sur le serveur. Une autre clé à la connexion arrête la publication.
- **Dépôt GitHub** : `Geekmagfr/Blobora-Portal`.

## Ce qui est gardé

Tout est rangé dans les fichiers du portail (`var/cles/catalogue_blobora/`), lisibles par le seul serveur web, **jamais dans la base de données**, jamais dans les sauvegardes de mise à jour.

| Élément | Gardé une fois importé | Gardé seulement si vous cochez « Mémoriser » |
|---|---|---|
| Clé du projet, clé de revue | le fichier chiffré | sa phrase secrète |
| Accès SFTP | une clé SSH protégée par une phrase | sa phrase ; une clé **sans** phrase |
| Accès GitHub | — | le jeton |

- Une clé de signature doit être **celle que livre le portail** (`noyau.json`) : une autre est refusée.
- Une phrase mémorisée ne sert **automatiquement qu'au renouvellement**. Publier une version demande toujours votre mot de passe.
- **Oublier** efface le secret et la clé. **Télécharger le fichier chiffré** vous en donne une copie pour une sauvegarde hors ligne (clé USB chiffrée, gestionnaire de mots de passe), à garder séparée de sa phrase.

::: attention
Toute personne qui peut lire les fichiers de ce portail pourra signer et publier à votre place avec ce que vous mémorisez. Ne mémorisez que sur votre propre poste.
:::

## Créer les accès

- **Clé SSH dédiée** : `ssh-keygen -t ed25519 -f ~/.ssh/blobora-catalogue -C "Gestion du catalogue"`, puis ajoutez la clé publique dans `~/.ssh/authorized_keys` du compte du serveur, idéalement limité au dossier du catalogue.
- **Jeton GitHub** : jeton à grain fin limité au dépôt `Blobora-Portal`, droit « Contents » en écriture, avec une date d'expiration.
- **Clés de signature** : elles se créent sur votre poste avec `php bin/catalogue cles` ; leur clé publique est livrée dans `noyau.json`.
