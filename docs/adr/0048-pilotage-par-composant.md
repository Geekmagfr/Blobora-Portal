# ADR 0048 — Pilotage par composant : roadmaps, MODULE.md, identifiants de tâches et règle entre modules

- **Statut :** accepté (décisions d'Eric du 05/12/2026)
- **Date :** 5 décembre 2026

## Contexte

`ROADMAP.md` réunissait en un seul fichier (265 lignes, 36 Ko) les 66 phases du noyau et de tous les modules, les tâches « à placer » et les idées pour un portail de famille. Il devenait peu lisible pour une personne et coûteux à relire pour Claude à chaque tâche. La numérotation globale des phases avait perdu son ordre (phase 30 avant 29, jalon 10 avant 9) et l'état avait décroché du code : les phases 39, 58, 59 et 64, fusionnées dans `main` (1.26.0), étaient encore affichées « en cours ».

Par ailleurs, la règle « un module ne lit jamais les tables d'un autre composant » ne disait rien des appels de classes entre modules. Adhérents dépend de la Caisse (ADR 0032) et utilise, en plus de ses services, son dépôt `Caisse\Infrastructure\ReferentielsCaisseDepot`.

## Options

1. Garder un fichier unique et le raccourcir.
2. Déplacer le code vers `core/` et `modules/<id>/` avec une roadmap dans chaque dossier : casse le chargeur PSR-4, les archives par module (ADR 0041), les mises à jour qui remplacent le dossier d'un module et `release.yml`, et ferait partir les fichiers de pilotage dans les archives distribuées.
3. **Pilotage par composant dans des dossiers de documentation**, le code restant en place.

## Décision

Option 3.

- **Fichiers** : `ROADMAP.md` (maître : composants, progression, jalons) ; `CURRENT_SPRINT.md` (3 à 6 tâches actives, fichiers prévus, critères « fini quand ») ; `IDEES.md` (`ID-xx`) ; `noyau/ROADMAP.md` ; `modules/<id>/ROADMAP.md` et `modules/<id>/MODULE.md` (ce que le module expose au noyau et ce qu'il en consomme) ; l'ancienne roadmap et la correspondance des phases dans `docs/historique/`.
- **Identifiants** par composant : `CORE`, `STK`, `ADH`, `CAI`, `MSG`, `AID`, `VDE`, `CTL`, `DON` ; attribués dans l'ordre, jamais renumérotés ni réutilisés. Branches `<préfixe>-<nn>-<nom>`.
- **États** : ☑ ◐ ☐ — inchangés ; ⊘ abandonnée (conservée avec date et raison, non comptée) ; `[!]` bloquée. Ligne `Progression : faites/total` en tête de chaque roadmap et de chaque jalon.
- **Jalons** : seuls les anciens jalons 9 et 10 sont permutés pour suivre l'ordre des versions ; l'ancien jalon 15 (idées) devient `IDEES.md`. Un jalon ne contient que des tâches planifiées.
- **Entre modules**, trois cas : contrat du noyau ou événement diffusé (préféré) ; dépendance déclarée dans `module.json` et limitée à l'API publique du module cible (`Service/`, `Domain/`, interfaces à la racine) ; jamais ses tables, son `Infrastructure/`, ses contrôleurs ni ses gabarits. La tâche **ADH-05** remet Adhérents en conformité.

## Conséquences

- Pour une tâche de module, Claude lit `CLAUDE.md`, `CURRENT_SPRINT.md`, `MODULE.md` et la roadmap du module ; la roadmap maître passe de 36 Ko à environ 6 Ko.
- L'état d'une tâche, les progressions et `CURRENT_SPRINT.md` se mettent à jour dans la même PR que le code (`CLAUDE.md §4`, critère T.6).
- `MODULE.md` se met à jour avec toute déclaration de `Module.php` ou de `module.json`.
- Le CHANGELOG, les ADR et les spécifications antérieurs gardent leurs numéros de phase ; `docs/historique/CORRESPONDANCE_PHASES.md` fait le lien. La CI accepte les nouveaux noms de branches.
- Aucun changement de code ni de version.
