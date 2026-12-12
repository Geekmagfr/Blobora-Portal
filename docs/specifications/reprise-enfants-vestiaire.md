# Reprise des enfants du Vestiaire dans le module Famille (VDE-03)

**Statut :** proposition, à valider par Eric (rédigée en pilotage automatique le 12/12/2026) · **Tâche :** VDE-03 · **Décision liée :** ADR 0056, ADR 0057 (proposée)

Le Vestiaire des enfants tient encore ses propres enfants (`vestiaire_enfants_enfants`) et leurs liens avec les foyers (`vestiaire_enfants_enfants_foyers`). Depuis FAM-01, le module Famille tient la liste commune des enfants, lue par le contrat du noyau `EnfantsInterface`. VDE-03 reprend les enfants du Vestiaire dans Famille **sans perte de données**, puis fait lire au Vestiaire les enfants par le contrat, comme le Coffre à jouets.

Ce document décrit ce qui change, ce qui reste, comment les données passent d'un module à l'autre, et les questions qu'Eric doit trancher avant d'écrire le code.

---

## 1. Constat (code au 12/12/2026)

| Élément du Vestiaire | Rôle actuel | Après VDE-03 |
|---|---|---|
| `vestiaire_enfants_enfants` (prénom 50, date de naissance, actif, corbeille, version, is_demo) | liste des enfants du module | **repris dans `famille_enfants`**, puis gardé en lecture seule (rétention, §4) |
| `vestiaire_enfants_enfants_foyers` (enfant ↔ compte foyer) | qui gère quel enfant | **repris dans `famille_rattachements`** (même compte) |
| `vestiaire_enfants_foyers` (compte, couleur, actif) | propriétaires et lieux des vêtements, prêts, demandes | **reste dans le Vestiaire** : un foyer n'est pas un enfant. Il sert de propriétaire, de lieu, de prêteur, d'emprunteur et de demandeur (une quinzaine de clés étrangères) |
| `vestiaire_enfants_vetements.enfant_id` FK → `vestiaire_enfants_enfants` | à qui est le vêtement | **identifiant d'un enfant de Famille, sans clé étrangère** (ADR 0056), revérifié par le contrat avant chaque écriture |
| Écrans `/vestiaire-enfants/enfants` (phase 56), permission `vestiaire_enfants.enfants` | gérer les enfants de son foyer | **retirés** : un lien mène à l'espace Famille. La permission est retirée du module (ou gardée sans effet une version, voir Q5) |
| `CorbeilleEnfants` du Vestiaire | corbeille des enfants sans vêtement | **retirée** ; le Vestiaire déclare à la place, par `LiensEnfantsInterface`, les vêtements d'un enfant (fiche de l'enfant) et l'utilisation qui empêche de le supprimer |

Douze fichiers PHP du Vestiaire lisent `enfant_id` ou les tables des enfants (dépôts des enfants, des vêtements, des prêts, des demandes, contrôleurs, démonstration, gabarits).

## 2. Comment passer les données d'un module à l'autre

Un module n'écrit jamais dans les tables d'un autre (CLAUDE.md §3, ADR 0048), et `EnfantsInterface` est en lecture seule. Il faut donc un chemin d'écriture. Trois options, détaillées dans l'ADR 0057 :

1. **Contrat d'import du noyau** (recommandé) : une interface du noyau `ImportEnfantsInterface` (méthode unique : créer un enfant avec ses rattachements et rendre son identifiant ; implémentation neutre qui refuse), que Famille remplace dans `services()`. Le Vestiaire l'appelle depuis une **commande de reprise** idempotente. Aucune dépendance entre modules (ADR 0048, cas 1), même schéma que `EncaissementsInterface`.
2. **Dépendance déclarée** du Vestiaire envers Famille (`dependances`) et appel à `Famille\Service\GestionEnfants`. Plus simple, mais l'ADR 0056 dit qu'aucun module ne dépend de Famille, et le Vestiaire ne pourrait plus fonctionner sans lui.
3. **Commande du noyau** qui lit les deux tables. Interdit (le noyau ne connaît aucun module par son nom).

## 3. Déroulé proposé (option 1)

### 3.1. Préalables
- Famille actif et migré. Si Famille est désactivé, le Vestiaire **continue sur ses propres enfants** et affiche dans « À faire » (gestionnaires) : « Activez le module Famille pour reprendre les enfants du Vestiaire » (voir Q2).
- Sauvegarde : la commande refuse de démarrer tant que l'administrateur n'a pas coché « J'ai une sauvegarde récente » (écran) ou passé `--sauvegarde-faite` (console).

