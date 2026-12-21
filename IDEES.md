# IDEES.md — Boîte à idées d'Eric

**Auteur des propositions initiales :** Eric, sauf provenance explicitement indiquée dans une fiche.  
**Règles de pilotage :** voir [Gouvernance et pilotage](docs/IDEES-GOUVERNANCE.md). Une idée n'est ni une spécification, ni une décision d'architecture, ni une tâche. Les identifiants historiques sont stables ; maturité, priorité, destination et réalisation sont suivies séparément.  
**Séparation des contributions :** les propositions spontanées de l'assistant sont conservées dans [IDEES_IA.md](IDEES_IA.md), jamais dans ce fichier par défaut.  
Les agents consultent ce registre lorsque leur tâche touche aux idées, ressources ou décisions qu'il contient ; ils préservent les règles propres à Portal et proposent l'archivage des connaissances durables pertinentes.

**Lecture :** cette page ne donne qu'un résumé par idée. Le détail est dans la fiche de chaque idée (dossier [`docs/idees/`](docs/idees/)).

## Légende et avancement

| Case | Logo | Avancement | Idées |
|:---:|:---:|---|---:|
| ☐ | 💡 | En réflexion | 42 |
| ☐ | 🚧 | Basculée en développement, pas encore terminée | 5 |
| ☑ | ✅ | Réalisée | 5 |
| ☐ | ⊘ | Écartée | 0 |
| | | **Total** | **52** |

La case dit si l'idée est faite ou non ; le logo indique son avancement. La maturité et la priorité sont définies dans la [gouvernance commune](docs/IDEES-GOUVERNANCE.md).

## Sommaire

