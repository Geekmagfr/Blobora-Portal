---
titre: Clés et accès de publication
resume: Serveur du catalogue, dépôt GitHub, et ce que le portail garde de vos clés et accès.
ordre: 30
role_min: admin
routes: [catalogue_blobora.reglages]
mots_cles: [clé, phrase secrète, mémoriser, ssh, sftp, jeton, github, empreinte, sauvegarde, oublier, générer, keepass, tester la connexion, authorized_keys]
---
Les Paramètres de la Gestion du catalogue disent où publier, et ce que le portail garde de vos secrets. Chaque modification demande votre mot de passe et est notée dans le journal, sans le secret.

## Serveur du catalogue et dépôt

- **Serveur, port, compte et dossier** du serveur du catalogue (`blobora.geekmag.fr`, dossier `/var/www/blobora-catalogue`).
- **Clé publique du serveur** : sur votre poste, `ssh-keyscan -t ed25519 blobora.geekmag.fr`, puis collez la ligne. Comparez l'empreinte affichée avec `ssh-keygen -lf /etc/ssh/ssh_host_ed25519_key.pub` sur le serveur. Une autre clé à la connexion arrête la publication.
- **Dépôt GitHub** : `Geekmagfr/Blobora-Portal`.

## Clé SSH du serveur du catalogue

1. **Générer une clé SSH dédiée** (mot de passe demandé) : le portail crée une clé Ed25519 sans phrase et la garde. Générer vaut accord pour la garder : elle sert ensuite à chaque publication, et au renouvellement automatique.
2. Copiez la **ligne affichée** dans le fichier `authorized_keys` du compte du serveur (de préférence un compte réservé, voir plus bas). Elle commence par `restrict` : la clé ne peut ni ouvrir de terminal, ni rediriger quoi que ce soit, seulement déposer des fichiers.
3. **Téléchargez la clé privée** : elle n'est proposée **qu'une fois**. Rangez-la dans un coffre-fort de mots de passe (KeePass, KeePassXC) : une entrée « Blobora — serveur du catalogue », le fichier en pièce jointe. Supprimez ensuite le fichier de vos téléchargements.
4. **Tester la connexion** : le portail se connecte, vérifie la clé du serveur et liste le dossier du catalogue, sans rien écrire.

### Un compte réservé sur le serveur (conseillé)

Plutôt que le compte `root` ou votre propre compte, créez sur le serveur un compte qui ne sert qu'à déposer le catalogue : connexion SFTP seulement, enfermé dans son dossier, sans mot de passe. Si la clé fuyait, elle ne permettrait que de remplacer les fichiers du catalogue, qui restent protégés par leur signature.

Exemple pour un serveur Debian, en `root` :

```
useradd --system --no-create-home --home-dir / --shell /usr/sbin/nologin --gid www-data blobora-catalogue
install -d -o root -g root -m 755 /srv/sftp/blobora-catalogue/catalogue
echo "/var/www/blobora-catalogue /srv/sftp/blobora-catalogue/catalogue none bind 0 0" >> /etc/fstab
mount /srv/sftp/blobora-catalogue/catalogue
chown blobora-catalogue:www-data /var/www/blobora-catalogue && chmod 2750 /var/www/blobora-catalogue
install -d -m 755 /etc/ssh/authorized_keys
```

Puis, dans `/etc/ssh/sshd_config.d/blobora-catalogue.conf` :

```
Match User blobora-catalogue
    ChrootDirectory /srv/sftp/blobora-catalogue
    ForceCommand internal-sftp -u 0027 -d /catalogue
    AuthorizedKeysFile /etc/ssh/authorized_keys/%u
    PasswordAuthentication no
    AllowTcpForwarding no
    PermitTTY no
Match all
```

La dernière ligne, `Match all`, referme le bloc : Debian lit ce dossier au début de `sshd_config`, et sans elle, une version ancienne d'OpenSSH appliquerait la suite du fichier principal à ce seul compte. Vérifiez avec `sshd -t`, puis avec `sshd -T -C user=root,host=x,addr=127.0.0.1 | grep -i forcecommand`, qui doit répondre `forcecommand none` : vos autres comptes ne sont pas touchés. Rechargez ensuite SSH, et placez la ligne affichée par le portail dans `/etc/ssh/authorized_keys/blobora-catalogue`. Dans les Paramètres, indiquez alors l'utilisateur `blobora-catalogue` et le dossier `/catalogue`. Le dossier servi par le serveur Web ne change pas.

Une clé SSH perdue n'est pas grave : générez-en une nouvelle, mettez la nouvelle ligne sur le serveur et retirez l'ancienne (repérable à sa date, à la fin de la ligne).

Vous pouvez aussi coller une clé que vous avez créée vous-même (formulaire **Clés et accès**).

## Ce qui est gardé

Tout est rangé dans les fichiers du portail (`var/cles/catalogue_blobora/`), lisibles par le seul serveur web, **jamais dans la base de données**, jamais dans les sauvegardes de mise à jour.

| Élément | Gardé une fois importé | Gardé seulement si vous cochez « Mémoriser » |
|---|---|---|
| Clé du projet, clé de revue | le fichier chiffré | sa phrase secrète |
| Accès SFTP | une clé SSH protégée par une phrase | sa phrase ; une clé **sans** phrase |
| Accès GitHub | — | le jeton |

- Une clé de signature doit être **celle que livre le portail** (`noyau.json`) : une autre est refusée.
- Une phrase mémorisée ne sert **automatiquement qu'au renouvellement**. Publier une version demande toujours votre mot de passe.
- **Oublier** efface le secret et la clé. **Télécharger le fichier chiffré** vous en donne une copie pour une sauvegarde hors ligne.

::: astuce
Sauvegardez les **clés de signature** dans un coffre-fort de mots de passe comme KeePass ou KeePassXC : une entrée par clé, le fichier chiffré en pièce jointe, sa phrase secrète dans le champ mot de passe. Contrairement à la clé SSH, une clé de signature perdue ne se remplace pas : sa clé publique est livrée dans le portail.
:::

::: attention
Toute personne qui peut lire les fichiers de ce portail pourra signer et publier à votre place avec ce que vous mémorisez. Ne mémorisez que sur votre propre poste.
:::

## Créer les accès

- **Clé SSH dédiée** : le plus simple est de la générer ici (voir plus haut). Pour une clé créée sur votre poste : `ssh-keygen -t ed25519 -f ~/.ssh/blobora-catalogue -C "Gestion du catalogue"`, puis collez la clé privée dans **Clés et accès** et ajoutez la clé publique sur le serveur.
- **Jeton GitHub** : jeton à grain fin limité au dépôt `Blobora-Portal`, droit « Contents » en écriture, avec une date d'expiration.
- **Clés de signature** : elles se créent sur votre poste avec `php bin/catalogue cles` ; leur clé publique est livrée dans `noyau.json`.
