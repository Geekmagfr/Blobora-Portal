# CURRENT_SPRINT.md — Tâches actives

**Sprint ouvert le :** 05/12/2026 · **Objectif :** connexion unique à BookStack livrée (CORE-53, WIK-03) ; clore le jalon 13 (mot de passe oublié, invitations), le module Gestion du catalogue (jalon 14), la spécification ID-34 et livrer CLD-04, le simulateur Cloud multi-appareils.

**Règles**
- 3 à 6 tâches. Une tâche n'entre ici qu'avec ses fichiers prévus et ses critères « fini quand ».
- Claude ne commence une tâche absente de ce fichier qu'avec l'accord d'Eric, et une seule à la fois.
- Au début d'une tâche : état ◐ ici et dans la roadmap du composant. À la fin (PR) : critères cochés avec le résultat réel des tests ; dans la PR, la tâche passe ☑ dans sa roadmap, les critères sont recopiés dans `ACCEPTANCE_TESTS.md` et la tâche sort d'ici.
- Une tâche bloquée prend `[!]` et « Bloquée par : … » ; elle reste ici tant qu'Eric ne l'a pas renvoyée dans sa roadmap.
- `AUTO` : test automatisé nommé dans la PR · `LOCAL` : vérification d'Eric sur une instance locale (plus de test sur le VPS depuis le 12/12/2026) · `DOC` : relecture.

---

## VDE-04 — Migration de rétention 0004 : suppression des anciennes tables des enfants · ◐
Branche `vde-04-migration-retention` · code · *Dépend de : VDE-03 ☑*  
Spécification `docs/specifications/reprise-enfants-vestiaire.md` §4 et §7.3 · module Vestiaire 1.3.0 · décisions d'Eric du 12/12/2026 : échec clair si la reprise n'est pas faite ; tout le code de reprise est retiré

**Fichiers prévus**
- `src/Modules/Vestiaire_enfants/migrations/0004_retention_enfants.php` (contrôle des tables vides, puis `DROP` de `vestiaire_enfants_enfants_foyers`, `vestiaire_enfants_enfants` et de `vestiaire_enfants_vetements.enfant_id`)
- Retrait : `Service/RepriseEnfants.php`, `Taches/RepriseEnfantsTache.php`, `Console/ReprendreEnfants.php`, `Infrastructure/EnfantDepot.php`, écran de reprise (`ReglagesController`, gabarit), double lecture de `PorteeEnfants` et des dépôts (vêtements, prêts, demandes), déclarations de `Module.php`
- Tests : `tests/Integration/Vestiaire_enfants/` (migration, lecture par `enfant_ref` seul) ; suppression de `RepriseEnfantsTest.php`
- `module.json`, `versions.json`, articles d'aide (`reglages.md`, `enfants.md`, `nouveautes.md`), traductions, `DATABASE.md`, `modules/vestiaire_enfants/MODULE.md` et `ROADMAP.md`, `ROADMAP.md`, `CHANGELOG.md`, `ACCEPTANCE_TESTS.md`

**Fini quand**
- [ ] Sur une base où la reprise est terminée (tables vides), la 0004 supprime les deux tables et la colonne `vetements.enfant_id` (AUTO)
- [ ] Sur une base où il reste un enfant ou un vêtement lié à un ancien enfant, la 0004 échoue sans rien supprimer, avec un message qui dit d'installer d'abord la version 1.2.x et de laisser la reprise se terminer (AUTO)
- [ ] Le Vestiaire lit les enfants uniquement par `EnfantsInterface` et `enfant_ref` ; plus aucun code ne lit les anciennes tables ni le paramètre `vestiaire_enfants.enfants_repris` (AUTO)
- [ ] La tâche, l'écran et la commande de reprise sont retirés ; l'aide est à jour (`bin/console aide:verifier`) (AUTO, DOC)
- [ ] Installation neuve et démonstration : chargement et suppression sans erreur (AUTO, LOCAL)
- [ ] `composer test` et `composer analyse` passent (AUTO)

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
