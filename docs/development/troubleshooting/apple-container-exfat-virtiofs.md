# Retour d'expérience — Apple Container, exFAT, VirtioFS et cycle de vie réseau

Date : 9 décembre 2026. Statut : incident reproduit et contournements vérifiés sur une installation locale de développement ; corrections du fournisseur à réaliser. Rattaché à [CONTAINER-02 et ADR 0050](../../ENVIRONNEMENTS_CONTENEURS.md).

## Environnement et périmètre

- Mac mini M4 (Apple Silicon, 16 Go), Apple Container 1.7.1, Linux arm64.
- Répertoire de travail sur disque externe USB exFAT, partagé via VirtioFS ; comparaison avec un répertoire APFS local et des volumes natifs ext4.
- PHP 8.4.28, Apache 2.4.71 (Debian), MariaDB 10.11.20 ; Twig 3.31.1.
- Portail 1.27.0 durant la campagne ; commit exact et version de macOS non consignés ici.
- Instance de test distincte, sans données de production. Les journaux détaillés restent locaux (tests 001 à 021, le test 013 correspond à l'installation interactive). Aucun mot de passe, fichier de configuration, cookie, chemin personnel ou log brut ne doit être publié.

## Incident A — les métadonnées ne garantissent pas l'ouverture d'un fichier

Symptômes : Composer échoue en recopiant une archive temporaire dans vendor ; Twig échoue à écrire son fichier temporaire de compilation. PHP, exécuté en www-data (UID 33), crée un fichier avec tempnam ; file_exists, is_file et is_writable réussissent, mais fopen, file_put_contents et file_get_contents sur le fichier existant échouent avec ENOENT. rename peut réussir. Le même phénomène est reproduit par cat sous root : le fichier apparaît dans ls/stat mais ne peut pas être ouvert. Les observations de propriétaire via ls et stat ne sont pas toujours cohérentes. Le fichier et son contenu existent bien sur macOS.

Le problème touche aussi la racine du projet et var, pas uniquement Twig. Modifier le fichier depuis macOS a rétabli sa lecture dans un cas. Une création depuis macOS était lisible. Dans un conteneur neuf avec le même bind exFAT, la relecture immédiate d'un nouveau fichier a échoué, puis a réussi dans un autre conteneur ; une boucle d'essais espacés de 500 ms a réussi après environ une seconde dans un autre essai. Dans le conteneur initial, l'échec persistait bien plus longtemps.

| Support | Résultat observé |
| --- | --- |
| Bind exFAT via VirtioFS | Création possible ; réouverture parfois ENOENT |
| Bind APFS via VirtioFS | Écriture et relecture immédiate et dans un nouveau conteneur réussies lors du contrôle |
| /tmp Linux | Écriture/relecture réussies ; non persistant |
| Volume natif ext4 | Écriture, lecture, renommage, verrou, chmod et persistance réussis (005) |

Conclusion : anomalie d'accès/cohérence observée sur la combinaison testée. Elle n'établit pas à elle seule une cause interne précise ni une incompatibilité universelle exFAT. Ce n'est pas expliqué par les seules permissions PHP, Twig ou Composer. Ne pas traiter par chmod 777, délais fixes, désactivation du cache Twig ou répétition aveugle.

### Reproducteur minimal

Sur macOS, prendre une image PHP locale existante et deux **répertoires de test vides et dédiés**, l'un exFAT et l'autre APFS. Ne pas utiliser un répertoire de production. Pour chaque support, renseigner IMAGE et TEST_DIR ; lancer le même test deux fois avec un répertoire neuf pour éviter les fichiers déjà présents. Le premier conteneur crée un fichier ; le second relit le même fichier. Aucun volume de données ni conteneur existant n'est supprimé.

```sh
container run --rm --user 33:33 \
  --mount "type=bind,source=$TEST_DIR,target=/mnt/test" \
  --entrypoint php "$IMAGE" -r '
    $f = "/mnt/test/repro.txt";
    var_dump(file_put_contents($f, "blobora-repro"));
    clearstatcache(true, $f);
    var_dump(file_exists($f));
    var_dump(@file_get_contents($f));
    var_dump(error_get_last());
  '
container run --rm --user 33:33 \
  --mount "type=bind,source=$TEST_DIR,target=/mnt/test" \
  --entrypoint php "$IMAGE" -r '
    $f = "/mnt/test/repro.txt";
    var_dump(file_exists($f), @file_get_contents($f));
    var_dump(error_get_last());
  '
```

Comparer le contenu côté hôte et noter le type exact du système de fichiers, les versions, les codes retour et le délai éventuel. Le test doit interpréter le contenu réel, pas seulement la présence du fichier ; une réouverture en échec ne constitue pas un succès. Si un répertoire APFS dédié ne reproduit pas l'incident, cela renforce le diagnostic différentiel sans prouver sa cause.

## Incident B — isoler les écritures Linux

Les tests 001–004 ont identifié var/cache, var/logs, var/uploads, mais aussi les fichiers de configuration et secrets, verrou d'installation, progression, maintenance, mises à jour/secours, sauvegardes et traces de tests. Une correction limitée au cache Twig serait insuffisante. vendor est également écrit par Composer.

005 : le volume natif Linux ext4, utilisé par UID 33, réussit création temporaire, lecture immédiate, rename, LOCK_EX, chmod 0600, contrôle SHA et relecture depuis un autre conteneur.

006–008 : le montage de vendor a d'abord échoué (EEXIST). Le point de montage était un lien symbolique vers /tmp ; après arrêt de l'application, déplacement du lien de côté et création d'un vrai répertoire, les montages imbriqués ont fonctionné. Ne pas écraser automatiquement un lien ou des données existantes. Vérifier les types des points de montage avant création du conteneur.

Disposition effectivement essayée :

| Chemin conteneur | Support | Usage |
| --- | --- | --- |
| /var/www/blobora | Bind du code en lecture seule | Développement protégé |
| /var/www/blobora/var | Volume natif ext4 dédié à l'instance | Configuration et données applicatives, logs, caches |
| /var/www/blobora/vendor | Volume natif ext4 dédié à l'instance | Dépendances installées depuis composer.lock |
| /var/lib/mysql | Volume natif ext4 dédié à la base | Données MariaDB |

008 : Composer installe 86 dépendances ; autoload Twig et Kernel réussi (deux avertissements PSR-4 de fixtures Parrainage, distincts de l'incident). 009 : racine HTTP 302, /install HTTP 200. 010 : contrôles de capacité et environnement. 011–014 : réseau/base dédiés, PDO depuis www-data, base initialement vide, installation interactive, connexion administrateur et maintenance ; 31 tables, 22 migrations noyau et une migration module, cache Twig/PWA alimenté. 015 : après recréation de l'application, empreintes de configuration/verrou/autoload, données SQL et HTTP attendus restent stables. Aucun effacement de la base ni des volumes.

Le volume var masque le var du bind : assurer la protection HTTP équivalente à var/.htaccess, initialiser les répertoires et permissions attendus, et contrôler le document root. Ne jamais substituer un volume vide à une installation existante sans sauvegarde vérifiée et décision explicite. Le volume données native est à inclure dans les sauvegardes/restaurations ; vendor est reconstructible depuis le lock s'il ne contient pas de données spécifiques.

Le montage du code en lecture seule ne convient pas à l'essai des mises à jour qui remplacent noyau, modules ou vendor. Prévoir un profil d'installation jetable et **inscriptible**, distinct du développement protégé ; vérifier les opérations de remplacement, de secours (y compris avant autoload), les renommages entre systèmes de fichiers et la restauration. Le planificateur doit partager les volumes applicatifs si requis ; ce scénario reste à valider.

## Incident C — un conteneur running n'est pas un service disponible

016–018 : les données SQL restent présentes après arrêt/redémarrage de MariaDB, mais HTTP est indisponible et PDO retourne « No route to host ». Apache fonctionne. L'IP de la base a changé ; une connexion PDO à la nouvelle IP réussit, l'ancienne échoue. Les noms courts et noms de conteneur testés ne sont pas résolus.

019–020 : l'alias court db est refusé (alias FQDN attendu) ; l'alias FQDN et le suffixe de recherche sont acceptés par le CLI, mais les résolutions attendues échouent dans cet environnement, avant/après redémarrage. Ne pas généraliser à toutes les versions et configurations DNS.

021 : découverte de l'IP effective à partir de la sortie JSON de container ls --format json (identifiant exact de la base et réseau exact, extraction/validation de l'adresse CIDR), mise à jour du DSN et recréation de l'application avec les mêmes volumes. PDO, vérification des données SQL et HTTP 200 réussis au premier essai ; installation conservée.

## Exigences proposées pour CONTAINER-02 (non encore implémentées)

- Préflight passif : provider/version, système de fichiers, capacité, points de montage, réseau, ressources et volumes déjà présents. Sonde d'écriture optionnelle, dédiée, non destructive : UID applicatif, création, réouverture, lecture, renommage, verrouillage et contrôle de contenu.
- Préférer un stockage Linux natif pour les écritures de l'application et Composer sur la combinaison affectée. Utiliser des volumes nommés isolés par instance ; ne pas hardcoder un chemin hôte ni imposer exFAT/APFS à tous les utilisateurs. Prévoir migration/sauvegarde/rollback explicites et contrôler les protections HTTP.
- Le fournisseur Apple est responsable de la résolution d'adresse au démarrage et après changement de cycle de vie : JSON, identité/réseau exacts, adresse valide et connexion réelle. Distinguer une résolution DNS fonctionnelle d'un fallback IP. Recréer uniquement le service dépendant dont la configuration est devenue obsolète, jamais le volume ni la DB pour corriger le DSN. Respecter les autorisations et vérifier les volumes avant/après. Traiter aussi le DSN de test et le planificateur.
- Santé : contrôle SQL réel depuis l'application, réponse HTTP attendue selon l'état installé/non installé, et diagnostic lisible ; l'état running ne suffit pas. Refaire le scénario après changement d'IP et sans perte de données.
- Conserver docker/stack.json comme source de référence, générer Compose avec l'outil existant et utiliser le fournisseur plutôt que dupliquer les montages à différents endroits. Maintenir les comportements Docker et Apple distingués et testés.
- Journal de diagnostic par exécution, horodaté, codes retour, stdout/stderr, sans secrets ; séparer échec, non testé et réussite. Ne pas publier les journaux bruts.

## Validation restante avant clôture

- [ ] Automatiser les scénarios par le fournisseur Apple, avec tests unitaires des réponses JSON et tests d'intégration sur Mac.
- [ ] Vérifier sauvegarde/restauration, migration de var existant, droits, protection HTTP, absence d'écrasement et persistance sur plusieurs redémarrages.
- [ ] Tester planificateur, Mailpit, modules supplémentaires, mise à jour complète et secours dans un profil inscriptible.
- [ ] Vérifier Docker/Compose et compatibilité sur APFS/exFAT ; aucun résultat Docker de cette campagne.
- [ ] Documenter versions, commit exact et conditions de reproduction lors de la prochaine campagne.

Les contournements ont été validés manuellement ; ce rapport ne valide pas à lui seul l'ensemble de CONTAINER-02.
