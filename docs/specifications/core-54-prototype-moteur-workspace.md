# CORE-54 — Prototype et évaluation du moteur Workspace

**Statut :** spécification de tâche proposée ; aucun moteur ni aucune dépendance retenus  
**Composant :** noyau (prototype isolé, hors intégration produit)  
**Dépend de :** Workspace-01 ☑ — spécification et ADR 0051 acceptées  
**Roadmap :** `noyau/ROADMAP.md` · tâche CORE-54  
**Périmètre parent :** `docs/specifications/blobora-workspace.md` §§4, 6, 9 et 10

---

## 1. Objectif

Construire un démonstrateur technique isolé permettant de décider, sur des éléments reproductibles, comment réaliser les interactions de grille du mode classique et les fenêtres du mode bureau de Blobora Workspace.

La tâche doit répondre à deux questions distinctes :

1. Quel mécanisme convient à la grille de widgets (placement, déplacement, tailles prédéfinies et adaptation responsive) ?
2. Quel mécanisme convient aux fenêtres du bureau (déplacement, redimensionnement, minimisation, maximisation, focus et bureaux virtuels) ?

Une même bibliothèque peut répondre aux deux besoins, mais ce n'est pas une exigence. Il est également possible de retenir une bibliothèque pour une partie et une implémentation Blobora pour l'autre.

**CORE-54 ne réalise pas Workspace dans le portail.** Aucun écran existant, contrat PHP, route métier, schéma SQL ou module ne doit être modifié pour intégrer le prototype. Aucun choix technologique n'est considéré comme acquis avant la revue des résultats et la validation du mainteneur.

## 2. Principes et contraintes

- Prototype autonome, facilement lançable et supprimable, sans migration ni modification de données du portail.
- Réutiliser les conventions, outils et versions déjà présents dans le dépôt lorsque cela est pertinent ; ne pas ajouter de dépendance à l'application principale pour les besoins de l'évaluation.
- Évaluer les bibliothèques sur leurs versions stables identifiées au moment du test. Consigner version, licence, date de consultation et références officielles.
- Ne pas confondre une bibliothèque de glisser-déposer avec un gestionnaire complet de fenêtres : documenter précisément les fonctions fournies et celles qui restent à développer.
- Ne pas utiliser d'iframe pour simuler l'intégration des routes internes. Le prototype emploie des contenus fictifs représentatifs.
- Aucune donnée métier, donnée personnelle, session, secret ou contenu de formulaire réel dans les scénarios.
- Le clavier et les technologies d'assistance sont des critères de conception, pas une amélioration facultative.
- Le prototype doit fonctionner avec JavaScript activé dans les navigateurs réellement supportés par le projet ; la stratégie de repli du produit sera traitée dans les lots ultérieurs.
- Éviter les optimisations prématurées et les dépendances transitives non nécessaires.

## 3. Périmètre du démonstrateur

### 3.1. Grille classique

Le démonstrateur présente plusieurs widgets fictifs de contenus et dimensions variés. Il permet de tester :

- disposition en grille responsive sur grand écran, tablette et téléphone ;
- déplacement des widgets ;
- tailles prédéfinies (compacte, standard, large), sans redimensionnement libre si celui-ci n'est pas nécessaire ;
- contraintes de placement et comportement lors de la réorganisation ;
- masquage et réintégration d'un widget depuis une liste ;
- sérialisation puis restauration d'une disposition ;
- comportement lorsque le nombre de widgets augmente.

Le prototype ne reproduit pas le catalogue fonctionnel du portail ni ses permissions.

### 3.2. Fenêtres du bureau

Le démonstrateur présente plusieurs applications fictives sous forme de fenêtres. Il permet de tester :

- ouverture et fermeture ;
- déplacement et redimensionnement ;
- minimisation, restauration et maximisation ;
- ordre d'empilement, focus et fenêtre active ;
- limites de déplacement et comportement aux bords de l'écran ;
- dock ou barre des tâches minimale ;
- plusieurs bureaux virtuels et déplacement d'une fenêtre entre bureaux ;
- sérialisation puis restauration de l'état de présentation ;
- comportement sur écran étroit, sans tenter de reproduire des fenêtres flottantes miniatures.

