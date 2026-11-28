---
titre: Catalogue des versions : hébergement et signature
resume: Héberger le catalogue qui annonce les nouvelles versions (serveur du projet, GitHub en secours), créer le sous-domaine et signer le fichier.
ordre: 80
role_min: admin
routes: []
mots_cles: [catalogue, mise à jour, versions, sous-domaine, virtualhost, apache, certbot, https, signature, clé, ed25519, github]
voir_aussi: [core.administration.maintenance-demo, core.administration.parametres-modules]
---
::: astuce
**Qui est concerné ?** Cette page s'adresse au **mainteneur du portail**, et plus tard aux auteurs de modules qui publieront leur propre catalogue. **Si vous utilisez simplement Blobora, vous n'avez rien à installer** : votre portail lit le catalogue officiel tout seul.
:::

## À quoi sert le catalogue

Le catalogue est **un petit fichier**, `catalogue.json`. Il indique la dernière version du portail et de chaque module, avec la version du portail qu'elle demande et un résumé des nouveautés.

Chaque portail installé le lit **une fois par jour**, par une tâche automatique, jamais pendant que vous travaillez. Si une version plus récente existe, la page **Paramètres généraux → Modules** l'annonce. **Rien n'est installé automatiquement** : la mise à jour reste votre décision.

## Deux hébergements : le serveur du projet d'abord, GitHub en secours

Le même fichier, signé, est publié à deux adresses. Le portail les essaie **dans l'ordre** :

| Ordre | Adresse | Rôle |
|---|---|---|
| 1 | `https://blobora.geekmag.fr/catalogue.json` | **Adresse principale**, sur le serveur (VPS) du mainteneur, en Europe. Les portails n'envoient leur adresse IP qu'au projet. |
| 2 | `https://github.com/Geekmagfr/blobora/releases/latest/download/catalogue.json` | **Secours**, joint à chaque version publiée sur GitHub. Sert si le serveur du projet est éteint, en panne ou si le nom de domaine a expiré. |

- Si la première adresse ne répond pas dans les 10 secondes, le portail essaie la seconde. Si aucune ne répond, rien n'est bloqué : la page Maintenance indique simplement que la vérification a échoué.
- Les deux adresses sont **également sûres**. Le portail ne fait confiance au fichier que si sa **signature** est valide, quel que soit l'endroit d'où il vient. Un fichier modifié par un tiers, même sur GitHub, est rejeté.
- Le portail passe par l'adresse de téléchargement direct de GitHub, **jamais par l'API** de GitHub. L'API limite le nombre de requêtes par adresse IP, ce qui bloquerait les portails d'un hébergement mutualisé, où des centaines de sites partagent la même adresse.
- La liste des adresses est écrite dans `src/Core/noyau.json` (champ `catalogue`). Une mise à jour du portail peut la changer.

## Ce qui est déposé sur le serveur

Le dossier du sous-domaine ne contient que des **fichiers statiques** :

| Fichier | Contenu |
|---|---|
| `catalogue.json` | le catalogue (produit par la CI à chaque version, puis signé sur votre poste) |
| `catalogue.json.sig` | sa signature, une ligne en base64 |
| `robots.txt` | demande aux moteurs de recherche de ne rien indexer |
| `.well-known/acme-challenge/` | dossier technique de Let's Encrypt, rempli et vidé par certbot |

Aucun PHP, aucune base de données, aucun secret. **La clé privée n'y est jamais.**

Le catalogue ressemble à ceci. Le numéro de **séquence** (date et heure de publication) ne fait qu'augmenter : un portail refuse un catalogue plus ancien que le dernier accepté.

```json
{
    "format": 1,
    "sequence": 202612051000,
    "publie_le": "2026-12-05T10:00:00Z",
    "expire_le": "2027-01-04T10:00:00Z",
    "composants": {
        "core": { "version": "1.17.0", "date": "2026-12-05", "nouveautes": "Vérification des versions disponibles." },
        "stock": { "version": "1.10.0", "noyau": ">=1.17 <2", "date": "2026-12-05", "nouveautes": "…" }
    }
}
```

`sequence` augmente à chaque publication, et `expire_le` tombe 30 jours plus tard. Un portail refuse un catalogue expiré, ou plus ancien que le dernier qu'il a accepté. Ainsi, personne ne peut lui resservir un vieux catalogue signé pour lui cacher une mise à jour de sécurité. **Republiez donc le catalogue au moins une fois par mois**, même sans nouvelle version.

## Créer le sous-domaine `blobora.geekmag.fr`

Les commandes ci-dessous visent un serveur Debian ou Ubuntu avec Apache 2.4.34 ou plus récent et certbot. Chaque bloc a un bouton **Copier**.

### 1. Nom de domaine

Chez le gestionnaire du domaine `geekmag.fr`, ajoutez un enregistrement **A** `blobora` vers l'adresse IPv4 du serveur, et un enregistrement **AAAA** si le serveur a une adresse IPv6. Vérifiez depuis le serveur (la propagation peut prendre de quelques minutes à quelques heures) :

```bash
dig +short blobora.geekmag.fr A
dig +short blobora.geekmag.fr AAAA
```

La réponse doit être l'adresse du serveur.

### 2. Dossier du catalogue

```bash
sudo mkdir -p /var/www/blobora-catalogue/.well-known/acme-challenge
printf 'User-agent: *\nDisallow: /\n' | sudo tee /var/www/blobora-catalogue/robots.txt
sudo chown -R "$USER":www-data /var/www/blobora-catalogue
sudo chmod -R u=rwX,g=rX,o= /var/www/blobora-catalogue
```

