# CURRENT_SPRINT.md — Tâches actives

**Sprint ouvert le :** 05/12/2026 · **Objectif :** connexion unique à BookStack livrée (CORE-53, WIK-03) ; clore le jalon 13 (mot de passe oublié, invitations), le module Gestion du catalogue (jalon 14), la spécification ID-34 et livrer CLD-04, le simulateur Cloud multi-appareils.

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

## Ensuite (hors sprint)
- **CTL-02** Revue de modules d'autres auteurs — dépend de CTL-01.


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
Tranches : ☑ GIT-01A socle (PR #95) · ☑ GIT-01B exécuteur et lectures (`git-01b-executeur-lecture`) · ☐ GIT-01C interface, permissions, audit, verrous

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

## CLD-04 — Simulateur en ligne et télécommande · ◐
Branche `cld-04-cloud-simulator` · module Cloud 0.3.0 · *Dépend de : CLD-03 ☑, SIM-01 ☑, contrats J2-01/02 ☑*
Contrat [simulateur en ligne v1](https://github.com/Geekmagfr/Blobora-Automotive/blob/main/contracts/simulator-control/v1/README.md) · API HTTPS/JSON same-origin · session Portal existante.

**Fichiers prévus**
- `src/Modules/Cloud/` : API session/état/commandes, pages contrôleur et Mode Autoradio, service de persistance et migration
- `public/assets/js/cloud/simulateur.js`, traductions, aide et manifeste Cloud
- `tests/Integration/Cloud/CloudTest.php`, `modules/cloud/`, `ACCEPTANCE_TESTS.md`, `CURRENT_SPRINT.md`, `CHANGELOG.md`

**Fini quand**
- [ ] Deux appareils connectés au même compte Portal contrôlent et affichent la session propriétaire (AUTO)
- [ ] États bornés, provenance `SIMULATED`, expiration 15 min d'inactivité / 4 h maximum et réponses privées non cachées (AUTO)
- [ ] CSRF, droits, confidentialité 404, schéma strict, limite taille/cadence, révision et rejeu idempotent testés (AUTO)
- [ ] Le polling s'arrête hors visibilité et reprend avec temporisation bornée ; les commandes rejouent le même UUID après réseau ambigu (AUTO)
- [ ] Aucune donnée ni commande véhicule réelle ; `composer test`, `composer analyse`, `composer cs`, `bin/console modules:verifier` verts en CI (AUTO)
- [ ] Aide, spécification, version, roadmap, changelog et critères reflètent le résultat réel (DOC)

---
