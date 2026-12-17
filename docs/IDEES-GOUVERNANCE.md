# Gouvernance et pilotage des boîtes à idées

## Objectif

Les registres d'idées de Blobora Portal sont un portefeuille de propositions et de connaissances, pas une seconde roadmap. Ils doivent permettre de conserver les propositions sans perdre leur origine, de choisir le bon périmètre architectural, de préparer les études et de décider quoi transformer en spécification ou en travail planifié.

Cette gouvernance reprend et adapte les principes de Blobora Project Template :
- `docs/IDEAS-AND-KNOWLEDGE.md` — mémoire des idées, ressources et enseignements ;
- `docs/IDEAS-REGISTER-TEMPLATE.md` — structure des fiches ;
- `docs/ARCHITECTURE-PLACEMENT.md` — qualification des frontières de projet.

Les documents du template restent les références méthodologiques générales. Cette note précise leur application aux deux registres de Portal.

## Deux registres, deux provenances

- `IDEES.md` conserve les propositions d'Eric et les idées dont il est explicitement l'auteur.
- `IDEES_IA.md` conserve exclusivement les propositions spontanées de l'assistant IA.
- Une idée co-construite doit préciser la provenance de la proposition initiale et distinguer les enrichissements ultérieurs. En cas d'ambiguïté d'attribution, ne pas déplacer ni réattribuer l'entrée : demander confirmation.
- Une inspiration issue d'un projet tiers est une référence externe, pas une idée originale. La source et son rôle doivent être indiqués.
- Les identifiants historiques restent stables. Un identifiant retiré ou écarté n'est jamais réutilisé.

Les deux registres suivent le même modèle de qualification et de pilotage, sans jamais être fusionnés.

## Trois dimensions indépendantes

Chaque proposition est qualifiée selon trois axes distincts. Aucun axe ne doit être déduit automatiquement des deux autres.

### 1. Nature et emplacement architectural

| Code | Qualification | Emplacement pressenti |
|---|---|---|
| `CORE` | Capacité transversale indispensable au fonctionnement, à la sécurité ou à l'orchestration de Portal | Dépôt `Blobora-Portal`, noyau |
| `MODULE` | Fonction métier intégrée au cycle de vie, aux données et aux contrats de Portal | Module natif, généralement dans `Blobora-Portal/modules/<module>/` |
| `PROJECT` | Application, moteur, outil ou service autonome, réutilisable indépendamment ou avec son propre cycle de vie | Dépôt indépendant existant ou à proposer |
| `ADAPTER` | Adaptateur ou connecteur reliant Portal à un projet autonome | Dépôt du projet concerné ou emplacement d'intégration justifié |
| `INTEGRATION` | Intégration d'un logiciel tiers sans réécrire son cœur | Dépôt responsable de l'intégration ; adaptateur ou module selon le contrat |
| `CROSS` | Capacité qui traverse plusieurs domaines ou projets et dont la frontière reste à qualifier | À arbitrer : contrat commun, noyau, projet partagé ou combinaison |

La qualification décrit une responsabilité, pas une décision irrévocable. Une entrée peut avoir plusieurs dépôts concernés, mais un responsable principal doit être identifié dès que possible.

Un module n'exige pas automatiquement un dépôt séparé. À l'inverse, le fait qu'une application soit accessible depuis Portal ne signifie pas qu'elle doit être exécutée dans son processus ou intégrée à son dépôt.

### 2. Maturité de la proposition

| État | Signification |
|---|---|
| `RAW` — idée brute | Formulation initiale conservée ; besoin encore peu explicité |
| `CLARIFY` — à préciser | Questions de périmètre, utilisateurs ou résultats attendus ouvertes |
| `STUDY` — à étudier | Recherche d'existant, faisabilité, licences, risques ou alternatives à mener |
| `QUALIFIED` — qualifiée | Besoin et frontière architecturale suffisamment compris ; décisions restantes explicites |
| `READY` — prête à spécifier | Périmètre, responsable et prérequis suffisamment clairs pour proposer une spécification |
| `DEFERRED` — différée | Proposition conservée, mais non prioritaire ou bloquée par une dépendance |
| `REJECTED` — écartée | Proposition non retenue, avec date et justification |
| `CONVERTED` — convertie | Besoin repris dans un artefact de référence ; lien obligatoire vers celui-ci |

La maturité ne signifie ni approbation ni engagement de réalisation.

### 3. Priorité et statut de réalisation

La priorité est un arbitrage de portefeuille, distinct de la maturité :
- `HIGH` — priorité haute ;
- `NORMAL` — priorité normale ;
- `LOW` — priorité basse ;
- `UNSET` — non arbitrée.

Le statut de réalisation reste séparé : non démarrée, planifiée, en cours, réalisée, suspendue ou abandonnée, selon les artefacts du projet. Une proposition peut être hautement prioritaire mais insuffisamment mûre ; une idée prête à spécifier peut rester sans priorité.

Aucune priorité ne doit être inventée par un agent. Celui-ci peut proposer un ordre argumenté, explicitement présenté comme recommandation, soumis à l'arbitrage du mainteneur.

## Fiche de pilotage d'une idée

Lors de sa qualification, chaque entrée reçoit progressivement les informations suivantes, sans effacer ni réécrire la proposition initiale :

