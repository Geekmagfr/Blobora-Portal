# CURRENT_SPRINT.md — Tâches actives

**Sprint ouvert le :** 05/12/2026 · **Objectif :** connexion unique à BookStack livrée (CORE-53, WIK-03) ; clore le jalon 13 (mot de passe oublié, invitations), le module Gestion du catalogue (jalon 14), la spécification ID-34 et livrer CLD-04, le simulateur Cloud multi-appareils.

**Règles**
- 3 à 6 tâches. Une tâche n'entre ici qu'avec ses fichiers prévus et ses critères « fini quand ».
- Claude ne commence une tâche absente de ce fichier qu'avec l'accord d'Eric, et une seule à la fois.
- Au début d'une tâche : état ◐ ici et dans la roadmap du composant. À la fin (PR) : critères cochés avec le résultat réel des tests ; dans la PR, la tâche passe ☑ dans sa roadmap, les critères sont recopiés dans `ACCEPTANCE_TESTS.md` et la tâche sort d'ici.
- Une tâche bloquée prend `[!]` et « Bloquée par : … » ; elle reste ici tant qu'Eric ne l'a pas renvoyée dans sa roadmap.
- `AUTO` : test automatisé nommé dans la PR · `LOCAL` : vérification d'Eric sur une instance locale (plus de test sur le VPS depuis le 12/12/2026) · `DOC` : relecture.

---

## CORE-47 — Service documentaire commun, PDF et PMD pilote · ◐
Branche `core-47-document-service` basée sur COP-04 pour le premier consommateur Coparentalité; utilisateur a confirmé le périmètre le 21/12/2026.

**Fichiers prévus**
- `src/Core/Domain/Document/`, `src/Core/Infrastructure/Document/`, `src/Core/Service/ServiceDocuments.php`, `src/Core/Kernel/Kernel.php`
- `composer.json`, noyau/module Coparentalité et tests d’intégration
- ADR 0062, aide, roadmaps, changelog, versions et critères d’acceptation

**Fini quand**
- [ ] Le modèle commun ne permet que des blocs structurés avec bornes de taille; les modules ne fournissent pas de HTML (AUTO)
- [ ] Le moteur PDF s’installe par Composer sans service système et renvoie des octets sans stockage; le consommateur fixe l’entête et la durée de vie (AUTO)
- [ ] Coparentalité exporte l’année choisie avec synthèse, calendrier journalier par mois, fériés/week-ends, vacances et provenance, dans les mêmes droits que la fiche; le prénom reste masqué par défaut (AUTO)
- [ ] L’export PDF/UA balisé et la langue sont vérifiés dans la sortie; conformité formelle à qualifier manuellement (AUTO/DOC)
- [x] L’adaptateur PHP génère un `.pmd` depuis le modèle structuré, sans appel au binaire Rust; le document n’embarque pas de disposition de page, et le lecteur PMD calcule le rendu (DOC/AUTO)
- [ ] Versions, ADR, aide, changelog et acceptance tests sont à jour; CI et contrôles PHP passent (AUTO/DOC)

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

## COP-01 — Spécification Coparentalité et exports documentaires · ◐
Branche `cop-01-specification-coparentalite` · explicitement demandé par Eric le 21/12/2026.

**Fichiers prévus**
- `modules/coparentalite/MODULE.md`, `ROADMAP.md`, `SPECIFICATION.md`
- `docs/adr/0062-export-documents-pdf-et-portable-markdown.md`
- Mises à jour de `noyau/ROADMAP.md`, `ARCHITECTURE.md`, `ROADMAP.md`, `CHANGELOG.md` et `CURRENT_SPRINT.md`

**Fini quand**
- [x] L'assistant, les motifs courants et personnalisés, le calendrier français et les compteurs jours/nuits sont spécifiés (DOC).
- [x] La visibilité par enfant, la décision bilatérale, les contre-propositions et la piste d'audit sont spécifiées (DOC).
- [x] ICS appartient au module; PDF/PMD passent par le modèle documentaire du CORE, avec évaluation explicite du brouillon PMD 0.1 (DOC).
- [x] L'ADR et le découpage COP-02 à COP-04 donnent les responsabilités, dépendances et limites (DOC).
- [x] Les décisions d'attribution des jours et de territorialité des calendriers sont validées par Eric (DOC).

