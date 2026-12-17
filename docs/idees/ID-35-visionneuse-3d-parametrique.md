# ID-35 — Blobora 3D Viewer : visionneuse 3D et configurateurs paramétriques

> **Origine :** Eric (auteur par défaut du registre) ; date non consignée.  
> **Adaptation :** mise en fiche le 17/12/2026 au format commun des idées ; le texte d'origine est conservé.  
> **Nature :** composant transversal, à qualifier. **Maturité :** non qualifiée. **Priorité :** non arbitrée.  
> **Titre d'origine :** Blobora 3D Viewer : visionneuse 3D intégrée et configurateurs paramétriques.

---

## 1. Présentation et objectifs

Créer un composant transversal de Blobora Portal permettant aux modules d'afficher, manipuler, configurer et, à terme, assembler des objets 3D. Le composant doit être générique, réutilisable et indépendant du module consommateur, du format source et du moteur de génération géométrique. Première application envisagée : Blobora Slot Racing (châssis, supports, pièces de piste, loopings et assemblages).

## 2. Vision et objectifs

Intégrer directement dans Blobora Portal une véritable expérience de visualisation et de conception 3D interactive, et non une simple visionneuse de fichiers STL ou STEP. Les modules doivent pouvoir déclarer des objets visualisables et, lorsque cela est pertinent, leurs paramètres de conception. Les changements de paramètres doivent mettre à jour la géométrie réelle du modèle en direct, sans se limiter à déformer une image ou une prévisualisation.

Le composant doit pouvoir servir à d'autres domaines que le Slot Racing : pièces imprimées en 3D, supports, objets issus de rétro-ingénierie, assemblages mécaniques et futurs modules de conception.

## 3. Visionneuse 3D intégrée au Portal

Prévoir une zone de visualisation 3D intégrable dans les interfaces des modules, avec au minimum :

- rotation de l'objet à la souris ou au doigt ;
- zoom avant/arrière ;
- déplacement de la caméra ;
- vues prédéfinies : dessus, dessous, face et profil ;
- grille et repères XYZ ;
- affichage des dimensions et mesures ;
- affichage avec ou sans matériaux ;
- mode filaire ;
- réinitialisation de la caméra.

L'interface doit être utilisable sur ordinateur et adaptée aux interactions tactiles sur smartphone/tablette. La visionneuse est un composant Portal transversal, pas une fonctionnalité codée en dur dans Blobora Slot Racing.

## 4. Configuration paramétrique en direct

Associer à un objet une interface de paramètres générique pouvant proposer, selon la déclaration du module :

- champs numériques avec unités et valeurs ;
- curseurs (sliders) avec bornes et pas ;
- cases à cocher pour activer/désactiver des options ;
- boutons ou choix exclusifs pour des variantes ;
- listes de choix et options de configuration ;
- contraintes, bornes, valeurs par défaut et dépendances entre paramètres ;
- mise à jour immédiate de la géométrie lorsque la valeur change.

Exemple détaillé : configurateur de châssis de voiture slot racing.

Paramètres et comportements envisagés :

- **Empattement** : champ ou curseur, par exemple 65 à 120 mm ; quand il augmente, les essieux s'écartent et le châssis s'allonge.
- **Largeur** : choix en nombre de plots, par exemple 4, 6 ou 8 plots ; les longerons et supports associés s'adaptent.
- **Plots LEGO** : case à cocher ; leur activation ajoute les plots avec positionnement et entraxe normalisés, leur désactivation rend les surfaces lisses.
- **Position du moteur** : choix avant/arrière ; le logement et les fixations changent de position en conséquence.

Le modèle doit rester géométriquement cohérent : modifier une valeur doit recalculer les parties concernées et respecter les relations mécaniques définies par le module. Il ne s'agit pas d'une simple mise à l'échelle globale.

## 5. Architecture générique et responsabilités

Prévoir trois niveaux clairement séparés :

