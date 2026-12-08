# ID-34-01 — Spécification d'architecture : classification et découverte des applications

**Statut :** proposition soumise à validation d'Eric  
**Idée d'origine :** ID-34 (`IDEES.md`, jalon d'idées 10)  
**Références :** ADR 0036, 0043, 0045, 0047, 0048, 0051 ; `docs/specifications/modules.md`, `docs/specifications/catalogue-blobora.md`, `docs/specifications/blobora-workspace.md`

Cette spécification transforme l'idée ID-34 en architecture compatible avec les contrats actuels. Elle ne vaut pas autorisation d'implémenter les lots suivants : la validation d'Eric est attendue avant leur découpage définitif et leur planification.

---

## 1. Objectif

Faire évoluer Blobora d'un portail de modules vers une plateforme capable d'organiser des applications de natures très différentes : administration informatique, développement, vie quotidienne, domotique, loisirs, services en ligne, médias, outils et périphériques connectés.

Une source commune de métadonnées déclarées par les modules et normalisées par le noyau alimente :
- la présentation des modules dans Administration → Modules ;
- le catalogue et la boutique de téléchargement ;
- les filtres de recherche et l'indication de compatibilité ;
- le catalogue d'applications du futur Blobora Workspace, notamment le mode bureau/Desktop ;
- les interfaces futures (mobile, tablette et interfaces spécialisées).

La classification doit rester compréhensible, extensible, traduisible et indépendante de l'apparence des interfaces qui la consomment.

## 2. Périmètre et vocabulaire

### 2.1. Distinguer module, application, widget et service

| Notion | Définition | Exemple |
|---|---|---|
| Module | Composant installable, versionné et distribué | Stock, Messagerie, futur module Slot Racing |
| Application | Expérience fonctionnelle ouvrable proposée par un module ; un module peut en proposer zéro, une ou plusieurs | Gestion des stocks, tableau de bord serveur |
| Widget | Bloc compact déclaré par un module, affiché dans un accueil ou un espace | Indicateur de stock, prochaines échéances |
| Service en arrière-plan | Fonction non destinée à être ouverte directement | Tâche de synchronisation |
| Connecteur | Adaptateur vers un service, un protocole ou un matériel externe | Connecteur BookStack, Bluetooth |
| Outil système | Fonction d'administration ou de diagnostic | Outil de maintenance |

Le manifeste décrit le module distribuable et ses caractéristiques générales. Le contrat applicatif de Workspace décrit les applications ouvrables, leurs routes et leurs capacités de présentation. Le noyau relie ces deux niveaux sans les confondre.

### 2.2. Frontières avec les chantiers existants

- **Gestion des modules** (`docs/specifications/modules.md`) reste responsable de l'installation, de l'activation, des versions et de la confiance accordée au code.
- **Catalogue signé** (`docs/specifications/catalogue-blobora.md`) reste responsable de l'origine, de l'intégrité, de la signature et de la distribution des archives. ID-34 ne remplace ni les signatures ni les contrôles de confiance.
- **Blobora Workspace** (`docs/specifications/blobora-workspace.md`, ADR 0051) reste responsable des présentations classique et bureau, du shell, des fenêtres, des widgets et des préférences personnelles.
- **Environnements** (ADR 0043 et 0045) restent responsables des environnements dans lesquels un module a le droit d'exister et des effets externes autorisés.
- Les applications connectées OpenID Connect ne sont pas des applications Blobora : elles restent gérées par le noyau selon ADR 0023 et 0049.

ID-34 fournit les métadonnées et le service de découverte dont ces interfaces ont besoin ; il ne développe pas un second gestionnaire de modules, un second moteur de bureau ou un mécanisme de sécurité parallèle.

## 3. État des lieux des contrats actuels

### 3.1. Manifeste

Le manifeste `src/Modules/<Nom>/module.json` est déjà la source déclarative lue sans exécuter le code du module (ADR 0036). Il porte notamment l'identité, la version, le nom, la description, l'icône, l'auteur, la licence, la contrainte de noyau, le contrat, les dépendances, les services externes, les effets et les environnements.

Le lecteur `LecteurManifeste` valide strictement les clés connues. Toute nouvelle clé racine doit donc être ajoutée explicitement à son contrat et à `Manifeste`. Un champ inconnu est actuellement une erreur.

