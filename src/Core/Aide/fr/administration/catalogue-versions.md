---
titre: Catalogue des versions : hébergement et signature
resume: Comment le serveur client apprend qu'une version existe, le rôle du serveur maître, de GitHub et du poste du mainteneur, la préparation du sous-domaine et la signature du catalogue.
ordre: 80
role_min: admin
routes: []
mots_cles: [catalogue, mise à jour, versions, serveur maître, serveur client, sous-domaine, virtualhost, apache, certbot, https, signature, clé, ed25519, github, CI]
voir_aussi: [core.administration.maintenance-demo, core.administration.parametres-modules]
---
::: astuce
**Qui est concerné ?** Cette page s'adresse au **mainteneur de Blobora**, et plus tard aux auteurs de modules qui publieront leur propre catalogue. **Si vous utilisez simplement Blobora, vous n'avez rien à installer** : votre portail lit le catalogue officiel tout seul.
:::

## À quoi sert le catalogue

Le catalogue est **un petit fichier**, `catalogue.json`. Il indique la dernière version du portail et de chaque module, la version du portail qu'elle demande, et un résumé des nouveautés.

Chaque Blobora installé le lit **une fois par jour**, par une tâche automatique, jamais pendant que quelqu'un travaille. Si une version plus récente existe, la page **Paramètres généraux → Modules** l'annonce. **Rien n'est installé automatiquement** : la mise à jour reste la décision de l'administrateur.

## Qui parle à qui

Quatre acteurs interviennent. Cette page les nomme toujours de la même façon :

| Acteur | Ce que c'est | Ce qu'il fait |
|---|---|---|
| **Poste du mainteneur** | votre ordinateur personnel | garde la **clé privée** et **signe** le catalogue ; envoie les fichiers signés au serveur maître et à GitHub |
| **GitHub** | le dépôt `Geekmagfr/Blobora-Portal` | sa **CI** construit les archives et `catalogue.json` à chaque version ; ses *Releases* gardent les archives signées et une **copie de secours** du catalogue |
| **Serveur maître** | `blobora.geekmag.fr`, sur votre VPS | sert le catalogue signé, en simples fichiers ; il ne contient **aucune clé privée** |
| **Serveur client** | chaque Blobora installé, par exemple le portail de Léognan | demande le catalogue chaque jour, **vérifie la signature**, puis affiche les mises à jour |

**CI** (*intégration continue*) : des robots de GitHub (*GitHub Actions*) qui exécutent automatiquement, sur les serveurs de GitHub, les commandes prévues dans le dépôt (fichier `.github/workflows/release.yml`). Ils se mettent en route quand vous publiez une version, c'est-à-dire quand vous poussez une étiquette `vX.Y.Z`.

![Schéma des flux. En haut, le poste du mainteneur et GitHub ; au milieu, le serveur maître ; en bas, le serveur client. Publication, par vous : 1, le poste envoie une requête HTTPS (port 443) à GitHub ; 2, GitHub répond avec catalogue.json, que le poste télécharge ; 3, le poste envoie (upload) catalogue.json et sa signature au serveur maître, en SFTP/SSH, port 22 ; 4, le poste envoie aussi les deux fichiers à GitHub, en HTTPS, port 443. Vérification, automatique : 5, le serveur client envoie une requête GET HTTPS, port 443, au serveur maître ; 6, le serveur maître répond, le serveur client télécharge le catalogue et sa signature ; 7, si le serveur maître ne répond pas, le serveur client envoie la même requête à GitHub, en secours ; 8, GitHub répond, le serveur client télécharge les fichiers. Une flèche pleine part de celui qui demande ; une flèche pointillée ramène la réponse.](images/catalogue-flux.webp)

