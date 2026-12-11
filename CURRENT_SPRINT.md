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


## FAM-01 — Module Famille 1.0.0 et contrat du noyau des enfants · ◐
Branche `fam-01-module-famille` · code · noyau 1.37.0, Famille 1.0.0 · ouverte sur décision d'Eric du 12/12/2026 · *Dépend de : CORE-64 ☑* · *Préalable à : JOU-02, VDE-03*  
Spécifications `docs/specifications/referentiel-enfants.md` et `modules/famille/SPECIFICATION.md` · ADR 0056

**Fichiers prévus**
- Noyau : `src/Core/Domain/Enfant/` (`EnfantsInterface`, `Enfant`, `AucunReferentielEnfants`, `LiensEnfantsInterface`), `ModuleInterface::liensEnfants()`, `ModuleAbstrait`, `ModuleRegistry`, `Kernel` (implémentation neutre)
- Module : `src/Modules/Famille/` (manifeste, migration `famille/0001`, domaine, dépôt, services, contrôleurs, gabarits, traductions, tuile, recherche, corbeille, démonstration, aide)
- Tests : `tests/Unit/Famille/`, `tests/Integration/Famille/`
- Documentation : `DATABASE.md`, `PRIVACY.md`, `MODULE.md`, `docs/DEVELOPPER_UN_MODULE.md`, `CHANGELOG.md`, roadmaps

**Fini quand**
- [ ] Sans module Famille, le contrat est vide et rien ne change pour les modules existants (AUTO)
- [ ] Un parent ajoute un enfant et y est rattaché d'office ; il ne voit ni ne trouve les enfants des autres foyers, y compris par le contrat (AUTO)
- [ ] Le gestionnaire voit tous les enfants et choisit le compte de l'enfant (un compte pour un seul enfant) (AUTO)
- [ ] Corbeille refusée quand un module déclare une utilisation ; suppression définitive par la corbeille du portail (AUTO)
- [ ] Photo jamais publique ; journal sans prénom ni date de naissance (AUTO)
- [ ] Démonstration chargée et supprimée sans toucher au réel ; aide complète (AUTO)
- [ ] `composer test`, `composer analyse`, `bin/console aide:verifier` verts (AUTO)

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
