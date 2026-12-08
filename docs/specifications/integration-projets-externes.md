# Intégration des projets indépendants à Blobora Portal

**État :** proposition architecturale soumise à validation du mainteneur · **ADR :** 0053 · **Tâche :** CORE-62  
**Dépendances :** contrat de module (ADR 0036–0038), catalogue et signatures (ADR 0045–0047), pilotage par composant (ADR 0048), profils d'applications connectées (ADR 0049), classification/découverte ID-34 (ADR 0052, proposition).

## 1. Objet et périmètre

Ce document définit comment décider si une capacité appartient au noyau, à un module PHP de Portal, à un projet autonome ou à une intégration d'un logiciel tiers ; il décrit ensuite les voies d'intégration actuellement disponibles et les conditions pour parler de compatibilité ou de statut officiel.

Il ne crée pas un nouveau mécanisme générique d'installation, d'exécution ou de supervision de logiciels externes. Il ne modifie pas le contrat runtime du portail. Toute capacité future de déploiement d'applications autonomes devra faire l'objet d'une spécification et d'une décision distinctes.

La classification fonctionnelle des applications, widgets, services et connecteurs relève du chantier ID-34. Le présent document traite de la frontière entre dépôts, de la propriété du code, des contrats d'intégration et de la confiance.

## 2. Choisir le dépôt et la responsabilité

| Situation | Emplacement recommandé | Motif |
|---|---|---|
| Authentification, permissions, registre, catalogue, contrats transversaux | Noyau Portal | Autorité transversale et sécurité |
| Fonction métier qui partage les données, invariants et cycle de vie du portail | Module PHP dans `src/Modules/<Nom>/` | Intégration native au monolithe modulaire |
| Application utilisable seule, moteur réutilisable ou produit à cycle de vie propre | Dépôt indépendant | Autonomie fonctionnelle et versionnement indépendant |
| Adaptateur PHP qui relie Portal à un logiciel tiers | Module PHP ou composant d'intégration, selon son périmètre | Le connecteur appartient à Portal ; le logiciel tiers reste indépendant |
| Logiciel externe avec son propre serveur et sa propre interface | Dépôt du logiciel ; intégration par protocole documenté | Ne pas absorber ni recopier le produit |
| Outil local ou matériel | Projet indépendant et adaptateur contrôlé | Isolation des accès machine et du navigateur |

La décision examine l'autonomie fonctionnelle, la réutilisation hors Portal, le cycle de versionnement, les technologies, les données, les frontières de sécurité et le coût de maintenance. Un simple lien dans le menu ne justifie pas de déplacer le code dans Portal.

## 3. Modèle d'exécution réel de Portal

Portal est actuellement un **monolithe modulaire PHP** :

- le noyau contrôle l'identité, les permissions, le registre, les routes, les services et le cycle de vie des modules ;
- un module PHP est chargé dans le processus PHP du portail et partage ses privilèges, sa base et son environnement ;
- les modules tiers placés dans `extensions/<id>/` ne sont pas un bac à sable : leur activation donne au code les droits du portail ;
- les applications connectées peuvent utiliser le fournisseur OpenID Connect du portail ;
- un module peut proposer un profil d'application connectée au moyen de `ModuleInterface::profilsApplications()` (ADR 0049 / CORE-53).

**Limite importante :** Portal ne fournit pas, à ce stade, un orchestrateur générique capable d'installer, démarrer, arrêter, mettre à jour et superviser n'importe quelle application externe. Ne pas présenter une simple entrée OIDC ou un lien comme une telle capacité.

## 4. Voies d'intégration

### 4.1. Module PHP natif

Un module qui doit participer directement au cycle de vie Portal respecte le contrat décrit dans `docs/DEVELOPPER_UN_MODULE.md` :

- `module.json` est le manifeste déclaratif unique ;
- le code du module reste dans son dossier ;
- le noyau valide la compatibilité, les dépendances, les environnements et les déclarations ;
- les permissions sont contrôlées côté serveur ;
- le module documente les services externes, effets, environnements et dépendances utiles.

Ne pas créer un second manifeste tel que `blobora-module.json`. Les évolutions du manifeste existant sont versionnées et validées par le lecteur strict.

### 4.2. Application indépendante avec connexion à Portal

Une application externe conserve son dépôt, son runtime, ses données et son cycle de publication. Elle peut utiliser le fournisseur d'identité OpenID Connect de Portal si son protocole et ses besoins le permettent.

Le lien SSO ne signifie pas que Portal installe ou exécute l'application. L'administrateur configure l'application connectée et ses URI ; un module peut fournir un profil déclaratif qui propose cette configuration, mais la création reste confirmée par l'administrateur.

Les applications sans OIDC compatible peuvent rester accessibles par un lien externe ou nécessiter un connecteur spécifique. Ne pas contourner les contrôles d'origine, de redirection ou de sécurité du navigateur.

### 4.3. Adaptateur vers un logiciel tiers

Quand un logiciel libre existant répond au besoin, privilégier son API ou son protocole officiel. L'adaptateur Portal ne doit contenir que la traduction nécessaire : authentification, correspondance des données, permissions, erreurs, synchronisation et présentation.

Le logiciel tiers conserve son identité, sa licence et son cycle de vie. Déclarer son nom dans `services_externes` et les effets produits dans `effets` lorsque les champs s'appliquent. Évaluer les licences et obligations de distribution avant de redistribuer du code ou des archives.

### 4.4. Service autonome ou outil local

Un service externe, un agent local ou un matériel connecté nécessite un contrat dédié : protocole, authentification, permissions minimales, gestion des secrets, délais, erreurs, disponibilité, journalisation et mises à jour.