1. **Blobora Portal — Blobora 3D Viewer** : composant générique de rendu, navigation caméra, affichage, interactions communes et cycle de vie de la scène.
2. **Interface de configuration** : génération des champs, curseurs, cases à cocher, choix, unités, contraintes, dépendances et transmission des valeurs au moteur géométrique.
3. **Modules consommateurs** : déclaration des objets, paramètres, règles géométriques, variantes et éventuelles contraintes métier.

Le module Slot Racing déclare ses objets et leurs paramètres ; Portal fournit l'expérience commune de visualisation et de configuration. Un autre module doit pouvoir réutiliser le même composant sans dépendance au vocabulaire ou aux règles du Slot Racing.

Le composant doit rester indépendant :
- du format de fichier source ;
- du moteur de génération ou de calcul géométrique ;
- du module consommateur ;
- du domaine métier ;
- de la stratégie de calcul (navigateur ou traitement en arrière-plan).

Les contrats d'intégration doivent être documentés. Les modules déclarent leurs besoins et fournissent les données ou adaptateurs nécessaires ; le noyau Portal contrôle les autorisations, les ressources et les capacités disponibles. Ne pas coupler la visionneuse aux structures internes d'un module.

## 6. Technologies et stratégie de génération

Architecture web envisagée :

| Technologie / format | Rôle envisagé |
|---|---|
| Three.js | Affichage et manipulation des scènes 3D |
| WebGL | Rendu 3D dans le navigateur |
| glTF / GLB | Format d'échange et de visualisation des modèles 3D |
| Moteur paramétrique | Génération et modification des géométries réelles |
| JSON | Déclaration des paramètres, valeurs, contraintes et options |

Distinction essentielle à conserver :

- Un modèle GLB classique convient à l'affichage d'un objet, mais ne contient pas nécessairement les règles permettant de le modifier paramétriquement.
- Un objet paramétrique doit disposer d'une définition géométrique et de règles de construction/reconstruction.
- Pour les modifications simples et interactives, privilégier une génération géométrique côté navigateur afin d'obtenir un aperçu instantané.
- Pour les géométries mécaniques plus complexes, étudier un moteur CAO dédié, par exemple CadQuery ou OpenSCAD, avec génération plus lourde en arrière-plan.
- Envisager une approche combinée : aperçu interactif rapide dans le navigateur, puis génération du fichier technique définitif à la validation.

Les technologies ne sont pas figées : elles devront être comparées et validées lors de la spécification d'architecture, en tenant compte des performances, de la compatibilité navigateur, de l'intégration Portal, des contraintes serveur et des formats d'export.

## 7. Cas d'usage Blobora Slot Racing

Le premier domaine consommateur envisagé est Blobora Slot Racing, notamment pour :

| Objet | Paramètres et adaptations envisagés |
|---|---|
| Châssis | Empattement, largeur, longueur, position du moteur |
| Adaptateurs LEGO | Nombre de plots, entraxe, position et présence/absence des plots |
| Support moteur | Type de moteur, orientation, position et fixation |
| Supports d'essieux | Diamètre, hauteur, écartement |
| Looping | Diamètre, hauteur, angle d'entrée et de sortie |
| Rails | Longueur, courbure et largeur |
| Supports de piste | Hauteur, inclinaison et type de fixation |

Prévoir des options ou profils de compatibilité, notamment :
- Carrera 1:32 ;
- Carrera 1:24 ;
- compatibilité LEGO ;
- compatibilité Technic ;
- dimensions personnalisées.

Les profils de compatibilité doivent être explicites et vérifiables. L'interface pourra signaler visuellement les incompatibilités : élément qui dépasse, entraxe incorrect, collision avec un autre composant ou contrainte mécanique non respectée.

## 8. Assemblage virtuel de plusieurs pièces

À terme, permettre de sélectionner plusieurs pièces et de les assembler dans une scène commune :

