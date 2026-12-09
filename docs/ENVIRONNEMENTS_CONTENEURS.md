# Environnements de conteneurs — définition unique et providers

**Statut :** CONTAINER-01 livré · CONTAINER-02 provider initial implémenté, validation matérielle restante · ADR 0050 · **Moteur de référence :** Docker Compose

## Objectif

Le dépôt Portal doit conserver une seule définition de ses services de développement tout en permettant plusieurs moteurs d'exécution. Docker Compose reste le parcours de référence. Apple Container est un provider facultatif pour macOS compatible.

Il ne faut pas maintenir un `docker-compose.yml` et un `apple-container.yml` décrivant chacun app, base, mail et planificateur : les deux descriptions finiraient par diverger.

## Stack actuelle à préserver

| Service | Fonction | État |
|---|---|---|
| `app` | PHP 8.4 + Apache, code Portal monté depuis le dépôt | Obligatoire |
| `db` | MariaDB 10.11, base Portal et base de test, volume de données | Obligatoire |
| `mail` | Mailpit, interface web sur le port 8025 | Obligatoire en développement |
| `planificateur` | Tâches Portal périodiques | Facultatif, profil `planificateur` |

Les Dockerfiles et configurations partagés restent dans `docker/` : image PHP-Apache, VirtualHost, PHP ini et initialisation SQL.

## Source de vérité commune — CONTAINER-01

La définition neutre est désormais implémentée dans [`docker/stack.json`](../docker/stack.json), décrite par [`schemas/container-stack.schema.json`](../schemas/container-stack.schema.json).

Elle représente les services, images/construction, ports, variables, dépendances, montages, profils facultatifs et contrôles de disponibilité. Elle ne contient pas de commandes d'installation ou de scripts arbitraires.

Le générateur [`tools/container_stack.py`](../tools/container_stack.py) utilise uniquement la bibliothèque standard de Python 3.11+ :

- `python3 tools/container_stack.py --write` régénère `docker-compose.yml` ;
- `python3 tools/container_stack.py --check` vérifie que le fichier versionné correspond exactement à la définition commune.

**Ne pas modifier manuellement `docker-compose.yml`** : toute évolution des services doit commencer dans `docker/stack.json`, puis régénérer le fichier Compose. Les commandes de développement restent inchangées : `docker compose up -d`, `docker compose exec app composer install`, etc.

La CI exécute le contrôle de synchronisation, les tests du modèle et `docker compose config --quiet`.

## Providers

- **Docker Compose** : provider de référence, généré depuis le modèle commun ; le parcours `docker compose up -d` reste supporté.
- **Apple Container** : provider natif facultatif implémenté dans `tools/apple_container_provider.py`. Il consomme le même `docker/stack.json` et orchestre les conteneurs via le CLI `container`, sans appeler `docker compose`.

Les sorties propres aux moteurs sont des artefacts/adaptateurs, jamais des sources de vérité éditées séparément.

## Contraintes Apple Container

Apple Container accepte les images OCI et les Dockerfiles. Le dépôt officiel indique un prérequis macOS 26 ou ultérieur sur Apple Silicon. Le provider applique ces contrôles avant toute opération.

Le provider initial est disponible dans `tools/apple_container_provider.py` :

```bash
# Préparer une fois le service Apple Container (étape système explicite)
container system start
container system status

# Vérifier les prérequis et afficher le plan sans démarrer la stack
python3 tools/apple_container_provider.py doctor
python3 tools/apple_container_provider.py plan --instance portail-test

# Démarrer / arrêter / inspecter l'instance
python3 tools/apple_container_provider.py start --instance portail-test
python3 tools/apple_container_provider.py status --instance portail-test
python3 tools/apple_container_provider.py stop --instance portail-test

# Personnaliser les ports si plusieurs instances tournent simultanément
python3 tools/apple_container_provider.py start --instance portail-recette --app-port 8081 --mail-port 8026
```

