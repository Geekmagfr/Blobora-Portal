# CURRENT_SPRINT.md — Tâches actives

**Sprint ouvert le :** 05/12/2026 · **Objectif :** connexion unique à BookStack livrée (CORE-53, WIK-03) ; clore le jalon 13 (mot de passe oublié, invitations), le module Gestion du catalogue (jalon 14), la spécification ID-34 et livrer CLD-04, le simulateur Cloud multi-appareils.

**Règles**
- 3 à 6 tâches. Une tâche n'entre ici qu'avec ses fichiers prévus et ses critères « fini quand ».
- Claude ne commence une tâche absente de ce fichier qu'avec l'accord d'Eric, et une seule à la fois.
- Au début d'une tâche : état ◐ ici et dans la roadmap du composant. À la fin (PR) : critères cochés avec le résultat réel des tests ; dans la PR, la tâche passe ☑ dans sa roadmap, les critères sont recopiés dans `ACCEPTANCE_TESTS.md` et la tâche sort d'ici.
- Une tâche bloquée prend `[!]` et « Bloquée par : … » ; elle reste ici tant qu'Eric ne l'a pas renvoyée dans sa roadmap.
- `AUTO` : test automatisé nommé dans la PR · `VPS` : vérification d'Eric sur le VPS · `DOC` : relecture.

---

## Ensuite (hors sprint)
- **CTL-02** Revue de modules d'autres auteurs — CTL-01 ☑, peut être placée au prochain sprint.


## JOU-01 — Spécification du module Coffre à jouets · ◐
Branche `jou-01-specification-coffre-jouets` · documentation · ouverte sur décision d'Eric du 11/12/2026 · *Origine : ID-47, ID-08*  
Point de départ : fiche [`docs/idees/ID-47-coffre-a-jouet.md`](docs/idees/ID-47-coffre-a-jouet.md) et ses arbitrages (§9) · module de gestion de stock familial, sur le modèle du Stock et du Vestiaire des enfants

**Fichiers prévus**
- `modules/coffre_jouets/SPECIFICATION.md` (à créer), `MODULE.md` et `ROADMAP.md` (complétés)
- Mises à jour de `ROADMAP.md`, `CURRENT_SPRINT.md`, `ACCEPTANCE_TESTS.md`, `CHANGELOG.md`, `IDEES.md` ; `PRIVACY.md` si le traitement des proches l'exige

**Fini quand**
- [x] Toutes les fonctions de la fiche ID-47 sont spécifiées, sans technologie ni nom de table hors de `DATABASE.md` (DOC) — `modules/coffre_jouets/SPECIFICATION.md` §4
- [x] Les arbitrages d'Eric du 11/12/2026 sont appliqués : identifiant `coffre_jouets`, enfants du référentiel commun (CORE-64), coffre par enfant ou « Commun », proches en tiers de qualité « Proche », montants réservés aux parents et plus, prêts avec rappels, fiche « à compléter », liste publique minimale ouvrable, export CSV seul (DOC) — §1.1, avec trois arbitrages de plus : PDF par CORE-65, parts des proches, proches = personnes
- [x] Ce que le noyau prend en charge, les permissions, le vocabulaire, les données prévues, les courriels, l'aide et le découpage JOU-02 à JOU-05 sont décrits (DOC) — §2, §3, §5 à §9, §12
- [x] Sécurité (`SECURITY.md`) et données personnelles des proches (`PRIVACY.md`) sont traitées ; critères d'acceptation rédigés (DOC) — §10, §11, §13 ; section de `PRIVACY.md` écrite avec le code (JOU-02)
- [ ] Eric valide explicitement la spécification avant toute implémentation (DOC)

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
