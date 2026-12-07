# Environnements de conteneurs — définition unique et providers

**Statut :** cadrage accepté · ADR 0050 · **Moteur de référence :** Docker Compose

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

## Architecture cible

La source de vérité sera une définition neutre de stack, versionnée et validée par schéma. Elle contiendra les paramètres fonctionnels des services, sans syntaxe spécifique à un moteur.

Deux providers la consommeront :

- **Docker Compose** : rendu déterministe du modèle commun vers la configuration Compose ; le parcours `docker compose up -d` reste supporté.
- **Apple Container** : orchestration native des mêmes images/configurations via le CLI `container`, avec création du réseau, préparation des volumes, démarrage ordonné et contrôles de disponibilité.

Les sorties propres aux moteurs sont générées ou pilotées par les providers. Elles ne sont jamais des sources de vérité éditées séparément. La CI doit détecter toute sortie générée obsolète.

## Contraintes Apple Container

Apple Container accepte les images OCI et les Dockerfiles, mais ne propose pas de commande équivalente à `docker compose`. L'adaptateur devra donc assurer explicitement :

- démarrage du service de conteneurs et vérification de la version/macOS/architecture ;
- construction ou récupération de l'image applicative depuis le Dockerfile commun ;
- réseau inter-services et résolution des noms de services ;
- publication des ports hôte ;
- montage du code source et des données persistantes ;
- ordre de démarrage de MariaDB puis de l'application ;
- attente effective de disponibilité de MariaDB avant les migrations ;
- démarrage du planificateur seulement s'il est demandé ;
- arrêt, suppression/recréation des conteneurs sans suppression des données.

Les mécanismes de DNS Apple Container dépendent de sa configuration et de la version du système. L'adaptateur doit vérifier la résolution réelle des services ; il ne doit pas supposer que le nom `db` fonctionne spontanément dans tous les environnements.

Si une de ces fonctions est absente ou non testée, Apple Container est déclaré incompatible pour cette instance et Docker est recommandé. Aucun basculement automatique du moteur.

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
- [ ] L'application joint MariaDB et Mailpit avec des noms/adresses déterministes.
- [ ] Les ports 8080 et 8025 sont accessibles depuis macOS.
- [ ] Les données SQL et fichiers persistent après arrêt et recréation des conteneurs.
- [ ] Le planificateur est facultatif et ne démarre pas par défaut.
- [ ] Les prérequis Apple Container non satisfaits conduisent à un refus explicite, jamais à une stack partielle.
- [ ] Aucun parcours ordinaire n'efface les volumes ou données.
- [ ] Le même jeu de scénarios de validation est exécuté sur les deux providers.
