# Roadmap — Module Gestion Git (`GIT`)

**Progression :** 1/3 · **Statut :** en cours (GIT-02 planifiée) · **Code :** `src/Modules/Git/` · **Branches :** `git-<nn>-<nom-court>`

Légende : ☑ validé et fusionné · ◐ en cours ou en revue · ☐ planifiée · — à placer · ⊘ abandonnée.

## En cours

(aucune)

## Planifiées

- ☐ **GIT-02** Opérations avec effets : fetch, clone et fast-forward, confirmations, audit renforcé et verrous exclusifs · *Dépend de : GIT-01*.
- ☐ **GIT-03** Fournisseurs distants GitHub/GitLab et gestion de credentials à privilèges minimaux · *Dépend de : GIT-01*.

## Livrées

- ☑ **GIT-01** Adaptateur Portal en lecture seule · *Dépend de : contrat Blobora Git Core v1 (Local Manager G0), extraction G1, tests G2, noyau 1.26+.*
  - ☑ **GIT-01A** Socle du module : manifeste réservé aux environnements hors production, permissions, configuration serveur de confiance et résolution des dépôts autorisés. — PR #95 · module 0.1.0
  - ☑ **GIT-01B** Exécuteur Git sans shell, bornes de temps/sorties et opérations de lecture. — PR #145 · module 0.2.0, noyau 1.34.0
  - ☑ **GIT-01C** Pages Dépôts et Diagnostic, permission revérifiée par le service avant tout lancement de Git, verrou partagé par dépôt, journal des consultations et des refus, documentation d'exploitation. — `git-01c-interface-audit` · module 0.3.0, noyau 1.36.0
