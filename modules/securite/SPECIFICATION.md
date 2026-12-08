# Spécification — Module Sécurité et maintenance des composants

**Identifiant :** `securite` · **Préfixe :** `SEC` · **Version :** 0.2 · **Tâche :** SEC-01 · **Statut :** spécification d'architecture proposée

## 1. Objectif

Fournir aux mainteneurs autorisés une vue consolidée, historisée et exploitable de la sécurité, de la maintenance et de la compatibilité des composants de Blobora Portal.

Le périmètre couvre le noyau, les modules officiels et extensions explicitement autorisées ; les dépendances directes et transitives, composants embarqués identifiables et licences ; les runtimes, extensions PHP, outils de construction et plateformes déclarées ; les vulnérabilités connues, fins de support, dépréciations et incompatibilités ; ainsi que les possibilités d'amélioration technologique évaluées selon un bénéfice mesurable.

Le module aide à décider et à suivre les actions. Il ne remplace ni les outils spécialisés, ni la CI, ni la revue des mainteneurs. Il ne modifie pas le code, les dépendances, les données métier ou l'environnement de production.

## 2. Périmètre et exclusions

### 2.1 Première cible

La première intégration concerne le dépôt Blobora Portal et ses composants réellement utilisés. Le contrat doit toutefois être réutilisable par les autres dépôts Blobora, sans supposer qu'ils utilisent PHP ou la même chaîne de construction.

Le périmètre technique est déclaré par projet : langages, gestionnaires de paquets, runtimes, bases de données, serveur web, navigateurs cibles, outils de build et environnements supportés. Une technologie non déclarée n'est pas considérée comme contrôlée.

### 2.2 Hors périmètre du module

- Exécuter un scanner, un gestionnaire de paquets, un script, un binaire ou une commande système depuis une requête web.
- Télécharger ou installer une dépendance, lancer `composer update`, modifier un lockfile ou effectuer une migration.
- Déployer un correctif ou changer une configuration de production.
- Explorer arbitrairement un dépôt Git, une URL, un chemin local ou un réseau privé.
- Garantir l'absence absolue de vulnérabilité : le module expose l'état des contrôles, leur couverture et leurs limites.
- Remplacer GitHub, la CI, les outils de suivi des tickets ou les procédures de publication.

## 3. Architecture générale et frontières

L'architecture sépare quatre responsabilités :

1. **Dépôts et manifestes** : déclarent les composants, environnements, versions supportées et outils nécessaires selon le contrat transversal du Project Template.
2. **CI / environnement de maintenance isolé** : exécute les outils adaptés au dépôt, produit SBOM, rapports de vulnérabilités, résultats de compatibilité et diagnostics de dépréciation. Il ne transmet que des résultats et métadonnées, jamais une commande à exécuter par Portal.
3. **Passerelle d'ingestion de Portal** : authentifie les producteurs, valide les enveloppes et formats autorisés, contrôle la provenance, normalise les résultats et les historise.
4. **Module `securite`** : présente l'état consolidé, les alertes, l'historique, les décisions et les propositions de maintenance aux utilisateurs autorisés.

```text
Dépôt + manifestes
       |
       v
CI / environnement isolé -- scanners, SBOM, tests, analyses
       |
       v
Rapports versionnés et contextualisés
       | HTTPS + identité machine limitée
       v
Passerelle d'ingestion Portal
       | validation, normalisation, déduplication
       v
Historique et état consolidé
       |
       v
Module Sécurité -- tableau de bord, alertes, décisions
```

Le processus PHP du portail ne lance aucun scanner. Les outils d'analyse ne reçoivent aucun accès à la base métier de production. Une indisponibilité de Portal ne doit pas empêcher la CI de terminer et d'archiver ses propres rapports.

## 4. Sources de données et responsabilités

