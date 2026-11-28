# ADR 0032 — Adhésions liées à la caisse, statut par contrat du noyau

- **Statut :** accepté (phase 33)
- **Date :** 27 novembre 2026

## Contexte

Une adhésion est payée par un encaissement de la caisse (nature « cotisation »). L'annulation de cet encaissement doit annuler l'adhésion et recalculer les suivantes (modules/adherents/SPECIFICATION.md §4.3). Par ailleurs, le Stock doit signaler un emprunteur non à jour (§4.6) sans connaître le module Adhérents.

## Décision

- **Le module Adhérents dépend de la Caisse** (`dependances()`) et appelle ses services :
  - `GestionEncaissements::paiement()` ;
  - `GestionEncaissements::enregistrer()`, dans sa transaction, avec le lien polymorphe `adherents.adhesion`.
- **Les annulations suivent par une liaison déclarée.** Le module Caisse définit `ContributeurCaisseInterface` et `LiaisonEncaissementInterface`. Le module Adhérents les implémente. À l'annulation d'un encaissement, la Caisse appelle la liaison du type lié, dans la même transaction. La Caisse ne connaît pas le module Adhérents.
- **Le formulaire libre de la caisse ne peut pas rattacher un encaissement à une fiche gérée par une liaison.** Sinon on pourrait annuler l'adhésion d'un autre par un faux encaissement.
- **Le statut d'adhésion passe par un contrat du noyau**, `Core\Domain\Adhesion\AdhesionsInterface` :
  - le noyau fournit `AucuneAdhesion` ;
  - le module Adhérents fournit sa propre implémentation ;
  - le Stock l'utilise pour l'alerte du prêt et la trace dans le journal.
- **Le statut est déduit de la fin de la dernière adhésion non annulée.** Les adhésions s'enchaînent sans trou quand on renouvelle avant la fin.

## Conséquences

- Désactiver la Caisse désactive Adhérents (dépendance).
- Le Stock fonctionne à l'identique sans Adhérents.
- Une correction d'adhésion passe toujours par la caisse, ce qui garde la comptabilité cohérente.
