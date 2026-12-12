# CURRENT_SPRINT.md — Tâches actives

**Sprint ouvert le :** 05/12/2026 · **Objectif :** connexion unique à BookStack livrée (CORE-53, WIK-03) ; clore le jalon 13 (mot de passe oublié, invitations), le module Gestion du catalogue (jalon 14), la spécification ID-34 et livrer CLD-04, le simulateur Cloud multi-appareils.

**Règles**
- 3 à 6 tâches. Une tâche n'entre ici qu'avec ses fichiers prévus et ses critères « fini quand ».
- Claude ne commence une tâche absente de ce fichier qu'avec l'accord d'Eric, et une seule à la fois.
- Au début d'une tâche : état ◐ ici et dans la roadmap du composant. À la fin (PR) : critères cochés avec le résultat réel des tests ; dans la PR, la tâche passe ☑ dans sa roadmap, les critères sont recopiés dans `ACCEPTANCE_TESTS.md` et la tâche sort d'ici.
- Une tâche bloquée prend `[!]` et « Bloquée par : … » ; elle reste ici tant qu'Eric ne l'a pas renvoyée dans sa roadmap.
- `AUTO` : test automatisé nommé dans la PR · `LOCAL` : vérification d'Eric sur une instance locale (plus de test sur le VPS depuis le 12/12/2026) · `DOC` : relecture.

---

## CORE-66 — Contrat d'import des enfants vers le référentiel commun · ☐
Branche prévue `core-66-contrat-import-enfants` · code (noyau et Famille) · *Dépend de : CORE-64 ☑, FAM-01 ☑* · inscrite sur décision d'Eric du 12/12/2026 · ADR 0057 · préalable à VDE-03  
Spécification `docs/specifications/reprise-enfants-vestiaire.md` §2 et §3.2

**Fichiers prévus**
- `src/Core/Domain/Enfant/ImportEnfantsInterface.php`, valeur de la demande de création, implémentation neutre `AucunImportEnfants.php` ; déclaration dans `src/Core/Kernel/Kernel.php`
- Famille : implémentation (service à côté de `GestionEnfants`), déclaration dans `src/Modules/Famille/Module.php`, libellés de journal
- Tests unitaires et d'intégration (`tests/Unit/…`, `tests/Integration/Famille/…`)
- `docs/DEVELOPPER_UN_MODULE.md`, `modules/famille/MODULE.md`, `CHANGELOG.md` ; versions du noyau et de Famille (évolution)

**Fini quand**
- [ ] Sans Famille, chaque opération refuse avec un message clair (AUTO)
- [ ] `chercher` trouve l'enfant par prénom (sans casse ni accents), date de naissance (ou toutes deux vides) et au moins un compte commun ; rien sinon (AUTO)
- [ ] `creer` crée l'enfant avec couleur, état, corbeille, `is_demo` et rattachements, et rend son identifiant ; journalisé par Famille dans la même transaction (AUTO)
- [ ] `rattacher` ajoute seulement les comptes manquants, n'en retire aucun ; journalisé (AUTO)
- [ ] Contrat décrit dans `docs/DEVELOPPER_UN_MODULE.md` et `modules/famille/MODULE.md` (DOC)

## Ensuite (hors sprint)
- **CTL-02** Revue de modules d'autres auteurs — CTL-01 ☑, peut être placée au prochain sprint.


## VDE-03 — Reprise des enfants du Vestiaire dans Famille · ◐ (spécification validée)
Branche `vde-03-reprise-enfants-famille` · documentation · *Dépend de : FAM-01 ☑* · lancée en pilotage automatique le 12/12/2026 à la demande d'Eric  
Spécification `docs/specifications/reprise-enfants-vestiaire.md` · ADR 0057 acceptée, ADR 0056 amendée · décisions d'Eric du 12/12/2026 (Q1 à Q7)

**Fichiers prévus (cette PR)**
- `docs/specifications/reprise-enfants-vestiaire.md`, `docs/adr/0057-import-des-enfants-vers-le-referentiel.md`, amendement de `docs/adr/0056-referentiel-enfants-fourni-par-un-module.md`
- Mises à jour de `ARCHITECTURE.md`, `modules/vestiaire_enfants/ROADMAP.md`, `CURRENT_SPRINT.md`, `CHANGELOG.md`

**Fini quand**
- [x] Constat du code actuel : tables, clés étrangères, écrans et permissions touchés (DOC)
- [x] Chemin d'écriture vers Famille comparé (trois options) et proposé dans l'ADR 0057 (DOC)
- [x] Déroulé, rétention, retour arrière et tests prévus décrits (DOC)
- [x] Eric répond aux questions Q1 à Q7 et valide l'ADR 0057 ; ADR 0056 amendée (DOC, 12/12/2026)
- [ ] Code : dans CORE-66 (contrat d'import), puis VDE-03 (hors de cette PR)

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