Le contenu des fenêtres est statique ou simulé. Le démonstrateur ne charge pas de route authentifiée du portail.

### 3.3. Scénarios transversaux

- Rechargement de la page et restauration depuis un état JSON versionné.
- État invalide, incomplet ou contenant une référence inconnue : récupération sûre avec valeurs par défaut.
- Plusieurs dizaines d'éléments afin de repérer les dégradations manifestes.
- Navigation clavier sans glisser-déposer, focus visible et annonces pertinentes aux technologies d'assistance.
- Préférence de réduction des animations.
- Interaction tactile et pointeur.
- Absence ou désactivation d'une fonctionnalité : le démonstrateur reste utilisable et explique la limite.

## 4. Familles de solutions à comparer

La sélection finale des candidats est faite au début de la tâche après inventaire des versions, de la maintenance et des licences. La liste ci-dessous constitue une base de recherche, pas une présélection ni une recommandation.

| Besoin | Familles / exemples à examiner | Points de vigilance |
|---|---|---|
| Grille et placement | bibliothèques de dashboard/grille, par exemple GridStack ou solutions équivalentes | poids, responsive, tailles discrètes, clavier, persistance, dépendances |
| Interaction de déplacement/redimensionnement | bibliothèques d'interaction, par exemple Interact.js ou solutions équivalentes | ne fournit pas nécessairement le shell, le focus ou la gestion des fenêtres |
| Fenêtres et bureaux | gestionnaires de fenêtres web, par exemple Golden Layout ou solutions équivalentes | modèle d'onglets/panneaux parfois différent de fenêtres libres, accessibilité, complexité |
| Implémentation maison | API DOM/CSS et événements natifs, avec code limité | coût réel de maintenance, robustesse tactile/clavier, tests et cas limites |

Les candidats peuvent être écartés avant implémentation si leur licence est incompatible, leur maintenance insuffisante, leur dépendance trop lourde ou leur modèle fonctionnel inadapté. Les versions et licences doivent être vérifiées sur les sources officielles et consignées dans le rapport.

## 5. Protocole d'évaluation

Pour chaque candidat conservé :

1. Relever le dépôt officiel, la documentation, la version stable, la date de dernière activité pertinente, la licence et les dépendances.
2. Réaliser le même scénario fonctionnel minimal, sans personnalisation favorisant un candidat.
3. Mesurer le poids transféré (bibliothèque et dépendances, compressé et non compressé), le nombre de dépendances directes/transitives et le coût de chargement.
4. Tester la fluidité des interactions avec des jeux de 10, 30 et 60 éléments, en notant les anomalies et les différences observables plutôt qu'en extrapolant un score universel.
5. Tester clavier, focus, lecteurs d'écran lorsque l'environnement le permet, tactile, réduction des animations et tailles d'écran.
6. Tester la sauvegarde/restauration d'un état JSON, y compris les données anciennes ou invalides.
7. Documenter les adaptations nécessaires, les limites, le code spécifique restant à maintenir et le risque de verrouillage technique.

