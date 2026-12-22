# Roadmap — Noyau Blobora (`CORE`)

**Progression :** 50/68 · **Statut :** en cours · **Version :** noyau 1.49.0
**Code :** `src/Core/`, `migrations/core/`, `templates/core/`, `wp-plugin/` · **Branches :** `core-<nn>-<nom-court>`  
Contrat offert aux modules : `docs/DEVELOPPER_UN_MODULE.md`. Spécifications : `SPECIFICATION.md` (§0 dit quelle section relève du noyau) et `docs/specifications/`.

Légende : ☑ validé et fusionné · ◐ en cours ou en revue · ☐ planifiée · — à placer · ⊘ abandonnée (non comptée) · `[!]` bloquée

Règles : identifiants jamais renumérotés ni réutilisés ; une tâche abandonnée reste ici avec sa date et sa raison ; l'état change dans la même PR que le code, avec la progression de ce fichier et celle de `ROADMAP.md`.

---

## En cours

◐ **CORE-47 — Service documentaire : modèle commun et exports PDF/PMD** · branche `core-47-pmd-export` · dépend de COP-04 pour le pilote
  - [ ] Modèle documentaire structuré et borné, sans HTML fourni par les modules (AUTO)
  - [ ] Adaptateur PDF PHP intégré, réponse en mémoire, scripts de préparation des polices intégrés à Composer (AUTO)
  - [ ] Export annuel Coparentalité avec contrôle d’accès hérité, compteurs, fériés et vacances; prénom absent par défaut (AUTO)
  - [ ] PDF/UA balisé demandé par le moteur; qualification de conformité formelle documentée comme restant à établir (DOC)
  - [x] Sérialiseur PHP PMD 0.1 : contenu structuré sans disposition de page, sans service ni binaire d’exécution (AUTO/DOC)
  - [ ] ADR 0062, changelog, aide, contrats et versions noyau/module à jour (DOC)

## Planifiées

Aucune tâche du noyau planifiée.

## À placer

- — **CORE-35** Spécification des personnalisations sans code, à la manière de Brindille
  Gabarits modifiables dans un langage sûr (sans PHP, réseau, écriture de fichier ni secrets) : reçus, étiquettes, courriels, pages publiques, snippets ; conservés aux mises à jour, « remettre à l'état d'origine », export et import. Critère : spécification et ADR validées (langage, périmètre, droits). ADR 0038.
- — **CORE-36** Éditeur de gabarits dans l'interface · *Dépend de : CORE-35*
  Critère : un trésorier modifie un reçu sans développeur ; la mise à jour du module conserve sa modification.
- — **CORE-41** Détection d'une base copiée depuis la production
  `docs/specifications/environnements.md` §9. Critère : base de production restaurée sous une autre adresse → effets retenus jusqu'à confirmation.
- — **CORE-48** Import CSV
- — **CORE-49** Rôle par module
- — **CORE-50** API d'écriture authentifiée
- — **CORE-51** Plusieurs organisations sur un même portail


- — **CORE-54** Prototype et évaluation du moteur de grille/fenêtres — *Dépend de : Workspace-01 ☑* · Spéc. `docs/specifications/core-54-prototype-moteur-workspace.md`
  Prototype isolé de grille et de fenêtres, comparaison reproductible des solutions légères, mesures de poids et performances, évaluation clavier/accessibilité, responsive/tactile, licences, maintenance et dépendances. Recommandation motivée et stratégie de repli ; aucun choix technologique ni ajout de dépendance à l'application avant validation.
- — **CORE-55** Préférences Workspace : modèle, persistance et API sécurisée — *Dépend de : CORE-54*
  Concevoir puis implémenter le stockage versionné des préférences par compte et par accueil/espace ; API authentifiée, CSRF, validation stricte, limites de taille, concurrence et suppression liée au compte. Critère : préférences isolées entre utilisateurs, migrations non destructives et récupération sur données obsolètes.