## COP-02 — Assistant et moteur de calendrier Coparentalité · ◐
Branche `cop-02-moteur-calendrier` · autorisé par Eric le 21/12/2026 après confirmation des choix fonctionnels.

**Fichiers en cours**
- `src/Modules/Coparentalite/` : assistant, moteur, référentiels, dépôt, service d'hébergement, migration et aide.
- `modules/coparentalite/ROADMAP.md`, `DATABASE.md`, `CURRENT_SPRINT.md`

**Fini quand**
- [ ] Le planning est rattaché à un enfant visible; seuls les parents rattachés peuvent le modifier.
- [ ] Les rythmes standards et personnalisés produisent des journées fractionnées selon les heures et un décompte distinct des nuits.
- [ ] Le calendrier français affiche les fériés nationaux/locaux et les périodes scolaires officielles publiées de la zone sélectionnée.
- [ ] Le contrat `HebergementEnfantsInterface` fournit les nuits connues sans dépendance du noyau à ce module.
- [ ] Le jalon, le rendu et les limites fonctionnelles sont documentés; contrôles statiques réussis.

## COP-03 — Propositions d'échange Coparentalité · ◐
Branche `cop-03-echanges` · autorisé par Eric le 21/12/2026.

**Fini quand**
- [ ] Une proposition privée au parent destinataire permet acceptation, refus ou contre-proposition.
- [ ] Le calendrier et l'hébergement ne sont modifiés qu'après acceptation; une version de planning dépassée rend la proposition obsolète.
- [ ] Chaque décision est append-only et journalisée sans notes privées.
- [ ] Le compte enfant reste en lecture seule et n'accède pas aux échanges; son partage du planning est fermé par défaut.
- [ ] Les tests couvrent les états, l'accès et l'absence d'effet avant accord.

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
Branche `cld-14-auto-cloud-van-reference` · autorisé par Eric le 12/12/2026 ; extension « Référentiel VAN » demandée le 16/12/2026 · dépend de : CLD-13, CLD-03, CLD-04, LCH-13.

**Fichiers prévus**
- `src/Modules/Cloud/templates/accueil.html.twig`, `simulateur-web.html.twig`, `_simulateur-local.html.twig`, `mode-autoradio.html.twig`, `parametres.html.twig`, `referentiel-van.html.twig`, `Domain/CatalogueVan.php`, `Http/CloudController.php`, `Module.php`, `translations/fr/cloud.php`, `Aide/fr/accueil.md`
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
- [ ] Une page de documentation Auto Cloud distincte du Poste de travail explique trame brute → parseur → valeurs Launcher et décrit les IDEN 0x8A4, 0x564, 0x664, 0x4FC, 0x464, 0x4DC et 0x824 ; Radio et Navigation restent hors périmètre, les acronymes de la page ont un lexique anglais/français, avec illustrations Blobby. La page ne lit ni ne simule de trames véhicule.
- [ ] Roadmap et découpage des PR documentent le canal de test Android comme jalon non bloquant pour la version UX.
- [ ] La grille Launcher propose le widget Voiture, rotatif sans commandes; les six ouvrants se pilotent depuis le simulateur et se synchronisent au widget et à la visionneuse. Le pack est conservé uniquement dans le navigateur.
- [ ] Contrôle visuel local et contrôles automatisés pertinents sont passés ; résultat documenté dans la PR.


## CLD-30 — Volet diagnostic Android simulé · ◐

Branche `cld-30-diagnostic-maquette` · autorisée par Eric le 15/12/2026. Dépend de CLD-29 et LCH-28.

**Fini quand**
- [ ] Le volet Diagnostic présente la structure et les styles de LCH-28, en FR/EN et clair/sombre.
- [ ] Saisie de version et bouton de démonstration utilisables ; toutes les caractéristiques restent inconnues, aucune collecte ni action réelle.
- [ ] Qualification Chrome 800×480 verte ; aucune validation matérielle.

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
