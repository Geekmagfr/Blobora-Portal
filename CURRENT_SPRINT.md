# CURRENT_SPRINT.md — Tâches actives

**Sprint ouvert le :** 05/12/2026 · **Objectif :** jalon 13 (CORE-43, CORE-44) et connexion unique à BookStack (CORE-53, WIK-03) livrés ; clore le module Gestion du catalogue (jalon 14), la spécification ID-34, l'adaptateur Git en lecture seule (GIT-01) et l'inventaire SBOM (SEC-02). *Mis à jour le 11/12/2026.*

**Règles**
- 3 à 6 tâches. Une tâche n'entre ici qu'avec ses fichiers prévus et ses critères « fini quand ».
- Claude ne commence une tâche absente de ce fichier qu'avec l'accord d'Eric, et une seule à la fois.
- Au début d'une tâche : état ◐ ici et dans la roadmap du composant. À la fin (PR) : critères cochés avec le résultat réel des tests ; dans la PR, la tâche passe ☑ dans sa roadmap, les critères sont recopiés dans `ACCEPTANCE_TESTS.md` et la tâche sort d'ici.
- Une tâche bloquée prend `[!]` et « Bloquée par : … » ; elle reste ici tant qu'Eric ne l'a pas renvoyée dans sa roadmap.
- `AUTO` : test automatisé nommé dans la PR · `VPS` : vérification d'Eric sur le VPS · `DOC` : relecture.

---

## CTL-01 — Module Gestion du catalogue 1.0.0 · ◐
Branche `ctl-01-module-catalogue` · module 1.0.0 · *Dépend de : CORE-46 ☑*  
Spéc. `docs/specifications/catalogue-blobora.md` §4.1 à §4.5, §4.9 · ADR 0045 à 0047 · cadre `modules/catalogue_blobora/MODULE.md`