- — **CORE-56** Disposition classique personnalisable — *Dépend de : CORE-55*
  Grille responsive, déplacement, tailles prédéfinies, masquage/réactivation via catalogue, réinitialisation et règles d'instances des widgets. Critère : un même widget peut avoir une disposition différente dans chaque espace ; les widgets historiques restent affichés selon leur ordre initial.
- — **CORE-57** Intégration du shell classique dans l'accueil et les espaces — *Dépend de : CORE-56*
  Intégrer le rendu personnalisable aux pages existantes sans changer les routes métier ; repli complet sans JavaScript avancé ; filtrage selon permissions et environnement. Critère : accueil et espaces utilisables en classique, y compris si Workspace interactif échoue.
- — **CORE-58** Contrat déclaratif des applications et rendu intégré — *Dépend de : CORE-57*
  Contrat rétrocompatible pour déclarer les applications, leurs routes internes et capacités ; validation côté serveur ; contrat explicite de rendu intégré ; navigation classique en repli. Critère : modules anciens inchangés, application non déclarée/non compatible ouverte en page classique, aucune route arbitraire injectée.
- — **CORE-59** Shell bureau minimal — *Dépend de : CORE-54, CORE-58*
  Fenêtres déplaçables/redimensionnables selon capacités, minimisation/restauration, dock, barre des tâches, focus et fermeture ; ouverture des seules applications autorisées. Critère : plusieurs applications compatibles utilisables simultanément sans iframe générique ni contournement des permissions.
- — **CORE-60** Bureaux virtuels et restauration — *Dépend de : CORE-55, CORE-59*
  Création/renommage/suppression de bureaux, déplacement de fenêtres, mémorisation des fenêtres et géométries, préférence de restauration automatique ou sans relance. Critère : restauration cohérente après reconnexion et traitement des applications/modules devenus indisponibles.
- — **CORE-61** Workspace mobile, accessibilité et durcissement — *Dépend de : CORE-56 à CORE-60*
  Navigation mobile plein écran, commandes clavier alternatives au glisser-déposer, focus et annonces accessibles, réduction des animations, limites de performance, sécurité et tests de non-régression. Critère : parcours complet mobile/clavier, mode classique toujours disponible et revue sécurité/performance concluante.
- — **CORE-65** Documents PDF dans le service de fichiers — touche aussi JOU, MAI, SCO
  Décision d'Eric du 11/12/2026 (spécification JOU-01) : le service de fichiers n'accepte que des images ; ajouter les documents PDF (type vérifié par le contenu, taille limitée, nom aléatoire, stockage hors racine, toujours servis à un compte connecté en téléchargement avec `nosniff`, jamais publics), sans ré-encodage possible : risques et parade décrits dans une ADR. Utilisé pour les notices du Coffre à jouets. Distinct de CORE-47 (génération de PDF). Critère : ADR validée, PDF piégé refusé ou neutralisé, tests de droits.
- — **CORE-67** Coffre documentaire chiffré — *Dépend de : CORE-65* · touche aussi MAI, SCO · ADR 0060
  Décision d'Eric du 17/12/2026 (spécification MAI-01) : service du noyau qui chiffre, range, sert et journalise des documents sensibles ; le module propriétaire décide des accès. Réutilisable par ID-11. Critère : fichier illisible hors du portail, altération détectée, accès refusé par défaut et journalisé, sauvegarde et restauration avec `app.cle` testées.
  Décision d'Eric du 20/12/2026 (spécification SCO-01) : la garde alternée est optionnelle et passe par un contrat du noyau ; implémentation neutre qui ne renvoie rien, remplacée par un futur module de garde alternée. Même visibilité que `EnfantsInterface`. Critère : sans fournisseur, `disponible()` faux et aucun module ne change de comportement ; enfant non visible → liste vide ; tests du contrat.

## Abandonnées

- ⊘ **CORE-52** « Modifier le code » d'un module depuis l'interface
  Abandonné le 28/11/2026 : remplacé par **Personnaliser** (gabarits sûrs, CORE-35), ADR 0038.

