# Spécification — Blobora Workspace

**Statut :** proposition soumise à validation  
**Périmètre :** noyau, accueil, espaces, widgets et intégration des applications/modules  
**Référence :** ADR 0051

## 1. Objectif

Faire évoluer l'accueil vers un environnement de travail personnalisable, sans remettre en cause le portail modulaire ni imposer un nouveau mode d'exécution aux modules. Workspace propose deux présentations sélectionnables par utilisateur :

- **Mode classique** : tableau de bord composé de widgets et de tuiles organisables.
- **Mode bureau** : environnement à fenêtres, avec applications ouvertes simultanément, dock, barre des tâches et bureaux virtuels.

Le choix du mode ne change ni les routes métier, ni les permissions, ni les données métier. Workspace est une couche de présentation, pas un second portail.

## 2. Principes non négociables

1. **Noyau neutre** : aucune connaissance codée en dur des modules ou de leurs applications.
2. **Compatibilité ascendante** : un module existant fonctionne sans déclarer Workspace ; son comportement classique est conservé.
3. **Mode classique toujours disponible** : le bureau est facultatif, désactivable et réversible.
4. **Une seule source métier** : Workspace présente les routes et capacités des modules ; il ne réimplémente pas leurs écrans ni leurs règles métier.
5. **Sécurité serveur** : une fenêtre, une tuile masquée ou une application absente du dock ne constitue jamais une autorisation.
6. **Préférences personnelles** : dispositions et fenêtres sont propres à l'utilisateur ; aucune préférence personnelle dans le manifeste du module.
7. **Amélioration progressive** : le mode classique reste utilisable sans JavaScript avancé. Si le moteur bureau échoue, le portail reste accessible en classique.
8. **Dépendances maîtrisées** : privilégier PHP, Twig, JavaScript vanilla/htmx. Toute bibliothèque devra être justifiée et revue (licence, sécurité, poids, maintenance).
9. **Pas d'iframe par défaut** : l'intégration native d'une route Blobora est prioritaire. Un cadre n'est admis que pour un cas isolé et explicitement autorisé.
10. **Environnements souverains** : Workspace respecte les restrictions déclarées par les modules (production, préproduction, recette, qualification, développement).

## 3. Vocabulaire

- **Module** : composant installable et autonome du portail.
- **Application** : expérience fonctionnelle proposée par un module, avec une route d'entrée et éventuellement plusieurs vues. Un module peut proposer plusieurs applications.
- **Widget** : bloc compact, consultatif ou actionnable, plaçable dans un tableau de bord ou, si compatible, sur un bureau.
- **Espace** : regroupement de navigation déclaré par un module (ADR 0026).
- **Fenêtre** : instance d'affichage d'une application en mode bureau.
- **Bureau virtuel** : espace logique contenant un ensemble de fenêtres et leur disposition.
- **Shell Workspace** : interface du mode bureau (fond, dock, barre des tâches, fenêtres, sélecteur de bureaux).

Les applications connectées OpenID Connect ne sont pas les applications Blobora : ne pas confondre ces deux notions.

## 4. Expérience utilisateur

### 4.1 Préférence de présentation

Une préférence utilisateur permet de choisir « Page classique » ou « Bureau ». Valeur par défaut : **Page classique**. Le changement de mode est réversible depuis un accès permanent au compte ou aux préférences. Si le bureau est indisponible (JavaScript désactivé, erreur du moteur, écran trop étroit ou compatibilité insuffisante), un repli vers une page classique reste possible.

### 4.2 Mode classique

Le mode classique conserve l'accueil et les espaces existants. L'utilisateur peut :
- déplacer widgets et tuiles dans une grille ;
- choisir une largeur parmi des tailles prédéfinies adaptées aux petits écrans ;
- masquer un widget et le rétablir depuis un catalogue ;
- ajouter plusieurs widgets d'un même module si le contrat l'autorise ;
- réinitialiser la disposition.

Le module reste responsable du contenu, du titre, des données et des permissions du widget. Le noyau ne modifie pas son gabarit. Le catalogue n'affiche que les widgets déclarés, disponibles dans l'environnement et autorisés. Les références à un widget supprimé, désactivé ou inaccessible sont ignorées sans erreur bloquante ; elles pourront être réactivées si le même identifiant stable réapparaît.

