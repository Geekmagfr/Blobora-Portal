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


## CORE-64 — Référentiel commun des enfants : spécification et ADR · ◐
Branche `core-64-referentiel-enfants` · documentation · ouverte sur décision d'Eric du 11/12/2026 · *Préalable à : FAM-01, puis JOU-02 et VDE-03*  
Spécifications `docs/specifications/referentiel-enfants.md` (contrat du noyau) et `modules/famille/SPECIFICATION.md` (module Famille) · ADR 0056 proposée

**Fichiers prévus**
- `docs/specifications/referentiel-enfants.md`, `docs/adr/0056-referentiel-enfants-fourni-par-un-module.md`
- `modules/famille/SPECIFICATION.md`, `MODULE.md`, `ROADMAP.md` (nouveau composant `FAM`)
- Mises à jour de `ARCHITECTURE.md`, `ROADMAP.md`, `noyau/ROADMAP.md`, `CURRENT_SPRINT.md`, `CHANGELOG.md`, et des dépendances du Coffre à jouets et du Vestiaire

**Fini quand**
- [x] Les décisions d'Eric du 11/12/2026 sont appliquées : module Famille derrière un contrat du noyau, gestion par les parents pour leurs enfants, 0 à n comptes rattachés, prénom, date de naissance, couleur, photo, compte de l'enfant (DOC)
- [x] Contrat en lecture seule, règle de visibilité, déclarations des modules, événements, références sans clé étrangère et comportement sans module Famille décrits (DOC)
- [x] Écrans, droits, sécurité, données personnelles, démonstration et critères d'acceptation de FAM-01 décrits ; ADR 0056 et ligne d'`ARCHITECTURE.md` (DOC)
- [ ] Eric valide explicitement la spécification et l'ADR avant toute implémentation (DOC)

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