## Livrées

- ☑ **CORE-68** Contrat d'hébergement de l'enfant : `HebergementEnfantsInterface` (jours connus, valeur `HebergementJour`), implémentation neutre sans aucun jour (touche aussi SCO) — 1.47.0 · ADR 0061 · préalable à SCO-03
- ☑ **CORE-66** Contrat d'import des enfants vers le référentiel commun : `ImportEnfantsInterface` (chercher, créer, rattacher), implémentation neutre qui refuse, implémentation dans Famille 1.1.0 (touche aussi FAM, VDE) — 1.38.0 · ADR 0057 · préalable à VDE-03
- ☑ **CORE-64** Référentiel commun des enfants : spécification et ADR — module Famille derrière le contrat `EnfantsInterface` (touche aussi FAM, JOU, VDE) · ADR 0056 · validée par Eric le 11/12/2026 · code livré par FAM-01
- ☑ **CORE-63** Nouvelle clé de signature du catalogue : phrase secrète de l'ancienne clé perdue, nouvelle clé publique dans `noyau.json`, mise à jour manuelle des portails 1.34.1 et antérieurs — 1.35.0
- ☑ **CORE-62** Qualités des tiers fournies par les modules : champ `qualites_tiers` du manifeste, le noyau ne garde que partenaire et fournisseur (touche aussi STK, ADH) — 1.33.0 · ADR 0055 · migration `core/0025`
Détail de chaque phase : `docs/historique/ROADMAP-jusqu-a-1.26.md` ; critères : `ACCEPTANCE_TESTS.md`.