Les conditions de mesure (machine, navigateur, résolution, nombre d'éléments, mode de build) sont notées afin que les résultats puissent être reproduits. Les mesures comparatives sont réalisées dans le même environnement.

## 6. Grille de décision

Chaque candidat est évalué qualitativement selon les critères suivants. Les observations et preuves priment sur une note globale ; une pondération éventuelle doit être justifiée dans le rapport.

| Critère | Question à trancher |
|---|---|
| Adéquation fonctionnelle | Couvre-t-il réellement les interactions attendues, sans détourner le produit vers un autre modèle d'interface ? |
| Poids et chargement | Quel coût ajoute-t-il au chargement initial et aux interactions ? |
| Performance | Reste-t-il utilisable avec plusieurs dizaines d'éléments ? |
| Accessibilité | Les actions sont-elles réalisables au clavier ? Le focus et les annonces sont-ils maîtrisables ? |
| Responsive et tactile | Le comportement est-il cohérent sur les écrans étroits et les interactions tactiles ? |
| Maintenance | Le projet est-il actif, documenté, testé et compatible avec la durée de vie attendue de Blobora ? |
| Licence | La licence et les obligations sont-elles compatibles avec la distribution du portail ? |
| Dépendances | Combien de dépendances et quelle surface de maintenance/sécurité introduit-il ? |
| Extensibilité | Peut-on ajouter les besoins Blobora sans fork ni surcharge fragile ? |
| Repli et résilience | Peut-on conserver une présentation classique si le moteur échoue ou n'est pas disponible ? |
| Coût maison | Quelle quantité de code spécifique faudrait-il écrire et maintenir si aucune bibliothèque n'est retenue ? |

Aucun candidat ne peut être retenu s'il présente une incompatibilité de licence, une impossibilité d'assurer les parcours clavier essentiels ou une dépendance critique non acceptable.

## 7. Livrables attendus

- Un prototype isolé couvrant les scénarios des §§3.1 à 3.3, dans un emplacement explicitement documenté.
- Un moyen reproductible de l'exécuter et de relancer les mesures.
- Un tableau comparatif daté des candidats effectivement testés et des candidats écartés avec leur motif.
- Un relevé des versions, licences, dépendances et sources officielles consultées.
- Un rapport de mesures et d'observations, comprenant les limites et les adaptations nécessaires.
- Une recommandation motivée : bibliothèque commune, bibliothèques distinctes, implémentation maison, ou report motivé si les preuves sont insuffisantes.
- Une proposition d'architecture d'intégration et de stratégie de repli pour les lots suivants, sans l'implémenter.
- Une mise à jour de la roadmap et de `ACCEPTANCE_TESTS.md` avec les résultats réels.

## 8. Critères « fini quand »

- [ ] Les scénarios de grille et de fenêtres sont reproductibles dans un prototype isolé.
- [ ] Les familles de solutions pertinentes ont été examinées et les candidats réellement testés sont identifiés avec leurs versions et licences.
- [ ] Les performances et le poids sont comparés dans des conditions identiques et documentées.
- [ ] Les parcours clavier, focus, responsive, tactile et réduction des animations ont été évalués ; les limites sont consignées.
- [ ] Les dépendances directes et transitives, la maintenance et les risques de licence sont documentés.
- [ ] Les limites des bibliothèques sont distinguées des fonctions qui nécessiteraient du code Blobora.
- [ ] Une recommandation argumentée et une stratégie de repli sont présentées.
- [ ] Aucun moteur ni aucune dépendance n'est intégré à l'application principale sans décision explicite distincte.
- [ ] La revue du mainteneur valide le rapport et la recommandation.

## 9. Hors périmètre

- Intégration du moteur dans le noyau ou dans les gabarits existants.
- Contrat PHP définitif des widgets ou applications.
- Schéma SQL et API de persistance des préférences (CORE-55).
- Déclaration ou adaptation de modules existants.
- Authentification, permissions métier ou intégration OIDC dans les fenêtres.
- Réalisation des shells classique et bureau (CORE-56 à CORE-60).
- Finalisation mobile, accessibilité et durcissement du produit (CORE-61).

## 10. Passage à la suite

À l'issue de CORE-54, la décision validée devient une contrainte d'architecture pour CORE-55 à CORE-61. Si aucune solution ne satisfait les critères, la tâche peut recommander une implémentation maison limitée ou un prototype complémentaire ; elle ne doit pas forcer un choix par défaut.

Le démarrage de CORE-54 nécessite son ajout au sprint actif conformément aux règles de `CURRENT_SPRINT.md` et l'accord explicite du mainteneur. La présente spécification documentaire ne vaut pas activation de la tâche ni autorisation de commencer son prototype.