Ne pas lancer une commande, un binaire, un conteneur ou un script à partir de valeurs fournies par un manifeste, un catalogue, une page web ou le navigateur. Les mécanismes de gestion de conteneurs existants ne constituent pas une autorisation générale d'exécuter n'importe quel projet.

## 5. Manifeste, compatibilité et catalogue

Pour les modules PHP, le contrat existant `module.json` demeure la source déclarative. Il porte notamment :

- identité, version, auteur et licence SPDX ;
- compatibilité noyau et version du contrat ;
- dépendances entre modules ;
- liens du projet, dépôt et documentation ;
- services externes et effets ;
- environnements autorisés ;
- distribution ou non-distribution ;
- espace de noms et clé publique pour les modules tiers.

Le catalogue signé distribue des archives de modules selon les règles existantes. Il ne devient pas un registre d'installateurs génériques d'applications autonomes par simple extension de ses entrées.

Pour un projet externe non-PHP, ne pas détourner `module.json` en manifeste d'exécution. Un futur registre de connecteurs ou d'applications autonomes devra être spécifié séparément, réutiliser les principes de provenance et de validation du catalogue, et définir explicitement les capacités qu'il autorise.

## 6. Statuts à ne pas confondre

| Statut | Signification | Ce qu'il ne garantit pas |
|---|---|---|
| Projet indépendant | Projet avec dépôt et cycle de vie propres | Aucune compatibilité Portal |
| Compatible Portal | Respecte un contrat d'intégration et une plage de versions identifiés | Ni approbation de sécurité ni statut officiel |
| Module tiers | Module PHP installé dans `extensions/` | Pas d'isolation ; il peut avoir les privilèges du portail |
| Tiers signé par un auteur approuvé | Provenance et intégrité vérifiées selon les clés approuvées | Pas une revue de code par Blobora |
| Vérifié par Blobora | Archive tierce contresignée par la clé de revue distincte | Ne devient pas un module officiel |
| Module officiel | Module publié sous la responsabilité du projet et signé selon le processus officiel | Ne signifie pas qu'il est distribué : `distribue: false` reste possible |
| Référencé au catalogue | Version présente dans un catalogue signé | La signature du catalogue ne prouve pas l'innocuité du code |

Un logiciel externe peut être une **intégration officiellement prise en charge** sans être lui-même un module PHP officiel. Le statut doit nommer précisément ce qui est approuvé : le logiciel tiers, l'adaptateur Portal, la compatibilité, ou l'archive du module.

## 7. Sécurité et responsabilité

- Le noyau conserve l'autorité sur les permissions et les environnements ; un manifeste ne s'accorde aucun droit.
- Les métadonnées et catalogues sont des entrées non fiables : validation stricte, taille et formats bornés, aucun chargement de code pendant la lecture descriptive.
- Une signature prouve l'origine et l'intégrité selon une clé, pas l'absence de vulnérabilité.
- L'activation d'un module PHP tiers reste une décision de confiance explicite, car il s'exécute avec les privilèges du portail.
- Les secrets ne sont ni inscrits dans les manifestes, ni stockés dans les préférences utilisateur, ni journalisés.
- Les API externes sont appelées côté serveur via les clients contrôlés du portail ; les URL, hôtes, redirections, certificats, délais et réponses sont validés.
- Les opérations ayant des effets externes utilisent les gardes et mécanismes de journalisation du noyau.
- Désactivation, retrait ou incompatibilité ne doivent pas supprimer les données du projet externe.

## 8. Cycle de qualification d'une intégration

1. **Projet identifié** — dépôt, licence, mainteneur, versions et état de maintenance connus.
2. **Architecture qualifiée** — autonomie, responsabilité Portal/tiers, voie d'intégration et contrats identifiés.
3. **Compatible** — tests du contrat et de la plage de versions réussis ; limites documentées.
4. **Revue de confiance** — provenance, dépendances, sécurité, permissions et effets examinés.
5. **Officiel ou pris en charge** — décision explicite du mainteneur sur le périmètre exact de l'approbation.
6. **Publication/catalogue** — uniquement selon le canal adapté : catalogue de modules PHP pour les archives de modules ; pas d'archive d'application autonome sans mécanisme futur validé.
7. **Maintenance** — compatibilité suivie, mises à jour vérifiées, procédure de retrait et état d'abandon documentés.

Les statuts et contrôles doivent être vérifiables et réversibles. Une intégration abandonnée peut être marquée obsolète sans supprimer le dépôt source ni ses données.

## 9. Critères d'acceptation de cette architecture

- Un agent peut expliquer pourquoi une capacité appartient au noyau, à un module natif, à un dépôt indépendant ou à une intégration tierce.
- Une application autonome lancée depuis Portal n'est pas décrite comme installée ou exécutée par Portal si ce n'est pas le cas.
- Le guide ne crée aucun manifeste concurrent de `module.json`.
- Les niveaux de confiance existants restent distincts : officiel, tiers signé, tiers non signé et vérifié par Blobora.
- Les signatures ne sont jamais présentées comme une garantie d'innocuité.
- Aucun manifeste ou catalogue ne peut déclencher l'exécution d'une commande ou d'un installateur.
- Les tests futurs couvrent les compatibilités, les permissions, les refus et les modes dégradés avant toute implémentation.

## 10. Décisions restant à valider

Cette proposition ne décide pas :
- d'un format universel de manifeste pour les applications autonomes ;
- d'un orchestrateur d'applications externes ;
- d'un bac à sable pour les modules PHP tiers ;
- d'un canal de distribution d'applications autres que les modules PHP ;
- d'un statut de certification juridique ou de sécurité.

Chacun de ces sujets nécessitera un besoin concret, une étude et une ADR ou spécification dédiée.