- **Origine / attribution** : Eric, assistant IA, co-construction explicitée, contributeur ou source externe.
- **Nature** : `CORE`, `MODULE`, `PROJECT`, `ADAPTER`, `INTEGRATION` ou `CROSS`.
- **Dépôt(s) concerné(s)** : dépôt existant, dossier pressenti ou « à déterminer ».
- **Responsable pressenti** : projet ou composant qui porte le besoin et sa maintenance.
- **Maturité** : état défini ci-dessus.
- **Priorité** : haute, normale, basse ou non arbitrée.
- **Dépendances** : autres idées, capacités du noyau, projets tiers ou décisions.
- **Prochaine étape / décision attendue** : action utile la plus proche, sans la transformer automatiquement en tâche.
- **Justification et incertitudes** : critères déterminants, risques et points à vérifier.
- **Liens** : recherche, ADR, besoin, spécification, jalon, issue, PR ou livrable.

Les informations inconnues sont indiquées comme telles. Une qualification indicative doit être identifiée comme proposition de l'assistant et ne devient pas une décision validée par sa seule présence dans le registre.

## Processus de traitement

1. **Capture** — enregistrer la proposition dans le registre correspondant à son origine, avec un identifiant stable et une formulation fidèle.
2. **Clarification** — comprendre le besoin, les utilisateurs, le résultat attendu et les limites sans figer prématurément une solution.
3. **Qualification architecturale** — examiner les dépôts existants et appliquer la grille de `docs/ARCHITECTURE-PLACEMENT.md`.
4. **Étude** — rechercher les solutions existantes, leur maturité, leur maintenance, leurs licences, leur sécurité, leurs coûts d'intégration et les alternatives non retenues. Relier les fiches de recherche au lieu de dupliquer leur contenu.
5. **Regroupement et dépendances** — identifier les propositions proches, les socles communs, les prérequis et les risques de doublons. Ne pas fusionner des identifiants ni perdre leur provenance.
6. **Recommandation** — préparer un ordre de traitement argumenté, avec incertitudes et arbitrages nécessaires.
7. **Arbitrage** — le mainteneur valide la priorité, la destination et les décisions structurantes.
8. **Conversion** — après accord, transférer le travail dans les spécifications et roadmaps du dépôt responsable ; conserver l'entrée historique et le lien vers l'artefact résultant.

## Règles de frontière et de décision

- Ne pas créer de dépôt pour une fonctionnalité fortement couplée, un simple widget ou une bibliothèque interne sans autonomie démontrée.
- Réutiliser les dépôts et contrats existants lorsqu'ils couvrent le besoin.
- Un projet indépendant peut être relié à Portal par un adaptateur et un contrat public versionné.
- Avant une nouvelle dépendance structurante, un nouveau dépôt, un déplacement de responsabilité, une modification de contrat public ou une évolution de sécurité/données, présenter les options et demander l'accord du mainteneur.
- Les catégories et destinations restent provisoires tant qu'elles n'ont pas été arbitrées.
- Ne pas lancer de développement sur la seule base d'une idée capturée ou qualifiée.

## Organisation et volume

Les fichiers `IDEES.md` et `IDEES_IA.md` restent les registres canoniques et les points d'entrée.

Pour `IDEES.md`, depuis le 17/12/2026 :

- la page principale ne contient, par idée, qu'un résumé court, la case ☐/☑ (non faite / faite), le logo d'avancement et la ligne origine, nature, maturité, priorité ;
- le détail est dans une fiche par idée, `docs/idees/ID-xx-nom-court.md`, sur le modèle de [ID-49](idees/ID-49-scolarite.md) : en-tête de pilotage, puis sections numérotées ;
- logos : 💡 en réflexion, 🚧 basculée en développement et pas encore terminée, ✅ réalisée, ⊘ écartée. Seules les idées réalisées sont cochées ;
- une nouvelle idée crée sa fiche et sa ligne dans la même PR, et met à jour les compteurs et le sommaire.

`IDEES_IA.md` garde son format : synthèse, puis propositions détaillées.

Les registres ne remplacent pas :
- la roadmap, qui ordonne le travail approuvé ;
- les spécifications, qui décrivent le comportement à valider ;
- les ADR, qui consignent les décisions architecturales ;
- les fiches de recherche, qui documentent les composants et projets étudiés ;
- les issues et PR, qui suivent l'exécution.

## Responsabilités des agents IA

L'agent peut capturer ses propres propositions dans `IDEES_IA.md), proposer une qualification et préparer des études. Il doit préserver strictement les attributions, distinguer faits et hypothèses, signaler les risques et ne pas présenter une suggestion comme une décision.

Pour une idée d'Eric, l'agent peut enrichir l'analyse et proposer une classification dans `IDEES.md`, mais doit distinguer clairement la proposition d'origine des ajouts analytiques. Il ne modifie pas silencieusement le besoin, ne change pas sa provenance et ne crée pas de dépôt ou de spécification sans l'arbitrage requis.

## Historique

- 2026-12-09 — Création de la gouvernance commune des registres, adaptée du template Blobora Project Template.
- 2026-12-17 — Une fiche par idée dans `docs/idees/` ; `IDEES.md` ne garde que les résumés et l'avancement (demande d'Eric).