### 4.3 Mode bureau

Le bureau permet d'ouvrir une application depuis le dock ou le catalogue, puis de déplacer, redimensionner, minimiser, restaurer, maximiser et fermer sa fenêtre. Il permet de basculer entre fenêtres, de gérer plusieurs bureaux virtuels et de déplacer une fenêtre entre bureaux. La restauration des fenêtres est une préférence personnelle.

Le bureau n'exécute pas des applications arbitraires : il organise uniquement les applications accessibles par le portail. Les routes restent authentifiées et conservent leurs contrôles de permission. Si une route ne peut être présentée dans une fenêtre, elle s'ouvre en page classique/plein écran, sans perte de fonctionnalité.

### 4.4 Mobile et écrans étroits

Sur téléphone, ne pas reproduire des fenêtres flottantes miniatures. Le mode bureau devient une expérience plein écran avec une application au premier plan, un sélecteur des applications ouvertes et une navigation entre bureaux. Le mode classique devient une colonne fluide. Les deux modes restent accessibles.

## 5. Contrats déclaratifs

Les déclarations sont des métadonnées validées, pas du code arbitraire exécuté par le shell.

### 5.1 Widgets

Le contrat de widget existant reste la source de vérité pour son identité, son titre, son gabarit, ses permissions, son ordre et ses données. Workspace pourra lui associer des métadonnées facultatives :
- identifiant stable qualifié par module ;
- tailles autorisées (compact, standard, large), taille initiale et minimale ;
- emplacements autorisés (accueil, espace, bureau) ;
- catégorie et description du catalogue ;
- règle d'instance (unique par défaut, multiple sur déclaration explicite).

Les widgets existants reçoivent des valeurs par défaut et conservent leur ordre actuel tant que l'utilisateur ne personnalise pas sa disposition.

### 5.2 Applications

Un module peut déclarer zéro, une ou plusieurs applications. Chaque déclaration comprend :
- identifiant stable qualifié par module ;
- libellé et description traduisibles ;
- icône issue de l'icône du module, sauf décision ultérieure ;
- route interne d'entrée validée par rapport aux routes du module ;
- ordre/catégorie facultatifs ;
- capacités d'affichage.

Capacités proposées, conservatrices par défaut :

| Capacité | Sens |
|---|---|
| windowable | affichable dans une fenêtre du shell |
| resizable | fenêtre redimensionnable |
| minimizable | fenêtre minimisable |
| multi_instance | plusieurs fenêtres de cette application |
| fullscreen | peut demander un affichage plein écran |
| mobile_mode | prise en charge du mode mobile plein écran |
| state_restore | accepte la restauration de son état de présentation |
| preferred_size / minimum_size | dimensions indicatives bornées par le shell |

Une déclaration absente signifie « application ouvrable en navigation classique », jamais « autorisée dans une fenêtre ». Une application non compatible fenêtre est ouverte en page classique.

Les paramètres ne peuvent injecter HTML, JavaScript, URL externe ou origine arbitraire dans le shell. Routes et capacités sont validées côté serveur.

### 5.3 Évolution du contrat

La spécification ne fixe pas encore les signatures PHP définitives. La réalisation proposera une extension facultative et rétrocompatible de ModuleInterface/ModuleAbstrait, ou un contrat dédié exposé par le registre, selon les règles de l'ADR 0048. Le manifeste module.json ne devient pas un conteneur de configuration d'interface détaillée.

Le contrat ne sera incrémenté qu'en cas de rupture réelle ; les valeurs neutres de ModuleAbstrait préserveront les modules anciens.

## 6. Architecture cible

**Noyau :**
- assemble les déclarations de widgets et d'applications ;
- filtre selon permissions, état du module et environnement ;
- fournit les préférences et la persistance des dispositions ;
- expose des routes de lecture/écriture des préférences, protégées par authentification, CSRF et validation ;
- rend le shell classique ou le shell bureau ;
- contrôle les limites de données et les versions du schéma de préférences.

**Module :**
- déclare ses widgets et applications ;
- fournit routes et gabarits ;
- vérifie ses permissions sur chaque requête ;
- reste responsable de son état métier et de la sauvegarde des formulaires ;
- n'a pas à connaître le moteur de fenêtres ni à dépendre de Workspace.