| Étape | Qui demande | À qui | Protocole et port | Ce qui circule |
|---|---|---|---|---|
| **Publication** | *par vous, à chaque version et au moins une fois par mois* | | | |
| 1 | poste du mainteneur | GitHub | HTTPS, port 443 | une requête : « donne-moi les fichiers de la version » |
| 2 | GitHub répond | poste du mainteneur | HTTPS, port 443 | **téléchargement** (*download*) vers le poste des archives et de `catalogue.json` produits par la CI |
| 3 | poste du mainteneur | serveur maître | SFTP ou SSH (`scp`), port 22 | **envoi** (*upload*) de `catalogue.json` et `catalogue.json.sig` |
| 4 | poste du mainteneur | GitHub | HTTPS, port 443 | **envoi** (*upload*) dans la *Release* des archives signées, de `catalogue.json` et de `catalogue.json.sig` (copie de secours) |
| **Vérification** | *automatique, une fois par jour* | | | |
| 5 | serveur client | serveur maître | HTTPS, port 443 | une requête GET : « donne-moi `catalogue.json` et `catalogue.json.sig` » |
| 6 | le serveur maître répond | serveur client | HTTPS, port 443 | **téléchargement** (*download*) des deux fichiers par le serveur client |
| 7 | serveur client | GitHub | HTTPS, port 443 | la même requête, **seulement si le serveur maître ne répond pas** |
| 8 | GitHub répond | serveur client | HTTPS, port 443 | **téléchargement** (*download*) des deux fichiers par le serveur client |

À retenir :

- **C'est toujours le serveur client qui demande.** Le serveur maître ne contacte jamais les serveurs clients, et ne sait même pas combien il y en a. Côté serveur client, il n'y a **aucun port entrant à ouvrir** : il suffit que les connexions **sortantes** en HTTPS (port 443) soient permises, ce qui est le cas sur presque tous les hébergements.
- Côté serveur maître, il faut accepter les connexions **entrantes** sur le port **443** (HTTPS), le port **80** (redirection vers HTTPS et renouvellement du certificat) et, pour vous seulement, le port **22** (SSH).
- Le serveur client **ne fait confiance au fichier que si sa signature est valide**, d'où qu'il vienne : serveur maître ou GitHub. Un fichier modifié en route, ou sur l'un de ces serveurs, est rejeté.

## Pourquoi signer sur le poste, et pas sur le serveur maître ?

Il serait plus simple de tout faire sur le serveur maître. Mais il faudrait alors y laisser la **clé privée**, et c'est elle qui fait la sécurité de toutes les installations.

- Le serveur maître est **exposé sur Internet** jour et nuit. S'il était piraté avec la clé privée dessus, l'attaquant pourrait **signer un faux catalogue**, et tous les serveurs clients l'accepteraient. Ce faux catalogue annoncerait, par exemple, une version piégée.
- Sans la clé privée, un pirate qui prendrait le serveur maître ne pourrait que **servir de vieux fichiers ou des fichiers abîmés**. Les serveurs clients le détecteraient (signature invalide, catalogue expiré ou plus ancien que le dernier accepté) et le signaleraient dans Maintenance.
- Votre **poste** n'est allumé que lorsque vous l'utilisez, il n'héberge aucun site, et la clé y est **chiffrée par une phrase secrète** que vous seul connaissez.

Le **rôle du poste** est donc d'être le seul endroit où l'on **signe**. Tout le reste (produire le catalogue, le servir) peut se faire ailleurs, car rien n'y est secret : le contenu du catalogue est public, et seule la signature engage le projet.

## Comment le catalogue est produit

À chaque version publiée, la CI construit **une archive par composant** (ADR 0041) :

- `blobora-X.Y.Z.zip` : le portail (noyau) seul, sans aucun module ;
- `blobora-<module>-X.Y.Z.zip` : chaque extension officielle, dans son propre dossier.

Puis la commande `php bin/catalogue generer` lit le **code du dépôt** et ces archives, et en tire le catalogue. Elle ne consulte aucun serveur et ne demande aucune clé.

