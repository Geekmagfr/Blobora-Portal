# Spécification — SEC-02 : Inventaire des composants et SBOM

**Module :** `securite` · **Version :** 0.1 · **Dépendance :** SEC-01 validée · **Statut :** proposition soumise à revue

## 1. Objectif et périmètre

SEC-02 établit la première chaîne opérationnelle d'inventaire logiciel (SBOM) pour Blobora Portal et prépare son extension aux autres dépôts Blobora.

La livraison couvre l'enregistrement administratif des projets, l'émission et la révocation d'identités machine limitées, l'endpoint d'ingestion SBOM JSON, la validation des enveloppes et formats, l'historisation des analyses, la normalisation des composants/dépendances/licences/provenance, l'association traçable aux modules consommateurs et la sélection humaine des crédits open source publiables.

Sont exclus : rapports de vulnérabilités SARIF (SEC-03), compatibilité/dépréciations (SEC-04), tableau de bord consolidé (SEC-05), radar technologique (SEC-06) et automatisation des mises à niveau (SEC-07).

## 2. Sources de vérité et collecte

Pour Portal, la collecte couvre selon leur présence :
- `composer.json` et `composer.lock` : dépendances PHP déclarées et résolues ;
- manifestes des modules et extensions ;
- composants embarqués ou vendored identifiables ;
- bibliothèques et outils réellement inclus dans l'artefact livré ;
- licences et métadonnées de provenance disponibles.

Les dépendances de développement sont distinguées des dépendances de production. Elles restent pertinentes pour la sécurité de la chaîne de construction, mais ne sont pas présentées comme embarquées dans l'artefact de production.

La SBOM est générée en CI pour un commit et, si possible, pour l'artefact de distribution exact. La génération n'est pas exécutée dans Portal. La source et le périmètre analysé sont conservés dans le rapport.

La première intégration automatise le dépôt Portal. Les autres dépôts pourront être enregistrés et transmettre le même contrat, sans que le serveur Portal ait à connaître leur gestionnaire de paquets. Le rapport déclare catégories analysées, exclusions, outils et limites. Un composant non détecté n'est jamais réputé absent. Les composants embarqués sans manifeste peuvent être déclarés manuellement avec cette provenance explicite.

## 3. Projets suivis

Un administrateur crée chaque projet. Il comporte :
- identifiant interne stable généré par Portal ;
- identifiant lisible unique (ex. `blobora-portal`) et nom d'affichage ;
- dépôt canonique et fournisseur (GitHub au premier déploiement) ;
- références autorisées (branches et/ou tags) ;
- types de rapports attendus ;
- état actif/inactif ;
- politique de fraîcheur par type de rapport.

L'URL du dépôt est une métadonnée de référence, pas une destination que Portal contacte. Elle est validée à l'enregistrement, n'est jamais utilisée pour télécharger du contenu et n'entraîne aucun accès réseau à l'ingestion.

Un projet désactivé ne reçoit plus de rapport ; son historique reste consultable par les administrateurs autorisés.

## 4. Identifiants d'ingestion machine

### 4.1 Création et stockage

Chaque identifiant appartient à un seul projet et possède un périmètre explicite : types de rapports, références autorisées, date de création, expiration facultative, révocation, libellé et dernière utilisation.

Le jeton est généré par un CSPRNG à partir d'au moins 32 octets aléatoires. Format proposé : `bsec_<identifiant-public>.<secret-base64url>`. L'identifiant public permet de retrouver l'enregistrement sans parcourir les empreintes.

Le secret complet n'est montré qu'une fois. Portal conserve uniquement son empreinte SHA-256 (secret aléatoire de forte entropie), jamais le secret en clair ni une version réversible. La comparaison est effectuée en temps constant. Le jeton est transmis exclusivement dans `Authorization: Bearer`, jamais dans une URL ou un corps JSON.

La rotation consiste à créer un nouveau jeton, mettre à jour le secret CI, vérifier une transmission réussie, puis révoquer l'ancien. Plusieurs jetons peuvent coexister temporairement pour éviter une interruption.

### 4.2 Droits

Un jeton donne uniquement le droit de transmettre les types et références autorisés à son projet. Il ne donne aucun droit de lecture, consultation, configuration ou accès utilisateur.

La révocation et la désactivation du projet prennent effet dès la requête suivante. Les jetons expirés, inconnus, révoqués ou hors périmètre sont refusés sans révéler la cause précise au client.

Les secrets sont exclus des journaux HTTP/applicatifs, traces d'erreur, rapports CI et outils de diagnostic. Les écrans ne réaffichent jamais un secret après sa création.

## 5. Protocole d'ingestion

### 5.1 Endpoint initial

