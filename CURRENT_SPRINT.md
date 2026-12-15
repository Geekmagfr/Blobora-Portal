# CURRENT_SPRINT.md — Tâches actives

**Sprint ouvert le :** 05/12/2026 · **Objectif :** connexion unique à BookStack livrée (CORE-53, WIK-03) ; clore le jalon 13 (mot de passe oublié, invitations), le module Gestion du catalogue (jalon 14), la spécification ID-34 et livrer CLD-04, le simulateur Cloud multi-appareils.

**Règles**
- 3 à 6 tâches. Une tâche n'entre ici qu'avec ses fichiers prévus et ses critères « fini quand ».
- Claude ne commence une tâche absente de ce fichier qu'avec l'accord d'Eric, et une seule à la fois.
- Au début d'une tâche : état ◐ ici et dans la roadmap du composant. À la fin (PR) : critères cochés avec le résultat réel des tests ; dans la PR, la tâche passe ☑ dans sa roadmap, les critères sont recopiés dans `ACCEPTANCE_TESTS.md` et la tâche sort d'ici.
- Une tâche bloquée prend `[!]` et « Bloquée par : … » ; elle reste ici tant qu'Eric ne l'a pas renvoyée dans sa roadmap.
- `AUTO` : test automatisé nommé dans la PR · `LOCAL` : vérification d'Eric sur une instance locale (plus de test sur le VPS depuis le 12/12/2026) · `DOC` : relecture.

---

## CLD-24 — Simulateur lié vitesse, régime et rapport ; pack voiture complet · ◐
Branche `cld-24-simulateur-transmission` · autorisée par Eric le 14/12/2026 · spécification d'abord, validation d'Eric avant le code · dépend de : CLD-04 ☑, CLD-14 ◐, CLD-21 ☑ · touche aussi SIM (contrat simulator-control, Automotive)  
Spécification : `modules/cloud/SPECIFICATION.md` § CLD-24 · données : fiche technique 307 1.6 HDi (Automotive PR #104, #105)

**Fichiers prévus**
- Spécification et données : `modules/cloud/SPECIFICATION.md`, `modules/cloud/packs/peugeot-307-sw-gris-fer/powertrain.json`, `vehicle.json`
- Code : `public/assets/js/cloud/transmission.js` (nouveau, pur), `workbench.js`, `simulateur.js`, `preferences.js`, `vehicle-model.js`, `vehicle-model-preview.js`, `public/assets/css/cloud/workbench.css`, `public/assets/cloud/launcher-prototype/index.html`
- `src/Modules/Cloud/templates/_simulateur-local.html.twig`, `simulateur.html.twig`, `Http/CloudController.php`, `Service/SimulateurEnLigne.php`, `translations/fr/cloud.php`, `Aide/fr/` (articles du simulateur et du pack)
- Tests : `tests/js/cloud/transmission.test.mjs` (nouveau, `node --test`), `tests/Integration/Cloud/CloudTest.php`
- `modules/cloud/ROADMAP.md`, `MODULE.md`, `CHANGELOG.md`, `ACCEPTANCE_TESTS.md`, `CURRENT_SPRINT.md`, `src/Modules/Cloud/module.json`, `versions.json`

**Fini quand**
- [ ] Eric valide la spécification § CLD-24 et les deux JSON de la 307 avant toute implémentation (DOC)
- [ ] En mode lié, déplacer le curseur de vitesse engage le rapport adapté et le compte-tours affiche le régime correspondant ; règles 1 à 7 couvertes par `node --test` (AUTO)
- [ ] Sélecteur R · N · 1 … n : rapport engagé en surbrillance visible sans la couleur, rapports absents du pack masqués, clavier et lecteur d'écran (AUTO, LOCAL)
- [ ] Sans pack : 6 rapports synthétiques, compteur 220 km/h, compte-tours 6 000 tr/min, mention « synthétique » (AUTO, LOCAL)
- [ ] Import du pack 307 v3 : 5 rapports, courses et cadrans 220 km/h / 6 000 tr/min, seuils du compte-tours du pack ; pack de test à 210 km/h : curseur et compteur à 210 ; `powertrain.json` invalide : rendu 3D conservé, valeurs par défaut et message (AUTO, LOCAL)
- [ ] Mode libre : curseurs indépendants comme avant (LOCAL)
- [ ] Session en ligne : `setDrive` validée, bornée, rejouable, 409 sur révision périmée (AUTO)
- [ ] Aide en ligne à jour ; `composer test`, `composer analyse`, `bin/console aide:verifier` passés (AUTO)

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


## CLD-29 — Maquette Launcher bilingue · ◐

Branche `cld-29-launcher-bilingue` · autorisée par Eric le 15/12/2026. Dépend de CLD-28.

**Fichiers** : maquette Launcher, apprentissage, widgets Pioneer et Voiture, tests JS et documentation Cloud.

**Fini quand**
- [ ] FR/EN s’applique aux menus, états, messages, boutons, attributs accessibles et aux trois apprentissages ; retour FR et langue persistée au rechargement.
- [ ] Les identifiants de champ et le stockage restent inchangés ; aucune donnée réelle.
- [ ] Tests Node et qualification Chrome à 800×480 verts ; aucune validation matérielle revendiquée.

## CLD-31 — Thèmes Origin et Horizon dans la référence Launcher · ◐

Branche `cld-31-themes-origin-horizon` · explicitement autorisée par Eric le 15/12/2026 après la spécification [LCH-29](https://github.com/Geekmagfr/Blobora-Automotive/pull/117). Dépend de CLD-23, CLD-29. Ne touche pas au diagnostic CLD-30 en revue.

**Fichiers** : prototype `index.html`, `theme-engine.js`, `theme-horizon.css`, tests Node/Chrome, docs Cloud, aide, version et changelog.

**Fini quand**
- [x] Origin par défaut, Horizon comme composition différente, sélecteur commun FR/EN, repli et stockage local sans toucher aux données (4 tests unitaires Node verts, syntaxe JS vérifiée).
- [ ] Qualification Chrome 800×480/1280×720, bascule, 11 widgets, ajout, palette, persistance et vitrine ; test écrit, non qualifié localement (installation Chromium incomplète).
- [ ] Validation visuelle locale Eric, CI verte ; aucun test matériel, SDK ni transfert Android revendiqué.

## CLD-32 — Pulse, Heritage, Touring et Vision · ◐

- Autorisé par Eric le 15/12/2026, pendant la revue de CLD-31 ; branche empilée sur CLD-31 pour isoler sa validation.
- Fichiers : référence Launcher Portal, registre et styles de thèmes, tests JS et documentation Cloud, versions noyau/module.
- [x] Quatre interfaces originales, compositions distinctes, même catalogue et mêmes bureaux ; tests unitaires du moteur : 6/6.
- [ ] CI : vérifier les six thèmes et les instances de widgets en navigateur (800 × 480 et 1280 × 720). Test étendu ; Chrome non disponible localement.
- [ ] Validation visuelle par Eric dans Auto Cloud (clair/sombre, lisibilité, commandes et personnalisation). Aucun report Android avant validation.
