# ADR 0031 — Encaisser depuis un autre module par un contrat du noyau

- **Statut :** accepté (phase 32)
- **Date :** 27 novembre 2026

## Contexte

Une vente du Stock doit pouvoir être encaissée **dans la même transaction**, avec le même moyen et la même caisse (modules/adherents/SPECIFICATION.md §3.5). Mais un module ne connaît pas un autre module, et le Stock doit continuer de fonctionner quand le module Caisse n'est pas actif (ARCHITECTURE.md §3).

## Options

1. Le Stock appelle directement les services du module Caisse : il en dépend, et il casse si la Caisse est désactivée.
2. Après la vente, une redirection vers le formulaire « Encaisser » : deux transactions, et on peut oublier la seconde.
3. **Un contrat du noyau**, `Core\Domain\Paiement\EncaissementsInterface` :
   - par défaut, le noyau fournit `AucunEncaissement`, qui ne propose ni n'encaisse rien ;
   - le module Caisse remplace cette implémentation par la sienne dans `services()`.

## Décision

Option 3. Le contrat offre :
- `disponible()` ;
- les `options()` du formulaire (moyens, caisses) ;
- `valider()` ;
- `encaisser(DemandeEncaissement)`, appelé dans la transaction de l'appelant ;
- `pourEntite()`, l'encaissement d'une fiche ;
- `adresseEncaisser()`, l'adresse du formulaire prérempli pour encaisser plus tard.

Le lien est polymorphe et qualifié (`stock.sortie`). Un index unique (`lien_actif`) garantit qu'une fiche n'est encaissée qu'une fois.

## Conséquences

- Le Stock propose « Encaisser maintenant » seulement si une caisse est active ; sinon, rien ne change pour lui.
- Le futur module Adhérents utilisera le même contrat ou le service du module Caisse dont il dépend.
- Le noyau reçoit une petite interface de plus, sans aucun nom de module.
