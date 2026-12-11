# ADR 0055 — Qualités des tiers fournies par les modules

- **Statut :** accepté (CORE-62, décisions d'Eric du 11/12/2026)
- **Date :** 11 décembre 2026

## Contexte

Les tiers appartiennent au noyau (SPECIFICATION.md §8) : plusieurs modules s'en servent, le RGPD s'y applique quels que soient les modules actifs, et un compte peut être lié à un tiers. Leurs **qualités** (rôles d'une personne ou d'une organisation) sont les valeurs de la liste `core.qualite_tiers`, et la durée de conservation des données se règle par qualité (§21).

Pourtant, `core/0005` créait dans le noyau des qualités propres au monde associatif : adhérent, bénévole, donateur, emprunteur, acquéreur. Un portail qui n'active que des modules non associatifs (Gestion Git, Auto Cloud…) les proposait sur chaque fiche, ce qui contredit le noyau neutre (ADR 0039). Le module Adhérents s'appuyait déjà sur la qualité `adherent`, sans la déclarer nulle part.

## Options

1. **Tout laisser au noyau.** Aucun travail, mais le noyau garde un vocabulaire associatif.
2. **Migrations des modules.** Chaque module insère et « réclame » ses qualités en SQL, comme le Stock le fait pour ses propres listes. Une qualité utile à deux modules (donateur : Stock et Dons) demande alors une table de liaison, et un module écrit dans une liste du noyau.
3. **Déclaration dans `module.json`**, sur le modèle du champ `vocabulaire` : le noyau crée les valeurs manquantes et ne propose que celles des modules actifs.

## Décision

Option 3.

- **Manifeste** : champ facultatif `qualites_tiers`, objet `{ code: { libelle } }`. Le code suit le format d'un code de valeur de liste (minuscules, chiffres, `_`, 2 à 50 caractères) ; le libellé, 100 caractères au plus, est celui proposé à la création. Un champ inconnu est une erreur, comme ailleurs dans le manifeste. Exige le noyau ≥ 1.33.
- **Valeurs** : colonne `listes_valeurs.fournie_par_module` (migration `core/0025`). Le noyau garde pour lui des qualités neutres : **partenaire** et **fournisseur**. Les cinq qualités associatives de `core/0005` sont marquées « fournies par un module », sans être supprimées.
- **Répartition** : Stock déclare emprunteur, acquéreur et donateur ; Adhérents déclare adhérent et bénévole ; le futur module Dons déclarera donateur. Une qualité déclarée par deux modules n'existe qu'une fois (même code).
- **Synchronisation** (`QualitesTiers`) : le noyau crée les qualités déclarées qui manquent, à l'activation des modules (`GestionModules::definirActifs`) et, par sécurité, avant de proposer ou d'attribuer une qualité (installation, mise à jour, ligne de commande). Il ne touche jamais une valeur existante : un libellé renommé, une valeur désactivée ou fusionnée par l'administrateur le restent.
- **Proposition** : une qualité est proposée si elle est active et soit neutre (noyau, ou créée par l'administrateur), soit déclarée par un module actif. Celle d'un module désactivé n'est plus proposée à un nouveau tiers, mais elle reste sur les fiches qui la portent, dans l'export RGPD, et compte toujours pour la durée de conservation (réglable dans Paramètres).
- **Administration** : une qualité fournie par un module se renomme, se désactive et se fusionne, mais ne se supprime pas (le module la recréerait) ; Listes l'indique par la pastille « Module ».

## Conséquences

- Sans module associatif, le noyau ne propose que « Partenaire » et « Fournisseur ».
- Un module tiers peut apporter ses propres qualités sans toucher aux tables du noyau ; il exige alors `noyau` ≥ 1.33.
- Le noyau garde, dans `core/0025`, la liste des codes qu'il créait lui-même en `core/0005` : c'est son propre héritage, pas la connaissance d'un module.
- Une durée de conservation par défaut proposée par le module (par exemple pour les reçus fiscaux des Dons) n'est pas prévue : elle pourra s'ajouter au champ `qualites_tiers` le moment venu.