| Donnée | Source de référence | Traitement par Portal |
|---|---|---|
| Dépendances directes | Manifestes et fichiers de déclaration du dépôt | Consolider et présenter |
| Dépendances résolues | Lockfiles et SBOM générée pour un commit/artefact | Importer et historiser |
| Composants embarqués | Déclaration du dépôt et outils SBOM | Présenter les limites de détection |
| Vulnérabilités | Scanner exécuté en CI / maintenance isolée | Normaliser, dédupliquer, suivre |
| Versions de runtimes et extensions | Environnement de test et manifeste | Comparer à la matrice déclarée |
| Compatibilité | Matrice de tests et résultats automatisés | Agréger les résultats |
| Dépréciations | Analyse statique, tests et rapports de runtime | Localiser et suivre les occurrences |
| Fin de support et versions disponibles | Sources éditeur/projet collectées hors requête web | Présenter avec date et provenance |
| Radar technologique | Veille et propositions documentées | Qualifier et historiser les décisions |

Une information non collectée, non couverte ou non fiable reste explicitement inconnue. Portal ne déduit jamais qu'un composant est sain à partir de l'absence d'une alerte.

## 5. Contrat d'ingestion des rapports

### 5.1 Enveloppe commune

Chaque rapport transmis comporte une enveloppe versionnée et indépendante du format de son contenu. Les champs obligatoires sont :

- `schema_version` : version du contrat d'enveloppe ;
- `project_id` : identifiant stable du dépôt enregistré dans Portal ;
- `report_type` : `sbom`, `vulnerability`, `compatibility` ou `deprecation` ;
- `subject` : dépôt, branche/référence, commit, version publiée et digest de l'artefact lorsqu'ils existent ;
- `generated_at` : date UTC de génération ;
- `producer` : nom et version de l'outil producteur ou de l'adaptateur ;
- `scope` : périmètre analysé, environnements, éléments exclus et limites connues ;
- `payload_format` et sa version ;
- `payload` : contenu du rapport.

Le contrat distingue toujours la date de génération du rapport de sa date de réception par Portal. Le commit et le digest identifient le sujet analysé ; ils ne sont pas remplacés par la branche courante.

### 5.2 Formats acceptés

Les formats sont choisis selon leur maturité et leur adéquation. Les versions acceptées sont définies par une liste blanche versionnée, et non acceptées implicitement parce qu'un fichier est du JSON.

| Type | Format de référence | Usage |
|---|---|---|
| SBOM | CycloneDX JSON ou SPDX JSON | Inventaire, provenance, versions et licences |
| Vulnérabilités | SARIF 2.1.0, avec adaptateurs CI | Résultats de scanners et alertes localisables |
| Dépréciations | SARIF 2.1.0 ou rapport de compatibilité explicitement pris en charge | Symbole, fichier, ligne, version concernée et remplacement conseillé |
| Compatibilité | Enveloppe Blobora versionnée avec payload JSON validé | Matrice runtime / extensions / plateformes / résultat des tests |

Un adaptateur CI convertit les formats propres à un outil vers les formats acceptés. Le module ne tente pas de deviner le format à partir du nom de fichier et ne traite jamais un rapport inconnu comme valide.

Les archives exécutables, scripts, binaires, liens de téléchargement et URL de rapports distants ne sont pas acceptés comme source d'exécution. La première version accepte des documents structurés bornés ; le transport d'artefacts volumineux sera décidé séparément si un besoin réel le justifie.

### 5.3 Provenance, intégrité et idempotence

Un rapport valide doit être associé à un projet enregistré et à une identité machine autorisée pour ce projet. L'ingestion conserve au minimum l'identifiant du projet et le type de rapport ; le dépôt, la référence, le commit et l'artefact analysé ; les dates de génération et de réception ; le producteur, sa version, le format et la version de schéma ; le digest cryptographique du contenu ; le périmètre, la couverture, les exclusions, avertissements et erreurs ; ainsi que l'identité technique ayant transmis le rapport.

