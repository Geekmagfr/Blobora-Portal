# IDEES_IA.md — Boîte à idées de l'assistant IA

**Auteur des propositions :** assistant IA  
**Statut général :** pistes de réflexion non arbitrées  
**Règle de séparation :** ce fichier accueille exclusivement les propositions formulées spontanément par l'assistant. Les idées apportées par Eric restent dans `IDEES.md` et ne sont jamais déplacées ici ni réattribuées à l'IA.

Une proposition inscrite ici n'est ni une spécification, ni une décision d'architecture, ni une tâche de développement. Elle ne peut être approfondie ou mise en œuvre qu'après arbitrage explicite d'Eric. Si une proposition est retenue, son origine IA est conservée dans l'historique et sa décision est documentée.

Cette boîte est indépendante de la boîte personnelle d'Eric : les deux fichiers peuvent évoluer séparément.

---

## Propositions initiales

### IA-01 — Mode démonstration avec données fictives

Permettre de découvrir Blobora Portal et ses modules sans devoir créer manuellement un environnement complet ni exposer de vraies données.

Pistes à étudier :
- proposer un jeu de données fictives cohérent, identifiable comme tel ;
- permettre de lancer une démonstration temporaire ou réinitialisable ;
- couvrir plusieurs modules afin de montrer leurs interactions ;
- empêcher toute confusion entre données de démonstration et données réelles ;
- prévoir une remise à zéro simple et fiable ;
- définir les limites de sécurité : aucune donnée sensible réelle, aucun accès externe ou envoi réel déclenché par inadvertance.

### IA-02 — Points de restauration et retour arrière avant opérations sensibles

Étudier un mécanisme permettant de revenir à un état antérieur après une opération importante ou une modification risquée.

Cette proposition concerne les points de restauration et le retour arrière d'une opération ; elle ne remplace pas l'export/import autonome des données d'un module décrit dans `IDEES.md` (ID-43), ni la sauvegarde globale (ID-32).

Pistes à étudier :
- identifier les opérations qui méritent un point de restauration (mise à jour, migration, changement de configuration critique, suppression en masse) ;
- déterminer le périmètre réellement nécessaire : données, fichiers, paramètres et versions ;
- présenter clairement ce qui sera sauvegardé et les limites de la restauration ;
- vérifier la possibilité de restauration avant d'autoriser l'opération ;
- gérer les échecs, les interruptions, la rétention et l'espace disque ;
- éviter de promettre un retour arrière lorsque des effets externes ne peuvent pas être annulés (messages envoyés, paiements, API tierces, équipements pilotés).

### IA-03 — Diagnostic de santé du portail

Fournir une vue de diagnostic compréhensible permettant à l'administrateur d'évaluer l'état général de son installation et de repérer les problèmes avant qu'ils ne deviennent bloquants.

Pistes à étudier :
- contrôler les prérequis et versions de l'environnement ;
- vérifier l'état du noyau, des modules, des dépendances et des tâches planifiées ;
- détecter les problèmes de droits, d'espace disque, de stockage, de base de données et de connectivité lorsque ces contrôles sont pertinents ;
- distinguer alertes, avertissements et informations ;
- fournir des explications et des pistes de résolution, sans exposer de secrets ;
- permettre aux modules de publier des contrôles via un contrat commun, orchestré par le noyau ;
- conserver un historique utile sans transformer le diagnostic en outil de surveillance disproportionné.

### IA-04 — Export et import de configuration

Permettre de transférer ou dupliquer la configuration d'un portail, ou d'une partie de celui-ci, sans confondre configuration et données métier.

Pistes à étudier :
- définir les périmètres exportables : noyau, modules sélectionnés, préférences globales ou configuration d'une distribution ;
- distinguer paramètres transférables, valeurs propres à l'environnement et secrets ;
- exclure les mots de passe, jetons, clés privées et autres secrets, ou prévoir un traitement sécurisé séparé ;
- détecter les dépendances et incompatibilités avant import ;
- proposer une prévisualisation des changements et une stratégie de résolution des conflits ;
- permettre des usages comme la réplication entre environnements de test et de production, avec protection contre la copie accidentelle de paramètres propres à l'environnement ;
- documenter les différences avec l'export des données métier d'ID-43 et la sauvegarde globale d'ID-32.

### IA-05 — Catalogue de modules avec indicateurs de confiance et de maintenance

Enrichir la découverte des modules avec des informations permettant à l'administrateur d'évaluer leur état, leur compatibilité et leur niveau de suivi.

Pistes à étudier :
- afficher la compatibilité déclarée et vérifiée avec la version du noyau ;
- présenter la date de dernière publication et, si disponible, la date de dernière activité de maintenance ;
- indiquer l'état de maintenance déclaré (actif, maintenance limitée, abandonné, inconnu) ;
- signaler les dépendances, les vulnérabilités connues et les mises à jour importantes, avec des sources vérifiables ;
- distinguer les modules officiels, tiers et communautaires sans faire croire que l'origine suffit à garantir la sécurité ;
- rendre visibles les informations manquantes ou non vérifiées ;
- éviter tout score opaque ou classement présenté comme une garantie de sécurité.

---

## Historique et attribution

Les propositions ci-dessus sont les premières pistes émises par l'assistant au cours des échanges du 09/12/2026. Elles sont consignées séparément à la demande d'Eric afin de préserver clairement la provenance des contributions.

**Important :** ID-43 — export et restauration autonomes des données d'un module — appartient à la boîte personnelle `IDEES.md`. Même si cette réflexion a été enrichie par des échanges avec l'assistant, l'idée initiale et sa contribution sont celles d'Eric ; elle n'est donc pas reproduite ni revendiquée dans cette boîte IA.
