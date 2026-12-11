# Roadmap — Module Gestion Git (`GIT`)

**Progression :** 0/3 · **Statut :** en cours · **Code :** `src/Modules/Git/` · **Branches :** `git-<nn>-<nom-court>`

Légende : ☑ validé et fusionné · ◐ en cours ou en revue · ☐ planifiée · — à placer · ⊘ abandonnée.

## En cours

- ◐ **GIT-01** Adaptateur Portal en lecture seule · *Dépend de : contrat Blobora Git Core v1 (Local Manager G0), extraction G1, tests G2, noyau 1.26+.*
  - ☑ **GIT-01A** Socle du module : manifeste réservé aux environnements hors production, permissions, configuration serveur de confiance et résolution des dépôts autorisés. — PR #95 · module 0.1.0
  - ☑ **GIT-01B** Exécuteur Git sans shell, bornes de temps/sorties et opérations de lecture. — `git-01b-executeur-lecture` · module 0.2.0, noyau 1.32.0
  - ☐ **GIT-01C** Interface Portal, audit, tests d'intégration et documentation d'exploitation. Comprend aussi la vérification de `git.consulter` avant tout appel à `ConsultationGit` et le verrou applicatif par dépôt.

## Planifiées

- ☐ **GIT-02** Opérations avec effets : fetch, clone et fast-forward, confirmations, audit renforcé et verrous exclusifs · *Dépend de : GIT-01*.
- ☐ **GIT-03** Fournisseurs distants GitHub/GitLab et gestion de credentials à privilèges minimaux · *Dépend de : GIT-01*.

## Livrées

(aucune)