Le premier `container system start` est volontairement explicite : l'installation du noyau Apple peut nécessiter une interaction locale. Le provider ne tente pas de déclencher cette étape de façon non interactive.

Le provider :
- construit l'image PHP-Apache depuis le Dockerfile commun avec `container build` ;
- crée un réseau dédié par instance et des volumes nommés préfixés par l'identifiant d'instance ;
- démarre MariaDB avant l'application et attend son healthcheck ;
- récupère l'adresse IP de MariaDB depuis l'inventaire Apple Container et l'injecte dans les DSN de l'application ;
- vérifie ensuite une véritable connexion PDO depuis le conteneur applicatif et attend l'accessibilité des ports HTTP/Mailpit sur la boucle locale ;
- démarre Mailpit et le planificateur uniquement lorsque demandé ;
- arrête les conteneurs sans supprimer les volumes ni le réseau.

**Découverte réseau :** le provider ne dépend pas du DNS court `db`. La documentation Apple précise que la résolution de noms sur les réseaux personnalisés ne reproduit pas partout le comportement Compose attendu. L'adresse IP du conteneur MariaDB est donc découverte après son démarrage et utilisée directement. Si le CLI ne publie pas une adresse exploitable, le provider échoue explicitement.

**Limites de cette première livraison :** la gestion des conteneurs existants est volontairement conservatrice ; le provider sait démarrer, arrêter et inspecter, mais ne propose pas encore de suppression/recréation ni de sauvegarde/restauration. Les ports hôte doivent être uniques entre instances. Le support Apple Container ne sera déclaré pleinement validé qu'après un essai sur un Mac Apple Silicon sous macOS 26+ couvrant les quatre services, les ports, la persistance et les redémarrages.

Si un prérequis manque ou si une capacité attendue échoue, l'opération est refusée et Docker Compose est recommandé. Aucun basculement automatique du moteur.

## Persistance et instances

Chaque instance gérée par Local Manager possède son propre espace de données. Le provider mappe les volumes logiques de la définition commune vers des volumes nommés ou des répertoires persistants, selon les capacités du moteur.

- Les données SQL survivent à la suppression/recréation d'un conteneur.
- Les fichiers du portail ne sont pas confondus avec le code source monté en développement.
- Les opérations ordinaires ne suppriment jamais les données.
- La suppression définitive des données est une action distincte, confirmée explicitement.
- Une sauvegarde exploitable comprend au minimum base SQL et fichiers persistants.

Le moteur choisi est enregistré dans la configuration de l'instance. Une instance Docker reste Docker tant qu'une migration explicite et testée n'a pas été demandée.

## Découpage

### CONTAINER-01 — Source de vérité commune
- définir le format neutre et son schéma ;
- représenter exactement les quatre services actuels ;
- générer ou vérifier la configuration Docker Compose ;
- conserver les commandes et ports de développement existants ;
- ajouter des tests de validation et de non-régression ;
- documenter les exceptions spécifiques à chaque provider.

### CONTAINER-02 — Provider Apple Container
- détection des prérequis et capacités ;
- construction/réutilisation des images OCI ;
- réseau, DNS, ports, volumes et orchestration ;
- démarrage/arrêt/recréation sûrs ;
- tests sur Mac Apple Silicon et macOS supporté.

### CONTAINER-03 — Intégration Local Manager
- contrat provider commun ;
- sélection du moteur et diagnostic ;
- persistance du moteur par instance ;
- tests de sauvegarde/restauration et isolation de plusieurs instances.

## Critères d'acceptation avant d'annoncer le support Apple Container