- **Méthode :** `POST`
- **Chemin proposé :** `/api/v1/securite/rapports`
- **Content-Type :** `application/json`
- **Authentification :** jeton machine Bearer limité
- **Transport :** HTTPS obligatoire hors environnement local de test
- **Corps :** une enveloppe JSON contenant une SBOM ; aucun ZIP, binaire ou exécutable

Le chemin définitif respecte le routeur et les conventions API existantes. La route est sans session utilisateur et sans CSRF uniquement parce que l'authentification machine par jeton porteur est obligatoire ; elle n'est jamais publique ou anonyme.

La première version n'accepte ni compression HTTP, ni URL de payload distant, ni multipart, ni dépôt d'artefact arbitraire. Elle ne suit aucun lien contenu dans le rapport.

### 5.2 Enveloppe Blobora v1

Exemple illustratif (le payload vide n'est pas une SBOM valide) :

```json
{
  "schema_version": "blobora.security-report/1.0",
  "report_id": "018f5c2e-7a11-7c31-a95e-4e31b6d38b21",
  "project_id": "blobora-portal",
  "report_type": "sbom",
  "subject": {
    "repository": "https://github.com/Geekmagfr/Blobora-Portal",
    "ref": "refs/heads/main",
    "commit": "0123456789abcdef0123456789abcdef01234567",
    "artifact_digest": "sha256:0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef"
  },
  "generated_at": "2026-12-08T12:00:00Z",
  "producer": {
    "name": "blobora-sbom-adapter",
    "version": "0.1.0"
  },
  "scope": {
    "included": ["production-dependencies", "bundled-components"],
    "excluded": ["development-dependencies"],
    "completeness": "complete",
    "notes": []
  },
  "payload_format": "cyclonedx-json",
  "payload_version": "1.6",
  "payload": {}
}
```

Le schéma d'enveloppe et le schéma du format SBOM sont deux validations distinctes.

Règles :
- `schema_version` est une version de contrat connue ;
- `report_id` est un UUID et sert à l'idempotence pour un producteur ;
- `project_id` doit correspondre au projet associé au jeton ;
- `report_type` vaut `sbom` pour SEC-02 ;
- `subject.commit` est obligatoire, hexadécimal, de 40 ou 64 caractères ;
- `subject.ref` appartient aux références autorisées ;
- `subject.repository` correspond au dépôt enregistré, sans initier de connexion ;
- `artifact_digest` est facultatif et, s'il est fourni, utilise un algorithme supporté ;
- `generated_at` est RFC 3339 avec fuseau explicite ; les dates futures au-delà d'une tolérance serveur sont rejetées ;
- `scope.completeness` vaut `complete`, `partial` ou `unknown` ;
- producteur, versions du contrat et format de payload sont conservés.

Les propriétés inconnues de l'enveloppe sont rejetées en v1, sauf extension explicitement autorisée par le schéma. Les données de payload sont validées par le schéma officiel correspondant à la version déclarée.

### 5.3 Formats SBOM initiaux

Liste blanche initiale :
- CycloneDX JSON 1.6 ;
- SPDX JSON 2.3.

Une autre version, un format XML, YAML, JSON-LD ou inconnu est refusé avec une erreur exploitable. L'ajout d'un format exige ses schémas, des fixtures valides/invalides et des tests de compatibilité.

Les références externes de schéma ne sont jamais téléchargées à l'exécution. Les schémas validés sont versionnés dans le dépôt. Les liens externes contenus dans les SBOM sont des métadonnées inertes.

## 6. Limites et validation des entrées

Valeurs initiales proposées, configurables côté serveur et documentées :
- corps HTTP maximal : 10 Mio ;
- profondeur JSON maximale : 64 ;
- nombre maximal de composants par SBOM : 50 000 ;
- taille maximale d'une chaîne normalisée : 16 Kio ;
- durée maximale de traitement synchrone : 30 secondes, à réviser selon les mesures réelles.

La taille est contrôlée avant décodage. Le serveur refuse JSON malformé, structures excessives, références dupliquées et identifiants ambigus. Les limites mémoire sont testées avec des charges proches du maximum ; elles ne sont pas de simples validations après décodage.

Les données sont normalisées sans instancier de classes depuis le payload, sans désérialisation PHP d'objets et sans interprétation de contenu. Les chaînes sont stockées comme données et échappées à l'affichage.

Un rapport trop volumineux est rejeté ; le serveur ne tente pas de le récupérer depuis une URL. Un protocole de dépôt d'artefact volumineux ferait l'objet d'une décision distincte.

## 7. Idempotence et rapports anciens

La clé d'idempotence primaire est projet + identifiant de rapport + producteur. Portal calcule le digest SHA-256 du corps brut.

- Même clé et même digest : réponse idempotente, sans doublon.
- Même clé et digest différent : conflit HTTP, sans écrasement.
- Rapport distinct pour le même commit : nouvelle exécution conservée si producteur ou contenu diffère.
- Rapport d'un commit ancien : conservé dans l'historique, ne remplace jamais le dernier état de la référence suivie.
- Date de génération et date de réception sont conservées séparément.

L'état courant d'une référence est calculé à partir du dernier rapport valide selon une politique documentée (date de génération, commit connu et référence), jamais par simple ordre d'arrivée.

## 8. Normalisation de la SBOM

### 8.1 Composants

Champs normalisés : référence locale stable dans la SBOM ; PURL lorsqu'il existe ; nom, groupe/éditeur, version et type ; fournisseur, auteur et description ; licences déclarées, expressions SPDX et statut de licence inconnue ; empreintes cryptographiques et algorithmes ; références externes de projet/documentation ; origine de détection et portée (production, développement, embarqué, manuel) ; dépendance directe/transitive si la source permet de l'établir.

Un composant sans PURL est conservé avec sa référence locale et son nom. Une absence de licence signifie « non renseignée », jamais « sans licence ». Les expressions inconnues ne sont ni interprétées ni corrigées automatiquement.

### 8.2 Relations

Les relations sont stockées avec leur analyse source et les références locales résolues. Les dépendances non résolues sont conservées comme anomalies, sans création d'un faux composant. Les cycles permis par le format source ne doivent pas provoquer de boucle de traitement.

La même bibliothèque peut apparaître dans plusieurs projets, versions ou artefacts. SEC-02 conserve les observations par analyse ; aucune fusion globale ne doit écraser la provenance.

### 8.3 Licences

Les identifiants SPDX et expressions originales sont conservés. Une licence non identifiée reste une valeur à qualifier. Le module ne conclut pas seul à la compatibilité juridique d'une combinaison de licences.

## 9. Modèle de persistance proposé

Les tables appartiennent au composant de migration `securite` et portent le préfixe `securite_`. Les noms définitifs sont arrêtés dans les migrations et documentés dans `DATABASE.md`.

| Table logique | Responsabilité | Données clés |
|---|---|---|
| `securite_projets` | Dépôts suivis | ID, slug, nom, dépôt canonique, état, références et politique |
| `securite_jetons` | Identités machine | ID public, projet, empreinte, portées, dates, révocation |
| `securite_analyses` | Historique des rapports | Projet, type, commit, ref, digest, dates, producteur, format, couverture, état |
| `securite_sbom_composants` | Observations de composants par analyse | Analyse, ref locale, PURL, nom, version, type, provenance, licences |
| `securite_sbom_relations` | Relations de dépendance | Analyse, composant source, composant cible, type |
| `securite_consommateurs` | Liens vers modules consommateurs | Analyse, composant observé, module déclaré, origine du lien |
| `securite_credits_publics` | Projection publique approuvée | Composant source, nom public, auteur, licence, URL, usage, publication, ordre |

Principes :
- InnoDB, UTF-8 ; index sur projet, commit, référence, date, digest et PURL selon les accès réels.
- Clés étrangères internes lorsque rétention et suppressions le permettent ; aucune suppression en cascade de l'historique sans décision explicite.
- Analyses et observations immuables : une nouvelle SBOM crée une nouvelle analyse.
- Le corps brut n'est pas stocké en base. Digest et données normalisées sont conservés ; l'artefact source peut rester archivé par la CI.
- Aucun jeton en clair, aucune clé d'application et aucun secret CI dans les rapports ou tables d'inventaire.
- Rétention configurable ; aucune purge automatique des données nécessaires aux crédits et obligations de licence.
- Schéma SQL, index et tests de migration sont livrés avec l'implémentation SEC-02.

## 10. Association aux modules consommateurs

Le nom d'un composant ou son chemin ne suffit pas à lui attribuer automatiquement un module propriétaire.

La première version utilise, si nécessaire, une correspondance déclarative dans le manifeste du dépôt : identifiant PURL ou référence de composant stable → identifiant de module Blobora. La correspondance est validée contre les modules réellement déclarés. Les liens déduits automatiquement sont des suggestions, jamais une vérité sans provenance.

Une dépendance partagée peut avoir plusieurs consommateurs. Les composants transversaux du noyau peuvent être associés à `core`. Une association inconnue reste « non attribuée ».

## 11. Crédits open source publics

La SBOM prépare les crédits, mais ne les publie jamais automatiquement.

Un administrateur sélectionne les composants pertinents et vérifie nom du projet, auteur/organisation, licence, URL officielle et formulation de l'usage. La fiche publique ne révèle pas versions exactes, chemins internes, dépendances transitives, état de vulnérabilité ou résultats de scanner.

Les obligations de notices et licences restent respectées indépendamment de la sélection éditoriale de la page « À propos ». Les crédits sont une projection contrôlée, distincte de l'inventaire opérationnel ; la page publique n'interroge jamais directement les tables internes de SBOM.

## 12. Réponses HTTP et erreurs

- `201 Created` : rapport validé, normalisé et enregistré de manière synchrone. La réponse de succès n'est émise qu'après validation et persistance complètes. Si les mesures imposent un traitement asynchrone, il fera l'objet d'une évolution contractuelle dédiée avec stockage temporaire privé et état de traitement.
- `200 OK` : répétition idempotente du même rapport.
- `400 Bad Request` : JSON/enveloppe malformé.
- `401 Unauthorized` : jeton absent ou invalide.
- `403 Forbidden` : identité valide mais projet/portée désactivé ou non autorisé, sans détail sensible.
- `409 Conflict` : même identifiant de rapport avec contenu différent.
- `413 Payload Too Large` : taille dépassée.
- `415 Unsupported Media Type` : type de contenu ou format non pris en charge.
- `422 Unprocessable Content` : SBOM structurellement invalide ou incohérente.
- `429 Too Many Requests` : limite de fréquence atteinte.
- `503 Service Unavailable` : ingestion temporairement indisponible.

Les erreurs renvoient un code machine stable, un message générique non sensible et un identifiant de corrélation. Les détails sont journalisés sans secret ni contenu complet du rapport.

## 13. Permissions et audit

Permissions utilisateur :
- `securite.configurer` pour projets et identités machine ;
- `securite.consulter` pour inventaires et analyses ;
- `securite.credits.gerer` pour approuver et gérer les crédits publics, si cette responsabilité est distincte de la configuration.

Toutes les routes d'administration appliquent les permissions côté serveur. Les identités machine ne sont jamais des utilisateurs Portal.

L'audit couvre création, renouvellement, révocation et désactivation de jetons/projets ; réception, rejet et idempotence d'un rapport ; modification d'une correspondance consommateur ; approbation, modification ou retrait d'un crédit public.

Le journal ne contient ni secret, ni payload complet, ni chemin serveur sensible. Les événements incluent projet, rapport, commit, digest, résultat et identité technique.

## 14. Tests et critères d'acceptation

### Sécurité
- [ ] Jeton aléatoire, affiché une fois, empreinte seule persistée, révocation immédiate et comparaison sûre.
- [ ] Jeton d'un projet A inutilisable sur projet B ou pour type/référence hors portée.
- [ ] Jeton absent, invalide, expiré ou révoqué refusé ; aucun détail permettant d'énumérer les projets.
- [ ] Aucun secret dans logs, exceptions, traces ou réponses.
- [ ] Aucune requête réseau sortante ni exécution de commande pendant l'ingestion.
- [ ] Corps surdimensionné, JSON hostile, profondeur excessive et SBOM invalide rejetés avant persistance.
- [ ] Rapports traités comme données ; aucun HTML, script ou lien n'est exécuté.

### Fonctionnel et intégrité
- [ ] Projet enregistré, désactivé et références autorisées correctement appliqués.
- [ ] CycloneDX JSON 1.6 et SPDX JSON 2.3 valides acceptés ; formats et versions inconnus rejetés.
- [ ] Composants, licences, empreintes et relations normalisés sans perdre les références source.
- [ ] Composants sans PURL ou sans licence conservés et explicitement incomplets.
- [ ] Idempotence, conflit de digest, rapport ancien et nouvelle exécution testés.
- [ ] Association aux modules traçable et inconnue si non déclarée.
- [ ] Aucun crédit public publié sans approbation explicite.
- [ ] Migrations testées sur les versions MySQL/MariaDB supportées.
- [ ] Historique conservé lors de la désactivation d'un projet ou jeton.
- [ ] Tests unitaires, intégration, permissions, analyse statique et style du dépôt passent.

## 15. Découpage d'implémentation SEC-02

1. **SEC-02.1 — Contrats et fixtures** : schéma enveloppe v1, schémas CycloneDX/SPDX épinglés, exemples et fixtures hostiles.
2. **SEC-02.2 — Persistance** : migration du module, dépôts PDO, historique et index.
3. **SEC-02.3 — Projets et identités** : administration, création à affichage unique, révocation, rotation et tests de permissions.
4. **SEC-02.4 — Ingestion SBOM** : route, authentification machine, limites, validation, idempotence et audit.
5. **SEC-02.5 — Normalisation** : composants, relations, PURL, licences, portée et provenance.
6. **SEC-02.6 — Intégration CI Portal** : génération SBOM dans le workflow du dépôt et transmission vers un environnement non-production.
7. **SEC-02.7 — Crédits publics** : sélection humaine, validation des licences et projection publique minimale.

Aucune étape ne doit ouvrir la publication publique ou l'ingestion d'autres types de rapports avant les tests de sécurité et d'intégrité correspondants.