| Partie du catalogue | Où la commande prend l'information |
|---|---|
| **Portail (le noyau)**, entrée `core` | `version` : le champ `version` de `src/Core/noyau.json`. `nouveautes` : les trois premiers titres `###` de la section de cette version dans `CHANGELOG.md` (ou de la section « Non publié »). `php` : la version de PHP exigée par `composer.json`. |
| **Extensions officielles**, une entrée par module de `src/Modules/` | `version` et `noyau` (versions du portail compatibles) : le `module.json` du module. `nom` et `description` : ses traductions, en clair. `date` et `nouveautes` : la première entrée de son `versions.json`, si elle porte la même version. |
| **Archive de chaque composant** | `archive` : son adresse dans la *Release* GitHub. `sha256` et `taille` : son empreinte et sa taille, recalculées par `publier` après la signature. Une entrée sans empreinte est annoncée, mais ne pourra pas être installée depuis l'interface. |
| **Extensions tierces** (dossier `extensions/`) | **Jamais dans le catalogue officiel.** Chaque auteur publie son propre catalogue, à l'adresse indiquée dans le `module.json` de son module, signé avec **sa** clé. Le serveur client ne l'accepte que si vous avez approuvé cette clé dans **Auteurs de confiance**, et ce catalogue ne peut annoncer que ce module-là. |
| **En-tête** | `sequence` : la date et l'heure de production (par exemple `202612051000`). `publie_le` : maintenant. `expire_le` : 30 jours plus tard. |

Le catalogue ressemble à ceci :

```json
{
    "format": 1,
    "sequence": 202612051000,
    "publie_le": "2026-12-05T10:00:00Z",
    "expire_le": "2027-01-04T10:00:00Z",
    "composants": {
        "core": { "version": "1.18.0", "date": "2026-12-05", "nouveautes": "Modules autonomes ; …", "php": ">=8.2",
                  "archive": "https://github.com/…/v1.18.0/blobora-1.18.0.zip", "sha256": "9f86d0…", "taille": 16255852 },
        "stock": { "version": "1.10.0", "noyau": ">=1.18 <2", "date": "2026-12-05", "nouveautes": "…", "officiel": true,
                   "nom": "Stock", "description": "Vélos, accessoires et pièces…",
                   "archive": "https://github.com/…/v1.18.0/blobora-stock-1.10.0.zip", "sha256": "2c26b4…", "taille": 301822 }
    }
}
```

Le serveur client refuse un catalogue **expiré**, ou **plus ancien** (séquence plus petite) que le dernier qu'il a accepté. Ainsi, personne ne peut lui resservir un vieux catalogue signé pour lui cacher une mise à jour de sécurité. **Renouvelez donc le catalogue au moins une fois par mois** (`bin/catalogue renouveler`), même sans nouvelle version.

## Retirer une version

Une version vulnérable ou défectueuse peut être **retirée** : chaque composant du catalogue accepte un champ `versions_retirees`, la liste des versions retirées avec leur motif :

```json
"stock": {
    "version": "1.11.1",
    "versions_retirees": [{ "version": "1.11.0", "motif": "Faille corrigée en 1.11.1" }]
}
```

Une version retirée n'est jamais proposée à l'installation. Un portail qui l'a déjà l'affiche sur la carte du module, dans **Maintenance** et dans un « À faire » de l'administrateur, jusqu'à sa mise à jour. Aucun portail n'est rétrogradé.

## Modules non distribués et revue des modules d'autres auteurs

- Un module officiel dont le `module.json` porte `"distribue": false` (outil du mainteneur) n'a pas d'archive et n'est jamais inscrit au catalogue : il n'existe que dans une installation par Git.
- La **revue Blobora** contresigne un module d'un autre auteur avec une **clé de revue**, distincte de la clé du projet : `php bin/catalogue contresigner-module <dossier> --fichier <clé de revue>`. La signature de l'auteur est conservée. La clé publique de revue est livrée dans `noyau.json` (`cle_revue`). La clé du projet ne signe jamais un module d'un autre auteur.