| Thème | Idées | Faites |
|---|---|---:|
| [Jalon d'idées 1 — Interactions rapides et vie de famille](#jalon-didées-1--interactions-rapides-et-vie-de-famille-04) | 💡 [ID-01](docs/idees/ID-01-mur-des-citations.md) · 💡 [ID-02](docs/idees/ID-02-roue-du-hasard.md) · 💡 [ID-03](docs/idees/ID-03-sondages.md) · 💡 [ID-04](docs/idees/ID-04-profils-personnalises.md) | 0/4 |
| [Jalon d'idées 2 — Expression créative et défis](#jalon-didées-2--expression-créative-et-défis-03) | 💡 [ID-05](docs/idees/ID-05-journal-des-enfants.md) · 💡 [ID-06](docs/idees/ID-06-defi-photo.md) · 💡 [ID-07](docs/idees/ID-07-enigmes.md) | 0/3 |
| [Jalon d'idées 3 — Organisation de la maison](#jalon-didées-3--organisation-de-la-maison-14) | ✅ [ID-08](docs/idees/ID-08-jouets.md) · 💡 [ID-09](docs/idees/ID-09-mission-depart.md) · 💡 [ID-10](docs/idees/ID-10-menus-et-courses.md) · 💡 [ID-11](docs/idees/ID-11-coffre-fort-administratif-sante.md) | 1/4 |
| [Jalon d'idées 4 — Motivation et argent](#jalon-didées-4--motivation-et-argent-03) | 💡 [ID-12](docs/idees/ID-12-corvees.md) · 💡 [ID-13](docs/idees/ID-13-argent-de-poche.md) · 💡 [ID-14](docs/idees/ID-14-tournois.md) | 0/3 |
| [Jalon d'idées 5 — Souvenirs et communication](#jalon-didées-5--souvenirs-et-communication-02) | 💡 [ID-15](docs/idees/ID-15-capsule-temporelle.md) · 💡 [ID-16](docs/idees/ID-16-chat-enfant.md) | 0/2 |
| [Jalon d'idées 6 — Socle technique](#jalon-didées-6--socle-technique-03) | 💡 [ID-17](docs/idees/ID-17-pwa-hors-ligne.md) · 💡 [ID-18](docs/idees/ID-18-synchronisation-outils-associatifs.md) · 💡 [ID-19](docs/idees/ID-19-visites-guidees-aide.md) | 0/3 |
| [Jalon d'idées 7 — Connecteur Wiki BookStack](#jalon-didées-7--connecteur-wiki-bookstack-34) | ✅ [ID-20](docs/idees/ID-20-wiki-structure-module.md) · ✅ [ID-21](docs/idees/ID-21-wiki-authentification.md) · ✅ [ID-22](docs/idees/ID-22-wiki-parametres.md) · 🚧 [ID-23](docs/idees/ID-23-wiki-remplissage-auto.md) | 3/4 |
| [Jalon d'idées 8 — Objets connectés](#jalon-didées-8--objets-connectés-03) | 💡 [ID-24](docs/idees/ID-24-nabaztag.md) · 💡 [ID-25](docs/idees/ID-25-meteo-netatmo.md) · 💡 [ID-26](docs/idees/ID-26-statistiques-medias.md) | 0/3 |
| [Jalon d'idées 9 — Amélioration de Blobora Portal](#jalon-didées-9--amélioration-de-blobora-portal-07) | 💡 [ID-27](docs/idees/ID-27-groupes-utilisateurs.md) · 💡 [ID-28](docs/idees/ID-28-authentification-ldap.md) · 💡 [ID-29](docs/idees/ID-29-interface-widgets.md) · 💡 [ID-30](docs/idees/ID-30-a-propos-personnalisation.md) · 💡 [ID-31](docs/idees/ID-31-themes-graphiques.md) · 💡 [ID-32](docs/idees/ID-32-sauvegardes-globales.md) · 💡 [ID-33](docs/idees/ID-33-extension-api-rest.md) | 0/7 |
| [Jalon d'idées 10 — Écosystème d'applications et découverte](#jalon-didées-10--écosystème-dapplications-et-découverte-01) | 🚧 [ID-34](docs/idees/ID-34-classification-applications.md) | 0/1 |
| [Jalon d'idées 11 — Conception et visualisation 3D paramétrique](#jalon-didées-11--conception-et-visualisation-3d-paramétrique-01) | 💡 [ID-35](docs/idees/ID-35-visionneuse-3d-parametrique.md) | 0/1 |
| [Jalon d'idées 11 bis — Administration multi-utilisateurs, profils et droits d'accès](#jalon-didées-11-bis--administration-multi-utilisateurs-profils-et-droits-daccès-01) | 💡 [ID-52](docs/idees/ID-52-utilisateurs-profils-droits.md) | 0/1 |
| [Jalon d'idées 12 — Cartographie et données géographiques](#jalon-didées-12--cartographie-et-données-géographiques-01) | 💡 [ID-36](docs/idees/ID-36-blobora-map.md) | 0/1 |
| [Jalon d'idées 13 — Plateforme multisports, collecte exhaustive et exploitation des données GPS](#jalon-didées-13--plateforme-multisports-collecte-exhaustive-et-exploitation-des-données-gps-01) | 💡 [ID-37](docs/idees/ID-37-blobora-sport.md) | 0/1 |
| [Jalon d'idées 14 — API et interopérabilité de l'écosystème](#jalon-didées-14--api-et-interopérabilité-de-lécosystème-01) | 🚧 [ID-38](docs/idees/ID-38-api-interoperabilite.md) | 0/1 |
| [Jalon d'idées 15 — Installation accessible et distributions Blobora](#jalon-didées-15--installation-accessible-et-distributions-blobora-04) | 💡 [ID-39](docs/idees/ID-39-multilingue.md) · 💡 [ID-40](docs/idees/ID-40-installation-fichier-declencheur.md) · 💡 [ID-41](docs/idees/ID-41-installation-archive-complete.md) · 💡 [ID-42](docs/idees/ID-42-packs-distributions.md) | 0/4 |
| [Jalon d'idées 16 — Portabilité des données et ressources des modules](#jalon-didées-16--portabilité-des-données-et-ressources-des-modules-01) | 💡 [ID-43](docs/idees/ID-43-export-donnees-module.md) | 0/1 |
| [Jalon d'idées 17 — Gestion du profil d'environnement](#jalon-didées-17--gestion-du-profil-denvironnement-01) | 💡 [ID-44](docs/idees/ID-44-type-environnement.md) | 0/1 |
| [Idées hors jalon — Modules et projets](#idées-hors-jalon--modules-et-projets-15) | 💡 [ID-45](docs/idees/ID-45-domotique-visualisation-3d.md) · 💡 [ID-46](docs/idees/ID-46-portail-apple-containers.md) · ✅ [ID-47](docs/idees/ID-47-coffre-a-jouet.md) · 🚧 [ID-48](docs/idees/ID-48-maison-patrimoine.md) · 🚧 [ID-49](docs/idees/ID-49-scolarite.md) | 1/5 |
| [Idées hors jalon — Automotive et Auto Cloud](#idées-hors-jalon--automotive-et-auto-cloud-02) | 💡 [ID-50](docs/idees/ID-50-store-widgets-launcher.md) · 💡 [ID-51](docs/idees/ID-51-bibliotheque-auto-cloud.md) | 0/2 |

> **Renumérotation :** depuis le 17/12/2026, la gestion des utilisateurs, profils et droits d'accès porte le numéro **ID-52**. **ID-45** désigne uniquement la domotique.

---

## Jalon d'idées 1 — Interactions rapides et vie de famille (`0/4`)

*Modules légers à fort effet sur l'accueil du portail, sans dépendance complexe.*

### ID-01 — Mur des citations

- ☐ 💡 **ID-01** — [Fiche détaillée](docs/idees/ID-01-mur-des-citations.md) — noter en quelques secondes les phrases drôles ou touchantes des enfants et en afficher une au hasard sur l'accueil.
- **Origine :** Eric, 05/12/2026. **Nature :** `MODULE` (proposition : `citations`). **Maturité :** non qualifiée. **Priorité :** non arbitrée.

### ID-02 — Roue du hasard

- ☐ 💡 **ID-02** — [Fiche détaillée](docs/idees/ID-02-roue-du-hasard.md) — tirer au sort un jeu, un film ou une sortie quand personne ne se décide.
- **Origine :** Eric, 05/12/2026. **Nature :** `MODULE` (proposition : `roue_hasard`). **Maturité :** non qualifiée. **Priorité :** non arbitrée.

### ID-03 — Boîte à idées et sondages

- ☐ 💡 **ID-03** — [Fiche détaillée](docs/idees/ID-03-sondages.md) — proposer, voter et clôturer les choix de la famille (vacances, activités, anniversaires).
- **Origine :** Eric, 05/12/2026. **Nature :** `MODULE` (proposition : `sondages`). **Maturité :** non qualifiée. **Priorité :** non arbitrée.

### ID-04 — Profils personnalisés

- ☐ 💡 **ID-04** — [Fiche détaillée](docs/idees/ID-04-profils-personnalises.md) — avatar, couleur de thème et « météo du jour » de chaque membre, visibles sur l'accueil.
- **Origine :** Eric, 05/12/2026. **Nature :** `MODULE` ou `CORE`, à arbitrer. **Maturité :** non qualifiée. **Priorité :** non arbitrée.

## Jalon d'idées 2 — Expression créative et défis (`0/3`)

*Modules éditoriaux et médias, avec validation parentale.*

### ID-05 — Journal des enfants

- ☐ 💡 **ID-05** — [Fiche détaillée](docs/idees/ID-05-journal-des-enfants.md) — critiques de livres, films ou jeux et blague du jour, avec validation parentale possible.
- **Origine :** Eric, 05/12/2026. **Nature :** `MODULE` (proposition : `journal`). **Maturité :** non qualifiée. **Priorité :** non arbitrée.

### ID-06 — Défi photo de la semaine

- ☐ 💡 **ID-06** — [Fiche détaillée](docs/idees/ID-06-defi-photo.md) — un thème chaque lundi, une photo par membre, un album par semaine.
- **Origine :** Eric, 05/12/2026. **Nature :** `MODULE` (proposition : `defi_photo`). **Maturité :** non qualifiée. **Priorité :** non arbitrée.

### ID-07 — Énigmes et chasse au trésor

- ☐ 💡 **ID-07** — [Fiche détaillée](docs/idees/ID-07-enigmes.md) — une énigme sur l'accueil ; le premier qui trouve gagne un bonus ou un indice.
- **Origine :** Eric, 05/12/2026. **Nature :** `MODULE` (proposition : `enigmes`). **Maturité :** non qualifiée. **Priorité :** non arbitrée.

## Jalon d'idées 3 — Organisation de la maison (`1/4`)

*Modules pratiques du quotidien, certains liés au planning de garde alternée.*

### ID-08 — Jouets

- ☑ ✅ **ID-08** — [Fiche détaillée](docs/idees/ID-08-jouets.md) — inventaire des jouets des enfants, réalisé avec ID-47 dans le module Coffre à jouets. → JOU-01 à JOU-05 livrées, [`modules/coffre_jouets/`](modules/coffre_jouets/ROADMAP.md)
- **Origine :** Eric, 05/12/2026. **Nature :** `MODULE` (`coffre_jouets`). **Maturité :** `CONVERTED` — convertie avec ID-47 le 11/12/2026 en tâche JOU-01. **Priorité :** non arbitrée.

### ID-09 — Pass'Pass — Mission Départ

- ☐ 💡 **ID-09** — [Fiche détaillée](docs/idees/ID-09-mission-depart.md) — liste des affaires à emporter au changement de maison, cochée par l'enfant et liée au planning de garde.
- **Origine :** Eric, 05/12/2026. **Nature :** `MODULE` (proposition). **Maturité :** non qualifiée. **Priorité :** non arbitrée.

### ID-10 — Menus et liste de courses

- ☐ 💡 **ID-10** — [Fiche détaillée](docs/idees/ID-10-menus-et-courses.md) — menus de la semaine proposés par chacun, qui alimentent une liste de courses partagée.
- **Origine :** Eric, 05/12/2026. **Nature :** `MODULE` (proposition). **Maturité :** non qualifiée. **Priorité :** non arbitrée.

### ID-11 — Coffre-fort administratif et santé

- ☐ 💡 **ID-11** — [Fiche détaillée](docs/idees/ID-11-coffre-fort-administratif-sante.md) — espace protégé pour les documents de santé, d'assurance et les informations d'urgence de la famille.
- **Origine :** Eric, 05/12/2026. **Nature :** `MODULE` (proposition). **Maturité :** non qualifiée. **Priorité :** non arbitrée.

## Jalon d'idées 4 — Motivation et argent (`0/3`)

*Ludification du quotidien ; jugé le plus engageant.*

### ID-12 — Corvées et monnaie familiale

- ☐ 💡 **ID-12** — [Fiche détaillée](docs/idees/ID-12-corvees.md) — des missions qui rapportent des points, à dépenser dans une boutique de privilèges validée par les parents.
- **Origine :** Eric, 05/12/2026. **Nature :** `MODULE` (proposition : `corvees`). **Maturité :** non qualifiée. **Priorité :** non arbitrée.

### ID-13 — Argent de poche

- ☐ 💡 **ID-13** — [Fiche détaillée](docs/idees/ID-13-argent-de-poche.md) — mini-banque virtuelle : solde, objectif d'épargne et bonus gagnés.
- **Origine :** Eric, 05/12/2026. **Nature :** `MODULE` (proposition). **Maturité :** non qualifiée. **Priorité :** non arbitrée.

### ID-14 — Tournois et badges

- ☐ 💡 **ID-14** — [Fiche détaillée](docs/idees/ID-14-tournois.md) — scores des parties, classements familiaux et badges à débloquer.
- **Origine :** Eric, 05/12/2026. **Nature :** `MODULE` (proposition : `tournois`). **Maturité :** non qualifiée. **Priorité :** non arbitrée.

## Jalon d'idées 5 — Souvenirs et communication (`0/2`)

### ID-15 — Capsule temporelle

- ☐ 💡 **ID-15** — [Fiche détaillée](docs/idees/ID-15-capsule-temporelle.md) — message, photo ou vidéo verrouillé jusqu'à une date choisie.
- **Origine :** Eric, 05/12/2026. **Nature :** `MODULE` (proposition : `capsule`). **Maturité :** non qualifiée. **Priorité :** non arbitrée.

### ID-16 — Chat enfant

- ☐ 💡 **ID-16** — [Fiche détaillée](docs/idees/ID-16-chat-enfant.md) — messagerie pour les enfants, sur le modèle de Xooloo Messenger Kids.
- **Origine :** Eric, 05/12/2026. **Nature :** à qualifier. **Maturité :** non qualifiée. **Priorité :** non arbitrée.

## Jalon d'idées 6 — Socle technique (`0/3`)

*Anciennes idées « hors feuille de route tant que non spécifié ».*

### ID-17 — PWA hors ligne avec file d'actions

- ☐ 💡 **ID-17** — [Fiche détaillée](docs/idees/ID-17-pwa-hors-ligne.md) — saisir sans réseau et envoyer au retour de la connexion.
- **Origine :** Eric, ancienne idée « hors feuille de route », reprise au registre le 05/12/2026. **Nature :** `CORE` (proposition). **Maturité :** non qualifiée. **Priorité :** non arbitrée.

### ID-18 — Synchronisation avec d'autres outils associatifs

- ☐ 💡 **ID-18** — [Fiche détaillée](docs/idees/ID-18-synchronisation-outils-associatifs.md) — échanger des données avec d'autres outils associatifs.
- **Origine :** Eric, ancienne idée « hors feuille de route », reprise au registre le 05/12/2026. **Nature :** `CORE` (proposition). **Maturité :** non qualifiée. **Priorité :** non arbitrée.

### ID-19 — Visites guidées de l'aide

- ☐ 💡 **ID-19** — [Fiche détaillée](docs/idees/ID-19-visites-guidees-aide.md) — compléter l'aide en ligne par des visites guidées.
- **Origine :** Eric, ancienne idée « hors feuille de route », reprise au registre le 05/12/2026. **Nature :** `MODULE` (Aide, proposition). **Maturité :** non qualifiée. **Priorité :** non arbitrée.

## Jalon d'idées 7 — Connecteur Wiki BookStack (`3/4`)

*Basculé en développement le 05/12/2026 : module `wiki` (préfixe `WIK`), dossier `modules/wiki/` (plutôt que `modules/bookstack/`, pour garder `remplissage-auto/` comme sous-dossier).*

### ID-20 — Structure du module BookStack

- ☑ ✅ **ID-20** — [Fiche détaillée](docs/idees/ID-20-wiki-structure-module.md) — créer la structure du module qui relie le portail à BookStack. → WIK-01, WIK-02 livrées, [`modules/wiki/`](modules/wiki/ROADMAP.md)
- **Origine :** Eric, date non consignée. **Nature :** `MODULE` (`wiki`). **Maturité :** `CONVERTED` — convertie le 05/12/2026 en WIK-01 et WIK-02 (module Wiki). **Priorité :** non arbitrée.

### ID-21 — Pont d'authentification avec BookStack

- ☑ ✅ **ID-21** — [Fiche détaillée](docs/idees/ID-21-wiki-authentification.md) — connexion unique entre Blobora Portal et BookStack. → WIK-03 livrée, [`modules/wiki/`](modules/wiki/ROADMAP.md)
- **Origine :** Eric, date non consignée. **Nature :** `MODULE` (`wiki`). **Maturité :** `CONVERTED` — convertie le 05/12/2026 en WIK-03 (module Wiki). **Priorité :** non arbitrée.

### ID-22 — Panneau de paramètres du module BookStack

- ☑ ✅ **ID-22** — [Fiche détaillée](docs/idees/ID-22-wiki-parametres.md) — réglages du module et outils d'administration. → WIK-02 livrée, [`modules/wiki/`](modules/wiki/ROADMAP.md)
- **Origine :** Eric, date non consignée. **Nature :** `MODULE` (`wiki`). **Maturité :** `CONVERTED` — convertie le 05/12/2026 en WIK-02 (module Wiki). **Priorité :** non arbitrée.

### ID-23 — Interactions avec `remplissage-auto`

- ☐ 🚧 **ID-23** — [Fiche détaillée](docs/idees/ID-23-wiki-remplissage-auto.md) — exploiter le dossier de pages préparées sans modifier ses fichiers sources ; tâche créée, réalisation reportée. → WIK-04 à placer, [`modules/wiki/`](modules/wiki/ROADMAP.md)
- **Origine :** Eric, date non consignée. **Nature :** `MODULE` (`wiki`). **Maturité :** `CONVERTED` — convertie le 05/12/2026 en WIK-04 (module Wiki). **Priorité :** non arbitrée.

## Jalon d'idées 8 — Objets connectés (`0/3`)

### ID-24 — Nabaztag

- ☐ 💡 **ID-24** — [Fiche détaillée](docs/idees/ID-24-nabaztag.md) — redonner vie au Nabaztag en s'appuyant sur Pynab.
- **Origine :** Eric, date non consignée. **Nature :** `MODULE` (proposition : `modules/nabaztag/`). **Maturité :** non qualifiée. **Priorité :** non arbitrée.

### ID-25 — Stations météo Netatmo

- ☐ 💡 **ID-25** — [Fiche détaillée](docs/idees/ID-25-meteo-netatmo.md) — récupérer les informations des stations météo Netatmo.
- **Origine :** Eric, date non consignée. **Nature :** `MODULE` (proposition : `modules/weather/`). **Maturité :** non qualifiée. **Priorité :** non arbitrée.

### ID-26 — Statistiques d'applications multimédias

- ☐ 💡 **ID-26** — [Fiche détaillée](docs/idees/ID-26-statistiques-medias.md) — récupérer les statistiques de Deezer, Kodi et Plex.
- **Origine :** Eric, date non consignée. **Nature :** `MODULE` (proposition : `modules/media-stats/`). **Maturité :** non qualifiée. **Priorité :** non arbitrée.

## Jalon d'idées 9 — Amélioration de Blobora Portal (`0/7`)

### ID-27 — Groupes utilisateurs

- ☐ 💡 **ID-27** — [Fiche détaillée](docs/idees/ID-27-groupes-utilisateurs.md) — gérer des groupes d'utilisateurs dans le portail.
- **Origine :** Eric, date non consignée. **Nature :** `CORE` (proposition). **Maturité :** non qualifiée. **Priorité :** non arbitrée.

### ID-28 — Authentification LDAP

- ☐ 💡 **ID-28** — [Fiche détaillée](docs/idees/ID-28-authentification-ldap.md) — se connecter au portail avec un annuaire LDAP.
- **Origine :** Eric, date non consignée. **Nature :** `CORE` (proposition). **Maturité :** non qualifiée. **Priorité :** non arbitrée.

### ID-29 — Interface en widgets (bureau virtuel)

- ☐ 💡 **ID-29** — [Fiche détaillée](docs/idees/ID-29-interface-widgets.md) — transformer l'interface en widgets que chacun dispose à son goût.
- **Origine :** Eric, date non consignée. **Nature :** `CORE` (proposition). **Maturité :** non qualifiée. **Priorité :** non arbitrée.

### ID-30 — « À propos » en module de personnalisation

- ☐ 💡 **ID-30** — [Fiche détaillée](docs/idees/ID-30-a-propos-personnalisation.md) — transformer la partie « À propos » en module de personnalisation.
- **Origine :** Eric, date non consignée. **Nature :** `MODULE` (proposition). **Maturité :** non qualifiée. **Priorité :** non arbitrée.

### ID-31 — Thèmes graphiques du portail

- ☐ 💡 **ID-31** — [Fiche détaillée](docs/idees/ID-31-themes-graphiques.md) — rendre le portail thématisable.
- **Origine :** Eric, date non consignée. **Nature :** `CORE` (proposition). **Maturité :** non qualifiée. **Priorité :** non arbitrée.

### ID-32 — Gestion globale des sauvegardes

- ☐ 💡 **ID-32** — [Fiche détaillée](docs/idees/ID-32-sauvegardes-globales.md) — sauvegarder tout le portail, y compris les outils tiers.
- **Origine :** Eric, date non consignée. **Nature :** `CORE` (proposition). **Maturité :** non qualifiée. **Priorité :** non arbitrée.

### ID-33 — Extension de l'API REST

- ☐ 💡 **ID-33** — [Fiche détaillée](docs/idees/ID-33-extension-api-rest.md) — étendre l'API REST du portail.
- **Origine :** Eric, date non consignée. **Nature :** `CORE` (proposition). **Maturité :** non qualifiée. **Priorité :** non arbitrée.

## Jalon d'idées 10 — Écosystème d'applications et découverte (`0/1`)

### ID-34 — Classification unifiée des applications, boutique et menu Desktop

- ☐ 🚧 **ID-34** — [Fiche détaillée](docs/idees/ID-34-classification-applications.md) — des métadonnées communes à tous les modules, utilisées par les fiches, la boutique et le futur Desktop. → ID-34-01 en cours, [`modules/id-34/`](modules/id-34/ROADMAP.md)
- **Origine :** Eric, date non consignée. **Nature :** `CORE`, chantier transverse. **Maturité :** `CONVERTED` — tâche ID-34-01 (spécification en cours). **Priorité :** non arbitrée.

## Jalon d'idées 11 — Conception et visualisation 3D paramétrique (`0/1`)

### ID-35 — Blobora 3D Viewer : visionneuse 3D et configurateurs paramétriques

- ☐ 💡 **ID-35** — [Fiche détaillée](docs/idees/ID-35-visionneuse-3d-parametrique.md) — composant commun pour afficher, configurer et assembler des objets 3D, avec le Slot Racing comme première application.
- **Origine :** Eric, date non consignée. **Nature :** composant transversal, à qualifier. **Maturité :** non qualifiée. **Priorité :** non arbitrée.

## Jalon d'idées 11 bis — Administration multi-utilisateurs, profils et droits d'accès (`0/1`)

*Ce jalon portait aussi le numéro 11 ; « bis » les distingue.*

### ID-52 — Gestion des utilisateurs, profils et droits d'accès (RBAC)

- ☐ 💡 **ID-52** — [Fiche détaillée](docs/idees/ID-52-utilisateurs-profils-droits.md) — adapter le portail à chaque membre (parents, enfants…) avec des droits réels et centralisés.
- **Origine :** Eric, date non consignée. **Nature :** `CORE` (proposition). **Maturité :** non qualifiée. **Priorité :** non arbitrée.

## Jalon d'idées 12 — Cartographie et données géographiques (`0/1`)

### ID-36 — Blobora Map : visionneuse cartographique et atelier GPS

- ☐ 💡 **ID-36** — [Fiche détaillée](docs/idees/ID-36-blobora-map.md) — composant commun pour afficher, comparer, rejouer, modifier et partager des traces GPS et des cartes.
- **Origine :** Eric, date non consignée. **Nature :** composant transversal, à qualifier. **Maturité :** non qualifiée. **Priorité :** non arbitrée.

## Jalon d'idées 13 — Plateforme multisports, collecte exhaustive et exploitation des données GPS (`0/1`)

### ID-37 — Blobora Sport : plateforme multisports

- ☐ 💡 **ID-37** — [Fiche détaillée](docs/idees/ID-37-blobora-sport.md) — collecter, conserver et analyser toutes ses activités sportives, sur une plateforme libre et auto-hébergeable.
- **Origine :** Eric, date non consignée. **Nature :** à qualifier. **Maturité :** non qualifiée. **Priorité :** non arbitrée.

## Jalon d'idées 14 — API et interopérabilité de l'écosystème (`0/1`)

### ID-38 — Réflexion API et interopérabilité dans les projets Blobora

- ☐ 🚧 **ID-38** — [Fiche détaillée](docs/idees/ID-38-api-interoperabilite.md) — étudier systématiquement les API à consommer ou à exposer, sans en imposer partout. → API-01, [spécification transversale](https://github.com/Geekmagfr/Blobora-Project-Template/blob/main/docs/API-INTEROPERABILITY.md)
- **Origine :** Eric, date non consignée. **Nature :** `CROSS` (porté par Blobora-Project-Template). **Maturité :** `CONVERTED` — tâche API-01 (spécification dans Blobora-Project-Template). **Priorité :** non arbitrée.

## Jalon d'idées 15 — Installation accessible et distributions Blobora (`0/4`)

### ID-39 — Expérience multilingue, de l'installation à toute l'interface

- ☐ 💡 **ID-39** — [Fiche détaillée](docs/idees/ID-39-multilingue.md) — choisir sa langue dès l'installation et la changer ensuite pour tout le portail, modules compris.
- **Origine :** Eric, 09/12/2026, compléments co-construits avec l'assistant. **Nature :** à qualifier. **Maturité :** non qualifiée. **Priorité :** non arbitrée.

### ID-40 — Installation par fichier déclencheur et téléchargement automatique

- ☐ 💡 **ID-40** — [Fiche détaillée](docs/idees/ID-40-installation-fichier-declencheur.md) — déposer un seul fichier sur l'hébergement ; l'installateur télécharge et prépare le reste.
- **Origine :** Eric, 09/12/2026, compléments co-construits avec l'assistant. **Nature :** à qualifier. **Maturité :** non qualifiée. **Priorité :** non arbitrée.

### ID-41 — Installation autonome par archive complète

- ☐ 💡 **ID-41** — [Fiche détaillée](docs/idees/ID-41-installation-archive-complete.md) — installer sans accès Internet, à partir d'une archive qui contient tout.
- **Origine :** Eric, 09/12/2026, compléments co-construits avec l'assistant. **Nature :** à qualifier. **Maturité :** non qualifiée. **Priorité :** non arbitrée.

### ID-42 — Packs d'usage et distributions personnalisables

- ☐ 💡 **ID-42** — [Fiche détaillée](docs/idees/ID-42-packs-distributions.md) — des archives préconfigurées par besoin (association vélo, famille…), que la communauté peut aussi fabriquer.
- **Origine :** Eric, 09/12/2026, compléments co-construits avec l'assistant. **Nature :** à qualifier. **Maturité :** non qualifiée. **Priorité :** non arbitrée.

## Jalon d'idées 16 — Portabilité des données et ressources des modules (`0/1`)

### ID-43 — Export et restauration autonomes des données d'un module

- ☐ 💡 **ID-43** — [Fiche détaillée](docs/idees/ID-43-export-donnees-module.md) — une archive portable par module, avec ses données et ses fichiers, réutilisable sur un autre portail.
- **Origine :** Eric, 09/12/2026, à partir de la réflexion sur les sauvegardes et la portabilité des modules. **Nature :** à qualifier. **Maturité :** non qualifiée. **Priorité :** non arbitrée.

## Jalon d'idées 17 — Gestion du profil d'environnement (`0/1`)

### ID-44 — Changement du type d'environnement depuis les paramètres

- ☐ 💡 **ID-44** — [Fiche détaillée](docs/idees/ID-44-type-environnement.md) — voir et modifier le profil de l'installation (développement, test, production…) depuis l'administration.
- **Origine :** Eric, 09/12/2026. **Nature :** à qualifier. **Maturité :** non qualifiée. **Priorité :** non arbitrée.

## Idées hors jalon — Modules et projets (`1/5`)

### ID-45 — Pilotage domotique et visualisation 3D

- ☐ 💡 **ID-45** — [Fiche détaillée](docs/idees/ID-45-domotique-visualisation-3d.md) — déclencher des scénarios domotiques et suivre leur exécution en direct dans une vue 3D de la pièce.
- **Origine :** Eric, 09/12/2026. **Nature :** à qualifier. **Maturité :** brouillon / exploration. **Priorité :** non arbitrée.

### ID-46 — Portail web de gestion pour Apple Containers

- ☐ 💡 **ID-46** — [Fiche détaillée](docs/idees/ID-46-portail-apple-containers.md) — interface web légère pour piloter et superviser les conteneurs Apple depuis un navigateur.
- **Origine :** Eric, 09/12/2026. **Nature :** à qualifier. **Maturité :** exploration. **Priorité :** non arbitrée.

### ID-47 — Module « Coffre à jouets »

- ☑ ✅ **ID-47** — [Fiche détaillée](docs/idees/ID-47-coffre-a-jouet.md) — inventaire des jouets par enfant : photos, proches donateurs, transferts, prêts et tableau de bord. Prolonge ID-08. → JOU-01 à JOU-05 livrées, [`modules/coffre_jouets/`](modules/coffre_jouets/ROADMAP.md)
- **Origine :** Eric, 11/12/2026. **Nature :** `MODULE` (`coffre_jouets`, préfixe `JOU`). **Maturité :** `CONVERTED` — convertie le 11/12/2026 en tâche JOU-01. **Priorité :** réalisation lancée par Eric.

### ID-48 — Module « Maison & Patrimoine »

- ☐ 🚧 **ID-48** — [Fiche détaillée](docs/idees/ID-48-maison-patrimoine.md) — suivre les travaux, le budget, l'énergie, le crédit, les sinistres et les documents de la maison. Recoupe ID-45 (domotique), ID-11 et ID-35. → MAI-01 livrée (spécification), MAI-02 livrée (version 1.0.0), MAI-04 livrée (version 1.1.0 : équipements et entretien), MAI-06 livrée (version 1.2.0 : frais fixes et tarifs), MAI-07 livrée (version 1.3.0 : crédit immobilier), MAI-09 livrée (version 1.4.0 : compteurs et relevés), MAI-05 livrée (version 1.5.0 : sinistres et journal), suite à ordonner, [`modules/maison_patrimoine/`](modules/maison_patrimoine/ROADMAP.md)
- **Origine :** Eric, 12/12/2026. **Nature :** `MODULE` (`maison_patrimoine`, préfixe `MAI`). **Maturité :** `CONVERTED` — convertie le 17/12/2026 en tâche MAI-01 (spécification validée). **Priorité :** réalisation lancée par Eric.

### ID-49 — Module « Vie scolaire » (ex-« Scolarité »)

- ☐ 🚧 **ID-49** — [Fiche détaillée](docs/idees/ID-49-scolarite.md) — suivre la scolarité des enfants, de la Petite Section à la Terminale : planning, photos de classe, bulletins et sorties. → SCO-01 livrée (spécification), SCO-02 planifiée, [`modules/sco/`](modules/sco/ROADMAP.md)
- **Origine :** Eric, 12/12/2026. **Nature :** `MODULE` (« Vie scolaire », `sco`, préfixe `SCO`). **Maturité :** `CONVERTED` — qualifiée et convertie le 20/12/2026 en tâche SCO-01 (spécification validée), après arbitrage d'Eric ([§9 de la fiche](docs/idees/ID-49-scolarite.md#9-arbitrages-deric-20122026)). **Priorité :** réalisation lancée par Eric.

## Idées hors jalon — Automotive et Auto Cloud (`0/2`)

### ID-50 — Store de widgets pour le Launcher Automotive

- ☐ 💡 **ID-50** — [Fiche détaillée](docs/idees/ID-50-store-widgets-launcher.md) — télécharger des widgets et leurs mises à jour depuis le Launcher, ou les importer par clé USB.
- **Origine :** Eric, 14/12/2026. **Nature :** `CROSS` (Launcher Automotive, module Cloud, catalogue). **Maturité :** `STUDY`. **Priorité :** non arbitrée.

### ID-51 — Bibliothèque serveur de ressources pour Auto Cloud (mode hybride)

- ☐ 💡 **ID-51** — [Fiche détaillée](docs/idees/ID-51-bibliotheque-auto-cloud.md) — déposer les packs sur le serveur pour prévisualiser les widgets dans la version web d'Auto Cloud.
- **Origine :** Eric, 14/12/2026. **Nature :** `MODULE` (Cloud). **Maturité :** `CLARIFY`. **Priorité :** non arbitrée.

---

## Historique du registre

**Origine historique :** les premières idées ont été notées par Eric le 05/12/2026 pour un usage **portail de famille**, dans le prolongement du Vestiaire des enfants (ID-01 à ID-16), avec d'anciennes idées « hors feuille de route » (ID-17 à ID-19). Les dépendances et destinations inscrites dans les fiches historiques sont indicatives tant qu'elles n'ont pas été qualifiées.

- L'ancienne ligne « caisse / facturation » est retirée, la Caisse existe depuis la version 1.5.0.
- 17/12/2026 : registre réorganisé à la demande d'Eric. Une fiche par idée dans `docs/idees/`, un résumé seul sur cette page.
- 17/12/2026 : ID-45 était attribué à deux idées. Les droits d'accès (RBAC) deviennent ID-52, la domotique garde ID-45 (décision d'Eric).

---

## Gouvernance complémentaire — provenance, veille et enseignements

Cette boîte à idées conserve aussi la mémoire des ressources étudiées et des enseignements utiles ; elle n'est pas uniquement un backlog de fonctionnalités. Les règles communes sont définies dans [Blobora Project Template — gouvernance des idées et connaissances](https://github.com/Geekmagfr/Blobora-Project-Template/blob/main/docs/IDEAS-AND-KNOWLEDGE.md).

- Préserver les identifiants, le texte historique et les statuts existants ; ne pas renuméroter ni réécrire rétroactivement l'origine d'une idée.
- Pour toute nouvelle entrée, distinguer la proposition initiale, les compléments, les faits vérifiés et la décision du mainteneur.
- Indiquer l'origine lorsqu'elle est connue : mainteneur, contributeur, agent IA, co-construction, projet tiers ou expérimentation. Si elle est inconnue, le signaler plutôt que la deviner.
- Une idée convertie reste archivée avec un lien vers sa spécification, sa roadmap, son issue ou sa PR.
- Conserver les projets open source intéressants même s'ils ne sont pas adoptés ; documenter leur source officielle, date d'étude, licence et maintenance lorsqu'elles sont vérifiées, ainsi que l'usage envisagé ou le motif de non-adoption.
- Les analyses détaillées et les audits de licence restent dans des fiches de recherche dédiées ; ce registre pointe vers elles au lieu de dupliquer leur contenu.
- Les décisions et enseignements importants doivent pointer vers les ADR, spécifications ou tests qui les étayent.
- Ne pas archiver de secrets, données personnelles ou informations de sécurité exploitables.

### Veille et ressources open source

Aucune fiche de ressource tierce n'est ajoutée à ce stade. Pour chaque ressource pertinente, créer une entrée identifiée et relier sa fiche d'étude détaillée si nécessaire. Ne pas inventer d'évaluation ni considérer une ressource comme validée sans vérification.

### Décisions et enseignements

Les décisions structurantes sont conservées dans les ADR et spécifications ; ajouter ici un résumé et un lien lorsqu'un enseignement est utile à plusieurs projets. Ne pas dupliquer les décisions déjà documentées.