### 3.2. Déclarations applicatives

Workspace prévoit qu'un module puisse déclarer zéro, une ou plusieurs applications et leurs capacités de présentation dans son contrat (`Module.php` ou contrat dédié), avec une route interne validée. Les détails d'interface ne doivent pas être recopiés dans le manifeste.

Les widgets restent décrits par leur contrat actuel, enrichi si nécessaire par Workspace. ID-34 ne transforme pas un widget en application lançable par défaut.

### 3.3. Contraintes

- Les modules existants ne déclarant pas ID-34 doivent continuer à fonctionner.
- Une métadonnée descriptive ne donne jamais une permission, un accès matériel ou un droit réseau.
- Les modules tiers sont des exécutables PHP de confiance variable : leurs déclarations sont des données non fiables et doivent être validées et échappées.
- La lecture d'un manifeste distant ne doit jamais exécuter le code du module.
- Les identifiants de catégorie et de capacité sont stables et indépendants de leur libellé traduit.

## 4. Modèle de classification commun

Quatre dimensions distinctes sont définies.

### 4.1. Domaine fonctionnel — à quoi sert le module ?

Une catégorie principale obligatoire, une sous-catégorie facultative et des mots-clés complémentaires.

Référentiel initial retenu :

| Identifiant stable | Libellé | Périmètre |
|---|---|---|
| `administration` | Administration informatique | Serveurs, réseaux, systèmes, supervision, sauvegardes, sécurité et infrastructures |
| `development` | Développement et création | Programmation, outils développeurs, gestion de projets, création numérique et IA |
| `daily-life` | Vie quotidienne | Budget, organisation personnelle, démarches, inventaire et gestion familiale |
| `home-automation` | Maison et domotique | Objets connectés, automatisation, énergie et équipements domestiques |
| `leisure` | Loisirs et jeux | Jeux, slot racing, modélisme, musique, rétrogaming et activités ludiques |
| `productivity` | Gestion et productivité | Documents, fichiers, tâches, calendrier, notes et gestion d'activité |
| `communication` | Communication et services | Messagerie, partage, collaboration, services web et réseaux sociaux |
| `media` | Médias et divertissement | Photos, vidéos, streaming, bibliothèques multimédias et contenus |
| `education` | Éducation et connaissances | Documentation, apprentissage, encyclopédies et formations |
| `utilities` | Outils et utilitaires | Calculatrices, conversions, outils génériques et services transversaux |

Règles :
- Les identifiants sont des clés techniques pérennes ; libellés, descriptions et aides sont traduits dans les fichiers de traduction du noyau.
- Une catégorie principale par module évite les doublons dans la navigation. Les mots-clés affinent la recherche sans créer une seconde catégorie principale.
- Les sous-catégories sont rattachées à une catégorie et gérées par le référentiel central.
- Les mots-clés sont normalisés (minuscules, format contrôlé, sans doublons) et limités en nombre et en longueur.
- Un module proposant plusieurs applications leur transmet par défaut la catégorie et les mots-clés du module. Le contrat Workspace ne reçoit pas une taxonomie concurrente. Un classement différent par application nécessitera une évolution explicite ultérieure.

### 4.2. Mode d'utilisation — où et comment fonctionne-t-il ?

Valeurs :
- `local` : repose principalement sur les ressources de l'installation ou de l'environnement local ;
- `online` : dépend principalement d'un service distant ;
- `hybrid` : combine ressources locales et services distants.

Fonctionnement hors ligne, propriété distincte :
- `full` : fonctionnement complet hors ligne ;
- `partial` : fonctionnement dégradé ou partiel hors ligne ;
- `none` : connexion nécessaire.

Ne jamais déduire le mode de la seule présence d'une connexion réseau. Une application locale peut être déployée en production ; ces notions ne remplacent pas `environnements`.

### 4.3. Nature technique — de quoi s'agit-il ?

Type principal contrôlé :
- `application` : expérience interactive lançable ;
- `service` : fonction en arrière-plan ;
- `connector` : connecteur vers un service, un protocole ou un matériel ;
- `system_tool` : outil d'administration ou de diagnostic ;
- `widget` : composant dont la fonction principale est un widget ;
- `extension` : extension fonctionnelle qui complète une autre expérience.

