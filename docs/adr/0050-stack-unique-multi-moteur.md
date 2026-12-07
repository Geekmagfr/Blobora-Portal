# ADR 0050 — Une définition de stack, plusieurs moteurs de conteneurs

- **Statut :** accepté · CONTAINER-01 livré · provider initial CONTAINER-02 implémenté, validation matérielle restante · CONTAINER-03 planifié
- **Date :** 07/12/2026
- **Concerne :** environnement de développement local, instances locales pilotées par Blobora Local Manager

## Contexte

Le dépôt fournit aujourd'hui une stack de développement dans `docker-compose.yml` : application PHP-Apache, MariaDB, Mailpit et planificateur facultatif. L'image applicative et ses configurations sont déjà partagées dans `docker/`.

Docker Compose reste le moyen de référence et le plus portable. Sur macOS Apple Silicon, Apple Container est une alternative intéressante, mais son CLI ne fournit pas d'équivalent à Docker Compose. Les images OCI et Dockerfiles sont réutilisables, mais l'orchestration, les réseaux, les montages, les dépendances et les contrôles de disponibilité doivent être pilotés explicitement.

Maintenir deux fichiers décrivant séparément les mêmes services créerait une dérive inévitable.

## Décision

### 1. Une seule source de vérité

La définition logique de la stack doit être indépendante du moteur. Elle décrit une seule fois :
- les services et leurs rôles ;
- les images ou contextes de construction et Dockerfiles ;
- les variables d'environnement et leurs valeurs par défaut de développement ;
- les dépendances et conditions de disponibilité ;
- les ports publiés ;
- les montages et données persistantes ;
- les services facultatifs et leurs profils ;
- les commandes, répertoires de travail et politiques de redémarrage utiles.

Les fichiers ou commandes propres à un moteur sont des artefacts/adaptateurs générés ou exécutés depuis cette définition. Ils ne constituent jamais une deuxième définition métier de la stack.

### 2. Docker Compose : moteur de référence

- Docker est le choix recommandé et multiplateforme.
- La stack actuelle doit continuer à fonctionner avec Docker Compose.
- Toute évolution des services passe par la source de vérité commune ; les fichiers Compose générés sont vérifiés en CI et ne sont pas édités indépendamment.
- Les fonctionnalités Compose non représentables dans le modèle commun doivent être explicitement justifiées et signalées comme spécifiques à Docker, jamais recopiées silencieusement dans un second modèle.

### 3. Apple Container : adaptateur macOS

- Apple Container est facultatif et limité à macOS 26 ou ultérieur sur Apple Silicon (prérequis du projet officiel au moment de CONTAINER-02) ; la version et les capacités disponibles sont détectées à l'exécution.
- L'adaptateur utilise les mêmes Dockerfiles, images OCI, variables, ports et règles de persistance définis par la source commune.
- Il orchestre les conteneurs avec le CLI Apple Container ; il ne tente pas d'exécuter `docker compose` et ne prétend pas fournir une compatibilité Compose.
- Le provider actuel crée un réseau dédié par instance, découvre l'adresse IP de MariaDB après son démarrage et injecte cette adresse dans les DSN ; il ne dépend pas du DNS court `db`, dont la compatibilité n'est pas présumée.\n- Les montages persistants, l'ordre de démarrage, le contrôle de disponibilité SQL et les services facultatifs sont gérés explicitement par l'adaptateur.
- Si une capacité nécessaire n'est pas disponible ou vérifiée, le déploiement est refusé avec un diagnostic précis et une recommandation d'utiliser Docker. Aucune dégradation silencieuse.

### 4. Données et cycle de vie

- Les données MariaDB et les fichiers persistants du portail sont indépendants du cycle de vie des conteneurs.
- Recréer ou supprimer un conteneur ne supprime jamais les données.
- Les données sont stockées dans des volumes nommés ou des répertoires persistants explicitement associés à l'instance.
- Les commandes ordinaires de démarrage/arrêt/recréation ne suppriment jamais les volumes ni les répertoires de données.
- La sauvegarde/restauration doit couvrir les données SQL et les fichiers persistants de façon cohérente.

### 5. Contrat entre dépôt Portal et Local Manager

Le dépôt Portal fournit la définition commune de stack, les images/configurations partagées et les adaptateurs documentés. Blobora Local Manager :
- détecte les moteurs et leurs capacités ;
- propose Docker en premier, Apple Container uniquement si compatible ;
- appelle le provider adapté sans coder les détails des services ;
- enregistre le moteur choisi dans la configuration de chaque instance ;
- ne change jamais implicitement le moteur d'une instance existante.

## Conséquences et limites

- La migration vers une source de vérité commune précède l'activation complète du provider Apple Container.
- Le comportement actuel de Docker Compose doit rester inchangé pendant cette migration.
- Apple Container ne sera déclaré supporté qu'après validation automatisée et manuelle de la stack complète : application, base, mail, planificateur facultatif, réseau, ports, persistance, arrêt, recréation et restauration.
- Les capacités et limites d'Apple Container évoluant avec macOS et son CLI, les prérequis sont détectés et documentés plutôt que supposés.

## Découpage d'implémentation

1. ☑ **CONTAINER-01 — Modèle commun et non-régression Docker** : `docker/stack.json`, schéma, générateur Compose déterministe, tests unitaires et validation Docker Compose en CI.
2. ☑ **CONTAINER-02 — Provider Apple Container initial** : orchestration native depuis le même modèle, prérequis, réseau et volumes isolés, tests CLI simulé ; validation sur Mac réel et cycle de sauvegarde/recréation à poursuivre.
3. **CONTAINER-03 — Validation croisée et exploitation** : tests de bout en bout, persistance, sauvegarde/restauration et intégration au diagnostic Local Manager.

## Références techniques

- [Apple Container — dépôt officiel](https://github.com/apple/container)
- [Référence des commandes](https://github.com/apple/container/blob/main/docs/command-reference.md)
- [Réseau et DNS](https://github.com/apple/container/blob/main/docs/networking.md)
- [Volumes et montages](https://github.com/apple/container/blob/main/docs/volumes.md)