- [ ] Une modification d'un service ne demande qu'une modification de la source commune.
- [ ] La sortie Docker Compose est reproductible et la CI détecte une dérive.
- [ ] Le parcours Docker existant reste fonctionnel.
- [ ] L'application joint MariaDB via l'adresse découverte par le provider et Mailpit est accessible depuis le port hôte publié.
- [ ] Les ports 8080 et 8025 sont accessibles depuis macOS.
- [ ] Les données SQL et fichiers persistent après arrêt et recréation des conteneurs.
- [ ] Le planificateur est facultatif et ne démarre pas par défaut.
- [ ] Les prérequis Apple Container non satisfaits conduisent à un refus explicite, jamais à une stack partielle.
- [ ] Aucun parcours ordinaire n'efface les volumes ou données.
- [ ] Le même jeu de scénarios de validation est exécuté sur les deux providers.

## Retour d'expérience matériel — 9 décembre 2026

La campagne locale Apple Container sur un Mac Apple Silicon a reproduit une anomalie d'ouverture de fichiers dans un bind exFAT/VirtioFS, un problème de point de montage symbolique et un changement d'adresse de MariaDB après redémarrage. Le [rapport de dépannage détaillé](development/troubleshooting/apple-container-exfat-virtiofs.md) consigne les reproducteurs, les résultats des tests 001–021, les contournements validés (volumes Linux natifs pour var/vendor, découverte de l'adresse de la base et recréation ciblée), ainsi que les critères de régression proposés.

Cette campagne fournit une validation matérielle partielle de CONTAINER-02, pas sa clôture : le fournisseur doit encore automatiser ces comportements, préserver les données, tester les profils de mise à jour et vérifier les services et moteurs restants. Ne pas confondre l'état running avec une disponibilité SQL/HTTP effective.

### Profil natif Apple (expérimental)

Pour une **nouvelle instance** sur une copie de travail dédiée, le fournisseur propose l'option `--native-storage` à plan et start. Elle conserve le bind du code en lecture seule et monte deux volumes natifs nommés par instance (app-var, app-vendor), partagés avec le planificateur. Le fournisseur initialise les répertoires applicatifs et installe les dépendances Composer depuis le lock avant de créer Apache. Les volumes ne sont pas supprimés à l'arrêt. Garder la même option lors des démarrages suivants.

L'option reste explicite : aucun changement de Compose ni du profil Apple historique. Les points de montage doivent être de vrais répertoires ; un var hôte contenant des données, un profil incompatible ou un volume attendu manquant entraîne un refus. Ne pas supprimer un conteneur ou des volumes pour contourner ce refus. Une migration avec sauvegarde et restauration vérifiées reste à développer. Ce profil protégé ne couvre pas les mises à jour du code. Les tests unitaires simulent le CLI ; valider sur macOS les montages, les droits, Composer, les redémarrages et le planificateur avant de considérer le profil stable.

### Réparation réseau explicite (expérimentale)

Sur le profil natif, après sauvegarde vérifiée de la base et des données applicatives par l'opérateur, `start --native-storage --repair-network` autorise le remplacement d'un dépendant dont le DSN a changé d'adresse. Sans cette option, le refus protecteur reste en vigueur. Le fournisseur vérifie les labels, le bind source en lecture seule, les deux volumes natifs et leur existence, le réseau, les ports et les paramètres d'environnement déclarés. Un changement autre que l'hôte SQL est refusé. Il arrête puis supprime uniquement le conteneur applicatif/planificateur concerné, sans force ni suppression de volume, et le recrée avec les paramètres de la stack. Référence CLI : [Apple Container command reference](https://github.com/apple/container/blob/main/docs/command-reference.md).

Cette opération ne sauvegarde pas elle-même les données et le contenu du système de fichiers éphémère du conteneur peut être perdu. Elle s'adresse uniquement aux conteneurs standard du profil natif, pas aux installations personnalisées. En cas d'échec de recréation, conserver les volumes, corriger la cause et relancer avec la même instance et les mêmes options ; aucune restauration automatique n'est encore implémentée. Le contrôle PDO et une réponse HTTP racine attendue complètent le contrôle TCP (sans suivre de redirection) ; cela ne remplace pas un test fonctionnel de connexion. Validation matérielle et contrôle des sauvegardes/restaurations restent requis.

### Diagnostic passif du stockage

La commande `storage --instance <identifiant>` du fournisseur retourne un objet JSON versionné (schema_version = 1), sans démarrer le moteur ni créer de conteneur, répertoire ou volume. Elle renseigne le système de fichiers du projet (diskutil, plist), l'espace disponible sur ce système de fichiers, les types des points de montage var/vendor, la présence de données hôte dans var et des trois volumes de l'instance. Une valeur null ou unknown signifie non vérifié, jamais compatible. L'indicateur exfat_virtiofs_risk signale le contexte du retour d'expérience, pas une preuve d'échec. La recommandation native_storage_candidate est réservée à un contexte exFAT sans données hôte détectées ni volumes existants ; elle ne constitue pas une autorisation de migration. write_probe reste not_run : la sonde active et la capacité du stockage natif ne sont pas encore mesurées.

Le Manager pourra consommer ce JSON sans réinterpréter les sorties Apple. Aucun chemin hôte, contenu de configuration ou secret n'est émis. Un diagnostic JSON valide n'est pas une preuve de disponibilité du service. La validation matérielle est encore requise.

### Sonde active du stockage hôte (expérimentale)

L'action explicite `storage-probe --instance <identifiant>` utilise l'image locale PHP de l'instance si elle est présente (aucun build demandé). Elle crée un répertoire temporaire dédié sous la racine du projet, lui donne les droits nécessaires à UID 33 uniquement pour ce test, le monte seul dans un conteneur jetable et contrôle création, écriture verrouillée, relecture immédiate, renommage et relecture après renommage. Nettoyage du répertoire au retour normal ou en cas d'erreur ; une interruption brutale peut laisser un répertoire préfixé .blobora-storage-probe-. Ne jamais appliquer ces permissions au projet ni à ses données. Aucun montage var/vendor/SQL. Un résultat négatif peut aussi refléter un problème de montage ou d'environnement, pas uniquement VirtioFS.

Le JSON v1 étend write_probe : not_run, passed, failed, unavailable. Code 0 seulement pour passed, 2 sinon. Le diagnostic passif reste inchangé. Le Manager doit accepter ces états avant import des rapports actifs. Cette sonde ne teste que le bind sur le système de fichiers du projet, pas les volumes natifs ni la persistance entre deux conteneurs. Validation réelle macOS requise. Référence CLI : [Apple Container](https://github.com/apple/container/blob/main/docs/command-reference.md).

### Sonde de persistance d'un volume natif (explicite)

`python3 tools/apple_container_provider.py native-volume-probe --instance portail-test`

Cette commande utilise exclusivement une image applicative locale déjà disponible et un volume jetable au nom aléatoire, identifié par un label propre à la sonde. Elle prépare un dossier en UID 33, écrit et renomme un fichier avec PHP dans un conteneur, puis le relit et le supprime dans un autre conteneur. Aucun volume SQL, var ou vendor existant n'est monté. Le nettoyage ne vise que le volume créé et dont le label est vérifié ; jamais de prune ni de suppression forcée.

Le JSON v1 ajoute `native_volume_probe` (passed, failed, unavailable) et `native_volume_cleanup` (not_needed, passed, failed). En cas de nettoyage non confirmé, `native_volume_residual` indique le nom à contrôler manuellement. Le code retour est 0 uniquement si la vérification et le nettoyage réussissent, sinon 2. Cette sonde ne migre pas une instance et ne garantit pas à elle seule une sauvegarde ou une restauration.

**Retour matériel (9 décembre 2026, CLI 1.7.1)** : l'inventaire des images locales expose le nom sous `configuration.name`. Les deux sondes acceptent désormais cette structure ainsi que les anciens champs `name` et `reference`. Une référence doit correspondre exactement à l'image attendue ; aucune image de remplacement n'est téléchargée. Le test 023 confirme la présence de l'image, pas encore la réussite des sondes.