## Les deux adresses lues par le serveur client

Le serveur client essaie ces adresses **dans l'ordre** (étapes 5 à 8 du schéma) :

| Ordre | Adresse | Rôle |
|---|---|---|
| 1 | `https://blobora.geekmag.fr/catalogue.json` | **Serveur maître**, votre VPS, en Europe. Les serveurs clients n'envoient leur adresse IP qu'au projet. |
| 2 | `https://github.com/Geekmagfr/Blobora-Portal/releases/latest/download/catalogue.json` | **Secours** sur GitHub. Sert si le serveur maître est éteint, en panne, ou si le nom de domaine a expiré. |

- Le serveur client ajoute `.sig` à l'adresse pour obtenir la signature.
- Si la première adresse ne répond pas dans les 10 secondes, il essaie la seconde. Si aucune ne répond, rien n'est bloqué : Maintenance indique que la vérification a échoué.
- Il passe par l'adresse de téléchargement direct de GitHub, **jamais par l'API** de GitHub, qui limite le nombre de requêtes par adresse IP. Sur un hébergement mutualisé, des centaines de sites partagent la même adresse : l'API les bloquerait.
- La liste des adresses est écrite dans `src/Core/noyau.json` (champ `catalogue`) : une mise à jour du portail peut la changer.

## Ce qui est déposé sur le serveur maître

Le dossier du sous-domaine, sur le serveur maître, ne contient que des **fichiers statiques** :

| Fichier | Contenu | D'où il vient |
|---|---|---|
| `catalogue.json` | le catalogue | produit par la CI, téléchargé sur votre poste, complété par `bin/catalogue publier`, puis envoyé ici (étape 3) |
| `catalogue.json.sig` | sa signature, une ligne en base64 | produite sur votre poste par `bin/catalogue publier` (ou `renouveler`), puis envoyée ici (étape 3) |
| `robots.txt` | demande aux moteurs de recherche de ne rien indexer | créé une fois, à la préparation |
| `.well-known/acme-challenge/` | dossier technique de Let's Encrypt | rempli et vidé par certbot, sur le serveur maître |

*CI : intégration continue, les robots de GitHub qui construisent les archives et `catalogue.json` à chaque version publiée (voir « Qui parle à qui »).*

Aucun PHP, aucune base de données, aucun secret. **La clé privée n'est jamais sur le serveur maître.**

Les **archives** (portail et modules) ne sont pas déposées sur le serveur maître : elles restent dans les *Releases* GitHub, et le catalogue donne leur adresse et leur empreinte.

## Préparer le serveur maître : le sous-domaine `blobora.geekmag.fr`

Cette préparation se fait **une seule fois**, sur le **serveur maître** (votre VPS), connecté en SSH. Les commandes visent Debian ou Ubuntu avec Apache 2.4.34 ou plus récent et certbot. Chaque bloc a un bouton **Copier**.

### 1. Nom de domaine

Chez le gestionnaire du domaine `geekmag.fr`, ajoutez un enregistrement **A** `blobora` vers l'adresse IPv4 du serveur maître, et un enregistrement **AAAA** s'il a une adresse IPv6. Vérifiez depuis le serveur maître (la propagation peut prendre de quelques minutes à quelques heures) :

```bash
dig +short blobora.geekmag.fr A
dig +short blobora.geekmag.fr AAAA
```

La réponse doit être l'adresse du serveur maître.

### 2. Dossier du catalogue

```bash
sudo mkdir -p /var/www/blobora-catalogue/.well-known/acme-challenge
printf 'User-agent: *\nDisallow: /\n' | sudo tee /var/www/blobora-catalogue/robots.txt
sudo chown -R "$USER":www-data /var/www/blobora-catalogue
sudo chmod -R u=rwX,g=rX,o= /var/www/blobora-catalogue
```

