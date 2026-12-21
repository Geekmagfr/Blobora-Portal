# Roadmap — Module Vie scolaire (`SCO`)

**Progression :** 9/11 · **Statut :** version 1.7.0 livrée (SCO-11) · **Version :** 1.7.0  
**Code :** `src/Modules/Sco/` · **Branches :** `sco-<nn>-<nom-court>`  
Cadre : `CLAUDE.md` + `MODULE.md` (ce dossier). Spécification : `SPECIFICATION.md` (ce dossier). Origine : idée **ID-49** ([`docs/idees/ID-49-scolarite.md`](../../docs/idees/ID-49-scolarite.md)), qualifiée et convertie le 20/12/2026.

Légende : ☑ validé et fusionné · ◐ en cours ou en revue · ☐ planifiée · — à placer · ⊘ abandonnée (non comptée) · `[!]` bloquée

Règles : identifiants jamais renumérotés ni réutilisés ; une tâche abandonnée reste ici avec sa date et sa raison ; l'état change dans la même PR que le code, avec la progression de ce fichier et celle de `ROADMAP.md`.

---

## En cours

(aucune)

## Planifiées

(aucune)

## À placer

Découpage détaillé : `SPECIFICATION.md §15`.

- — **SCO-05** Bulletins, livrets et évaluations PDF — *Dépend de : SCO-02, CORE-65*
- — **SCO-06** Fichier KeePass dans le coffre du noyau — *Dépend de : SCO-04, CORE-67*

## Abandonnées

(aucune)

## Livrées

Critères : `ACCEPTANCE_TESTS.md`.

- ☑ **SCO-11** Calcul mental : addition, soustraction et division, une ou plusieurs opérations ; niveaux CP, CE1, CE2, CM1, CM2 et 6e d'après les programmes officiels, nombres décimaux dès le CM1 ; tables au choix pour les quatre opérations — `sco-11-operations-niveaux`, version 1.7.0. Historique par enfant à placer
- ☑ **SCO-10** Exercices de calcul mental : onglet Exercices, tables de multiplication (une ou plusieurs), réponse écrite ou QCM à 4 choix, chronomètre facultatif, score et animations de Blobby, sans enregistrement — `sco-10-calcul-mental`, version 1.6.0
- ☑ **SCO-07** Photos de classe et identification : une photo pour une ou plusieurs inscriptions d'une année, repères en coordonnées relatives (enfant, enseignant, camarade, adulte de l'école, ou sans nom), modes groupe / individu / photo seule, filtres, « À faire », recherche, réglage « Prénom et initiale du nom », corbeille, démonstration — `sco-07-photos-classe`, version 1.5.0, migration `sco/0005`
- ☑ **SCO-09** Souvenirs de sorties et carnet de l'année : à partir du jour de la sortie, photos (30 au plus, servies par le module selon la visibilité de l'enfant), récit et mots d'enfants ; carnet chronologique par année et par enfant ; photos effacées avec la sortie ou l'inscription — `sco-09-souvenirs`, version 1.4.0, migration `sco/0004`. Vidéos et export PDF reportés (§17)
- ☑ **SCO-08** Sorties scolaires et accompagnement : onglet Sorties (date, horaires, lieu avec carte, matériel, coût indicatif, date de réponse), une sortie par enfant, réponses Disponible / Confirmé / Indisponible visibles des seuls parents rattachés, rappel de la veille, « À faire », corbeille, démonstration — `sco-08-sorties`, version 1.3.0, migration `sco/0003`
- ☑ **SCO-04** Liens scolaires et renvois KeePass : onglet Liens (adresse `https` seulement, renvoi KeePass, enfants et niveaux visés), interrupteur « Liens scolaires » effectif pour les Lecteurs, recherche, corbeille, démonstration — `sco-04-liens-keepass`, version 1.2.0, migration `sco/0002`
- ☑ **SCO-03** Hébergement du jour : ligne « Nuit : … » dans Aujourd'hui, Demain, Semaine et la tuile, par `HebergementEnfantsInterface` — `sco-03-hebergement-du-jour`, version 1.1.0, noyau ≥ 1.47 (CORE-68)
- ☑ **SCO-02** Version 1.0.0 : années, inscriptions, emploi du temps, devoirs, fournitures, signalements, vues du jour, rappel la veille, accès de l'enfant — `sco-02-socle-planning`, noyau 1.46.0
- ☑ **SCO-01** Spécification du module Vie scolaire — `SPECIFICATION.md`, validée par Eric le 20/12/2026 (PR #213) ; crée CORE-68 et l'ADR 0061
