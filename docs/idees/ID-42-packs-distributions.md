# ID-42 — Packs d'usage et distributions personnalisables

> **Origine :** Eric, au cours d'un échange avec l'assistant, 09/12/2026 ; compléments d'architecture co-construits pendant la discussion.  
> **Adaptation :** mise en fiche le 17/12/2026 au format commun des idées ; le texte d'origine est conservé.  
> **Nature :** à qualifier. **Maturité :** non qualifiée. **Priorité :** non arbitrée.  
> **Titre d'origine :** Packs d'usage et distributions Blobora personnalisables.  
> **Idées liées :** [ID-39](ID-39-multilingue.md), [ID-40](ID-40-installation-fichier-declencheur.md), [ID-41](ID-41-installation-archive-complete.md) et [ID-42](ID-42-packs-distributions.md) forment un même ensemble. Les principes communs aux voies d'installation sont dans la fiche ID-42.

---

## 1. Présentation et objectifs

*Simplifier radicalement la première installation tout en conservant une voie autonome hors ligne et en permettant à la communauté de fabriquer ses propres distributions. Ces propositions restent en réflexion : elles ne constituent ni une spécification validée ni une autorisation de commencer leur développement.*

Proposer des archives préconfigurées correspondant à des besoins concrets, afin que l'utilisateur final n'ait pas à sélectionner lui-même les modules. Exemple : un pack « Association vélo » regroupant uniquement les modules utiles à la gestion du stock, des adhérents, des cotisations et des activités associatives. Ne pas créer pour autant des variantes indépendantes du noyau : un pack reste une distribution du même Portal, composée d'un noyau compatible et d'une sélection cohérente de modules et de ressources.

## 2. Création de distributions par la communauté

Le mécanisme de packaging ne doit pas être réservé à l'équipe officielle Blobora. Un développeur, une association ou une communauté qui construit sa propre version de Portal avec ses propres modules doit pouvoir fabriquer facilement une archive installable et distribuable, sans modifier le noyau ni reproduire manuellement toute la chaîne de construction.

Prévoir à terme :

- un format de manifeste documenté décrivant la distribution, son identité, sa version, le noyau requis, les modules inclus, leurs versions et leurs dépendances ;
- la déclaration des modules officiels, tiers et développés localement (« modules maison »), avec leurs ressources et prérequis ;
- un outil ou une commande de packaging reproductible qui résout les dépendances et assemble les éléments requis ;
- des contrôles de cohérence, de compatibilité et d'intégrité du paquet produit ;
- la possibilité de construire une distribution privée, associative, communautaire ou officielle avec le même mécanisme ;
- des exemples complets et des modèles de packs pour faciliter le démarrage ;
- une documentation de bout en bout : préparer ses modules, décrire la distribution, déclarer les dépendances, construire l'archive, la vérifier, la distribuer, l'installer sur un serveur vierge et préparer ses mises à jour.

La documentation devra permettre à un développeur tiers de réaliser toute cette chaîne sans connaissance interne du dépôt officiel. Le packaging d'une distribution personnalisée ne doit pas nécessiter de fork du noyau ; les extensions maison restent des modules ordinaires respectant les contrats publics de Portal.

## 3. Principes à préserver et questions à étudier

- Les différentes voies d'installation doivent converger vers le même mécanisme d'installation et le même noyau Portal ; elles ne doivent pas créer plusieurs éditions techniquement divergentes.
- Le pack sélectionne et prépare les composants, mais ne fige pas l'installation : l'administrateur doit pouvoir ajouter ultérieurement des modules compatibles depuis Portal.
- Les dépendances doivent être explicites et résolues de façon déterministe ; les versions et sources de chaque composant doivent être traçables.
- Une archive hors ligne doit contenir réellement tous les éléments nécessaires à son installation et à son fonctionnement, dans les limites déclarées par son manifeste.
- La progression de l'installateur doit refléter des étapes réelles et signaler clairement les erreurs ; ne pas afficher un pourcentage artificiel si le volume total n'est pas connu.
- Étudier la signature des manifestes et des archives, les sommes de contrôle, la provenance des paquets, la protection contre les dépendances compromises et les procédures de mise à jour/révocation.
- Le format de distribution et les outils de packaging doivent être publics, versionnés et documentés pour éviter toute dépendance à des outils internes non accessibles à la communauté.
- Étudier la compatibilité des distributions dans le temps : version minimale/maximale du noyau, contraintes PHP/base de données, migrations, mises à jour et stratégie de support.
- Conserver une séparation claire entre le catalogue officiel de composants et les catalogues ou dépôts communautaires ; définir les règles de confiance et d'activation sans présumer qu'un module tiers est sûr parce qu'il est packagé.

## 4. Exemples de distributions à envisager

- **Association vélo** : stock, adhérents, cotisations, prêts et gestion des ateliers, selon les modules disponibles.
- **Portail familial** : noyau et modules familiaux sélectionnés, sans embarquer les modules inutiles.
- **Distribution communautaire personnalisée** : noyau compatible, modules maison, dépendances et ressources déclarées par le créateur du pack.

Ces exemples illustrent le principe ; ils ne constituent pas une liste de packs déjà disponibles ni une validation des modules qui les composeraient.

**Origine :** propositions formulées par Eric au cours d'un échange avec l'assistant, le 09/12/2026 ; compléments d'architecture co-construits pendant la discussion. **Statut :** idées en réflexion, à arbitrer avant toute spécification ou mise en développement.