Un module de type service ou connecteur n'est pas affiché dans le Desktop comme une application lançable, sauf s'il déclare séparément une application dans le contrat Workspace et que le noyau la juge accessible.

### 4.4. Capacités, connectivité, matériel et dépendances

Décrire séparément les prérequis, sans transformer leur déclaration en autorisation :
- connectivité : Internet, réseau local, Bluetooth, USB et autres transports ajoutés au référentiel ;
- matériel : adaptateur Bluetooth, périphérique USB, équipement compatible ou autre ressource ;
- services externes : conserver `services_externes` comme source de transparence ; ne pas créer un doublon ;
- dépendances entre modules : conserver `dependances` ;
- effets hors du portail : conserver `effets` et les gardes ADR 0043 ;
- environnements : conserver `environnements` et les règles ADR 0045.

Pour chaque capacité, la spécification détaillée d'implémentation devra identifier son lieu d'exécution : serveur, navigateur de l'utilisateur ou service distant. La présence d'un périphérique sur le serveur ne prouve pas sa disponibilité dans le navigateur, et inversement.

## 5. Contrat de métadonnées proposé

### 5.1. Emplacement

Ajouter au manifeste un bloc facultatif `decouverte`, afin de préserver la lecture sans exécution du code et l'utilisation par le catalogue distant.

Exemple indicatif :

```json
{
  "id": "slot_racing",
  "version": "1.0.0",
  "nom": "slot_racing.module.nom",
  "description": "slot_racing.module.description",
  "icone": "icone.svg",
  "auteur": { "nom": "Auteur", "url": "https://example.org" },
  "licence": "AGPL-3.0-or-later",
  "noyau": ">=1.26 <2",
  "contrat": 1,
  "decouverte": {
    "schema": 1,
    "categorie": "leisure",
    "sous_categorie": "slot-racing",
    "mots_cles": ["course", "circuit", "modelisme"],
    "mode": "local",
    "hors_ligne": "full",
    "type": "application",
    "interfaces": ["desktop", "widget"],
    "connectivites": ["bluetooth", "lan"],
    "materiels": ["bluetooth-adapter"]
  }
}
```

Cet exemple illustre le bloc ajouté ; les autres champs du manifeste restent soumis à leur contrat existant.

### 5.2. Règles du bloc

- `decouverte` est facultatif pendant la migration. Son absence n'invalide pas un module historique.
- Pour une nouvelle version de module qui revendique la compatibilité avec le contrat de découverte, les quatre dimensions fonctionnelles sont obligatoires.
- `categorie` est un identifiant présent dans le référentiel du noyau ; `sous_categorie` doit appartenir à cette catégorie.
- `mots_cles`, `interfaces`, `connectivites` et `materiels` sont des listes bornées, normalisées et sans doublons.
- `interfaces` décrit les surfaces proposées au niveau du module : `desktop`, `widget`, `mobile`, `tablet`. La valeur `none` est exclusive et indique qu'aucune interface utilisateur n'est proposée.
- Les valeurs de `mode`, `hors_ligne` et `type` appartiennent à des vocabulaires contrôlés.
- Les capacités et prérequis restent informatifs jusqu'à vérification par le noyau ; ils ne donnent aucun droit d'accès.
- Les paramètres personnels Desktop (favoris, ordre, catégories masquées, présentation) ne sont jamais stockés dans le manifeste.
- Les détails de route, fenêtre, dimensions, multi-instance, rendu intégré et état de présentation restent dans le contrat Workspace, pas dans `module.json`.

### 5.3. Validation et compatibilité ascendante

Le lecteur de manifeste distingue deux niveaux :

1. **Validité structurelle et sécurité du manifeste** : le JSON invalide, un champ racine inconnu ou une erreur sur un champ existant garde le comportement strict actuel.
2. **Validité des métadonnées de découverte** : une erreur dans le bloc facultatif `decouverte` produit un diagnostic de découverte et rend ce bloc inexploitable, mais ne doit pas rendre le module historique indisponible ni empêcher son fonctionnement classique. Le module reste visible dans l'administration avec un avertissement et peut être corrigé.