**Client Workspace :**
- gère les interactions de présentation ;
- transmet les changements de disposition au noyau ;
- ne décide jamais de l'accès à une route ;
- ne stocke aucune donnée métier ni aucun secret dans l'état des fenêtres.

### 6.1 Présentation des applications

Ordre de préférence :
1. **Rendu natif intégré** : le shell affiche une route interne avec un contrat de contenu/fragment explicite, sans dupliquer les contrôleurs métier.
2. **Navigation classique** : l'application s'ouvre dans la page complète lorsque le rendu intégré n'est pas pris en charge.
3. **Cadre isolé** : réservé à un service externe ou à un cas justifié, avec origine explicitement autorisée, politique CSP et permissions minimales. Aucune URL libre fournie par un module tiers.

L'iframe n'est pas la solution générique pour les routes internes : elle compliquerait sessions, accessibilité, navigation, formulaires, sécurité et redimensionnement. La première version du bureau peut limiter les applications intégrables à celles explicitement déclarées compatibles.

## 7. Persistance des préférences

Les préférences personnelles peuvent comprendre : mode choisi, ordre/position/taille des widgets, widgets masqués, bureaux nommés, fenêtre active, état d'ouverture, position/dimensions/état des fenêtres, bureau associé et état de présentation propre à une application si déclaré.

La persistance est côté serveur, liée à l'identifiant du compte, avec API idempotente et validation stricte. Un stockage local temporaire peut servir de cache d'interaction, mais n'est pas la source de vérité.