### 3.2. Reprise (une transaction par enfant, idempotente)
Pour chaque enfant du Vestiaire non encore repris (`famille_enfant_id IS NULL`) :
1. **Correspondance** avec un enfant de Famille déjà existant (créé pour le Coffre à jouets, par exemple) : même prénom (sans tenir compte de la casse ni des accents) **et** même date de naissance (ou toutes deux vides) **et** au moins un compte en commun. Sinon, création (voir Q3).
2. **Création** par le contrat : prénom (50 → 60 caractères, sans perte), date de naissance, couleur proposée par la palette (le Vestiaire n'en a pas pour ses enfants ; voir Q4), actif / archivé recopié, `is_demo` recopié, rattachements = comptes des foyers liés.
3. Un enfant **dans la corbeille** du Vestiaire est repris dans la corbeille de Famille (date conservée).
4. `vestiaire_enfants_enfants.famille_enfant_id` reçoit l'identifiant ; une ligne de journal `vestiaire_enfants.enfant` / `reprise` (`E-{ancien}` → `E-{nouveau}`), sans prénom.

### 3.3. Bascule des vêtements (migration `vestiaire_enfants/0003`)
Une fois tous les enfants repris (la migration vérifie qu'il n'en reste aucun, sinon elle s'arrête avec un message clair) :
- nouvelle colonne `vetements.enfant_ref` (identifiant Famille, sans clé étrangère), remplie depuis `famille_enfant_id` ;
- la clé étrangère `fk_vestiaire_enfants_vetements_enfant` est retirée ; `enfant_id` est **renommé** `enfant_vestiaire_id` et gardé (rétention, §4) ;
- les dépôts du Vestiaire lisent `enfant_ref` et passent par `EnfantsInterface` (prénom, couleur, âge, visibilité).

La reprise des données n'est **pas** dans un fichier SQL de migration : il faut le contrat de Famille et le journal du noyau. Elle est faite par la commande (§3.2) ; la migration 0003 ne fait que la bascule de schéma, et vérifie avant.

### 3.4. Visibilité
Aujourd'hui, un parent voit les enfants de **son foyer**. Après la reprise, il voit les enfants auxquels son compte est **rattaché** dans Famille (règle du contrat). Comme les rattachements sont créés depuis les foyers liés, le résultat est le même au moment de la bascule ; il peut diverger ensuite, si un parent rattache un nouveau compte dans Famille. Les foyers continuent de régler propriété, lieux, prêts et demandes.

### 3.5. Démonstration
Le jeu de démonstration du Vestiaire crée aujourd'hui ses enfants. Après VDE-03, il prend ceux de la démonstration de Famille (comme le Coffre à jouets), et l'ordre de chargement place Famille avant le Vestiaire (déjà le cas pour le Coffre à jouets, FAM-01).

## 4. Rétention et retour arrière

- `vestiaire_enfants_enfants` et `vestiaire_enfants_enfants_foyers` **ne sont pas supprimées** : gardées en lecture seule, avec `famille_enfant_id`, pendant au moins deux versions du module. Leur suppression sera une migration à part, documentée, sur décision d'Eric.
- `vetements.enfant_vestiaire_id` reste rempli : un retour arrière (migration `0003` inverse, documentée dans `DATABASE.md`) peut remettre la clé étrangère tant que les deux tables sont là.
- Une photo d'enfant n'existe pas dans le Vestiaire : rien à déplacer.
- `PRIVACY.md` : la section du Vestiaire renvoie à « Famille » pour les données des enfants ; l'anonymisation d'un compte retire ses rattachements dans Famille (déjà en place) et ses liens de foyer dans le Vestiaire (inchangé).

## 5. Tests prévus

- Reprise sur un jeu connu : 3 enfants (un archivé, un dans la corbeille, un sans date de naissance), 2 foyers, 1 enfant déjà présent dans Famille → 2 créations, 1 correspondance, rattachements exacts, journal sans prénom.
- Idempotence : relancer la commande ne crée rien.
- Migration 0003 refusée tant qu'un enfant n'est pas repris ; après elle, chaque vêtement pointe le bon enfant de Famille.
- Visibilité : un parent voit les mêmes vêtements avant et après ; un compte non rattaché, aucun.
- Famille désactivé : le Vestiaire fonctionne comme avant et signale la reprise à faire.
- Démonstration : chargement et suppression sans toucher une donnée réelle.

## 6. Questions pour Eric

| # | Question | Proposition |
|---|---|---|
| Q1 | Chemin d'écriture vers Famille | Option 1, contrat d'import du noyau (ADR 0057) |
| Q2 | Le Vestiaire exige-t-il Famille après VDE-03 ? | Non : sans Famille, il garde ses enfants et signale la reprise à faire ; il ne bascule qu'avec Famille actif |
| Q3 | Enfant déjà présent dans Famille (même prénom et date, un compte commun) | Rapprocher automatiquement, et lister les rapprochements dans le rapport de la commande |
| Q4 | Couleur des enfants repris | Première couleur libre de la palette, modifiable ensuite dans Famille |
| Q5 | Permission `vestiaire_enfants.enfants` | La retirer en 1.2.0 ; les écrans des enfants du Vestiaire redirigent vers Famille |
| Q6 | Qui lance la reprise | Un administrateur, depuis un écran Administration → Vestiaire des enfants (aperçu, puis « Reprendre »), et la commande `bin/console vestiaire:reprendre-enfants` pour l'hébergement avec shell |
| Q7 | Suppression des anciennes tables | Pas avant deux versions du module, sur décision d'Eric, par une migration de rétention à part |

## 7. Découpage proposé

1. **CORE-xx** — contrat `ImportEnfantsInterface` et implémentation dans Famille (évolution du noyau et de Famille).
2. **VDE-03** — commande et écran de reprise, migration 0003, lecture par le contrat, retrait des écrans d'enfants, démonstration, aide, `PRIVACY.md`.

VDE-03 dépendrait alors de la nouvelle tâche du noyau.
