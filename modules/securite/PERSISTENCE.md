# SEC-02.2 — Persistance de l'inventaire SBOM

## Migration

La migration `src/Modules/Securite/migrations/0001_inventaire_sbom.sql` crée sept tables préfixées `securite_` :

| Table | Contenu |
|---|---|
| `securite_projets` | Dépôts suivis, références autorisées, types de rapports et politique de fraîcheur |
| `securite_jetons` | Identifiant public, empreinte SHA-256, portées, expiration et révocation |
| `securite_analyses` | Historique immuable des rapports, commit, producteur, format, digest et périmètre |
| `securite_sbom_composants` | Observations de composants propres à une analyse |
| `securite_sbom_relations` | Relations, y compris les cibles non résolues |
| `securite_consommateurs` | Associations déclarées, suggérées ou manuelles aux modules Blobora |
| `securite_credits_publics` | Projection éditoriale séparée, publication désactivée par défaut |

Les clés étrangères sont restrictives : aucune suppression en cascade ne peut effacer l'historique. Les relations vers des composants utilisent une clé composée incluant l'analyse afin d'interdire les liens entre deux analyses distinctes. Les références de composants et les clés de crédits sont indexées en entier ; le PURL utilise un index de préfixe pour respecter les limites des moteurs SQL.

## Dépôts PDO

Les classes de `src/Modules/Securite/Infrastructure/` utilisent exclusivement `Connexion` et des requêtes préparées :

- `ProjetDepot` : création, lecture par slug et activation optimiste par version ;
- `JetonDepot` : persistance de l'empreinte seule, lecture par identifiant public, révocation et dernière utilisation ;
- `AnalyseDepot` : lecture de la clé d'idempotence et insertion d'une nouvelle analyse ;
- `ComposantDepot` : insertion et lecture des observations d'une analyse ;
- `RelationDepot` : insertion des relations résolues ou non ;
- `ConsommateurDepot` : association traçable aux modules ;
- `CreditPublicDepot` : gestion de la projection publique et publication uniquement après approbation humaine.

Les dépôts ne décodent pas les SBOM et n'effectuent aucune validation réseau. Ils reçoivent des données déjà validées par les couches applicatives. Les services d'ingestion orchestreront les transactions et compareront les digests pour appliquer l'idempotence (SEC-02.4).

## Confidentialité et intégrité

- Le secret d'un jeton n'est jamais accepté comme valeur persistée : `JetonDepot` exige une empreinte SHA-256 hexadécimale.
- Le corps JSON brut d'un rapport n'est pas stocké.
- Une nouvelle exécution crée une nouvelle ligne d'analyse ; aucune mise à jour destructive des observations n'est prévue.
- Une relation vers une cible inconnue conserve sa référence source et laisse l'identifiant cible à `NULL`.
- Les crédits sont indépendants des observations techniques et restent privés tant qu'une personne autorisée ne les a pas approuvés.
- Les identifiants d'approbateur sont conservés comme références utilisateur ; la vérification des permissions et de l'existence de l'utilisateur appartient au service applicatif.

## Tests

`tests/Integration/SecuritePersistenceTest.php` applique la migration sur la base de test et vérifie les sept tables, les dépôts principaux, la séparation entre observations et crédits, l'approbation humaine et le rejet d'un secret en clair.

Cette étape livre le socle de persistance. Le module fonctionnel (classe `Module.php`, manifeste, activation, permissions et interface d'administration) sera raccordé dans SEC-02.3, avant l'exposition des opérations de gestion.
