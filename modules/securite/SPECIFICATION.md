# Module Sécurité et maintenance des composants

**Identifiant :** `securite` · **Préfixe :** `SEC` · **Statut :** spécification initiale

## 1. Objectif
Fournir à l'administrateur un tableau de bord centralisé de l'état de sécurité et de maintenance du noyau, des modules officiels, extensions autorisées, dépendances Composer directes et transitives, runtimes et outils de build.

Le module observe, alerte et aide au pilotage. Il ne remplace ni la CI ni la revue du mainteneur et ne modifie jamais automatiquement le code, les dépendances ou l'environnement de production.

## 2. Utilisateurs et permissions
- Accès réservé à l'administrateur par des permissions dédiées `securite.*`.
- Versions précises, chemins, rapports et vulnérabilités détaillées invisibles aux rôles ordinaires.
- Toute configuration, décision d'acceptation temporaire d'un risque ou clôture d'alerte est journalisée.
- Réauthentification pour les actions sensibles.
- Aucun rapport détaillé accessible par URL publique ou téléchargement non autorisé.

## 3. Sources et traçabilité
Le module agrège les manifestes `module.json`, déclarations de composants, `composer.lock`, métadonnées Composer, versions de PHP/extensions détectées, SBOM CycloneDX/SPDX et rapports de scanners/analyses statiques.

Chaque rapport indique date d'analyse, commit ou artefact, version de l'outil, périmètre, composants non analysés et erreurs de collecte. Un rapport absent, périmé ou incomplet n'est jamais présenté comme « sain ».

## 4. Fonctions attendues

### 4.1 Inventaire et crédits
- Inventaire des dépendances directes et transitives, composants embarqués identifiés, modules et runtimes.
- Provenance, licence, version résolue, rôle et composant consommateur.
- Génération/import et historisation de SBOM par version livrée.
- Vue publique « À propos » limitée aux crédits, notices, licences et liens requis ; les versions et résultats détaillés restent internes sauf obligation légale.

### 4.2 Vulnérabilités
- Agrégation d'avis issus de rapports validés.
- Sévérité, identifiant d'avis, composant/version, correctif disponible, date et état de traitement.
- Qualification humaine : exploitabilité dans le contexte, exposition, mitigation, décision et date de réexamen.
- Historique et alertes administrateur selon une politique de seuils à définir.

### 4.3 Cycle de vie et mises à niveau
- Détection des versions disponibles, fins de support et composants non maintenus lorsque les sources sont fiables.
- Proposition de mises à niveau sans les appliquer.
- Distinction correctif de sécurité, mise à jour mineure, changement majeur et remplacement.
- Dossier de mise à niveau : motif, composants, versions source/cible, changements incompatibles, tests, migration et validation du mainteneur.
- Aucun `composer update`, téléchargement de paquet, écriture de code ou migration de production depuis le tableau de bord.

### 4.4 Compatibilité PHP et dépréciations
- Déclarer les versions PHP minimales et supportées du portail et des modules.
- Tester la matrice supportée et une version cible future avant adoption.
- Détecter appels à des fonctions, classes, paramètres et comportements dépréciés ou retirés.
- Produire des résultats localisables (fichier, ligne, symbole, version d'introduction et remplacement conseillé si disponible).
- Suivre leur correction jusqu'à disparition ; toute exception est justifiée, limitée et datée.
- Étendre ultérieurement l'approche à Composer, MySQL/MariaDB, Apache et autres runtimes déclarés.

## 5. Architecture et sécurité d'exécution
- Aucune commande fournie par le navigateur, les manifestes ou une source distante.
- Scanners exécutés en CI ou environnement de maintenance contrôlé et isolé ; Portal importe des rapports normalisés et authentifiés.
- Si une analyse locale est nécessaire, liste blanche de commandes versionnées, chemins confinés, délais et limites de ressources, sans shell ni argument libre.
- Aucune mise à jour de dépendance depuis le processus web.
- Aucune donnée de vulnérabilité non corrigée dans la page publique « À propos ».
- Appels externes hors requête utilisateur, avec délais, cache, traçabilité et politique de confidentialité documentés.

## 6. Rôle du mainteneur
La gouvernance est assurée collectivement par les mainteneurs autorisés du projet, selon les rôles et protections définis dans le dépôt. Les décisions sur les versions cibles, montées de version, migrations, remplacements, exceptions, validation des résultats de compatibilité et publication doivent pouvoir être prises par plusieurs mainteneurs habilités ; elles ne reposent pas sur une personne unique. Les outils automatisés assurent la veille, le triage, l'analyse et la préparation des changements. Leur niveau d'autonomie est défini par politique et par risque ; aucune automatisation ne contourne les protections, validations ou procédures de retour arrière.

## 7. Critères d'acceptation initiaux
- L'administrateur consulte l'inventaire complet et la fraîcheur de chaque source.
- Analyse absente, échouée ou périmée explicitement signalée.
- Vulnérabilités reliées au composant, à la version et au correctif disponible.
- Rapports historisés et liés à un commit/artefact.
- Matrice PHP montrant versions testées, supportées et futures.
- Usages dépréciés localisables et suivis jusqu'à correction ou exception.
- Aucun code ni paquet mis à jour automatiquement.
- Permissions, réauthentifications, journaux et restrictions d'accès testés.
- La page publique ne divulgue pas rapports internes ou versions précises par défaut.


## 8. Veille technologique et optimisation continue

Le module doit aussi aider à faire évoluer Portal, pas seulement à le protéger :
- suivre les évolutions de PHP, Composer, bases de données, Apache, standards web, navigateurs, bibliothèques et outils de build ;
- identifier les opportunités d'amélioration de performances, sécurité, accessibilité, sobriété, maintenabilité et expérience utilisateur ;
- maintenir un radar technologique (à surveiller, à évaluer, expérimentation, adopté, rejeté, reporté) ;
- permettre de proposer des expérimentations ciblées, par exemple WebGPU pour des traitements graphiques ou calculs adaptés, avec détection de capacités, mesures et solution de repli ;
- exiger une justification mesurable, une analyse de compatibilité, un coût de migration et des critères de succès avant adoption ;
- éviter les migrations de mode et privilégier les bénéfices démontrables.

## 9. Automatisation graduée

L'automatisation est une capacité de première classe et configurable par catégorie de changement. Elle peut aller de la simple alerte à la création automatique de PR, puis à la fusion automatique des changements à faible risque lorsque le dépôt l'autorise explicitement.

Les correctifs de sécurité urgents peuvent suivre un circuit accéléré, sans supprimer les tests, la traçabilité, la revue adaptée au risque ni les procédures de retour arrière. Les changements majeurs, migrations de données et déploiements de production exigent une approbation explicite.

Les agents ne peuvent ni approuver leurs propres PR, ni supprimer ou affaiblir les contrôles CI. Toute action automatique est journalisée et réversible lorsque cela est possible.

## 10. Continuité et partage de responsabilité

La documentation, les workflows, les secrets et les accès nécessaires à la maintenance doivent permettre la reprise par plusieurs mainteneurs autorisés. Le système ne doit pas reposer sur la disponibilité permanente d'une personne. Les rôles humains assurent la gouvernance ; les outils et agents assurent autant que possible la veille, le triage, l'analyse et la préparation des changements.
