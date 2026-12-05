# Correspondance des anciennes phases avec les identifiants de tâches

Réorganisation de la feuille de route du 05/12/2026 (ADR 0048). Les phases 0 à 66 de l'ancienne `ROADMAP.md` (archivée dans `ROADMAP-jusqu-a-1.26.md`, ce dossier) reçoivent chacune un identifiant de tâche, une seule fois. Les branches `phase-XX-…` existantes gardent leur nom ; le CHANGELOG, les ADR et les spécifications antérieures continuent de citer les phases.

Jalons : les anciens jalons 9 (mises à jour) et 10 (gestion des modules) sont permutés pour suivre l'ordre des versions ; l'ancien jalon 15 (idées) devient `IDEES.md`.

| Phase | Identifiant | Intitulé | État | Branche | Version |
|---|---|---|---|---|---|
| 0 | CORE-00 | Analyse et architecture (spécification, architecture, base, règles de travail) | ☑ | `—` |  |
| 1 | CORE-01 | Socle technique : routeur, middlewares, Twig, PDO, migrations par composant, `ModuleRegistry`, CI | ☑ | `phase-01-socle` |  |
| 2 | CORE-02 | Installation : assistant web reprenable, `installed.lock`, maintenance pendant les migrations | ☑ | `phase-02-installation` |  |
| 3 | CORE-03 | Authentification, rôles globaux, `Policy`, comptes, écran web de mise à jour | ☑ | `phase-03-authentification` |  |
| 4 | CORE-04 | Journal, fichiers et photos, paramètres, tâches planifiées | ☑ | `phase-04-journal-fichiers-parametres` |  |
| 5 | STK-01 | Référentiels : familles, catégories, lieux, listes de valeurs ; activation d'un module | ☑ | `phase-05-stock-referentiels` |  |
| 6 | STK-02 | Objets : fiche, code, Déplacer, historique, recherche, filtres | ☑ | `phase-06-objets` |  |
| 7 | CORE-05 | Export CSV, tableau de bord par widgets, page À propos (touche aussi STK) | ☑ | `phase-07-export-tableau-de-bord` | 0.1.0 |
| 8 | CORE-06 | Tiers : personnes et organisations, consentement, anonymisation | ☑ | `phase-08-tiers` |  |
| 9 | STK-03 | Objets confiés : dépôt → rendu au propriétaire | ☑ | `phase-09-objets-confies` |  |
| 10 | STK-04 | Prêts multi-lignes, réservations, retours, caution | ☑ | `phase-10-prets` |  |
| 11 | STK-05 | Interventions et vue Atelier | ☑ | `phase-11-interventions` |  |
| 12 | STK-06 | Articles en quantité, mouvements, consommation depuis une intervention | ☑ | `phase-12-articles` |  |
| 13 | STK-07 | Sorties définitives et ventes | ☑ | `phase-13-sorties-ventes` | 0.2.0 |
| 14 | CORE-07 | Champs personnalisés | ☑ | `phase-14-champs-personnalises` |  |
| 15 | STK-08 | Ensembles, lots et QR codes | ☑ | `phase-15-regroupements-qr` |  |
| 16 | CORE-08 | Corbeille du noyau, vues enregistrées | ☑ | `phase-16-corbeille-vues` |  |
| 17 | STK-09 | Inventaire par lieu (touche aussi CORE : RGPD, `PRIVACY.md`) | ☑ | `phase-17-inventaire-rgpd` | 0.3.0 |
| 18 | CORE-09 | Consultation publique et API publique | ☑ | `phase-18-public-api` |  |
| 19 | CORE-10 | Extension WordPress (`wp-plugin/`) | ☑ | `phase-19-plugin-wordpress` |  |
| 20 | CORE-11 | Démonstration (`is_demo`) | ☑ | `phase-20-demo` |  |
| 21 | CORE-12 | Maintenance : orphelins, cohérence, sauvegarde documentée | ☑ | `phase-21-maintenance` |  |
| 22 | CORE-13 | Finalisation : PWA, RGAA, performances, revue de sécurité, archive de distribution | ☑ | `phase-22-finalisation` | 1.0.0 |
| 23 | MSG-01 | Spécification : Messagerie, fournisseur d'identité, groupes, événements, ADR 0023–0025 | ☑ | `phase-23-specification-messagerie` |  |
| 24 | CORE-14 | Fournisseur d'identité OpenID Connect | ☑ | `phase-24-fournisseur-identite` |  |
| 25 | CORE-15 | Groupes, fin d'accès, déconnexion back-channel | ☑ | `phase-25-groupes` |  |
| 26 | MSG-02 | Module Messagerie : robot Talk signé, diffusions (touche aussi CORE : événements diffusés) | ☑ | `phase-26-messagerie` | 1.1.0 |
| 27 | CORE-16 | Espaces, accueil du portail, Administration, recherche globale, barre du bas | ☑ | `phase-27-espaces-accueil` | 1.2.0 |
| 28 | CORE-17 | Bandeau d'installation sur téléphone | ☑ | `phase-28-installation-telephone` |  |
| 29 | STK-10 | Ajout rapide d'un objet ou d'une pièce, galerie (ADR 0027) | ☑ | `phase-29-ajout-rapide` | 1.3.0 |
| 30 | MSG-03 | Talk affiché dans le portail (ADR 0028) | ☑ | `phase-30-messagerie-integree` | 1.4.0 |
| 31 | ADH-01 | Spécification des modules Caisse et Adhérents, passerelle Paheko, ADR 0029–0030 | ☑ | `phase-31-specification-adherents` |  |
| 32 | CAI-01 | Encaissements en ajout seul, caisses, remises en banque, lien vente Stock | ☑ | `phase-32-caisse` | 1.5.0 |
| 33 | ADH-02 | Tarifs, adhésion et renouvellement, alerte dans le prêt | ☑ | `phase-33-adherents` | 1.6.0 |
| 34 | ADH-03 | Annuaire des membres consenti | ☑ | `phase-34-annuaire` | 1.7.0 |
| 35 | CAI-02 | Passerelle Paheko sans doublon | ☑ | `phase-35-passerelle-paheko` | 1.8.0 |
| 36 | AID-01 | Lot 1 : contrat `dossierAide()`, centre d'aide, bouton Aide, articles de chaque composant | ☑ | `phase-36-aide` | 1.9.0 |
| 37 | CORE-18 | Nettoyage du noyau : libellés du journal par module, textes neutres | ☑ | `phase-37-nettoyage-noyau` | 1.9.1 |
| 38 | CORE-19 | Correctif : bouton « Ajouter » de la barre du bas lisible | ☑ | `phase-38-bouton-ajouter` |  |
| 39 | CORE-20 | Refonte de Administration → Paramètres généraux | ☑ | `phase-39-parametres-generaux` | 1.10.0 |
| 40 | CORE-21 | Spécification de la gestion des modules, ADR 0036–0038 | ☑ | `phase-40-specification-modules` |  |
| 41 | CORE-22 | Manifeste `module.json`, icônes, table `modules`, outil `bin/catalogue` | ☑ | `phase-41-manifeste-modules` | 1.11.0 |
| 42 | CORE-23 | Page Paramètres → Modules en cartes | ☑ | `phase-42-page-modules` | 1.12.0 |
| 43 | CORE-24 | Panneau Détails, actions par lot, modules tiers (`extensions/`) | ☑ | `phase-43-details-lots-tiers` | 1.13.0 |
| 44 | CORE-25 | Notes de version par module (`versions.json`) | ☑ | `phase-44-details-notes-de-version` | 1.14.0 |
| 45 | CORE-26 | Blobora : nom du produit, noyau neutre, vocabulaire adaptable (ADR 0039) | ☑ | `phase-45-blobora` | 1.15.0 |
| 46 | CORE-27 | Logo Blobora, `TRADEMARKS.md` | ☑ | `phase-46-logo-blobora` | 1.16.0 |
| 47 | CORE-28 | Catalogue signé, versions disponibles (sans installation) | ☑ | `phase-47-versions-disponibles` | 1.17.0 |
| 48 | CORE-29 | Spécification des mises à jour depuis l'interface, ADR 0040–0041 | ☑ | `phase-48-specification-mises-a-jour` |  |
| 49 | CORE-30 | Modules autonomes : un dossier et une archive signée par module | ☑ | `phase-49-modules-autonomes` | 1.18.0 |
| 50 | CORE-31 | Mise à jour du noyau : étapes, sauvegarde, retour arrière, secours | ☑ | `phase-50-mise-a-jour-noyau` | 1.20.0 |
| 51 | CORE-32 | Mise à jour des modules, plan combiné, Tout mettre à jour | ☑ | `phase-51-mise-a-jour-modules` | 1.21.0 |
| 52 | CORE-33 | Revenir à la version précédente (7 jours) | ☑ | `phase-52-retour-version-precedente` | 1.22.0 |
| 53 | CORE-34 | Modules tiers : mise à jour et téléversement signé | ☑ | `phase-53-modules-tiers-televersement` | 1.23.0 |
| 54 | CORE-37 | Courriels du noyau : boîte d'envoi, SMTP, test (ADR 0042) | ☑ | `phase-54-courriels` | 1.19.0 |
| 55 | VDE-01 | Module 1.0.0 : reprise de Garde-Robe aux standards Blobora | ☑ | `phase-55-module-vetement` | module 1.0.0 |
| 56 | VDE-02 | Gestion des enfants depuis le vestiaire | ☑ | `phase-56-vestiaire-enfants-gestion-enfants` | module 1.1.0 |
| 57 | CORE-38 | Spécification des environnements, ADR 0043 | ☑ | `phase-57-specification-environnements` |  |
| 58 | CORE-39 | Environnements, côté noyau : déclaration, bandeau, effets retenus | ☑ | `phase-58-environnements-noyau` | 1.24.0 |
| 59 | CORE-40 | Environnements, côté modules : champ `effets`, SPÉCIMEN, Paheko retenu (touche aussi CAI, STK) | ☑ | `phase-59-environnements-modules` | 1.25.0 |
| 60 | CORE-42 | Spécification « Mot de passe oublié et invitations », ADR 0044 | ☑ | `phase-60-specification-mot-de-passe-oublie` |  |
| 61 | CORE-43 | Mot de passe oublié | ☐ | `core-43-mot-de-passe-oublie` | mineure suivante |
| 62 | CORE-44 | Invitations des nouveaux comptes | ☐ | `core-44-invitations` | mineure suivante |
| 63 | CORE-45 | Spécification de la Gestion du catalogue, ADR 0045–0047 | ☑ | `phase-63-specification-catalogue` |  |
| 64 | CORE-46 | Modules réservés à certains environnements, revue Blobora, versions retirées | ☑ | `phase-64-environnements-et-revue-noyau` | 1.26.0 |
| 65 | CTL-01 | Module Gestion du catalogue 1.0.0 | ☐ | `ctl-01-module-catalogue` | module 1.0.0 |
| 66 | CTL-02 | Revue de modules d'autres auteurs | ☐ | `ctl-02-revue-modules` | module 1.1.0 |