- ☑ **CORE-00** Analyse et architecture (spécification, architecture, base, règles de travail) — phase 0 · jalon 0
- ☑ **CORE-01** Socle technique : routeur, middlewares, Twig, PDO, migrations par composant, `ModuleRegistry`, CI — phase 1 · jalon 1
- ☑ **CORE-02** Installation : assistant web reprenable, `installed.lock`, maintenance pendant les migrations — phase 2 · jalon 1
- ☑ **CORE-03** Authentification, rôles globaux, `Policy`, comptes, écran web de mise à jour — phase 3 · jalon 1
- ☑ **CORE-04** Journal, fichiers et photos, paramètres, tâches planifiées — phase 4 · jalon 1
- ☑ **CORE-05** Export CSV, tableau de bord par widgets, page À propos (touche aussi STK) — phase 7 · 0.1.0 · jalon 1
- ☑ **CORE-06** Tiers : personnes et organisations, consentement, anonymisation — phase 8 · jalon 2
- ☑ **CORE-07** Champs personnalisés — phase 14 · jalon 3
- ☑ **CORE-08** Corbeille du noyau, vues enregistrées — phase 16 · jalon 3
- ☑ **CORE-09** Consultation publique et API publique — phase 18 · jalon 4
- ☑ **CORE-10** Extension WordPress (`wp-plugin/`) — phase 19 · jalon 4
- ☑ **CORE-11** Démonstration (`is_demo`) — phase 20 · jalon 4
- ☑ **CORE-12** Maintenance : orphelins, cohérence, sauvegarde documentée — phase 21 · jalon 4
- ☑ **CORE-13** Finalisation : PWA, RGAA, performances, revue de sécurité, archive de distribution — phase 22 · 1.0.0 · jalon 4
- ☑ **CORE-14** Fournisseur d'identité OpenID Connect — phase 24 · jalon 5
- ☑ **CORE-15** Groupes, fin d'accès, déconnexion back-channel — phase 25 · jalon 5
- ☑ **CORE-16** Espaces, accueil du portail, Administration, recherche globale, barre du bas — phase 27 · 1.2.0 · jalon 6
- ☑ **CORE-17** Bandeau d'installation sur téléphone — phase 28 · jalon 6
- ☑ **CORE-18** Nettoyage du noyau : libellés du journal par module, textes neutres — phase 37 · 1.9.1 · jalon 8
- ☑ **CORE-19** Correctif : bouton « Ajouter » de la barre du bas lisible — phase 38 · jalon 8
- ☑ **CORE-20** Refonte de Administration → Paramètres généraux — phase 39 · 1.10.0 · jalon 8
- ☑ **CORE-21** Spécification de la gestion des modules, ADR 0036–0038 — phase 40 · jalon 9
- ☑ **CORE-22** Manifeste `module.json`, icônes, table `modules`, outil `bin/catalogue` — phase 41 · 1.11.0 · jalon 9
- ☑ **CORE-23** Page Paramètres → Modules en cartes — phase 42 · 1.12.0 · jalon 9
- ☑ **CORE-24** Panneau Détails, actions par lot, modules tiers (`extensions/`) — phase 43 · 1.13.0 · jalon 9
- ☑ **CORE-25** Notes de version par module (`versions.json`) — phase 44 · 1.14.0 · jalon 9
- ☑ **CORE-26** Blobora : nom du produit, noyau neutre, vocabulaire adaptable (ADR 0039) — phase 45 · 1.15.0 · jalon 9
- ☑ **CORE-27** Logo Blobora, `TRADEMARKS.md` — phase 46 · 1.16.0 · jalon 9
- ☑ **CORE-28** Catalogue signé, versions disponibles (sans installation) — phase 47 · 1.17.0 · jalon 9
- ☑ **CORE-29** Spécification des mises à jour depuis l'interface, ADR 0040–0041 — phase 48 · jalon 10
- ☑ **CORE-30** Modules autonomes : un dossier et une archive signée par module — phase 49 · 1.18.0 · jalon 10
- ☑ **CORE-31** Mise à jour du noyau : étapes, sauvegarde, retour arrière, secours — phase 50 · 1.20.0 · jalon 10
- ☑ **CORE-32** Mise à jour des modules, plan combiné, Tout mettre à jour — phase 51 · 1.21.0 · jalon 10
- ☑ **CORE-33** Revenir à la version précédente (7 jours) — phase 52 · 1.22.0 · jalon 10
- ☑ **CORE-34** Modules tiers : mise à jour et téléversement signé — phase 53 · 1.23.0 · jalon 10
- ☑ **CORE-37** Courriels du noyau : boîte d'envoi, SMTP, test (ADR 0042) — phase 54 · 1.19.0 · jalon 11
- ☑ **CORE-38** Spécification des environnements, ADR 0043 — phase 57 · jalon 12
- ☑ **CORE-39** Environnements, côté noyau : déclaration, bandeau, effets retenus — phase 58 · 1.24.0 · jalon 12
- ☑ **CORE-40** Environnements, côté modules : champ `effets`, SPÉCIMEN, Paheko retenu (touche aussi CAI, STK) — phase 59 · 1.25.0 · jalon 12
- ☑ **CORE-42** Spécification « Mot de passe oublié et invitations », ADR 0044 — phase 60 · jalon 13
- ☑ **CORE-45** Spécification de la Gestion du catalogue, ADR 0045–0047 — phase 63 · jalon 14
- ☑ **CORE-46** Modules réservés à certains environnements, revue Blobora, versions retirées — phase 64 · 1.26.0 · jalon 14
- ☑ **CORE-43** Mot de passe oublié : lien à usage unique par courriel, alerte à chaque changement, connexion directe — 1.29.0 · ADR 0044 · jalon 13 · ex-phase 61 (validé sur le VPS le 10/12/2026)
- ☑ **CORE-44** Invitations des nouveaux comptes : lien de 7 jours, état et **Renvoyer l'invitation** dans Comptes — 1.30.0 · ADR 0044 · jalon 13 · ex-phase 62 (validé sur le VPS le 10/12/2026)
- ☑ **CORE-53** Profils d'application connectée fournis par les modules, création d'une application proposée par un module — 1.28.0 · ADR 0049 (validé sur le VPS le 10/12/2026)