Le schéma reste à trancher en conception détaillée : table dédiée avec JSON versionné ou autre modèle relationnel. Il devra respecter DATABASE.md (migrations, index, taille maximale, suppression/portabilité lors de la fermeture d'un compte).

Les préférences sont versionnées. Une migration de format est non destructive ; une disposition illisible ou obsolète revient à une disposition par défaut, sans bloquer la connexion.

Aucune donnée de formulaire, contenu métier, jeton, secret, URL sensible ou donnée personnelle ne doit être conservée dans la session de fenêtres.

## 8. Sécurité, permissions et confidentialité

- Toute route d'application continue de vérifier les permissions côté serveur.
- Les API de préférences vérifient que l'utilisateur ne modifie que ses préférences, appliquent CSRF, limites de taille, validation de schéma et protection contre les écritures concurrentes.
- Les identifiants sont résolus depuis le registre actif ; un client ne peut inventer une route ou une permission.
- Les modules tiers ne déclarent aucun script arbitraire exécuté par le shell.
- Les origines externes sont interdites par défaut ; toute exception est explicite et limitée.
- Les fenêtres ne conservent pas de réponses HTML sensibles dans un stockage persistant client.
- Fermer une fenêtre ne ferme pas la session et ne garantit pas la sauvegarde d'un formulaire.
- Les préférences sont supprimables avec le compte selon la politique de conservation du noyau.
- Workspace ne modifie ni permissions OIDC, ni rôles, ni profils d'applications connectées.

## 9. Accessibilité et ergonomie

Toutes les actions de fenêtre doivent être accessibles au clavier, avec focus visible et tabulation cohérente. Le glisser-déposer ne peut être le seul moyen d'action : proposer des commandes accessibles pour déplacer, redimensionner, changer de bureau et restaurer. Respecter la réduction des animations, annoncer les changements aux technologies d'assistance et respecter les règles d'accessibilité du portail. Le mode classique demeure une alternative complète.

## 10. Performance et robustesse

Le chargement initial ne charge pas le contenu de toutes les applications. Les widgets restent légers (ADR 0026). Les fenêtres non visibles peuvent suspendre leurs rafraîchissements non essentiels ; aucun polling permanent sans besoin explicite. Une erreur de widget ou d'application n'empêche pas les autres éléments de fonctionner. Les sauvegardes sont regroupées et temporisées, pas déclenchées à chaque pixel. Le shell doit fonctionner sur des appareils modestes et proposer une récupération/réinitialisation en mode classique.

## 11. Compatibilité et migration

Aucune migration métier existante n'est requise pour la seule spécification. Les modules existants restent utilisables en classique. Les widgets existants conservent leur ordre par défaut. Les URL et routes métier ne changent pas. Les identifiants de widgets/applications sont stables ; une suppression ou un renommage traite les préférences orphelines. Les applications connectées OIDC restent inchangées.

## 12. Découpage de réalisation proposé

Le chantier est suivi dans la roadmap du noyau sous les identifiants CORE-54 à CORE-61. L'ordre des lots est le suivant :

1. **Workspace-01 — Spécification et architecture** : CORE-42? Non — tâche documentaire déjà livrée par la PR #88, puis arbitrages et acceptation de l'ADR 0051 par la PR #90. Aucun code fonctionnel.
2. **CORE-54 — Prototype et évaluation du moteur** : démonstrateur isolé, comparaison des bibliothèques et décision documentée avant tout choix de dépendance.
3. **CORE-55 — Préférences et persistance** : modèle versionné, stockage par utilisateur et par accueil/espace, API sécurisée.
4. **CORE-56 — Disposition classique personnalisable** : grille, déplacement, tailles, catalogue, masquage et réinitialisation des widgets.
5. **CORE-57 — Shell classique** : intégration progressive dans l'accueil et les espaces, avec repli classique.
6. **CORE-58 — Contrat applicatif** : déclarations, capacités, validation et rendu intégré rétrocompatible.
7. **CORE-59 — Shell bureau minimal** : fenêtres, dock, barre des tâches et ouverture des applications compatibles.
8. **CORE-60 — Bureaux virtuels et restauration** : organisation multi-bureaux et restauration configurable.
9. **CORE-61 — Finalisation** : mobile, accessibilité, performances, sécurité et non-régression.

Chaque lot fera l'objet d'une tâche identifiée, d'une PR dédiée et de critères d'acceptation. Les tâches CORE-54 à CORE-61 sont inscrites dans la roadmap comme travaux « à placer » ; elles ne sont pas ajoutées au sprint en cours. Leur activation se fera séparément, dans le respect des règles de sprint et après accord du mainteneur. Le mode bureau n'est pas un prérequis aux modules.

## 13. Arbitrages fonctionnels validés le 7 décembre 2026

Les six questions soumises au mainteneur ont été tranchées. Les décisions suivantes font partie du périmètre validé de Workspace :

1. **Portée des dispositions** — Chaque accueil et chaque espace possède sa propre disposition. Un même widget peut donc être présent dans plusieurs espaces avec une position et une taille différentes.
2. **Instances de widgets** — Une seule instance d'un widget est autorisée par défaut dans un espace donné. Le multi-instance est possible uniquement si le widget le déclare explicitement et fournit les éléments nécessaires pour distinguer/configurer ses instances.
3. **Instances d'applications** — Une seule fenêtre par application est autorisée par défaut. Le multi-instance est possible uniquement si l'application le déclare explicitement.
4. **Restauration du bureau** — Workspace mémorise les bureaux virtuels, les fenêtres précédemment ouvertes et leur géométrie. Une préférence utilisateur permet de choisir entre la réouverture automatique des applications et la restauration de la structure du bureau sans relancer les applications.
5. **Premières intégrations natives** — La première intégration cible les écrans internes simples dont les routes peuvent être adaptées au contrat de contenu intégré sans refonte générale des gabarits. Les autres applications restent accessibles par navigation classique jusqu'à leur éventuelle adaptation. Les modules ne doivent pas dépendre de Workspace.
6. **Moteur de grille et de fenêtres** — Aucun choix de bibliothèque n'est arrêté à ce stade. Un prototype minimal et une comparaison des solutions légères précéderont le choix entre bibliothèque et implémentation maison. L'évaluation couvrira notamment performances, accessibilité, maintenance, licence, poids et dépendances.

Ces arbitrages ne figent pas les signatures PHP, le schéma de persistance ni la technologie du moteur. Ces choix relèvent de la conception détaillée et des prototypes des lots concernés.

## 14. Critères d'acceptation de la spécification

- [x] Les deux modes et leur comportement mobile sont décrits.
- [x] La distinction module/application/widget/espace est explicite.
- [x] Les responsabilités noyau/modules/client sont séparées.
- [x] Sécurité, permissions, persistance et accessibilité sont définies.
- [x] La compatibilité des modules existants est garantie en mode classique.
- [x] Les dépendances et choix de stockage non décidés sont signalés.
- [x] Les six arbitrages fonctionnels sont validés ; les choix techniques différés sont explicitement identifiés.