Cette séparation évite qu'une erreur de classement désactive un module métier. Aucun comportement ne doit être inventé à partir d'une métadonnée invalide.

La version de schéma §schema§ est obligatoire dès que le bloc est présent et devra être validée avant l'implémentation. L'ajout d'un champ facultatif ne doit pas casser les modules tiers déjà publiés. Le noyau expose la version de schéma qu'il comprend ; un module qui demande une version future inconnue reste exécutable selon son contrat de module, mais son classement n'est pas exploité.

## 6. Référentiel central et modèle normalisé

Le noyau est la source de vérité pour les vocabulaires : catégories et sous-catégories, types techniques, modes et niveaux hors ligne, interfaces, types de connectivité et de matériel, libellés et traductions.

Les identifiants techniques ne sont jamais traduits. Le référentiel est versionné dans le code et couvert par des tests. L'ajout ou le retrait d'une valeur passe par une modification explicite du noyau et une note de migration pour les modules concernés.

Le noyau produit un objet normalisé de découverte qui réunit :
- identité et métadonnées déclarées du module ;
- catégorie, sous-catégorie et mots-clés normalisés ;
- mode, fonctionnement hors ligne, type et interfaces ;
- connectivités, matériel et services requis ;
- version, contrainte de noyau et dépendances existantes ;
- état d'installation, d'activation, de confiance et d'environnement ;
- compatibilité et disponibilité calculées ;
- applications et widgets déclarés par le module, s'ils existent.

Ne pas recopier dans le manifeste les informations déjà détenues par le noyau : version installée, état actif, niveau de confiance, permissions de l'utilisateur, environnement réel, capacité détectée, disponibilité et mise à jour disponible.

## 7. Disponibilité et compatibilité calculées

Le noyau calcule des états distincts ; il ne les reçoit pas comme vérités déclarées par le module.

| Dimension | Exemples d'états calculés |
|---|---|
| Installation | non installé, installé |
| Activation | actif, inactif |
| Confiance | officiel, tiers vérifié, tiers non vérifié, refusé |
| Environnement | autorisé, réservé à un autre environnement |
| Compatibilité noyau | compatible, version insuffisante, contrat inconnu |
| Dépendances | satisfaites, absentes, incompatibles |
| Capacités | disponibles, absentes, non vérifiées, permission requise |
| Utilisation | disponible, indisponible, accès refusé, lancement classique seulement |

Une capacité doit pouvoir être évaluée comme disponible, absente, inconnue ou soumise à autorisation. **Inconnue ne signifie pas absente.** Une permission navigateur (Bluetooth, USB, etc.) ne doit jamais être demandée à l'ouverture de la boutique ; elle est sollicitée au moment où l'utilisateur déclenche la fonction qui en a besoin.

Les vérifications de compatibilité et de disponibilité ne remplacent jamais les contrôles de sécurité des routes, services ou périphériques. Les autorisations restent appliquées par le noyau et le navigateur au moment de l'action.

## 8. Service de découverte et responsabilités

### 8.1. Responsabilités du noyau

Le noyau :
1. lit le manifeste sans charger le code du module ;
2. valide et normalise le bloc de découverte ;
3. associe les valeurs au référentiel central ;
4. agrège les déclarations applicatives et widgets disponibles ;
5. calcule compatibilité, dépendances, environnement, confiance et capacités ;
6. applique les droits du compte courant ;
7. fournit des résultats filtrables et paginables aux interfaces.

Les interfaces ne réimplémentent ni le référentiel ni les règles de compatibilité.

### 8.2. Service interne

Prévoir un service de domaine/application de découverte, consommable par les contrôleurs de la page Modules, la boutique et Workspace. Les noms de classes et signatures PHP seront arrêtés lors du découpage d'implémentation, en respectant les règles de l'ADR 0048.

Le service accepte des critères de recherche structurés : texte, catégorie, sous-catégorie, mode, hors ligne, type, interface, connectivité, matériel, compatibilité, état d'installation, mise à jour et disponibilité.

Les résultats sont paginables, triables de façon déterministe et ne contiennent que les informations nécessaires à l'interface. Les filtres sont combinables (logique ET entre dimensions ; logique OU au sein d'une liste de valeurs d'une même dimension, à confirmer dans les tests de contrat).

