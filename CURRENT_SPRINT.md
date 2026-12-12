# CURRENT_SPRINT.md — Tâches actives

**Sprint ouvert le :** 05/12/2026 · **Objectif :** connexion unique à BookStack livrée (CORE-53, WIK-03) ; clore le jalon 13 (mot de passe oublié, invitations), le module Gestion du catalogue (jalon 14), la spécification ID-34 et livrer CLD-04, le simulateur Cloud multi-appareils.

**Règles**
- 3 à 6 tâches. Une tâche n'entre ici qu'avec ses fichiers prévus et ses critères « fini quand ».
- Claude ne commence une tâche absente de ce fichier qu'avec l'accord d'Eric, et une seule à la fois.
- Au début d'une tâche : état ◐ ici et dans la roadmap du composant. À la fin (PR) : critères cochés avec le résultat réel des tests ; dans la PR, la tâche passe ☑ dans sa roadmap, les critères sont recopiés dans `ACCEPTANCE_TESTS.md` et la tâche sort d'ici.
- Une tâche bloquée prend `[!]` et « Bloquée par : … » ; elle reste ici tant qu'Eric ne l'a pas renvoyée dans sa roadmap.
- `AUTO` : test automatisé nommé dans la PR · `LOCAL` : vérification d'Eric sur une instance locale (plus de test sur le VPS depuis le 12/12/2026) · `DOC` : relecture.

---

## JOU-02 — Module Coffre à jouets 1.0.0 · ◐
Branche `jou-02-module-coffre-jouets` · code · Coffre à jouets 1.0.0 · ouverte sur décision d'Eric du 12/12/2026 (pilotage automatique de JOU-02 à JOU-05) · *Dépend de : JOU-01 ☑, FAM-01 ☑*  
Spécification `modules/coffre_jouets/SPECIFICATION.md` §4.1 à §4.4, §4.7, §5, §7 à §11

**Fichiers prévus**
- `src/Modules/Coffre_jouets/` : `Module.php`, `module.json`, `Permissions.php`, `Domain/` (répartition, écart, statut, date d'obtention, fiche à compléter), `Infrastructure/`, `Service/`, `Http/`, `templates/`, `translations/fr/`, `Aide/fr/`, `Demo/`, `migrations/0001_initial.sql`
- `tests/Unit/CoffreJouets/`, `tests/Integration/CoffreJouets/`
- `DATABASE.md`, `PRIVACY.md`, `modules/coffre_jouets/MODULE.md`, `CHANGELOG.md`

**Fini quand**
- [ ] Un jouet se crée avec son seul nom et son coffre ; sans l'un des deux, refus avec message ; la fiche est « à compléter » et apparaît dans « À faire » — AUTO
- [ ] Sur smartphone, seuls nom, coffre, prix, origine et photos sont visibles ; le reste est replié ; le formulaire marche sans script — AUTO + LOCAL
- [ ] Trois proches à 60 € donnent trois parts de 20 € ; une répartition saisie dont la somme diffère du prix est refusée ; « Achat direct » et proches sont exclusifs — AUTO
- [ ] L'écart est calculé, jamais saisi, seulement si les deux prix existent — AUTO
- [ ] Un transfert garde le coffre initial, crée un mouvement et une ligne de journal ; refusé vers le même coffre ou pour un jouet sorti — AUTO
- [ ] Une sortie est refusée pour un jouet prêté ; son annulation exige un motif et ramène le jouet dans son coffre — AUTO
- [ ] Un fichier autre que JPEG, PNG, WebP est refusé ; les métadonnées des photos sont retirées (service du noyau) — AUTO
- [ ] Un Lecteur ne voit aucun montant, ni dans les pages, ni dans la recherche globale ; ses écritures sont refusées (403) — AUTO
- [ ] Le module ne lit aucune table d'un autre composant ; les enfants viennent du contrat `EnfantsInterface` — AUTO
- [ ] La démonstration se charge et se supprime sans toucher aux données réelles ; chaque écran a son article d'aide — AUTO

## Ensuite (hors sprint)
- **CTL-02** Revue de modules d'autres auteurs — CTL-01 ☑, peut être placée au prochain sprint.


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
