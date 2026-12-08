# ADR 0053 — Rapports de sécurité produits par la CI et ingérés par Portal

- **Statut :** proposé, soumis à validation dans SEC-01
- **Date :** 8 décembre 2026
- **Spécification :** `modules/securite/SPECIFICATION.md`
- **Origine :** jalon 16 — Sécurité et maintenance des composants

## Contexte

Portal doit consolider l'inventaire des composants, les vulnérabilités, la compatibilité des runtimes et les dépréciations. Les outils nécessaires diffèrent selon les langages et dépôts de l'écosystème Blobora. Leur exécution dans le processus PHP de Portal augmenterait la surface d'attaque, couplerait l'application aux outils locaux et risquerait de donner au processus web des droits système ou réseau excessifs.

Le tableau de bord doit rester utile même si un scanner ou un dépôt est temporairement indisponible. Il doit aussi distinguer un contrôle sain d'un rapport absent, périmé, échoué ou incomplet.

## Options

1. **Exécuter les scanners depuis le module web** : rejetée. Elle impose des exécutables et droits système au serveur web, expose le portail aux arguments et données non fiables, et lie la disponibilité du tableau de bord à celle des outils.
2. **Laisser Portal télécharger des rapports depuis des URL déclarées par les dépôts** : rejetée. Elle ouvre une surface SSRF, complique l'authentification et l'intégrité, et fait dépendre l'ingestion de destinations distantes configurables.
3. **Importer manuellement des fichiers uniquement** : acceptable comme solution de secours ou pour les dépôts sans CI, mais insuffisante comme mécanisme principal de maintenance continue.
4. **Produire les rapports en CI / environnement isolé et les transmettre à Portal via une identité machine limitée** : proposition retenue.

## Décision proposée

- Les scanners, générateurs SBOM, tests de compatibilité et analyses de dépréciation sont exécutés dans les workflows CI ou un environnement de maintenance isolé, adapté à chaque dépôt.
- Les producteurs transmettent des documents structurés et versionnés à une passerelle d'ingestion Portal, sur HTTPS, avec une identité machine limitée à un projet, des types de rapports et des références autorisées.
- Portal valide le schéma, la provenance, la taille et la couverture ; il normalise et historise les résultats. Les rapports importés sont des données, jamais du code.
- Les formats de référence sont CycloneDX ou SPDX pour les SBOM, SARIF pour les constats de sécurité et de dépréciation, et un contrat JSON Blobora versionné pour les résultats de compatibilité.
- Les rapports sont liés à un commit et, lorsqu'il existe, à un digest d'artefact. Les reprises sont idempotentes ; un rapport ancien ne remplace pas l'état courant.
- L'absence, l'échec, la péremption ou l'incomplétude d'un rapport est un état explicite et ne peut pas être présenté comme sain.
- Le module ne lance aucune commande, ne télécharge aucun paquet, ne modifie aucun dépôt et ne déploie rien.
- L'ingestion machine ne donne aucun droit de lecture. Les secrets sont révocables, non réaffichables et absents des journaux.

## Conséquences proposées

- Les dépôts Blobora devront déclarer leur périmètre technique et fournir des workflows ou adaptateurs capables de produire les rapports requis.
- Le Project Template définit les exigences transversales ; chaque dépôt choisit les outils adaptés à son écosystème.
- Portal devra implémenter une passerelle d'ingestion, un contrat d'enveloppe versionné, des permissions d'administration, une historisation et une présentation de la fraîcheur.
- Les schémas détaillés, les limites chiffrées, les migrations SQL, les routes et le mécanisme de rotation seront arrêtés dans SEC-02 avant implémentation.
- Une procédure d'import manuel pourra être ajoutée comme secours, sans devenir le chemin principal ni permettre l'exécution de contenu importé.
- L'architecture permet d'ajouter des dépôts et langages sans installer leurs outils d'analyse sur le serveur Portal.

Cette ADR est une proposition : elle ne devient acceptée qu'après revue explicite de SEC-01.