### 8.3. API

L'API de découverte est d'abord un contrat interne du noyau. Elle ne doit pas être confondue avec l'API publique actuelle documentée dans `API.md`, qui répond à un autre besoin.

Une éventuelle exposition HTTP ultérieure devra être versionnée, authentifiée si elle révèle des états privés, filtrée selon les droits et documentée séparément. Aucune nouvelle API publique n'est créée dans ID-34-01.

## 9. Exploitation dans la boutique et le catalogue

La boutique distingue :
- le catalogue distant des modules distribués et signés ;
- les modules installés localement ;
- les modules disponibles à l'installation sur cette instance ;
- les applications utilisables une fois le module installé et activé.

Les métadonnées de découverte du manifeste alimentent les cartes et les filtres. Les données provenant du catalogue distant restent soumises à la signature, à la provenance et aux contrôles existants.

Filtres combinables attendus :
- catégorie et sous-catégorie ;
- mode local / en ligne / hybride ;
- fonctionnement hors ligne ;
- type technique ;
- interfaces ;
- connectivité et matériel ;
- compatibilité avec l'installation courante ;
- dépendances ou capacités manquantes ;
- état : installé, non installé, actif, mise à jour disponible.

La boutique indique clairement si un module est installable, compatible, déjà installé ou utilisable immédiatement. Elle présente les prérequis et les incompatibilités sans prétendre qu'un module est prêt à l'emploi lorsque des dépendances ou capacités manquent.

Les informations personnelles (droits du compte, favoris, préférences) ne sont jamais intégrées au catalogue signé public.

## 10. Exploitation dans Blobora Workspace et le futur Desktop

Workspace demeure responsable du rendu, du shell et des préférences. ID-34 lui fournit le catalogue normalisé.

Le Desktop consomme exclusivement les applications ouvrables déclarées dans le contrat Workspace, enrichies par les métadonnées de découverte de leur module parent. Il ne présente pas automatiquement les services, connecteurs et extensions techniques comme des applications lançables.

Vues attendues :
- toutes les applications, sans filtre de catégorie ;
- applications d'une catégorie ;
- favoris ;
- applications récemment utilisées ;
- catégories masquées par l'utilisateur.

Préférences personnelles attendues, conformément à Workspace :
- favoris ;
- catégories masquées ;
- ordre personnalisé ;
- affichage icônes seules ou icônes avec libellés ;
- historique récent.

Ces préférences sont persistées par le noyau selon le modèle Workspace, indépendamment du manifeste et des déclarations du module. Le catalogue global peut être consulté sans que toutes ses entrées soient lançables : seules les applications installées, activées, autorisées et compatibles peuvent être ouvertes.

Le mode « toutes les applications » ne signifie pas « tous les modules ». Un module peut ne proposer aucune application et rester utile comme service ou connecteur.

## 11. Sécurité, permissions et confidentialité

- Les métadonnées sont des données non fiables, en particulier celles des modules tiers et des catalogues distants.
- Échapper les libellés, descriptions et mots-clés à chaque rendu ; aucun HTML, script, URL ou code exécutable ne peut être injecté dans le shell.
- Les identifiants de catégories, interfaces, capacités et routes sont validés contre des référentiels ou déclarations autorisés.
- Déclarer Bluetooth, USB, stockage, LAN ou Internet n'accorde aucun droit. Les permissions serveur et navigateur restent indépendantes.
- Les permissions métier sont contrôlées à chaque requête ; masquer une entrée dans le Desktop n'est pas une protection.
- La compatibilité calculée ne contourne jamais les signatures, les niveaux de confiance, les environnements ni les effets ADR 0043/0045.
- Ne pas exposer publiquement les états d'installation, les droits des comptes, les capacités privées ou les informations de configuration.
- Les préférences du Desktop ne doivent pas contenir de secret, jeton, donnée métier ou contenu de formulaire.

## 12. Migration des modules existants

La migration est progressive :

