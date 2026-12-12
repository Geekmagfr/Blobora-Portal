# Reprise des enfants du Vestiaire dans le module Famille (VDE-03)

**Statut :** validée par Eric le 12/12/2026 (proposition rédigée en pilotage automatique, décisions Q1 à Q7 au §6) · **Tâche :** VDE-03 · **Décisions liées :** ADR 0056 (amendée), ADR 0057

Le Vestiaire des enfants tient encore ses propres enfants (`vestiaire_enfants_enfants`) et leurs liens avec les foyers (`vestiaire_enfants_enfants_foyers`). Depuis FAM-01, le module Famille tient la liste commune des enfants, lue par le contrat du noyau `EnfantsInterface`. VDE-03 reprend les enfants du Vestiaire dans Famille **sans perte de données**, puis fait lire au Vestiaire les enfants par le contrat, comme le Coffre à jouets.

Ce document décrit ce qui change, ce qui reste, comment les données passent d'un module à l'autre, et les décisions d'Eric qui encadrent le code.

---

## 1. Constat (code au 12/12/2026)

| Élément du Vestiaire | Rôle actuel | Après VDE-03 |
|---|---|---|
| `vestiaire_enfants_enfants` (prénom 50, date de naissance, actif, corbeille, version, is_demo) | liste des enfants du module | **repris dans `famille_enfants`**, puis **vidé par la reprise** ; sa structure vide est supprimée à la version suivante (§4) |
| `vestiaire_enfants_enfants_foyers` (enfant ↔ compte foyer) | qui gère quel enfant | **repris dans `famille_rattachements`** (même compte) |
| `vestiaire_enfants_foyers` (compte, couleur, actif) | propriétaires et lieux des vêtements, prêts, demandes | **reste dans le Vestiaire** : un foyer n'est pas un enfant. Il sert de propriétaire, de lieu, de prêteur, d'emprunteur et de demandeur (une quinzaine de clés étrangères) |
| `vestiaire_enfants_vetements.enfant_id` FK → `vestiaire_enfants_enfants` | à qui est le vêtement | **identifiant d'un enfant de Famille, sans clé étrangère** (ADR 0056), revérifié par le contrat avant chaque écriture |
| Écrans `/vestiaire-enfants/enfants` (phase 56), permission `vestiaire_enfants.enfants` | gérer les enfants de son foyer | **retirés** : les adresses redirigent vers l'espace Famille ; la permission est **retirée** du module (Q5) |
| `CorbeilleEnfants` du Vestiaire | corbeille des enfants sans vêtement | **retirée** ; le Vestiaire déclare à la place, par `LiensEnfantsInterface`, les vêtements d'un enfant (fiche de l'enfant) et l'utilisation qui empêche de le supprimer |

Douze fichiers PHP du Vestiaire lisent `enfant_id` ou les tables des enfants (dépôts des enfants, des vêtements, des prêts, des demandes, contrôleurs, démonstration, gabarits).

## 2. Comment passer les données d'un module à l'autre

Un module n'écrit jamais dans les tables d'un autre (CLAUDE.md §3, ADR 0048), et `EnfantsInterface` est en lecture seule. Il faut donc un chemin d'écriture. **Décision (Q1) : contrat d'import du noyau**, ADR 0057.

- Interface du noyau `ImportEnfantsInterface`, trois opérations :
  - `chercher(prénom, date de naissance, comptes)` : identifiant d'un enfant de Famille qui correspond (§3.2), ou rien ;
  - `creer(enfant)` : crée un enfant (prénom, date de naissance, couleur, actif, corbeille, démonstration, comptes rattachés) et rend son identifiant ;
  - `rattacher(identifiant, comptes)` : ajoute à un enfant existant les comptes qui lui manquent, sans en retirer aucun.