## Identifiants sans ancienne phase

| Identifiant | Intitulé | État | Origine |
|---|---|---|---|
| CORE-35 | Spécification des personnalisations sans code, à la manière de Brindille | — | ancienne roadmap (« à placer », « jalons suivants ») ou décision du 05/12/2026 |
| CORE-36 | Éditeur de gabarits dans l'interface | — | ancienne roadmap (« à placer », « jalons suivants ») ou décision du 05/12/2026 |
| CORE-41 | Détection d'une base copiée depuis la production | — | ancienne roadmap (« à placer », « jalons suivants ») ou décision du 05/12/2026 |
| CORE-47 | Service PDF du noyau (contrats, fiches, étiquettes) | — | ancienne roadmap (« à placer », « jalons suivants ») ou décision du 05/12/2026 |
| CORE-48 | Import CSV | — | ancienne roadmap (« à placer », « jalons suivants ») ou décision du 05/12/2026 |
| CORE-49 | Rôle par module | — | ancienne roadmap (« à placer », « jalons suivants ») ou décision du 05/12/2026 |
| CORE-50 | API d'écriture authentifiée | — | ancienne roadmap (« à placer », « jalons suivants ») ou décision du 05/12/2026 |
| CORE-51 | Plusieurs organisations sur un même portail | — | ancienne roadmap (« à placer », « jalons suivants ») ou décision du 05/12/2026 |
| CORE-52 | « Modifier le code » d'un module depuis l'interface | ⊘ | Abandonné le 28/11/2026 : remplacé par **Personnaliser** (gabarits sûrs, CORE-35), ADR 0038 |
| STK-11 | Rappels de retour de prêt par courriel | — | ancienne roadmap (« à placer », « jalons suivants ») ou décision du 05/12/2026 |
| STK-12 | Documents PDF : contrat de prêt, fiche d'intervention, étiquettes QR | — | ancienne roadmap (« à placer », « jalons suivants ») ou décision du 05/12/2026 |
| STK-13 | Statistiques environnementales | — | ancienne roadmap (« à placer », « jalons suivants ») ou décision du 05/12/2026 |
| ADH-04 | Rappels de cotisation par courriel | — | ancienne roadmap (« à placer », « jalons suivants ») ou décision du 05/12/2026 |
| ADH-05 | N'utiliser de la Caisse que son API publique | — | ancienne roadmap (« à placer », « jalons suivants ») ou décision du 05/12/2026 |
| AID-02 | Lot 2 : recherche, FAQ (et FAQ publique : page, API, shortcode WordPress), glossaire, « Quoi de neuf », aide d'état vide, aide de champ | — | ancienne roadmap (« à placer », « jalons suivants ») ou décision du 05/12/2026 |
| AID-03 | Lot 3 : contenus locaux, vote d'utilité, recherches sans résultat, cache hors ligne | — | ancienne roadmap (« à placer », « jalons suivants ») ou décision du 05/12/2026 |
| CTL-03 | Signer l'archive d'un autre auteur avec la clé du projet | ⊘ | Abandonné le 04/12/2026 : séparation des clés, contresignature par une clé de revue distincte (ADR 0046) |
| CTL-04 | Rappels de renouvellement du catalogue par courriel | ⊘ | Abandonné le 04/12/2026 : rappels dans « À faire » seulement |
| DON-01 | Spécification Dons : dons, reçus fiscaux numérotés et immuables (Cerfa), exports comptables | — | ancienne roadmap (« à placer », « jalons suivants ») ou décision du 05/12/2026 |
| DON-02 | Module Dons : tables `dons_*`, reçus PDF | — | ancienne roadmap (« à placer », « jalons suivants ») ou décision du 05/12/2026 |