Les transmissions répétées du même rapport doivent être idempotentes. Une clé d'idempotence et le digest évitent de créer des doublons lors des reprises CI. Un rapport ancien reçu après un rapport plus récent est conservé dans l'historique mais ne remplace pas automatiquement l'état courant de la branche.

Les rapports sont immuables après ingestion. Une correction est transmise comme un nouveau rapport ; une décision humaine est enregistrée séparément.

## 6. Authentification des producteurs et sécurité de l'ingestion

L'ingestion machine est distincte de l'authentification des utilisateurs.

- Un administrateur autorisé enregistre un projet et crée un identifiant d'ingestion aléatoire, limité à ce projet, aux types de rapports et aux références autorisées.
- Le secret est affiché une seule fois, stocké sous forme d'empreinte non réversible, révocable et renouvelable. Il n'accorde aucun droit de lecture ni droit utilisateur.
- Le transport exige HTTPS. Les secrets ne figurent ni dans les URL, ni dans les journaux, ni dans les messages d'erreur.
- Les requêtes sont bornées en taille, fréquence, durée et profondeur JSON ; elles sont soumises à une validation stricte du schéma et des valeurs.
- Le producteur ne choisit jamais un chemin de stockage, une classe PHP, un nom de commande ou une destination réseau.
- Les noms, liens et métadonnées présents dans les rapports sont des données non fiables et sont échappés à l'affichage.
- Les rapports sont analysés comme des données, jamais désérialisés en objets PHP arbitraires et jamais interprétés comme du code.
- Une identité révoquée, un projet désactivé ou un type non autorisé entraîne un refus immédiat.
- Les erreurs d'authentification ne révèlent pas l'existence d'un projet ou d'un identifiant.

Le contrat HTTP exact, le mécanisme de rotation et les limites chiffrées seront finalisés avec les schémas et tests SEC-02. Le principe d'une identité machine dédiée, à privilèges minimaux, est retenu dès SEC-01.

## 7. Fraîcheur, couverture et état de santé

L'état de santé est calculé à partir de la présence, de la fraîcheur, de la couverture et du résultat des rapports attendus pour un projet et une référence donnés.

États distincts :
- **À jour** : tous les contrôles requis sont présents, récents et complets selon la politique du projet.
- **À surveiller** : rapport valide, mais avertissement, couverture partielle ou échéance proche.
- **Problème détecté** : vulnérabilité, incompatibilité ou dépréciation répondant aux seuils configurés.
- **Périmé** : dernier rapport valide au-delà de sa durée de fraîcheur.
- **Absent** : aucun rapport attendu n'a été reçu.
- **Échec** : le producteur ou la validation a échoué.
- **Incomplet / inconnu** : couverture insuffisante ou état impossible à établir.

Les durées de fraîcheur sont configurables par type de rapport et profil de projet. La date de dernière analyse est toujours visible. Un rapport périmé, absent, échoué ou incomplet ne peut jamais contribuer à un statut « À jour ».

Une absence de constat dans un rapport ne clôture pas automatiquement une alerte si le nouveau rapport ne couvre pas le même périmètre ou si son analyse est incomplète.

## 8. Vulnérabilités et cycle de traitement

La sévérité technique normalisée distingue : critique, élevée, modérée, faible, informationnelle et inconnue. La sévérité d'origine est conservée à côté de la valeur normalisée.

La qualification tient compte, lorsque les informations existent, de l'exploitabilité, de l'exposition, de la présence du composant dans l'artefact livré, du correctif disponible, des mitigations et du contexte d'utilisation. La sévérité seule ne décide pas d'une mise à niveau.

Cycle de traitement : détectée ; à qualifier ; confirmée / planifiée ; en correction ; corrigée, à confirmer par un rapport ultérieur ; risque accepté temporairement, avec justification, responsable collectif et date de réexamen ; faux positif, avec justification et traçabilité.