Le dossier appartient à votre compte SSH, pour que vous puissiez y envoyer les fichiers depuis votre poste (étape 3 du schéma). Apache, du groupe `www-data`, peut seulement les lire.

### 3. Hôte virtuel Apache (HTTP et HTTPS)

Créez le fichier `/etc/apache2/sites-available/blobora-catalogue.conf`, par exemple avec `sudo nano`, et collez-y ce contenu **tel quel** :

```apache
# Blobora — catalogue des versions (fichiers statiques signés).
# Fichier : /etc/apache2/sites-available/blobora-catalogue.conf
#
# Utilisable AVANT et APRÈS l'obtention du certificat : la redirection vers HTTPS
# et l'hôte HTTPS ne s'activent que lorsque le certificat existe (<IfFile>,
# Apache 2.4.34 ou plus récent). Aucune modification n'est nécessaire entre les deux.

Define CATALOGUE_NOM     blobora.geekmag.fr
Define CATALOGUE_DOSSIER /var/www/blobora-catalogue
Define CATALOGUE_CERT    /etc/letsencrypt/live/blobora.geekmag.fr

# ---------------------------------------------------------------- HTTP (port 80)
<VirtualHost *:80>
    ServerName ${CATALOGUE_NOM}
    DocumentRoot ${CATALOGUE_DOSSIER}

    <Directory ${CATALOGUE_DOSSIER}>
        Options -Indexes -FollowSymLinks
        AllowOverride None
        Require all granted
    </Directory>

    # Aucun fichier caché (.git, .env…), à l'exception du dossier de Let's Encrypt.
    <FilesMatch "^\.">
        Require all denied
    </FilesMatch>

    # Une fois le certificat obtenu : tout passe en HTTPS, sauf la validation Let's Encrypt.
    <IfFile "${CATALOGUE_CERT}/fullchain.pem">
        RewriteEngine On
        RewriteCond %{REQUEST_URI} !^/\.well-known/acme-challenge/
        RewriteRule ^ https://${CATALOGUE_NOM}%{REQUEST_URI} [R=301,L]
    </IfFile>

    ErrorLog ${APACHE_LOG_DIR}/blobora-catalogue-erreurs.log
    CustomLog ${APACHE_LOG_DIR}/blobora-catalogue-acces.log combined
</VirtualHost>

# --------------------------------------------------------------- HTTPS (port 443)
<IfFile "${CATALOGUE_CERT}/fullchain.pem">
<VirtualHost *:443>
    ServerName ${CATALOGUE_NOM}
    DocumentRoot ${CATALOGUE_DOSSIER}

    SSLEngine on
    SSLCertificateFile    ${CATALOGUE_CERT}/fullchain.pem
    SSLCertificateKeyFile ${CATALOGUE_CERT}/privkey.pem
    <IfFile "/etc/letsencrypt/options-ssl-apache.conf">
        Include /etc/letsencrypt/options-ssl-apache.conf
    </IfFile>

    <Directory ${CATALOGUE_DOSSIER}>
        Options -Indexes -FollowSymLinks
        AllowOverride None
        Require all granted
    </Directory>

    # Lecture seule : seules les requêtes GET et HEAD sont acceptées (403 sinon).
    <If "! %{REQUEST_METHOD} -in { 'GET', 'HEAD' }">
        Require all denied
    </If>

    <FilesMatch "^\.">
        Require all denied
    </FilesMatch>

    # Types et cache courts : une nouvelle version est vue en 5 minutes au plus.
    <Files "catalogue.json">
        ForceType "application/json; charset=utf-8"
        Header set Cache-Control "public, max-age=300"
    </Files>
    <Files "catalogue.json.sig">
        ForceType "text/plain; charset=utf-8"
        Header set Cache-Control "public, max-age=300"
    </Files>

    Header always set Strict-Transport-Security "max-age=31536000"
    Header always set X-Content-Type-Options "nosniff"
    Header always set Referrer-Policy "no-referrer"
    Header always set Content-Security-Policy "default-src 'none'; frame-ancestors 'none'"

    ErrorLog ${APACHE_LOG_DIR}/blobora-catalogue-erreurs.log
    CustomLog ${APACHE_LOG_DIR}/blobora-catalogue-acces.log combined
</VirtualHost>
</IfFile>
```

