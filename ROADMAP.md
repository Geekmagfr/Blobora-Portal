# ROADMAP.md — Roadmap maître de Blobora

**Version du noyau :** 1.50.0 · **Mise à jour :** 22/12/2026
Vue d'ensemble seulement. Le détail des tâches est dans la roadmap de chaque composant ; les tâches actives dans `CURRENT_SPRINT.md` ; les idées dans `IDEES.md`. Historique complet des phases 0 à 66 et correspondance phase → identifiant : `docs/historique/`. Règles de travail : `CLAUDE.md`.

Légende : ☑ validé et fusionné · ◐ en cours ou en revue · ☐ planifiée · — à placer · ⊘ abandonnée (non comptée) · `[!]` bloquée

---

## Composants

| Composant | Pilotage | Code | Préfixe | Statut | Progression |
|---|---|---|---|---|---|
| **Noyau Blobora** | [`noyau/`](noyau/ROADMAP.md) | `src/Core/` | `CORE` | En cours | 50/68 |
| **Stock** | [`modules/stock/`](modules/stock/ROADMAP.md) | `src/Modules/Stock/` | `STK` | Stable | 10/13 |
| **Adhérents** | [`modules/adherents/`](modules/adherents/ROADMAP.md) | `src/Modules/Adherents/` | `ADH` | Stable, conformité à faire (ADH-05) | 3/5 |
| **Caisse** | [`modules/caisse/`](modules/caisse/ROADMAP.md) | `src/Modules/Caisse/` | `CAI` | Stable | 2/2 |
| **Messagerie** | [`modules/messagerie/`](modules/messagerie/ROADMAP.md) | `src/Modules/Messagerie/` | `MSG` | Stable | 3/3 |
| **Aide** | [`modules/aide/`](modules/aide/ROADMAP.md) | `src/Modules/Aide/` | `AID` | Stable, lots 2 et 3 à placer | 1/3 |
| **Vestiaire des enfants** | [`modules/vestiaire_enfants/`](modules/vestiaire_enfants/ROADMAP.md) | `src/Modules/Vestiaire_enfants/` | `VDE` | Stable, 1.3.0 : enfants dans Famille (VDE-03 ☑), anciennes tables supprimées (VDE-04 ☑) | 4/4 |
| **Gestion Git** | [`modules/git/`](modules/git/ROADMAP.md) | `src/Modules/Git/` | `GIT` | 0.3.0, consultation en lecture seule ; GIT-02 planifiée | 1/3 |
| **Gestion du catalogue** | [`modules/catalogue_blobora/`](modules/catalogue_blobora/ROADMAP.md) | `src/Modules/Catalogue_blobora/` | `CTL` | 1.0.0 ; CTL-02 planifiée (jalon 14) | 1/2 |
| **Coffre à jouets** | [`modules/coffre_jouets/`](modules/coffre_jouets/ROADMAP.md) | `src/Modules/Coffre_jouets/` | `JOU` | 1.3.0 (JOU-05 ☑), jalons terminés | 5/5 |
| **Famille** (référentiel des enfants) | [`modules/famille/`](modules/famille/ROADMAP.md) | `src/Modules/Famille/` | `FAM` | Livré : module 1.1.0 (FAM-01 ☑, contrat d'import CORE-66 ☑, noyau 1.38.0) | 1/1 |
| **Maison & Patrimoine** | [`modules/maison_patrimoine/`](modules/maison_patrimoine/ROADMAP.md) | `src/Modules/Maison_patrimoine/` | `MAI` | 1.9.0 (MAI-15 ☑) ; MAI-10, MAI-12, MAI-11 planifiées ; MAI-03 et MAI-08 en attente | 10/15 |
| **Vie scolaire** | [`modules/sco/`](modules/sco/ROADMAP.md) | `src/Modules/Sco/` | `SCO` | version 1.7.1 (SCO-11) | 9/11 |
| **Coparentalité** | [`modules/coparentalite/`](modules/coparentalite/ROADMAP.md) | `src/Modules/Coparentalite/` | `COP` | module 0.5.0 livré (COP-01–04 ☑) | 4/4 |
| **Dons** | [`modules/dons/`](modules/dons/ROADMAP.md) | — | `DON` | À spécifier | 0/2 |
| **Wiki** (BookStack) | [`modules/wiki/`](modules/wiki/ROADMAP.md) | `src/Modules/Wiki/` | `WIK` | 1.1.0, WIK-04 à placer | 3/4 |
| **Blobora Auto Cloud** | [`modules/cloud/`](modules/cloud/ROADMAP.md) | `src/Modules/Cloud/` | `CLD` | CLD-13 : navigation et référence commune en revue (PR #170) ; CLD-14 : poste de travail Auto Cloud en cours ; CLD-20 : maquette Launcher synchronisée avec Automotive ; CLD-21 : orientation dynamique du widget Voiture ; CLD-22 : vue de conduite côte à côte en revue ; CLD-23 : sélecteur de widgets en revue ; CLD-24 : simulateur lié vitesse/régime/rapport et pack voiture complet, fusionnée (PR #185) ; CLD-25 : galerie des widgets en mode démo ; CLD-29 : localisation maquette FR/EN fusionnée ; CLD-30 : diagnostic Android simulé en revue ; CLD-31 : interfaces Origin/Horizon et widgets universels en revue ; CLD-32 : Pulse, Heritage, Touring, Vision en revue ; CLD-33 : CI du module Cloud réparée, en revue | 2/7 |
| **Idées** | [`IDEES.md`](IDEES.md) | — | `ID` | En réflexion | 10/52 basculées, dont 5 réalisées |
| **Sécurité et maintenance des composants** | [`modules/securite/`](modules/securite/ROADMAP.md) | `src/Modules/Securite/` (à créer) | `SEC` | SEC-01 validée ; SEC-02 en spécification | 1/7 |
| **Classification et découverte des applications** | [`modules/id-34/`](modules/id-34/ROADMAP.md) | Noyau, manifestes, catalogue, Workspace | `ID-34` | Spécification en cours | 0/1 |

---

## Jalons ouverts

### Jalon 14 — Le catalogue se gère depuis le portail
Progression : 3/4  
Module **Gestion du catalogue**, non distribué et indisponible en production : publier et renouveler le catalogue officiel depuis le Blobora local du mainteneur, contresigner les modules d'autres auteurs (« Vérifié par Blobora »). Spéc. `docs/specifications/catalogue-blobora.md`, ADR 0045–0047.

- ☑ **CORE-45** Spécification
- ☑ **CORE-46** Modules réservés à certains environnements, revue Blobora, versions retirées (1.26.0)
- ☑ **CTL-01** Module Gestion du catalogue 1.0.0 — *Dépend de : CORE-46 ☑*
- ☐ **CTL-02** Revue de modules d'autres auteurs — *Dépend de : CTL-01*

### Jalon 15 — Les applications se découvrent et s'organisent
Progression : 0/1  
Classification unifiée des modules et applications, métadonnées déclaratives, service central de découverte, filtres de la boutique et alimentation du Desktop Workspace. Spécification `modules/id-34/SPECIFICATION.md`, ADR 0052 proposée.

- ◐ **ID-34-01** Spécification d'architecture : classification et découverte des applications — `id-34-01-specification-classification`

---


### Jalon 16 — Les composants restent sûrs et compatibles
Progression : 0/7  
Inventorier les composants tiers et runtimes, détecter les vulnérabilités et les dépréciations, suivre les compatibilités et fournir à l'administrateur une vue consolidée. Le module signale et documente ; il ne met jamais à jour le code ou les dépendances de sa propre initiative. Spécification `modules/securite/SPECIFICATION.md`.

- ☑ **SEC-01** Spécification du module Sécurité et maintenance des composants
- ◐ **SEC-02** Inventaire consolidé et génération SBOM — *Dépend de : SEC-01*
- ☐ **SEC-03** Analyse des vulnérabilités et suivi des alertes — *Dépend de : SEC-02*
- ☐ **SEC-04** Compatibilité PHP / runtimes et détection des API dépréciées — *Dépend de : SEC-01*
- ☐ **SEC-05** Tableau de bord administrateur, historique et validation des mises à niveau — *Dépend de : SEC-02 à SEC-04*
- ☐ **SEC-06** Veille technologique et optimisation continue — *Dépend de : SEC-01*
- ☐ **SEC-07** Automatisation graduée et continuité de maintenance — *Dépend de : SEC-01 à SEC-05*

## Jalons livrés

| Jalon | Titre | Versions | Tâches | Progression |
|---|---|---|---|---|
| 0 | Analyse et architecture | — | CORE-00 | 1/1 ☑ |
| 1 | Le portail et le stock existent | 0.1.0 | CORE-01 à 05, STK-01 à 02 | 7/7 ☑ |
| 2 | L'atelier travaille | 0.2.0 | CORE-06, STK-03 à 07 | 6/6 ☑ |
| 3 | L'association s'organise | 0.3.0 | CORE-07 à 08, STK-08 à 09 | 4/4 ☑ |
| 4 | Le portail s'ouvre | 1.0.0 | CORE-09 à 13 | 5/5 ☑ |
| 5 | Le portail se connecte | 1.1.0 | MSG-01, CORE-14 à 15, MSG-02 | 4/4 ☑ |
| 6 | Le portail s'organise | 1.2.0 à 1.4.0 | CORE-16 à 17, STK-10, MSG-03 | 4/4 ☑ |
| 7 | L'association tient ses comptes | 1.5.0 à 1.8.0 | ADH-01, CAI-01, ADH-02 à 03, CAI-02 | 5/5 ☑ |
| 8 | Le portail s'explique | 1.9.0 à 1.10.0 | AID-01, CORE-18 à 20 | 4/4 ☑ |
| 9 (ex-10) | Gestion des modules façon « Extensions » de Paheko | 1.11.0 à 1.17.0 | CORE-21 à 28 | 8/8 ☑ |
| 10 (ex-9) | Le portail se met à jour | 1.18.0 à 1.23.0 | CORE-29 à 34 | 6/6 ☑ |
| 11 | Le portail de la famille | 1.19.0 · Vestiaire 1.0.0 à 1.1.0 | CORE-37, VDE-01 à 02 | 3/3 ☑ |
| 12 | Le portail connaît son environnement | 1.24.0 à 1.25.0 | CORE-38 à 40 | 3/3 ☑ |
| 13 | Mot de passe oublié et invitations | 1.29.0 à 1.30.0 | CORE-42 à 44 | 3/3 ☑ |

Les jalons 9 et 10 ont été permutés le 05/12/2026 pour suivre l'ordre des versions ; les anciens documents citent l'ancienne numérotation (voir `docs/historique/CORRESPONDANCE_PHASES.md`).

---

## Prochains jalons (non planifiés)

- Environnements de conteneurs multi-moteurs — ADR 0050 : ☑ CONTAINER-01 (source de vérité unique et non-régression Docker) ; ◐ CONTAINER-02 (provider Apple Container initial livré, validation matérielle à faire) ; ☐ CONTAINER-03 (validation croisée et intégration Local Manager). Détails : `docs/ENVIRONNEMENTS_CONTENEURS.md`.

**Blobora Workspace** — nouveau chantier du noyau, après validation de l'ADR 0051 et de la spécification : CORE-54 à CORE-61, dans l'ordre défini dans `noyau/ROADMAP.md`. Tous les lots restent « à placer » ; aucun n'est engagé dans le sprint en cours.

Candidats parmi les tâches « à placer » des composants, à ordonner par Eric :

- Personnalisations sans code, à la manière de Brindille : CORE-35, puis CORE-36.
- Aide en ligne, lots 2 et 3 : AID-02, AID-03.
- Wiki BookStack (priorité d'Eric, 05/12/2026 : le wiki en production) : WIK-02, CORE-53 (1.28.0) et WIK-03 (connexion unique, Wiki 1.1.0) livrés ; WIK-04 à placer.
- Documents : CORE-47 (modèle commun et exports PDF/PMD pilote Coparentalité) ☑ ; prochains consommateurs : STK-12 puis fiches, contrats et étiquettes ; Dons : DON-01, DON-02.
- Coffre à jouets (idées ID-47 et ID-08, converties le 11/12/2026) : JOU-01 (spécification) ☑ ; référentiel commun des enfants : CORE-64 ☑ (spécification, ADR 0056) puis FAM-01 ☑ (module Famille et contrat, 12/12/2026), préalable à JOU-02 ; documents PDF CORE-65 pour les notices ; puis JOU-02 ☑ (module 1.0.0), JOU-03 ☑ (1.1.0), JOU-04 ☑ (1.2.0), JOU-05 ☑ (1.3.0, 12/12/2026 ; notices PDF en attente de CORE-65) ; reprise des enfants du Vestiaire VDE-03 ☑ (Vestiaire 1.2.0, 12/12/2026), puis migration de rétention VDE-04 ☑ (Vestiaire 1.3.0, 12/12/2026).
- Maison & Patrimoine (idée ID-48, convertie le 17/12/2026) : MAI-01 (spécification) ☑, MAI-02 (version 1.0.0 : pièces et chantiers) ☑, MAI-04 (version 1.1.0 : équipements et entretien) ☑, MAI-06 (version 1.2.0 : frais fixes et tarifs) ☑, MAI-07 (version 1.3.0 : crédit immobilier) ☑, MAI-09 (version 1.4.0 : compteurs et relevés) ☑, MAI-13 (version 1.6.0 : cahier des charges et plan d'abri) ☑, MAI-05 (version 1.7.0 : sinistres et journal de la maison) ☑, MAI-14 (version 1.8.0 : maquette 3D du plan d'abri) ☑, MAI-15 (version 1.9.0 : abri sur cuve enterrée et abri renforcé) ☑ ; documents PDF CORE-65 et coffre chiffré CORE-67 avant le coffre-fort MAI-03 ; MAI-10 à MAI-12 à ordonner.
- Vie scolaire (idée ID-49, convertie le 20/12/2026) : SCO-01 (spécification) ☑, SCO-02 (version 1.0.0 : socle scolaire et planning) ☑ ; contrat d'hébergement CORE-68 ☑ puis SCO-03 (hébergement du jour, version 1.1.0) ☑ ; SCO-04 (liens scolaires et renvois KeePass, version 1.2.0) ☑ ; SCO-08 (sorties scolaires et accompagnement, version 1.3.0) ☑ puis SCO-09 (souvenirs de sorties et carnet de l'année, version 1.4.0) ☑ ; SCO-07 (photos de classe et identification, version 1.5.0) ☑ ; SCO-10 (exercices de calcul mental, version 1.6.0) ☑ ; documents PDF CORE-65 avant SCO-05 ; coffre CORE-67 avant SCO-06.
- Rappels par courriel : STK-11 (retours de prêt), ADH-04 (cotisations).
- Mise en conformité Adhérents → Caisse : ADH-05.
- Noyau : détection d'une base copiée (CORE-41), import CSV (CORE-48), rôle par module (CORE-49), API d'écriture (CORE-50), plusieurs organisations (CORE-51) ; Stock : statistiques environnementales (STK-13).
