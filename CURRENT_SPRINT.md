# CURRENT_SPRINT.md — Tâches actives

**Sprint ouvert le :** 05/12/2026 · **Objectif :** connexion unique à BookStack livrée (CORE-53, WIK-03) ; clore le jalon 13 (mot de passe oublié, invitations), le module Gestion du catalogue (jalon 14), la spécification ID-34 et livrer CLD-04, le simulateur Cloud multi-appareils.

**Règles**
- 3 à 6 tâches. Une tâche n'entre ici qu'avec ses fichiers prévus et ses critères « fini quand ».
- Claude ne commence une tâche absente de ce fichier qu'avec l'accord d'Eric, et une seule à la fois.
- Au début d'une tâche : état ◐ ici et dans la roadmap du composant. À la fin (PR) : critères cochés avec le résultat réel des tests ; dans la PR, la tâche passe ☑ dans sa roadmap, les critères sont recopiés dans `ACCEPTANCE_TESTS.md` et la tâche sort d'ici.
- Une tâche bloquée prend `[!]` et « Bloquée par : … » ; elle reste ici tant qu'Eric ne l'a pas renvoyée dans sa roadmap.
- `AUTO` : test automatisé nommé dans la PR · `LOCAL` : vérification d'Eric sur une instance locale (plus de test sur le VPS depuis le 12/12/2026) · `DOC` : relecture.

---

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
- [ ] Code : CORE-66 (contrat d'import) ☑, puis VDE-03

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


## CLD-13 — Sous-navigation et maquette Auto Cloud alignée · ◐
Branche `cld-05-auto-cloud-subnavigation` · tâche explicitement autorisée le 12/12/2026 · dépend de : CLD-03 ☑, CLD-04 ☑, LCH-13 ◐.

**Fini quand**
- [ ] Le menu latéral global Portal présente Auto Cloud en arborescence avec Poste de travail, Simuler l’ordinateur de bord, Interface de l’autoradio et Paramètres Cloud.
- [ ] Mode Autoradio ouvre le prototype Automotive versionné ; l’ancien écran vert est préservé dans une archive.
- [ ] Le Mode Autoradio d’une session simulateur utilise ce même prototype et reçoit les snapshots synthétiques par message de même origine ; les commandes restent dans l’API authentifiée/CSRF.
- [ ] Paramètres Cloud expose les catégories Launcher/Companion attendues et marque clairement les fonctions non livrées.
- [ ] La provenance, la synchronisation Automotive → Portal et la dépendance à FEATURE_CHECKLIST.md sont documentées.
- [ ] CI PHP et rendu navigateur local réussis ; aucun test matériel revendiqué.


## CLD-14 — Poste de travail Auto Cloud · ◐
Branche `cld-14-auto-cloud-workbench` · autorisé par Eric le 12/12/2026 · dépend de : CLD-13, CLD-03, CLD-04, LCH-13.

**Fichiers prévus**
- `src/Modules/Cloud/templates/accueil.html.twig`, `simulateur-web.html.twig`, `_simulateur-local.html.twig`, `mode-autoradio.html.twig`, `parametres.html.twig`, `Http/CloudController.php`, `Module.php`, `translations/fr/cloud.php`, `Aide/fr/accueil.md`
- `public/assets/css/cloud/workbench.css`, `public/assets/js/cloud/workbench.js`, `autoradio-fullscreen.js`
- public/assets/css/cloud/vehicle-model.css, public/assets/js/cloud/vehicle-model.js, vehicle-model-preview.js
- `modules/cloud/ROADMAP.md`, `SPECIFICATION.md`, `UI_REFERENCE.md`, `MODULE.md`, `CHANGELOG.md`, `ACCEPTANCE_TESTS.md`, `CURRENT_SPRINT.md`, `src/Modules/Cloud/module.json`, `versions.json`

**Fini quand**
- [ ] L’accueil donne au Launcher toute la largeur de contenu Portal au format 16:9 ; le simulateur a une destination dédiée dans la navigation latérale globale et reste relié à la maquette sans création de session.
- [ ] Aucune page Auto Cloud n’affiche une seconde colonne de navigation interne.
- [ ] Les onglets du même navigateur reçoivent les états synthétiques ; console et diagramme montrent les échanges réellement émis.
- [ ] L’apparence du simulateur reprend les couleurs et surfaces de la maquette Launcher, sans dépendance visuelle à Portal.
- [ ] La page Interface de l’autoradio explique test, configuration, export et synchronisation ; nouvel onglet et plein écran fonctionnent côté web.
- [ ] Paramètres Cloud présente toutes les options connues et marque chaque fonction Maquette, Non implémenté ou À préciser.
- [ ] BCM, UCH, OBD-II, API, JSON et GPX sont explicités dans un glossaire visible et l’aide.
- [ ] Roadmap et découpage des PR documentent le canal de test Android comme jalon non bloquant pour la version UX.
- [ ] La grille Launcher propose le widget Voiture, rotatif sans commandes; les six ouvrants se pilotent depuis le simulateur et se synchronisent au widget et à la visionneuse. Le pack est conservé uniquement dans le navigateur.
- [ ] Contrôle visuel local et contrôles automatisés pertinents sont passés ; résultat documenté dans la PR.