Pour un autre nom ou un autre dossier, ne changez que les trois lignes `Define` du haut.

### 4. Activer le site, tester, recharger

```bash
# Modules Apache nécessaires (sans effet s'ils sont déjà actifs)
sudo a2enmod ssl headers rewrite

# Activer l'hôte virtuel
sudo a2ensite blobora-catalogue

# Tester la configuration : la réponse doit être « Syntax OK »
sudo apache2ctl configtest

# Appliquer sans couper les autres sites du serveur
sudo systemctl reload apache2
```

::: attention
Si `a2enmod` vient d'activer un module (il l'écrit), remplacez la dernière commande par `sudo systemctl restart apache2`. Si `configtest` affiche une erreur, **ne rechargez pas** : corrigez d'abord la ligne indiquée, sinon Apache pourrait ne pas redémarrer et couper les autres sites (dont le portail et Paheko).
:::

### 5. Certificat HTTPS (Let's Encrypt)

```bash
sudo certbot certonly --webroot \
    -w /var/www/blobora-catalogue \
    -d blobora.geekmag.fr \
    --deploy-hook "systemctl reload apache2"
```

Le certificat obtenu, la partie HTTPS de l'hôte virtuel s'active au rechargement suivant. Vérifiez, puis rechargez :

```bash
sudo apache2ctl configtest && sudo systemctl reload apache2
```

Le renouvellement est automatique (minuteur de certbot), et `--deploy-hook` recharge Apache après chaque renouvellement. Pour vérifier qu'il fonctionnera :

```bash
sudo certbot renew --dry-run
```

### 6. Vérifier

```bash
# HTTP renvoie vers HTTPS : « 301 Moved Permanently »
curl -sI http://blobora.geekmag.fr/catalogue.json | head -n 1

# HTTPS répond (« 200 » une fois le catalogue déposé, « 404 » avant) avec le bon type
curl -sI https://blobora.geekmag.fr/catalogue.json | grep -iE '^(HTTP|content-type|cache-control)'

# Aucune liste de fichiers, aucune écriture possible : « 403 » attendu
curl -s -o /dev/null -w '%{http_code}\n' https://blobora.geekmag.fr/
curl -s -o /dev/null -w '%{http_code}\n' -X POST https://blobora.geekmag.fr/catalogue.json
```

## Les clés de signature

### À quoi elles servent

La signature prouve deux choses : **le fichier vient bien du projet**, et **il n'a pas été modifié en route**. HTTPS ne protège que le trajet ; la signature protège le contenu, quel que soit le serveur qui le sert (serveur maître ou GitHub).

Elle repose sur une **paire de clés Ed25519** :

| Clé | Rôle | Où elle vit |
|---|---|---|
| **Clé privée** | **signe** le catalogue | **sur le poste du mainteneur uniquement**, dans `~/.blobora/catalogue-cle-privee.json`, chiffrée par une phrase secrète, plus une sauvegarde hors ligne |
| **Clé publique** | **vérifie** la signature | sur **chaque serveur client** : elle est livrée dans `src/Core/noyau.json` (champ `cle_publique`) depuis la version 1.17 ; empreinte du projet depuis la version 1.35.0 : **FC75 E868 47DB 17B9 2187 20CE 1EB5 E3A3** (de 1.17 à 1.34.1 : 3791 2DB0 CF9B 8EBD 10D0 8707 5337 E79E, clé retirée) |