Une alerte n'est jamais supprimée silencieusement. Une acceptation de risque est datée, réexaminable et distincte d'une correction. Les décisions et changements d'état sont journalisés.

La déduplication s'appuie sur un identifiant stable lorsque disponible (CVE, GHSA, identifiant d'avis), le composant (PURL si disponible), la version affectée et la règle du scanner. Les données insuffisantes restent regroupées avec prudence et signalées comme telles.

## 9. Compatibilité, runtimes et dépréciations

Chaque projet déclare ses environnements et versions : versions minimales et supportées ; version cible à tester ; versions en fin de support ; extensions et fonctionnalités requises ; plateformes et services externes nécessaires.

Pour Portal, la matrice initiale doit notamment couvrir PHP et ses extensions obligatoires, Composer, MySQL/MariaDB et Apache selon les environnements réellement supportés. Les versions de développement ne sont pas présentées comme garanties de compatibilité de production.

Les résultats distinguent succès, échec, non exécuté, non applicable et inconnu. Un test non exécuté n'est jamais assimilé à un succès.

Une dépréciation contient autant que possible le symbole, le fichier et la ligne, le runtime ou la bibliothèque concernée, la version d'apparition, la version de retrait annoncée et le remplacement recommandé. Le suivi continue jusqu'à correction vérifiée ou exception datée.

## 10. Modèle fonctionnel et données

Le modèle logique est séparé en ensembles :
- **Projets et sources** : identifiant stable, dépôt, références suivies, profil de contrôle et environnements.
- **Identités d'ingestion** : empreinte du secret, périmètre, dates de création/expiration, dernière utilisation et révocation.
- **Analyses** : sujet, date, producteur, type, couverture, état, digest et résultat de validation.
- **Composants** : identifiant, nom, version, provenance, licence, type, dépendances et consommateurs.
- **Constats** : vulnérabilités, dépréciations, incompatibilités et alertes de cycle de vie.
- **Décisions** : qualification, assignation collective, exception, justification, échéance et historique.
- **Radar technologique** : technologie, cas d'usage, bénéfice attendu, compatibilité, expérimentation, décision et date de réexamen.
- **Journal d'audit** : acteur, action, cible, date, résultat et identifiant de corrélation.

Les identifiants externes et les références de composants sont conservés sans devenir des clés d'autorisation. Les données importées ne peuvent pas créer de permission, de compte ou de projet privilégié.

Les données normalisées nécessaires à l'historique sont conservées selon la politique de rétention du projet. Les documents bruts, s'ils sont conservés pour diagnostic, sont stockés hors racine Web, bornés et soumis à une durée de rétention explicite. Aucun secret ne doit être présent dans les rapports.

Le schéma SQL définitif, les index, les migrations et la stratégie de conservation relèvent de SEC-02.

## 11. Permissions et interfaces

L'accès aux fonctions du module est réservé aux administrateurs et mainteneurs explicitement habilités. Les permissions proposées sont :
- `securite.consulter` : tableau de bord, inventaire et rapports détaillés ;
- `securite.configurer` : projets, références suivies, profils de contrôle et identités d'ingestion ;
- `securite.qualifier` : qualification des constats, décisions et exceptions ;
- `securite.radar.gerer` : propositions et décisions du radar technologique.

La matrice initiale attribue ces permissions au rôle Administrateur uniquement. Le noyau reste responsable de l'application des permissions côté serveur avant toute lecture restreinte ou écriture. Les rôles pourront être délégués plus finement ultérieurement sans élargir les accès par défaut.

Écrans prévus : synthèse de santé et fraîcheur des contrôles ; projets et sources suivies ; inventaire des composants et licences ; vulnérabilités et cycle de traitement ; compatibilité et dette de dépréciation ; historique des analyses et décisions ; radar technologique (livré dans SEC-06).

Les détails techniques ne sont pas exposés dans les pages publiques ni dans la page « À propos ». Les notices et crédits requis par les licences restent publiables conformément aux obligations applicables.