1. Ajouter le support facultatif du bloc `decouverte` au noyau sans rendre obligatoire la modification de tous les manifestes.
2. Définir les valeurs par défaut de présentation pour les modules historiques : « non classé » dans les vues qui exigent une catégorie, sans blocage de leur activation ou de leur usage classique.
3. Classer les modules officiels existants après revue de leur fonction réelle.
4. Mettre à jour le guide `docs/DEVELOPPER_UN_MODULE.md`, les exemples de manifeste, la documentation des auteurs tiers et les outils de validation.
5. Mettre à jour le catalogue signé lorsque les archives officielles sont reconstruites ; ne pas modifier la confiance ni la signature des archives déjà publiées.
6. Prévoir des diagnostics visibles pour les modules tiers non classés ou dont les métadonnées sont invalides.

La migration ne doit pas inventer une catégorie ou un besoin matériel sur la seule base du nom du module. Chaque classement est vérifié à partir de son rôle réel.

## 13. Découpage de réalisation proposé

Le périmètre complet d'ID-34 est conservé. Après validation de cette spécification, le chantier sera réparti en tâches atomiques avec dépendances, fichiers précis et critères de fin. Découpage de travail proposé :

1. **Référentiel et contrat** : ADR, schéma, lecteur, objet normalisé, validations, traductions et tests de compatibilité.
2. **Service de découverte** : agrégation, filtres, pagination, états calculés, dépendances et capacités.
3. **Fiches et boutique** : affichage des métadonnées, recherche et filtres combinables, intégration au catalogue signé.
4. **Intégration Workspace/Desktop** : découverte des applications, filtres par catégorie, favoris, récents et préférences, en dépendance des lots Workspace pertinents.
5. **Migration et validation** : classement des modules officiels, guide développeur, tests de contrats et non-régression, documentation.

Le découpage final devra éviter de réimplémenter les fonctionnalités déjà prévues dans CORE-54 à CORE-61 et dans le module Gestion du catalogue. Les numéros des tâches d'implémentation seront attribués dans les roadmaps des composants concernés après validation.

## 14. Critères d'acceptation de la spécification

- [ ] Les frontières entre module, application, widget, service, connecteur et outil sont explicites.
- [ ] Les quatre dimensions de classification sont définies et indépendantes.
- [ ] Le référentiel initial des dix catégories, leurs identifiants stables et les règles de sous-catégorie/traduction sont documentés.
- [ ] Le contrat proposé est compatible avec le manifeste actuel, son lecteur strict et le catalogue signé.
- [ ] La compatibilité ascendante des modules historiques et le traitement non bloquant des erreurs de découverte sont définis.
- [ ] Les responsabilités du noyau, du catalogue, des modules et de Workspace sont séparées.
- [ ] Les états calculés sont distingués des valeurs déclarées.
- [ ] Les capacités matérielles et de connectivité sont séparées des permissions, avec prise en compte du lieu d'exécution.
- [ ] Les filtres de la boutique sont exhaustifs et combinables.
- [ ] Le Desktop s'appuie sur le contrat applicatif Workspace et ne lance pas automatiquement les services ou connecteurs.
- [ ] Les préférences personnelles sont séparées des manifestes.
- [ ] La migration, les tests, la documentation et le découpage futur couvrent tout le périmètre ID-34.
- [ ] L'architecture ne duplique pas les fonctions déjà attribuées à Workspace, à la gestion des modules ou au catalogue signé.
- [ ] Eric valide explicitement la spécification avant le lancement de l'implémentation.

## 15. Points soumis à validation

1. **Bloc `decouverte` dans `module.json`** : confirmer que les caractéristiques générales du module sont déclarées ici, tandis que les routes, fenêtres et capacités d'affichage détaillées restent dans le contrat Workspace.
2. **Erreur de classification non bloquante** : confirmer qu'une erreur dans `decouverte` affiche un avertissement et retire seulement le classement, sans rendre le module indisponible.
3. **Catégorie héritée par les applications** : confirmer qu'une application hérite de la catégorie de son module parent ; un classement distinct par application serait une évolution ultérieure.
4. **Détection des capacités** : confirmer le principe « disponible / absente / inconnue / autorisation requise », sans demander une permission matérielle depuis la boutique.
5. **Découpage** : confirmer la répartition des tâches d'implémentation entre le noyau, la boutique et Workspace après validation de la présente spécification.

Aucune de ces décisions ne doit être considérée comme définitivement acceptée tant que la revue d'Eric n'a pas eu lieu.