Le dossier appartient à votre compte, pour que vous puissiez y déposer les fichiers. Apache, du groupe `www-data`, peut seulement les lire.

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

La signature prouve deux choses : **le fichier vient bien du projet**, et **il n'a pas été modifié en route**. HTTPS ne protège que le trajet ; la signature protège le contenu, quel que soit le serveur qui le sert (le vôtre ou GitHub).

Elle repose sur une **paire de clés Ed25519** :

| Clé | Rôle | Où elle vit |
|---|---|---|
| **Clé privée** | signe le catalogue | **sur votre poste uniquement**, dans `~/.blobora/catalogue-cle-privee.json`, chiffrée par une phrase secrète, plus une sauvegarde hors ligne |
| **Clé publique** | vérifie la signature | dans `src/Core/noyau.json` (champ `cle_publique`), livrée avec chaque portail depuis la version 1.17 ; empreinte du projet : **3791 2DB0 CF9B 8EBD 10D0 8707 5337 E79E** |

::: attention
La clé privée ne va **jamais** sur le serveur du catalogue, ni dans GitHub (dépôt, secrets de GitHub Actions), ni dans un courriel ou une messagerie. Quiconque la possède, avec sa phrase secrète, peut annoncer une fausse version à tous les portails.
:::

### Générer la paire (une seule fois)

Sur **votre poste**, dans une copie du dépôt (PHP 8.2 ou plus récent, extension sodium, présente par défaut) :

```bash
php bin/catalogue cles
```

La commande demande deux fois une **phrase secrète** d'au moins 12 caractères. Une phrase de plusieurs mots est la plus sûre et la plus facile à retenir. Elle écrit ensuite la clé privée chiffrée dans `~/.blobora/catalogue-cle-privee.json`, accessible à vous seul, et affiche la **clé publique** et son **empreinte**.

### Placer chaque clé

1. **Clé publique** : copiez-la dans `src/Core/noyau.json`, champ `"cle_publique"`, dans une pull request. Les portails la recevront avec la mise à jour suivante. Notez son empreinte (`php bin/catalogue empreinte`) : elle permet de vérifier d'un coup d'œil qu'il s'agit de la bonne clé.
2. **Clé privée** : gardez le fichier sur votre poste, et faites-en **une sauvegarde hors ligne**, par exemple sur une clé USB chiffrée ou dans un gestionnaire de mots de passe. Conservez la **phrase secrète séparément** du fichier.
3. **Serveur du catalogue** : rien d'autre que les fichiers signés.

### Signer et publier une version

À chaque version, et au moins une fois par mois pour renouveler la date d'expiration :

```bash
# 0. Produire le catalogue : joint à chaque version GitHub par la CI, ou généré
#    sur votre poste (chaque mois, pour renouveler la date d'expiration)
php bin/catalogue generer --sortie catalogue.json

# 1. Le signer (écrit catalogue.json.sig)
php bin/catalogue signer catalogue.json

# 2. Vérifier avec la clé publique de noyau.json
php bin/catalogue verifier catalogue.json

# 3. Déposer les deux fichiers sur le serveur du catalogue
scp catalogue.json catalogue.json.sig votre-compte@votre-serveur:/var/www/blobora-catalogue/

# 4. Les joindre à la version GitHub (secours) — remplacez v1.17.0 par la version publiée
gh release upload v1.17.0 catalogue.json catalogue.json.sig --clobber
```

Ne modifiez plus `catalogue.json` après l'avoir signé : un seul octet changé (même une espace ou un retour à la ligne) rend la signature invalide.

### Clé perdue ou volée

- **Fichier ou phrase secrète perdus** : vous ne pouvez plus signer. Créez une nouvelle paire (`php bin/catalogue cles --remplacer`) et publiez la nouvelle clé publique dans `noyau.json`, avec une nouvelle version du portail.
  - Les portails déjà installés ne connaissent que l'ancienne clé : ils refuseront le nouveau catalogue jusqu'à ce qu'ils soient mis à jour par remplacement des fichiers.
  - Annoncez-le aux utilisateurs de Blobora.
- **Clé volée**, ou phrase secrète découverte : même démarche, **au plus vite**. La date d'expiration et le numéro de séquence limitent ce que l'on peut faire avec d'anciens catalogues. En revanche, un catalogue nouvellement signé avec la clé volée serait accepté jusqu'au changement de clé.

## Questions fréquentes

**Pourquoi pas GitHub seul ?** Le projet dépendrait d'un seul fournisseur, et chaque portail enverrait chaque jour son adresse IP hors de l'Union européenne.

**Pourquoi pas le serveur du projet seul ?** Si le serveur ou le nom de domaine tombe, plus aucun portail ne verrait les mises à jour, y compris les correctifs de sécurité.

**Le serveur du catalogue est éteint : que se passe-t-il ?** Les portails lisent le catalogue de secours sur GitHub. Rien d'autre ne change.

**Un portail peut-il refuser la vérification ?** Oui. Dans `var/config.php`, ajoutez `'mises_a_jour' => ['verifier' => false]` (ou la variable d'environnement `PORTAIL_MISES_A_JOUR_VERIFIER=false`) : plus aucune requête ne part vers le catalogue, et les nouvelles versions ne sont plus annoncées. L'onglet **Mises à jour** le rappelle.

**Où voir le résultat ?** Dans **Paramètres généraux → Modules** : la carte du portail dit quand les versions ont été vérifiées, les cartes portent un badge **Mise à jour disponible**, et l'onglet **Mises à jour** les réunit. Une vérification impossible (serveur injoignable, signature invalide, catalogue expiré) est aussi signalée dans **Maintenance**.