## 12. Automatisation et gouvernance collective

La responsabilité de maintenance appartient au projet et à son processus de contribution, pas à une personne unique. Plusieurs mainteneurs autorisés doivent pouvoir reprendre les opérations, les décisions et les accès nécessaires.

Le module centralise l'information et les décisions ; l'automatisation est principalement portée par les dépôts, les workflows CI, les bots et les agents :
1. surveiller les versions, avis de sécurité et fins de support ;
2. analyser les changements et résultats ;
3. préparer des rapports, tickets et pull requests ;
4. valider par les contrôles automatiques du dépôt ;
5. éventuellement fusionner des changements à faible risque uniquement si une politique explicite du dépôt l'autorise.

Les changements majeurs, migrations de données, changements d'architecture et opérations de production exigent une approbation adaptée au risque. Aucun agent ne peut approuver seul ses propres changements ni désactiver les contrôles qui les évaluent.

SEC-01 définit les frontières et les règles. Les politiques d'automatisation par catégorie et les intégrations concrètes sont réalisées dans SEC-07 et dans le Project Template.

## 13. Disponibilité, erreurs et exploitation

- La réception d'un rapport est atomique : un rapport rejeté ne laisse pas un état partiellement mis à jour.
- Une erreur de réception ne détruit pas le dernier rapport valide ; elle crée un événement d'échec distinct.
- Les reprises CI sont possibles sans doublon.
- Les rapports sont traités de manière asynchrone si leur taille ou leur normalisation le nécessite ; une requête d'ingestion ne doit pas monopoliser le processus web.
- Les erreurs techniques détaillées sont réservées aux journaux protégés ; la réponse au producteur reste exploitable sans divulguer d'information interne.
- Les tâches de notification utilisent les mécanismes du noyau et ne bloquent pas une ingestion validée.
- Les sauvegardes et restaurations incluent les données normalisées et les éventuels artefacts conservés, selon leur politique de rétention.

## 14. Critères d'acceptation de l'architecture SEC-01

- [ ] Les frontières CI / ingestion / module sont documentées et aucune analyse n'est exécutée dans le processus web.
- [ ] Les types de rapports, enveloppes, formats et métadonnées obligatoires sont définis.
- [ ] Les identités machines sont limitées par projet et type de rapport, révocables et sans droit de lecture.
- [ ] La provenance, l'intégrité, l'idempotence et la gestion des rapports anciens sont spécifiées.
- [ ] Les états absent, périmé, échoué, incomplet et inconnu sont distincts d'un état sain.
- [ ] La sévérité, la déduplication et le cycle de traitement des vulnérabilités sont définis.
- [ ] Les matrices de compatibilité et le suivi des dépréciations sont définis.
- [ ] Les permissions, la confidentialité, l'audit et la gouvernance collective sont spécifiés.
- [ ] Le modèle logique et les limites de rétention sont définis avant les migrations.
- [ ] Les choix structurants sont consignés dans une ADR et soumis à revue.

## 15. Découpage après SEC-01

- **SEC-02** : schémas versionnés, enregistrement des projets, authentification machine, ingestion, SBOM, stockage et historique.
- **SEC-03** : normalisation des vulnérabilités, déduplication, qualification, alertes et cycle de traitement.
- **SEC-04** : matrice runtimes, compatibilité et dépréciations.
- **SEC-05** : tableaux de bord, filtres, historique, permissions et journalisation complète.
- **SEC-06** : veille et radar technologique, prototypes et évaluations mesurées.
- **SEC-07** : automatisation graduée, intégrations bots/CI, politiques de fusion et continuité de maintenance.

Les choix de classes PHP, contrôleurs, routes définitives, tables SQL, tâches planifiées et fournisseurs d'analyse sont arrêtés dans les tâches d'implémentation correspondantes, après validation de cette architecture.