- Implémentation neutre du noyau qui refuse (« Le module Famille n'est pas actif »), remplacée par Famille dans `services()`. Famille écrit avec ses propres règles et produit ses lignes de journal.
- Le Vestiaire n'appelle que ce contrat (écriture) et `EnfantsInterface` (lecture) ; il n'utilise ni les services, ni les tables de Famille.

**Famille devient obligatoire (Q2).** Le Vestiaire déclare `famille` dans `dependances` de son `module.json` : on ne peut plus l'activer sans Famille, ni désactiver Famille tant que le Vestiaire est actif. La dépendance sert à l'activation ; le code passe malgré tout par les contrats du noyau (ADR 0048, cas 1). L'ADR 0056 est amendée en ce sens.

## 3. Déroulé (sans migration bloquante)

La reprise ne doit jamais bloquer la mise à jour ni l'administration : une migration en attente bloque les écrans (`MaintenanceMiddleware`) et la mise à jour intégrée applique les migrations avant de rendre la main (`MisesAJour::migrer()`), y compris sur un hébergement sans shell. On sépare donc **schéma** (migrations, sans condition) et **données** (reprise automatique, après les migrations).

### 3.1. Migration `vestiaire_enfants/0003` (schéma seul, sans condition)
- `vestiaire_enfants_enfants.famille_enfant_id` (identifiant Famille, nul tant que l'enfant n'est pas repris) ;
- `vestiaire_enfants_vetements.enfant_ref` (identifiant d'un enfant de Famille, **sans clé étrangère**, ADR 0056), nul au départ ;
- `vestiaire_enfants_vetements.enfant_id` devient facultatif et sa clé étrangère `fk_vestiaire_enfants_vetements_enfant` est retirée (aucune donnée n'est perdue : la valeur reste) ; la clé `fk_vestiaire_enfants_enfants_foyers_enfant` reste jusqu'au vidage.

La migration ne vérifie rien et ne dépend pas de la reprise : elle passe toujours.

### 3.2. Reprise automatique (une transaction par enfant, idempotente)
Tâche planifiée `vestiaire_enfants.reprise_enfants`, déclarée dans `taches()` (intervalle court, sans réseau) : le planificateur du noyau la lance au cron, par l'adresse `/cron/{jeton}` ou à la connexion d'un gestionnaire, donc aussi sur un hébergement mutualisé. Elle ne fait plus rien une fois la reprise terminée. Pour chaque enfant du Vestiaire non encore repris (`famille_enfant_id IS NULL`), dans une transaction :
1. **Correspondance (Q3)** : `chercher` un enfant de Famille déjà existant (créé pour le Coffre à jouets, par exemple) : même prénom (sans tenir compte de la casse ni des accents) **et** même date de naissance (ou toutes deux vides) **et** au moins un compte en commun. S'il existe, **`rattacher`** lui ajoute tous les comptes des foyers liés côté Vestiaire qui lui manquent : aucun parent ne perd la vue sur l'enfant (§3.4).
2. Sinon, **`creer`** : prénom (50 → 60 caractères, sans perte), date de naissance, **première couleur libre de la palette** pour cette famille (Q4, modifiable ensuite dans Famille), actif / archivé recopié, `is_demo` recopié, rattachements = comptes des foyers liés. Un enfant **dans la corbeille** du Vestiaire est repris dans la corbeille de Famille (date conservée).
3. `famille_enfant_id` reçoit l'identifiant ; `vetements.enfant_ref` est rempli pour tous les vêtements de l'enfant.
4. Une ligne de journal `vestiaire_enfants.enfant` / `reprise` (`E-{ancien}` → `E-{nouveau}`, « créé » ou « rapproché »), sans prénom.

Une erreur n'annule que l'enfant en cours ; il sera retenté au passage suivant, et le rapport de la tâche le dit (« à regarder »).

### 3.3. Fin de reprise : bascule et vidage (Q6, Q7)
Quand plus aucun enfant n'attend, dans une dernière transaction :
1. **contrôle** : chaque enfant a un `famille_enfant_id` qui existe dans Famille (`EnfantsInterface`), chaque vêtement qui avait un `enfant_id` a son `enfant_ref` ; sinon, rien n'est vidé et le rapport est « à regarder » ;
2. le paramètre `vestiaire_enfants.enfants_repris` passe à 1 (écrit par `ParametreDepot`, journalisé) : à partir de là, le Vestiaire lit les enfants par `EnfantsInterface` et `enfant_ref` ;
3. **vidage** : `vetements.enfant_id` remis à nul, puis lignes de `vestiaire_enfants_enfants_foyers` et `vestiaire_enfants_enfants` supprimées ; une ligne de journal `vestiaire_enfants.enfant` / `vidage` avec le nombre de lignes, sans donnée personnelle.

Tant que le paramètre vaut 0, le Vestiaire continue de lire ses propres enfants : le portail reste utilisable pendant la reprise, et la bascule est atomique.

**Écran Administration → Vestiaire des enfants → Reprise des enfants** (permission `vestiaire_enfants.gerer`) : état (à reprendre, repris, créés, rapprochés, en erreur), dernier rapport, bouton « Relancer la reprise ». **Commande** `bin/console vestiaire:reprendre-enfants` pour l'hébergement avec shell. Les deux appellent le même service que la tâche.

### 3.4. Visibilité
Aujourd'hui, un parent voit les enfants de **son foyer**. Après la reprise, il voit les enfants auxquels son compte est **rattaché** dans Famille (`Visibilite::peutVoir()`). Les rattachements sont créés, ou complétés lors d'un rapprochement, depuis tous les comptes des foyers liés : le résultat est le même au moment de la bascule. Il peut diverger ensuite, si un parent rattache un nouveau compte dans Famille. Les foyers continuent de régler propriété, lieux, prêts et demandes.

### 3.5. Écrans et permission (Q5)
Les écrans `/vestiaire-enfants/enfants` et la corbeille des enfants du Vestiaire sont retirés ; leurs adresses redirigent vers l'espace Famille. La permission `vestiaire_enfants.enfants` est retirée du module (version 1.2.0) ; la gestion des enfants relève des droits de Famille.

### 3.6. Démonstration
Le jeu de démonstration du Vestiaire prend les enfants de la démonstration de Famille (comme le Coffre à jouets) ; l'ordre de chargement place Famille avant le Vestiaire. Une base de démonstration déjà chargée passe par la même reprise (`is_demo` recopié).

## 4. Rétention et retour arrière

- Pas de `DROP` dans VDE-03. Les deux tables des enfants sont **vidées par la reprise** (§3.3, Q7), après contrôle, dans une transaction journalisée ; leur structure vide, la colonne `famille_enfant_id` et `vetements.enfant_id` sont supprimées par la migration de rétention `vestiaire_enfants/0004`, **livrée dans la version suivante du module** et documentée dans `DATABASE.md`. Cette migration vérifie seulement que les tables sont vides : sur une installation à jour, c'est toujours le cas.
- Retour arrière : avant le vidage, il suffit de remettre le paramètre `vestiaire_enfants.enfants_repris` à 0 (rien n'est perdu). Après le vidage, il passe par la sauvegarde du portail : l'écran de reprise rappelle d'en faire une avant la mise à jour, et l'aide le dit.
- Une photo d'enfant n'existe pas dans le Vestiaire : rien à déplacer.
- `PRIVACY.md` : la section du Vestiaire renvoie à « Famille » pour les données des enfants ; l'anonymisation d'un compte retire ses rattachements dans Famille (déjà en place) et ses liens de foyer dans le Vestiaire (inchangé).

## 5. Tests prévus

- Reprise sur un jeu connu : 3 enfants (un archivé, un dans la corbeille, un sans date de naissance), 2 foyers, 1 enfant déjà présent dans Famille → 2 créations, 1 rapprochement, journal sans prénom.
- Rapprochement : enfant du Vestiaire lié aux comptes A et B, enfant de Famille rattaché à A seul → après reprise, rattaché à A et B ; B voit toujours l'enfant et ses vêtements.
- Couleur : la première couleur libre de la famille est attribuée.
- Idempotence : relancer la tâche ou la commande ne crée rien ; une erreur sur un enfant n'empêche pas les autres.
- Migration 0003 appliquée sur une base avec enfants : elle passe, la mise à jour se termine et l'administration reste accessible ; la reprise se fait au passage suivant du planificateur.
- Bascule et vidage : contrôle en échec → rien n'est vidé ; contrôle réussi → paramètre à 1, tables vides, chaque vêtement pointe le bon enfant de Famille.
- Visibilité : un parent voit les mêmes vêtements avant et après ; un compte non rattaché, aucun.
- Dépendance : le Vestiaire ne s'active pas sans Famille ; Famille ne se désactive pas tant que le Vestiaire est actif.
- Démonstration : chargement et suppression sans toucher une donnée réelle.

## 6. Décisions d'Eric (12/12/2026)

| # | Question | Décision |
|---|---|---|
| Q1 | Chemin d'écriture vers Famille | Contrat d'import du noyau `ImportEnfantsInterface` (ADR 0057), avec chercher, créer et rattacher |
| Q2 | Le Vestiaire exige-t-il Famille ? | **Oui** : dépendance déclarée dans `module.json` ; le code passe par les contrats ; ADR 0056 amendée |
| Q3 | Enfant déjà présent dans Famille | Rapprochement automatique **et fusion des comptes rattachés** (aucun parent ne perd la vue), listé dans le rapport |
| Q4 | Couleur des enfants repris | Première couleur libre de la palette, modifiable ensuite dans Famille |
| Q5 | Permission `vestiaire_enfants.enfants` | Retirée en 1.2.0 ; les écrans des enfants redirigent vers Famille |
| Q6 | Lancement de la reprise | **Automatique et sans blocage** : tâche planifiée après la migration de schéma, écran de rapport avec « Relancer », commande console |
| Q7 | Anciennes tables | **Vidées par la reprise** dans VDE-03, après contrôle ; structure supprimée par une migration de rétention dans la version suivante |
| Q8 | Migration 0004 sur une base où la reprise n'est pas faite (mise à jour directe depuis une version antérieure à 1.2.0) — VDE-04 | **Échec clair sans rien supprimer** : installer d'abord la 1.2.x et laisser la reprise se terminer |
| Q9 | Code de reprise après la 0004 — VDE-04 | **Tout retiré** en 1.3.0 (service, tâche, écran, commande, double lecture) |

## 7. Découpage

1. **CORE-66** — contrat `ImportEnfantsInterface` et implémentation dans Famille (évolution du noyau et de Famille).
2. **VDE-03** — dépendance envers Famille, migration 0003, tâche, écran et commande de reprise, bascule et vidage, lecture par le contrat, retrait des écrans d'enfants et de la permission, démonstration, aide, `PRIVACY.md`, `DATABASE.md`.
3. **VDE-04 (Vestiaire 1.3.0)** — migration de rétention 0004 (structure vide des anciennes tables) et retrait du code de reprise (Q8, Q9).

VDE-03 dépend de la nouvelle tâche du noyau.
