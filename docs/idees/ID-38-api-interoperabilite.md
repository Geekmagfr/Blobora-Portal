# ID-38 — Réflexion API et interopérabilité dans les projets Blobora

> **Origine :** Eric ; compléments d'architecture proposés pendant la discussion avec l'assistant ; date non consignée.  
> **Adaptation :** mise en fiche le 17/12/2026 au format commun des idées ; le texte d'origine est conservé.  
> **Nature :** `CROSS` (porté par Blobora-Project-Template). **Maturité :** `CONVERTED` — tâche API-01 (spécification dans Blobora-Project-Template). **Priorité :** non arbitrée.  
> **Suite donnée :** API-01, [spécification transversale](https://github.com/Geekmagfr/Blobora-Project-Template/blob/main/docs/API-INTEROPERABILITY.md).  
> **Titre d'origine :** Généraliser la réflexion API et l'interopérabilité dans les projets Blobora.

---

## 1. Présentation et objectifs

Faire de l'identification des possibilités d'intégration et d'exposition d'API une étape systématique de conception, lorsque cela apporte une valeur réelle. Les projets doivent pouvoir consommer les services d'autres fournisseurs, rendre leurs propres capacités réutilisables et définir des contrats internes stables, sans imposer une API artificielle à chaque composant. → Spécification transversale : [Blobora-Project-Template — API & interopérabilité](https://github.com/Geekmagfr/Blobora-Project-Template/blob/main/docs/API-INTEROPERABILITY.md) (API-01).

## 2. Proposition initiale d'Eric

- Identifier les API proposées par les services tiers et les exploiter lorsqu'elles peuvent enrichir les interfaces et fonctionnalités des applications Blobora.
- Prévoir, lorsque cela a du sens, que les applications Blobora exposent leurs propres fonctionnalités sous forme d'API réutilisables par d'autres interfaces ou projets.
- Ne pas limiter les API à une application ou à un portail : favoriser les échanges entre projets autonomes et services externes.
- Garder une approche pragmatique : proposer une API là où elle apporte une utilité, pas par principe ni pour satisfaire une règle abstraite.

## 3. Compléments d'architecture proposés pendant la discussion

1. **API consommées** : connecter les projets à des services externes et à leurs API officielles.
2. **API exposées** : rendre accessibles les fonctions et données qu'un projet a intérêt à partager.
3. **Contrats internes** : découpler les composants d'une même application au moyen d'interfaces explicites, sans imposer un transport réseau lorsque des appels locaux suffisent.
4. **Adaptateurs de fournisseurs** : isoler chaque service tiers derrière un connecteur afin de pouvoir remplacer un fournisseur sans réécrire les modules consommateurs.
5. **Catalogue et inventaire** : documenter les API utilisées et exposées, leurs propriétaires, versions, dépendances, secrets requis, limites et états de maintenance.
6. **Sécurité et cycle de vie** : traiter authentification, autorisations, confidentialité, quotas, observabilité, tests de contrat, versionnement, dépréciation et remplacement.
7. **Interopérabilité multi-protocoles** : choisir le mécanisme selon le besoin (HTTP/REST, événements, webhooks, SSE/WebSocket, MQTT, GraphQL ou protocoles spécialisés) plutôt que d'imposer REST partout. MCP peut être étudié comme interface destinée aux agents IA, sans le confondre avec un contrat métier universel.

## 4. Principes à préserver

- La réflexion API est obligatoire ; la création d'une API ne l'est pas.
- Une API n'est pas nécessairement un service réseau : une interface locale ou une bibliothèque peut être plus adaptée.
- Ne pas introduire de microservices, passerelle API, bus d'événements ou registre central sans besoin démontré.
- Les projets restent autonomes et ne dépendent pas de l'implémentation interne d'un autre projet ; ils échangent par des contrats documentés et versionnés.
- Les intégrations tierces doivent pouvoir être désactivées ou remplacées et prévoir les indisponibilités, quotas et changements de fournisseur.
- Les secrets ne sont jamais intégrés au code, aux dépôts, aux journaux ou aux clients non fiables.
- La documentation et l'inventaire doivent rester proportionnés à la criticité et à la complexité de l'intégration.

## 5. Décision de développement

**Décision d'Eric :** basculer cette idée en développement transversal. La spécification normative et les règles communes sont portées par `Geekmagfr/Blobora-Project-Template`, et non par un module natif de Blobora Portal. L'idée reste archivée ici pour conserver son origine et son historique. Le premier livrable est la spécification API-01 ; les règles communes ne seront considérées comme adoptées qu'après revue et validation du mainteneur.