1. sélectionner un châssis ;
2. ajouter deux supports d'essieux ;
3. ajouter un moteur ;
4. ajouter les roues ;
5. ajouter les adaptateurs de carrosserie ;
6. vérifier les collisions et les dimensions.

Prévoir une visualisation de l'assemblage complet et, si pertinent, une vue éclatée des composants. Les relations de positionnement et les contraintes d'assemblage devront être déclarées ou calculées selon les capacités du moteur retenu.

L'objectif à long terme est de fournir une petite plateforme de conception mécanique intégrée à Blobora Portal, sans transformer le noyau Portal en logiciel de CAO monolithique.

## 9. Export et exploitation des modèles

Prévoir l'export des modèles et géométries générés, notamment vers STL, STEP et GLB, selon les capacités réelles du moteur retenu et les formats effectivement supportés. Distinguer :
- le modèle de visualisation ;
- la définition paramétrique et ses paramètres ;
- la géométrie générée ;
- le fichier technique exporté.

La validation d'une configuration doit pouvoir déclencher la génération définitive du modèle, avec conservation des paramètres utilisés et possibilité de reproduire la configuration.

## 10. Découpage envisagé pour le futur développement

Le chantier sera planifié dans une roadmap dédiée après validation d'une spécification d'architecture. Découpage initial indicatif, à conserver intégralement :

1. **Visionneuse 3D générique et intégration Portal** : définir le contrat d'intégration, le cycle de vie, le rendu, les contrôles de caméra, les formats de visualisation et un premier objet de démonstration.
2. **Contrôles de caméra, mesures et annotations** : rotation, zoom, déplacement, vues prédéfinies, grille, axes, dimensions, annotations, matériaux et mode filaire.
3. **Système de paramètres génériques** : champs numériques, unités, curseurs, cases à cocher, choix, valeurs par défaut, bornes, pas, dépendances et validation.
4. **Modification géométrique en temps réel** : relier les paramètres au moteur géométrique et reconstruire les parties concernées sans déformation artificielle du modèle.
5. **Gestion des options et contraintes** : variantes, profils de compatibilité, règles mécaniques, cohérence des paramètres et détection/présentation des incompatibilités.
6. **Export STL, STEP et GLB selon les capacités du moteur** : génération définitive, export, conservation des paramètres et reproductibilité.
7. **Assemblages et détection de collisions** : scènes multi-pièces, positionnement, assemblage, vues éclatées et vérifications géométriques.

## 11. Principes de périmètre à préserver

- La visionneuse est un composant transversal de Blobora Portal, pas une fonctionnalité spécifique au Slot Racing.
- Les modules restent responsables de leurs objets, paramètres, règles métier et contraintes géométriques.
- Portal fournit une expérience commune, des contrats stables et des interfaces de configuration réutilisables.
- La modification paramétrique doit recalculer la géométrie réelle ; elle ne doit pas se limiter à déformer une image ou un maillage sans règles.
- L'aperçu interactif et la génération technique définitive peuvent utiliser des stratégies/moteurs différents.
- Les objets simples et les objets paramétriques doivent tous deux pouvoir être visualisés.
- Les cas d'usage Slot Racing (châssis, plots LEGO, moteur, essieux, rails, loopings, Carrera 1:32 et 1:24, Technic) constituent le premier terrain d'application, sans limiter les usages futurs.
- Les assemblages, contrôles de collision, contraintes et exports font partie de la vision complète, même s'ils arrivent dans des phases ultérieures.
- Le développement ne doit pas commencer par une implémentation prématurée : la première tâche du futur jalon sera une spécification d'architecture à faire valider.

**Décision d'Eric :** conserver 100 % des propositions formulées pour cette idée dans la boîte à idées. Le phasage de réalisation ne doit pas réduire le périmètre du besoin initial ; les éléments non prioritaires restent explicitement dans le périmètre futur.