**Fichiers prévus**
- `src/Modules/Catalogue_blobora/` : `module.json` (`environnements` hors production, `distribue: false`, effet `publication_catalogue`), `Module.php`, `Permissions.php`, migrations, écrans Paramètres, Tableau de bord, Publier une version, Renouveler, Clés ; tâche quotidienne ; « À faire » ; `Aide/fr/`
- `modules/catalogue_blobora/MODULE.md` (de « à créer » à l'état réel), `CHANGELOG.md`, tests

**Fini quand**
- [ ] En production, le module est Indisponible et rien n'en est chargé (AUTO)
- [ ] Publication d'une version (GitHub et SFTP) avec vérification et reprise après coupure (AUTO pour la logique, poste local pour le réel)
- [ ] Renouvellement automatique dès J-10, signalé dans « À faire » (AUTO)
- [ ] Publication réelle et renouvellement depuis le poste d'Eric ; les deux adresses du catalogue identiques et vérifiées (VPS / poste)

---

## ID-34-01 — Spécification d'architecture : classification et découverte · ◐
Branche `id-34-01-specification-classification` · documentation · *Dépend de : ID-34 archivée (PR #96 ☑)*  
Spécification `modules/id-34/SPECIFICATION.md` · ADR 0052 proposée · chantier transverse (noyau, catalogue, Workspace)

**Fichiers prévus**
- `modules/id-34/MODULE.md`, `ROADMAP.md`, `SPECIFICATION.md`
- `docs/adr/0052-classification-decouverte-applications.md`
- Mises à jour de `IDEES.md`, `ROADMAP.md`, `CURRENT_SPRINT.md`, `CHANGELOG.md` et `ARCHITECTURE.md`

**Fini quand**
- [ ] Les contrats actuels du manifeste, du catalogue signé, des environnements et de Workspace sont pris en compte (DOC)
- [ ] Les quatre dimensions, la taxonomie, le bloc de manifeste et les règles de validation/compatibilité sont spécifiés (DOC)
- [ ] Les responsabilités du noyau, de la boutique et du Desktop sont séparées ; les états calculés et les capacités sont définis (DOC)
- [ ] Sécurité, migration, tests, critères d'acceptation et découpage futur couvrent l'intégralité d'ID-34 (DOC)
- [ ] Eric valide explicitement la spécification avant toute implémentation (DOC)

## GIT-01 — Adaptateur Portal en lecture seule · ◐
Branche `git-01-adaptateur-lecture` · module `git` · noyau `>=1.26 <2` · *Dépend de : Blobora Git Core G0–G2 (Local Manager), G4 (contrat Portal), CORE-46 ☑*
Spécification `modules/git/SPECIFICATION.md` · ADR 0045 · contrat `docs/GIT-CORE-CONTRACT.md` du dépôt Local Manager

**Fichiers prévus**
- `src/Modules/Git/` : manifeste, module, permissions, service d'exécution Git, résolveur de configuration et chemins, contrôleur(s), gabarits et traductions
- Configuration serveur hors racine Web, exemples sans secrets et documentation d'exploitation
- Tests unitaires et d'intégration : dépôt temporaire, permissions, environnement, chemins, arguments, délais, sorties, audit, concurrence et fixtures contractuelles
- `modules/git/MODULE.md`, `ROADMAP.md`, `SPECIFICATION.md`, `CHANGELOG.md`, `ACCEPTANCE_TESTS.md`

**Fini quand**
- [ ] Le noyau ne charge pas le module en production et le charge en environnement autorisé (AUTO)
- [ ] Liste, inspection, branches, historique et résumé de différences sont fonctionnels et bornés (AUTO)
- [ ] Aucun chemin, binaire, argument ou remote fourni par le navigateur ; aucun shell (AUTO)
- [ ] Permissions, résolveur de chemins, liens symboliques, racines autorisées, audit et verrous testés (AUTO)
- [ ] Aucun secret, chemin absolu ni contenu de diff divulgué (AUTO)
- [ ] Fixtures conformes au contrat Git Core v1 (AUTO)
- [ ] `composer test`, `composer analyse`, `composer cs` verts (AUTO)
- [ ] Relecture de l'interface et du parcours dans un Portal local (VPS / environnement local)

## CLD-02 — Module Auto Cloud et première maquette · ◐
Branche `cld-02-portal-integration` · module `cloud` 0.1.0 · *Dépend de : CLD-01 ☑ dans Blobora-Automotive*
Source fonctionnelle : `Blobora-Automotive/docs/components/cloud/README.md` §1 et §3, Jalon Cloud 1

**Fichiers prévus**
- `src/Modules/Cloud/` : manifeste, icône autoradio, permissions, route, contrôleur, gabarit, traductions, aide et notes de version
- `modules/cloud/` : `MODULE.md`, `SPECIFICATION.md`, `ROADMAP.md`
- `tests/Integration/Cloud/CloudTest.php`, `CURRENT_SPRINT.md`, `ROADMAP.md`, `CHANGELOG.md`, versions du noyau

**Fini quand**
- [ ] La page `/cloud` est privée et refuse côté serveur les rôles sans `cloud.acceder` (AUTO)
- [ ] Hello World s'affiche dans Portal et le Mode Autoradio s'ouvre en plein écran puis revient au portail (AUTO / revue navigateur)
- [ ] L'icône SVG, les traductions françaises, le manifeste et l'aide en ligne respectent les contrats Portal (AUTO)
- [ ] Aucune donnée véhicule, API, stockage ou connexion Cloud indépendante n'est ajoutée (DOC)
- [ ] `composer test` (dont `ContenuAideTest`), `composer analyse`, `composer cs` et `bin/console modules:verifier` réussissent (AUTO)

## SEC-02 — Inventaire consolidé et génération SBOM · ◐
Branches `sec-02-<n>-<nom-court>` (une par tranche) · module `securite` · *Dépend de : SEC-01 ☑*
Spécification `modules/securite/SEC-02-SPECIFICATION.md` · ADR 0053, 0054 · suivi détaillé `modules/securite/ROADMAP.md`

**Fichiers prévus**
- `src/Modules/Securite/` : migrations (`0001_inventaire_sbom.sql` livrée), dépôts PDO (livrés), administration des projets et des identités machine, route d'ingestion, validation, normalisation, crédits publics
- Schémas et fixtures (SEC-02.1 livrée), workflow CI du dépôt Portal (SEC-02.6)
- `DATABASE.md`, `API.md`, `SECURITY.md`, `modules/securite/ROADMAP.md`, `CHANGELOG.md`, tests

**Tranches** (`modules/securite/SEC-02-SPECIFICATION.md` §15)
- ☑ SEC-02.1 Contrats et fixtures · ◐ SEC-02.2 Persistance (reste : CI complète et retours de revue) · ☐ SEC-02.3 Projets et identités · ☐ SEC-02.4 Ingestion · ☐ SEC-02.5 Normalisation · ☐ SEC-02.6 Intégration CI Portal · ☐ SEC-02.7 Crédits publics

**Fini quand** (§14 de la spécification)
- [ ] Jeton machine aléatoire, affiché une fois, empreinte seule persistée, révocation immédiate, limité à son projet et à sa portée ; refus sans détail permettant d'énumérer les projets (AUTO)
- [ ] Aucun secret dans les logs, exceptions ou réponses ; aucune requête sortante ni commande pendant l'ingestion (AUTO)
- [ ] Corps surdimensionné, JSON hostile ou trop profond, SBOM invalide rejetés avant persistance (AUTO)
- [ ] CycloneDX JSON 1.6 et SPDX JSON 2.3 acceptés, autres formats refusés ; composants, licences, empreintes et relations normalisés ; composants incomplets conservés et signalés (AUTO)
- [ ] Idempotence, conflit d'empreinte, rapport ancien ; historique conservé à la désactivation d'un projet ou d'un jeton (AUTO)
- [ ] Aucun crédit public publié sans approbation explicite (AUTO)
- [ ] `composer test`, `composer analyse`, `composer cs` verts ; migrations testées sur MySQL/MariaDB (AUTO)
- [ ] Relecture de SEC-02 et de l'ADR 0054 par Eric (DOC)

---

## Ensuite (hors sprint)
- **CTL-02** Revue de modules d'autres auteurs — dépend de CTL-01.