::: attention
La clé privée ne va **jamais** sur le serveur maître, ni dans GitHub (dépôt, secrets de GitHub Actions), ni dans un courriel ou une messagerie. Quiconque la possède, avec sa phrase secrète, peut annoncer une fausse version à tous les serveurs clients.
:::

### Générer la paire (une seule fois, c'est fait)

Sur votre **poste**, dans une copie du dépôt (PHP 8.2 ou plus récent, avec l'extension sodium, présente par défaut) :

```bash
php bin/catalogue cles
```

La commande demande deux fois une **phrase secrète** d'au moins 12 caractères. Elle écrit la clé privée chiffrée dans `~/.blobora/catalogue-cle-privee.json`, lisible par vous seul, et affiche la **clé publique** et son **empreinte**. La clé publique a ensuite été ajoutée à `noyau.json` : chaque serveur client la reçoit avec le portail.

Gardez une **sauvegarde hors ligne** du fichier de la clé privée (clé USB chiffrée, gestionnaire de mots de passe), et conservez la **phrase secrète séparément**.

### Publier une version, pas à pas

Toutes ces commandes se tapent **sur votre poste**, dans le dossier de votre copie du dépôt. Remplacez `v1.18.0` par l'étiquette publiée : `vX.Y.Z` pour une version du portail, `<module>-vX.Y.Z` (par exemple `stock-v1.10.0`) pour une version d'un module seul. Dans les deux cas, la CI reconstruit toutes les archives.

| Étape | Commande | Où ça se passe |
|---|---|---|
| A. Récupérer les fichiers de la CI | `gh release download` | poste ← GitHub (étapes 1 et 2) |
| B. Signer archives et catalogue | `bin/catalogue publier` | **sur le poste seulement** (clé privée) |
| C. Contrôler la signature | `bin/catalogue verifier` | sur le poste |
| D. Envoyer au serveur maître | `scp` | poste → serveur maître (étape 3) |
| E. Envoyer à GitHub | `gh release upload` | poste → GitHub (étape 4) |

```bash
# A. Télécharger les archives et le catalogue non signé produits par la CI
gh release download v1.18.0 --pattern 'blobora-*.zip' --pattern catalogue.json --dir publication --clobber

# B. Signer : demande la phrase secrète une seule fois. Ajoute dans chaque archive son
#    signature.json, reporte empreintes et tailles dans le catalogue, vérifie que chaque
#    module est compatible avec le portail publié, puis écrit catalogue.json.sig
php bin/catalogue publier publication

# C. Contrôler la signature avec la clé publique de noyau.json
php bin/catalogue verifier publication/catalogue.json

# D. Envoyer le catalogue et sa signature au serveur maître (SFTP/SSH, port 22)
scp publication/catalogue.json publication/catalogue.json.sig votre-compte@votre-vps:/var/www/blobora-catalogue/

# E. Remplacer, dans la version GitHub, les archives par les archives signées, et y ajouter catalogue et signature (HTTPS)
gh release upload v1.18.0 publication/blobora-*.zip publication/catalogue.json publication/catalogue.json.sig --clobber
```

- `publier` refuse de continuer si un module demande une autre version du portail que celle publiée : publiez d'abord une nouvelle version de ce module.
- `gh` est l'outil en ligne de commande de GitHub, à installer une fois sur votre poste et à connecter avec `gh auth login`. Vous pouvez aussi passer par la page de la version sur GitHub : **Edit**, puis glisser les fichiers.
- Ne modifiez plus ni les archives ni `catalogue.json` après `publier` : un seul octet changé rend l'empreinte ou la signature invalide.
- Les deux copies du catalogue, sur le serveur maître et sur GitHub, doivent être **identiques**. Envoyez toujours la paire `catalogue.json` et `catalogue.json.sig` ensemble.

### Renouveler le catalogue chaque mois

Sans nouvelle version, le catalogue expire au bout de 30 jours. Repoussez la date au moins une fois par mois, **sans rien changer d'autre** (archives et empreintes restent valables) :

```bash
# Récupérer le catalogue publié, le renouveler et le signer (phrase secrète demandée)
curl -sO https://blobora.geekmag.fr/catalogue.json
php bin/catalogue renouveler catalogue.json
php bin/catalogue verifier catalogue.json

# Envoyer au serveur maître et dans la dernière version GitHub
scp catalogue.json catalogue.json.sig votre-compte@votre-vps:/var/www/blobora-catalogue/
gh release upload v1.18.0 catalogue.json catalogue.json.sig --clobber
```

### Clé perdue ou volée

- **Fichier ou phrase secrète perdus** : vous ne pouvez plus signer. Créez une nouvelle paire (`php bin/catalogue cles --remplacer`) et publiez la nouvelle clé publique dans `noyau.json`, avec une nouvelle version du portail.
  - Les serveurs clients déjà installés ne connaissent que l'ancienne clé : ils refuseront le nouveau catalogue jusqu'à leur mise à jour par remplacement des fichiers.
  - Annoncez-le aux utilisateurs de Blobora.
  - C'est arrivé le 11 décembre 2026 (phrase secrète perdue) : un portail en version 1.34.1 ou antérieure ne reconnaît plus le catalogue officiel. Mettez-le à jour une fois par remplacement des fichiers (archive `blobora-1.35.0.zip` ou plus récente, ou `git pull` suivi de `./deploy.sh`) ; il retrouve ensuite les mises à jour automatiques.
- **Clé volée**, ou phrase secrète découverte : même démarche, **au plus vite**. La date d'expiration et le numéro de séquence limitent ce que l'on peut faire avec d'anciens catalogues. En revanche, un catalogue nouvellement signé avec la clé volée serait accepté jusqu'au changement de clé.

## Questions fréquentes

**Pourquoi pas GitHub seul ?** Le projet dépendrait d'un seul fournisseur, et chaque serveur client enverrait chaque jour son adresse IP hors de l'Union européenne.

**Pourquoi pas le serveur maître seul ?** Si le serveur maître ou son nom de domaine tombe, plus aucun serveur client ne verrait les mises à jour, y compris les correctifs de sécurité.

**Le serveur maître est éteint : que se passe-t-il ?** Les serveurs clients lisent la copie de secours sur GitHub (étapes 7 et 8). Rien d'autre ne change.

**Pourquoi ne pas faire tourner la CI sur le serveur maître ?** Ce n'est pas utile : construire les archives et le catalogue ne demande aucun secret, et GitHub le fait déjà à chaque version. Le serveur maître reste ainsi un simple serveur de fichiers, le plus difficile possible à attaquer.

**Faut-il ouvrir un port sur le serveur client ?** Non. Le serveur client ne fait que des requêtes **sortantes** en HTTPS (port 443) : personne ne vient le contacter.

**Comment forcer une vérification sur un serveur client ?** Dans **Maintenance**, bouton **Lancer toutes les tâches maintenant**, ou en ligne de commande : `php bin/console taches --toutes --verbeux`.

**Un serveur client peut-il refuser la vérification ?** Oui. Dans son `var/config.php`, ajoutez `'mises_a_jour' => ['verifier' => false]` (ou la variable d'environnement `PORTAIL_MISES_A_JOUR_VERIFIER=false`) : plus aucune requête ne part vers le catalogue, et les nouvelles versions ne sont plus annoncées. L'onglet **Mises à jour** le rappelle.

**Où voir le résultat ?** Sur le serveur client, dans **Paramètres généraux → Modules** : la carte du portail dit quand les versions ont été vérifiées, les cartes portent un badge **Mise à jour disponible**, et l'onglet **Mises à jour** les réunit. Une vérification impossible (serveur maître et GitHub injoignables, signature invalide, catalogue expiré) est aussi signalée dans **Maintenance**.
