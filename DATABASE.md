# DATABASE.md — Modèle de données

**Projet :** Blobora (noyau + module Stock) · **Version :** 1.1 — 15 novembre 2026 · **Moteur :** MySQL ≥ 8.0 / MariaDB ≥ 10.6, InnoDB, `utf8mb4_unicode_ci`

> Conventions : noms de tables au pluriel en français sans accent, `snake_case` ; clé primaire `id BIGINT UNSIGNED AUTO_INCREMENT` ; horodatages `DATETIME` en UTC (`cree_le`, `modifie_le`) ; suppression logique `supprime_le DATETIME NULL` ; `version INT UNSIGNED NOT NULL DEFAULT 1` sur toute table éditable par formulaire ; `is_demo TINYINT(1) NOT NULL DEFAULT 0` sur toute table métier ; `organisation_id` réservé (défaut 1) pour le multi-associations futur, non détaillé ci-dessous.
> Chaque modification de ce document s'accompagne d'une migration dans `migrations/core/` ou `src/Modules/<Nom>/migrations/`.

## 0. Appartenance des tables : noyau et modules

Les tables du **noyau** ne sont pas préfixées ; celles d'un **module** portent le préfixe du module. Dans la suite du document, le préfixe `stock_` est **omis** des titres pour la lisibilité : lire `objets` comme `stock_objets`.

| Noyau (sans préfixe) | Module Stock (préfixe `stock_`) |
|---|---|
| `utilisateurs`, `jetons_reinitialisation`, `tentatives_connexion`, `jetons_api`, `vues_enregistrees`, `applications_connectees`, `applications_comptes`, `oidc_codes`, `oidc_jetons`, `oidc_cles`, `groupes`, `groupes_membres`, `evenements_sortants`, `courriels_sortants` | `familles`, `categories`, `lieux` |
| `tiers`, `tiers_qualites` | `objets`, `articles`, `articles_quantites` |
| `listes`, `listes_valeurs`, `champs_definitions` | `prets`, `prets_lignes` |
| `fichiers`, `photos`, `fichiers_orphelins` | `interventions`, `interventions_articles` |
| `journal`, `parametres`, `migrations`, `taches_executions`, `modules`, `modules_auteurs_confiance` | `mouvements_objets`, `mouvements_articles` |
| | `regroupements`, `regroupements_objets` |

Règles : une table de module peut référencer une table du noyau par clé étrangère (`stock_objets.proprietaire_id → tiers.id`) ; une table du noyau **ne référence jamais** une table de module : les liens inverses sont polymorphes (`photos.entite_type = 'stock.objet'`, `journal.entite_type = 'stock.objet'`, `champs_definitions.cible = 'stock.objet'`). Les listes de valeurs d'un module ont un code préfixé (`stock.etat`, `stock.type_intervention`). Un module désactivé laisse ses tables en place ; la désinstallation d'un module (explicite, administrateur, sauvegarde recommandée) est la seule opération qui les supprime.

---

## 1. Vue d'ensemble des relations

```
 utilisateurs ──< journal >── (toute entité, polymorphe)
      │
      └─? tiers ──< objets (proprietaire_id, provenance_id)
                ──< prets ──< prets_lignes >── objets
                ──< interventions (demandeur_id)
                ──< mouvements_objets (tiers_id : acquéreur, donataire…)
                ──< mouvements_articles (tiers_id : fournisseur, donateur…)

 familles ──< categories ──< objets ──< photos (polymorphe fichiers)
                                │   ──< interventions ──< interventions_articles >── articles
                                │   ──< mouvements_objets
                                │   ──< regroupements_objets >── regroupements
                                └──> lieux  ⟵ articles ──< mouvements_articles
                                     lieux  ⟵ articles_quantites (quantité par lieu)

 champs_definitions ─(code)→ objets.champs_perso / articles.champs_perso (JSON)
 listes ──< listes_valeurs  (états, destinations, types d'intervention, modes d'entrée, types de sortie, qualités, priorités)
```

---

## 2. Référentiels

### `familles`
| Colonne | Type | Notes |
|---|---|---|
| id | PK | |
| code | VARCHAR(20) UNIQUE | `velo`, `accessoire` ; extensible |
| libelle | VARCHAR(100) | |
| prefixe_code | VARCHAR(10) UNIQUE | `VELO`, `ACC` |
| prochain_numero | INT UNSIGNED | compteur séquentiel, incrémenté sous verrou |
| pretable | TINYINT(1) | |
| ordre, actif, version, is_demo, cree_le, modifie_le | | `prefixe_code` modifiable tant que `prochain_numero = 1` ; jamais supprimée |

### `categories`
| Colonne | Type | Notes |
|---|---|---|
| id | PK | |
| famille_id | FK familles | |
| code | VARCHAR(50) | unique par famille |
| libelle | VARCHAR(100) | |
| ordre, actif, version, is_demo, cree_le, modifie_le | | supprimable si aucun objet |

### `listes` / `listes_valeurs`
Référentiel générique pour les listes administrables.

`listes` : id, code UNIQUE préfixé par le composant propriétaire (`core.qualite_tiers` ; `stock.etat`, `stock.destination`, `stock.type_intervention`, `stock.mode_entree`, `stock.type_sortie`, `stock.priorite`, `stock.type_lieu`, `stock.categorie_article`, `stock.unite`), libelle, composant VARCHAR(30), systeme TINYINT(1) (non supprimable).

`listes_valeurs` : id, liste_id FK, code VARCHAR(50) (unique par liste), libelle, couleur VARCHAR(7) NULL, ordre, actif, systeme TINYINT(1) (ex. `etat.hors_service` requis par la logique), fusionne_dans_id FK NULL (fusion journalisée), is_demo.

*Créées par `core/0005_listes` (phase 5), qui livre aussi `core.qualite_tiers` ; les listes `stock.*` et leurs valeurs sont livrées par `stock/0002_valeurs_par_defaut`.*

Colonnes effectives : `listes` (id, code UNIQUE, libelle, aide NULL, composant, systeme, ordre, cree_le) ; `listes_valeurs` (id, liste_id, code, libelle, couleur CHAR(7) NULL `#rrggbb`, ordre, actif, systeme, **fournie_par_module** TINYINT(1) DEFAULT 0, fusionne_dans_id NULL, **version**, is_demo, cree_le, modifie_le), UNIQUE (liste_id, code).

`fournie_par_module` (`core/0025`, CORE-62, ADR 0055) : qualité des tiers apportée par un module (`qualites_tiers` de son `module.json`). Elle n'est proposée que si un module actif la déclare ; elle reste sur les fiches qui la portent et compte pour la durée de conservation. Le noyau garde partenaire et fournisseur ; `core/0025` marque adhérent, bénévole, donateur, emprunteur et acquéreur, créés par `core/0005`. Le noyau crée les qualités déclarées manquantes, sans jamais modifier une valeur existante.

Règles (`GestionListes`, ADR 0017) : une valeur `systeme` se renomme mais ne se désactive, ne se supprime ni ne se fusionne ; une valeur `fournie_par_module` ne se supprime pas (le module la recréerait) ; une valeur utilisée (compté par les modules via `ReferencesListesInterface`) ou cible d'une fusion ne se supprime pas ; la fusion remplace les références dans la même transaction, désactive la valeur et renseigne `fusionne_dans_id` ; une valeur fusionnée ne se réactive pas.

Valeurs système livrées : `stock.etat/a_verifier` (état par défaut de l'ajout rapide, `stock/0013`), `stock.etat/hors_service`, `stock.destination/indeterminee`, `stock.mode_entree/confie`, `stock.type_sortie/vendu`, `stock.type_sortie/rendu_proprietaire`, `stock.unite/piece` (utilisées par la logique des phases 6 à 12).

### `lieux`
| Colonne | Type | Notes |
|---|---|---|
| id | PK | |
| nom | VARCHAR(100) UNIQUE | |
| type_id | FK listes_valeurs (`stock.type_lieu`) | |
| adresse | TEXT NULL | |
| tiers_id | FK tiers NULL | pour « chez un bénévole / partenaire » (clé étrangère ajoutée par `stock/0004`) |
| commentaire | TEXT NULL | |
| actif, ordre, version, is_demo, cree_le, modifie_le | | supprimable si aucun objet ni article ; `adresse` non journalisée (donnée personnelle possible) |

---

## 3. Tiers

### `tiers`
| Colonne | Type | Notes |
|---|---|---|
| id | PK | |
| type | ENUM('personne','organisation') | |
| nom | VARCHAR(150) | raison sociale pour une organisation |
| prenom | VARCHAR(100) NULL | |
| email | VARCHAR(255) NULL | index |
| telephone | VARCHAR(30) NULL | |
| adresse | TEXT NULL | |
| identifiant_externe | VARCHAR(100) NULL | futur lien adhésions / Paheko |
| utilisateur_id | FK utilisateurs NULL UNIQUE | compte lié |
| notes | TEXT NULL | |
| consentement_le | DATETIME NULL | information RGPD donnée |
| derniere_interaction_le | DATETIME NULL | recalculé par les services (prêt, don, vente…) |
| anonymise_le | DATETIME NULL | si non NULL : nom = « Tiers anonymisé #id », autres champs NULL |
| version, is_demo, supprime_le, cree_par, cree_le, modifie_le | | `cree_par` FK utilisateurs |

Contrainte `CHECK` : `prenom` est NULL pour une organisation. Index sur `(nom, prenom)` et `email` pour la recherche et la détection de doublons.

*Créées par `core/0006_tiers` (phase 8). `stock/0004_liens_tiers` ajoute les clés étrangères `stock_lieux.tiers_id`, `stock_objets.provenance_id`, `stock_objets.proprietaire_id` et `stock_mouvements_objets.tiers_id` vers `tiers`.* La fusion d'une qualité dans une autre (`listes`) remplace les lignes de `tiers_qualites` sans créer de doublon de clé.

### `tiers_qualites`
tiers_id FK, qualite_id FK listes_valeurs (`qualite_tiers`), depuis_le DATE NULL — PK (tiers_id, qualite_id).

---

## 4. Objets (suivi unitaire)

### `objets`
| Colonne | Type | Notes |
|---|---|---|
| id | PK | |
| code | VARCHAR(20) UNIQUE | `VELO-000123` |
| famille_id | FK familles | |
| categorie_id | FK categories | |
| designation | VARCHAR(200) | |
| marque, modele, couleur | VARCHAR(100) NULL | |
| numero_serie | VARCHAR(100) NULL | index |
| numero_marquage | VARCHAR(50) NULL | Bicycode / FNUCI ; index |
| taille | VARCHAR(30) NULL | |
| etat_id | FK listes_valeurs (`etat`) | état physique |
| destination_id | FK listes_valeurs (`destination`) | |
| detention | ENUM('association','confie') | |
| proprietaire_id | FK tiers NULL | **obligatoire si detention = confie** (contrainte applicative + CHECK `ck_stock_objets_proprietaire`) |
| confie_etape | ENUM('depose','en_cours','a_recuperer','rendu') NULL | étape du cycle confié ; non NULL **si et seulement si** detention = confie (CHECK) ; avance par actions manuelles jusqu'à la phase 11 |
| don_propose_le, don_propose_par | DATETIME NULL, FK utilisateurs NULL | don proposé par un bénévole, en attente d'un gestionnaire (objet confié seulement, CHECK) |
| lieu_id | FK lieux | lieu actuel |
| date_entree | DATE | |
| mode_entree_id | FK listes_valeurs (`mode_entree`) | |
| provenance_id | FK tiers NULL | |
| prix_vente_envisage | DECIMAL(8,2) NULL | |
| commentaire | MEDIUMTEXT NULL | |
| a_completer | TINYINT(1) DEFAULT 0, index | fiche ajoutée rapidement avec des valeurs par défaut (état « À vérifier », catégorie « Autre », désignation « à décrire ») ; remis à 0 à la première correction si l'état n'est plus « À vérifier » (`stock/0013`, ADR 0027) |
| champs_perso | JSON NULL | `{"code_champ": valeur}` |
| recherche_texte | TEXT | concaténation (code, désignation, marque, modèle, couleur, n° de série et de marquage, taille, commentaire) recalculée à chaque enregistrement ; recherche par `LIKE` sur chaque mot (insensible à la casse et aux accents par la collation `utf8mb4_unicode_ci`, codes partiels compris) — un index FULLTEXT ne trouve pas les fragments de code |
| disponibilite_cache | ENUM('disponible','reserve','prete','en_intervention','confie_depose','confie_en_cours','confie_a_recuperer','sorti','corbeille') | cache, voir §9 |
| sortie_id | FK mouvements_objets NULL | mouvement de sortie définitive tant que l'objet est sorti (objet de l'association seulement, CHECK) ; remis à NULL par l'annulation de la sortie |
| version, is_demo, supprime_le, cree_par, cree_le, modifie_le | | |

Index : (famille_id, categorie_id), lieu_id, etat_id, destination_id, mode_entree_id, disponibilite_cache, date_entree, numero_serie, numero_marquage, proprietaire_id.

*Créée par `stock/0003_objets` (phase 6), avec `mouvements_objets` ; `stock/0005_objets_confies` (phase 9) ajoute `confie_etape`, `don_propose_le`, `don_propose_par` et les CHECK de détention.* Un dépôt (création ou nouveau dépôt) écrit un mouvement `depot_confie` (tiers = propriétaire) ; la restitution un mouvement `retour_proprietaire` (tiers = propriétaire, `type_sortie_id` = `stock.type_sortie/rendu_proprietaire`, lieu quitté en `lieu_avant_id`). Le don accepté passe `detention` à `association`, copie le propriétaire dans `provenance_id`, met le mode d'entrée « Don » et la date d'entrée au jour du don. La photo principale est `photos.principale` (noyau, via `PhotoService`) : pas de colonne `photo_principale_id`. `proprietaire_id` et `provenance_id` ont leur clé étrangère vers `tiers` depuis `stock/0004` (phase 8) ; la provenance est saisie depuis la phase 8, le propriétaire en phase 9 ; jusque-là, le mode d'entrée « Confié » n'est pas proposé (décision du 20/11/2026). Le code est attribué par `FamilleDepot::reserverNumero()` (`SELECT … FOR UPDATE` sur la famille) dans la transaction de création : un échec ne consomme pas de numéro.

Champs *filtrables* : colonne virtuelle indexée `cp_<code>` (et index `ix_stock_objets_cp_<code>`) calculée depuis `champs_perso`, créée par la cible `stock.objet` quand le champ devient filtrable, retirée quand il ne l'est plus (voir `ARCHITECTURE.md §7`, ADR 0018). Migration `stock/0010` : colonnes des champs fournis filtrables (taille de roues, nombre de vitesses, motorisation, état de la batterie, chargeur fourni).

---

## 5. Articles (suivi en quantité)

### `articles` (table `stock_articles`)
| Colonne | Type | Notes |
|---|---|---|
| id | PK | |
| code | VARCHAR(20) UNIQUE | `ART-000012` |
| designation | VARCHAR(200) | |
| categorie_id | FK listes_valeurs (`categorie_article`) | |
| marque, reference | VARCHAR(100) NULL | |
| unite_id | FK listes_valeurs (`unite`) | pièce, m, L… |
| etat | ENUM('neuf','recuperation') | |
| seuil_alerte | DECIMAL(10,2) NULL | |
| prix_unitaire | DECIMAL(8,2) NULL | indicatif |
| commentaire | TEXT NULL | |
| a_completer | TINYINT(1) DEFAULT 0, index | pièce ajoutée rapidement (catégorie « Autre » ou désignation « Pièce à décrire ») ; remis à 0 à la première correction (`stock/0013`, ADR 0027) |
| champs_perso | JSON NULL | |
| recherche_texte | TEXT | recherche par LIKE (comme les objets) |
| version, is_demo, supprime_le, cree_le, modifie_le | | |

`code` est posé juste après l'insertion (`ART-` + identifiant sur 6 chiffres). `champs_perso` (migration `stock/0010`) : valeurs des champs personnalisés de la cible `stock.article`, colonnes virtuelles `cp_<code>` pour les champs filtrables comme pour les objets. Les photos d'article viendront plus tard. `cree_par` FK utilisateurs. CHECK : seuil et prix ≥ 0.

### `articles_quantites` (table `stock_articles_quantites`)
Quantité par article et par lieu, **dérivée** des mouvements (recalculable) mais stockée pour la lecture.

article_id FK, lieu_id FK, quantite DECIMAL(10,2) NOT NULL DEFAULT 0, modifie_le — PK (article_id, lieu_id). **CHECK `quantite >= 0`**.

La quantité totale d'un article = somme sur ses lieux. Chaque mouvement verrouille la ligne (`SELECT … FOR UPDATE`, créée à zéro si besoin), vérifie que le résultat reste ≥ 0, puis la modifie par `UPDATE` dans la transaction du mouvement et de son journal. `bin/console stock:recalculer-quantites [--corriger]` recalcule chaque quantité depuis les mouvements (transfert : − au lieu d'origine, + à la destination) et signale ou corrige les écarts (journalisés).

*Créées par `stock/0008_articles` (phase 12), avec `stock_mouvements_articles` et `stock_interventions_articles`. Les quantités sont calculées en centièmes entiers côté PHP (pas de flottant, pas d'extension bcmath).*

---

## 6. Prêts

### `prets` (table `stock_prets`)
| Colonne | Type | Notes |
|---|---|---|
| id | PK | code lisible « P-12 » (journal, écrans) |
| tiers_id | FK tiers | emprunteur |
| statut | ENUM('reserve','en_cours','clos','annule') | |
| date_debut | DATE | future → réservation ; une remise anticipée la ramène au jour de la remise |
| date_retour_prevue | DATE | CHECK ≥ date_debut ; modifiée par la prolongation (journalisée) |
| remis_le | DATETIME NULL | remise à l'emprunteur (création d'un prêt immédiat, ou action « Remettre » d'une réservation) |
| date_cloture | DATETIME NULL | toutes lignes revenues ou annulation |
| caution_montant | DECIMAL(8,2) NULL | CHECK ≥ 0 |
| caution_mode_id | FK listes_valeurs (`stock.mode_caution`) NULL | obligatoire si un montant est saisi (décision du 20/11/2026 : liste administrable) |
| caution_rendue_le | DATE NULL | |
| regroupement_id | BIGINT NULL | si l'ensemble a été prêté d'un bloc ; clé étrangère ajoutée avec les regroupements (phase 14) |
| commentaire | TEXT NULL | |
| cree_par | FK utilisateurs | |
| version, is_demo, cree_le, modifie_le | | |

### `prets_lignes` (table `stock_prets_lignes`)
| Colonne | Type | Notes |
|---|---|---|
| id | PK | |
| pret_id | FK prets | UNIQUE(pret_id, objet_id) |
| objet_id | FK objets | |
| etat_depart_id | FK listes_valeurs (`etat`) NULL | noté au départ (création d'un prêt immédiat, ou remise d'une réservation) |
| date_retour_effective | DATE NULL | |
| etat_retour_id | FK listes_valeurs NULL | |
| commentaire_retour | TEXT NULL | |
| intervention_creee_id | BIGINT NULL | si retour dégradé ; clé étrangère ajoutée avec les interventions (phase 11) |
| objet_actif_id | BIGINT UNSIGNED NULL, **UNIQUE** | = `objet_id` tant que la ligne est active, NULL sinon (voir règle) |

**Règle d'exclusivité** : au plus une ligne active par objet. Une ligne est *active* si son prêt est `reserve` ou `en_cours` et que `date_retour_effective IS NULL`. Le service `Pret` positionne `objet_actif_id` à `objet_id` à la création et le remet à NULL au retour ou à l'annulation ; la contrainte `UNIQUE(objet_actif_id)` fait garantir l'exclusivité par la base elle-même, y compris en cas de saisies concurrentes. Un CHECK impose `objet_actif_id IS NULL OR objet_actif_id = objet_id`. Le service vérifie d'abord la disponibilité sous `SELECT … FOR UPDATE` sur les objets ; l'index unique reste le dernier rempart (un conflit 23000 devient un refus propre, rien n'est écrit).

*Créées par `stock/0006_prets` (phase 10), avec la liste `stock.mode_caution` (Chèque, Espèces, Virement, Pièce d'identité). Au retour, l'état de l'objet prend l'état constaté ; un état de rang plus élevé qu'au départ (ordre de la liste `stock.etat`) est une dégradation, signalée à l'écran et au journal.*

---

## 7. Interventions

### `interventions` (table `stock_interventions`)
| Colonne | Type | Notes |
|---|---|---|
| id | PK | |
| objet_id | FK objets | |
| type_id | FK listes_valeurs (`type_intervention`) | |
| description | TEXT | |
| priorite_id | FK listes_valeurs (`priorite`) | |
| statut | ENUM('a_faire','en_cours','terminee','annulee') | |
| bloquante | TINYINT(1) | objet indisponible pendant l'intervention |
| demandeur_id | FK tiers NULL | propriétaire pour un objet confié |
| intervenant_id | FK utilisateurs NULL | |
| date_prevue | DATE NULL | |
| date_realisation | DATETIME NULL | |
| temps_passe_min | INT UNSIGNED NULL | |
| commentaire_cloture | TEXT NULL | |
| etat_apres_id | FK listes_valeurs NULL | état physique proposé à la clôture |
| cree_par | FK utilisateurs | |
| version, is_demo, cree_le, modifie_le | | |

Index : (objet_id, statut), (statut, priorite_id, date_prevue), (demandeur_id). CHECK : une intervention terminée a une `date_realisation`. Code lisible « I-12 ».

*Créée par `stock/0007_interventions` (phase 11), qui ajoute aussi la clé étrangère `stock_prets_lignes.intervention_creee_id` → `stock_interventions`.* `demandeur_id` est le propriétaire d'un objet confié (rempli automatiquement). À la clôture, `etat_apres_id` est appliqué à l'objet s'il diffère de son état. Les pièces consommées (`interventions_articles`) arrivent avec les articles (phase 12).

### `interventions_articles` (table `stock_interventions_articles`)
Pièces consommées. id, intervention_id FK, article_id FK, lieu_id FK, quantite DECIMAL(10,2) (CHECK > 0), mouvement_id FK mouvements_articles (le mouvement de consommation créé), retire_le DATETIME NULL et mouvement_retrait_id FK NULL (pièce saisie par erreur et retirée : un mouvement de consommation positif remonte le stock ; la ligne reste, marquée retirée).

---

## 8. Mouvements

### `mouvements_objets`
| Colonne | Type | Notes |
|---|---|---|
| id | PK | |
| objet_id | FK objets | |
| type | ENUM('entree','changement_lieu','sortie','retour_proprietaire','depot_confie','annulation_sortie') | |
| date_effet | DATE NULL | date de la sortie, saisie (peut précéder l'enregistrement) ; obligatoire pour une sortie (CHECK) |
| date | DATETIME | |
| lieu_avant_id, lieu_apres_id | FK lieux NULL | |
| type_sortie_id | FK listes_valeurs (`type_sortie`) NULL | vendu, donné, détruit, perdu, transféré ; obligatoire pour une sortie (CHECK) |
| tiers_id | FK tiers NULL | acquéreur, donataire, structure destinataire, propriétaire |
| prix | DECIMAL(8,2) NULL | vente |
| commentaire | TEXT NULL | |
| cree_par | FK utilisateurs | |
| is_demo, cree_le | | |

*`stock/0009_sorties` (phase 13) ajoute `date_effet`, le type `annulation_sortie`, la clé étrangère `stock_objets.sortie_id` et les CHECK de sortie. Le prix réel d'une vente est dans `prix` (le prix envisagé reste sur l'objet, les deux sont conservés). La disponibilité d'un objet dont `sortie_id` est renseigné est `sorti` ; `bin/console stock:verifier-disponibilites [--corriger]` recalcule toutes les disponibilités et signale les écarts avec le cache.*

### `mouvements_articles` (table `stock_mouvements_articles`)
| Colonne | Type | Notes |
|---|---|---|
| id | PK | |
| article_id | FK articles | |
| type | ENUM('entree','consommation','sortie','ajustement','transfert') | |
| date | DATETIME | |
| lieu_id | FK lieux | lieu concerné (origine pour un transfert) |
| lieu_destination_id | FK lieux NULL | transfert |
| quantite | DECIMAL(10,2) | signée, effet sur `lieu_id` : > 0 pour une entrée, < 0 pour une sortie, négative pour une consommation (positive pour un retrait), écart pour un ajustement ; transfert : quantité déplacée, > 0 (CHECK) |
| intervention_id | FK interventions NULL | |
| tiers_id | FK tiers NULL | fournisseur, donateur, destinataire |
| objet_source_id | FK objets NULL | pièce récupérée sur un vélo démonté |
| type_sortie_id | FK listes_valeurs (`stock.type_sortie`) NULL | motif d'une sortie (vendu, donné, détruit…, sauf « rendu au propriétaire ») |
| prix_total | DECIMAL(8,2) NULL | |
| motif | TEXT NULL | obligatoire pour un ajustement (CHECK) |
| cree_par | FK utilisateurs | |
| is_demo, cree_le | | |

---

### 8.1. Inventaires (migration `stock/0012`, phase 17)

**`stock_inventaires`** : id (code lisible `INV-000001`), lieu_id FK, lieu_en_cours_id (= lieu_id tant que l'inventaire est en cours, sinon NULL ; UNIQUE : un seul inventaire en cours par lieu ; CHECK de cohérence avec le statut), statut ENUM('en_cours','clos','annule'), commentaire, ouvert_par, ouvert_le, clos_par, clos_le, version, is_demo.

**`stock_inventaires_objets`** : inventaire_id, objet_id (UNIQUE ensemble), attendu (1 : dans le lieu à l'ouverture, hors objets prêtés, sortis, à la corbeille ou rendus ; 0 : pointé ici sans être attendu), trouve_le, trouve_par, decision ENUM('perdu','deplace','ramene','laisse') NULL (notée à la clôture), lieu_destination_id (obligatoire pour `deplace`, CHECK).

**`stock_inventaires_articles`** : inventaire_id, article_id (UNIQUE ensemble), quantite_attendue (quantité du lieu à l'ouverture), quantite_comptee NULL (pas encore comptée), compte_par, compte_le.

À la clôture (gestionnaire, une transaction) : `perdu` → sortie « Perdu ou volé » (mouvement `sortie`, commentaire « Inventaire INV-… ») ; `deplace` et `ramene` → mouvement `changement_lieu` ; chaque article compté dont la quantité diffère de la quantité actuelle → mouvement `ajustement` (motif « Inventaire INV-… »).

---

## 9. Regroupements

*Créées par `stock/0011_regroupements` (phase 15).*

### `regroupements` (table `stock_regroupements`)
id, type ENUM('ensemble','lot'), code VARCHAR(20) UNIQUE (`ENS-000003`, `LOT-000007`, posé juste après l'insertion à partir de l'identifiant), nom VARCHAR(100), description TEXT NULL, statut ENUM('actif','clos'), cree_par FK utilisateurs, version, is_demo, supprime_le, cree_le, modifie_le.

### `regroupements_objets` (table `stock_regroupements_objets`)
| Colonne | Type | Notes |
|---|---|---|
| id | PK | une ligne retirée reste pour l'historique ; l'objet peut être ajouté de nouveau (nouvelle ligne) |
| regroupement_id | FK | |
| objet_id | FK stock_objets | |
| objet_present_id | BIGINT NULL | = objet_id tant que la ligne n'est pas retirée ; UNIQUE (regroupement_id, objet_present_id) : pas de doublon |
| ensemble_objet_id | BIGINT NULL UNIQUE | = objet_id tant que la ligne appartient à un **ensemble actif** : un objet n'a qu'un ensemble actif (même principe que `prets_lignes.objet_actif_id`). Remis à NULL à la clôture de l'ensemble, reposé à sa réouverture (refusée si un objet a rejoint un autre ensemble) |
| ajoute_le, ajoute_par | | |
| retire_le, retire_par | NULL | |

CHECK : ligne présente ⇔ `retire_le` NULL et `objet_present_id = objet_id` ; `ensemble_objet_id` NULL ou égal à `objet_id` sur une ligne présente.

`stock_prets.regroupement_id` (prévu dès `stock/0006`) reçoit sa clé étrangère : prêt fait par « Prêter l'ensemble ».

---

## 10. Champs personnalisés

### `champs_definitions` (noyau, migration `core/0007`)
| Colonne | Type | Notes |
|---|---|---|
| id | PK | |
| cible | VARCHAR(40) | fiche qualifiée par module, déclarée par sa `CibleChampsInterface` : `stock.objet`, `stock.article` ; un module futur déclare les siennes |
| famille_id | BIGINT NULL | NULL = toutes les fiches de la cible ; sinon famille du module (`stock_familles.id`). **Pas de clé étrangère** : le noyau ne référence pas une table de module ; la cible valide la portée (ADR 0018) |
| categorie_id | BIGINT NULL | restriction optionnelle à une catégorie (`stock_categories.id`) ; CHECK : `categorie_id` implique `famille_id` |
| code | VARCHAR(40) | unique par cible ; clé dans le JSON ; CHECK `^[a-z][a-z0-9_]*$` ; figé après la création |
| libelle | VARCHAR(100) | |
| aide | VARCHAR(255) NULL | |
| type | ENUM('texte','texte_long','nombre','montant','date','datetime','booleen','liste','multi','tiers','lieu','url') | **verrouillé** dès qu'une valeur existe |
| options | JSON NULL | `{"valeurs": [...], "min": n, "max": n, "unite": "km"}` |
| obligatoire | TINYINT(1) | exigé au prochain enregistrement d'une fiche, jamais à la consultation |
| filtrable | TINYINT(1) | liste, nombre, montant, date, oui/non (CHECK) ; déclenche la colonne virtuelle indexée `cp_<code>` de la cible |
| public | TINYINT(1) | visible en consultation publique (cible publiable seulement : objets) |
| ordre | INT | |
| actif | TINYINT(1) | désactivé : absent des formulaires, fiches et filtres ; valeurs conservées |
| systeme | TINYINT(1) | champs fixes de la fiche objet déclarés pour leur visibilité publique (désignation, marque, modèle, couleur, taille, état, prix de vente envisagé) ; non supprimables, non retypables, seul `public` se modifie |
| nb_valeurs_cache | INT UNSIGNED | nombre de fiches porteuses, recalculé par la cible à l'affichage de l'administration (la décision de suppression le recompte dans la transaction) |
| version | INT UNSIGNED | verrouillage optimiste |
| cree_le, modifie_le | | |

Valeurs JSON par type : chaîne (texte, texte long, liste, URL), liste de chaînes (sélection multiple), nombre (nombre, montant), 1/0 (oui/non), `AAAA-MM-JJ` (date), `AAAA-MM-JJ HH:MM` (date-heure), identifiant (tiers, lieu). Un champ vide n'est pas enregistré. Migration `stock/0010` : champs système et champs suggérés (§4.5 de la spécification).

---

## 11. Fichiers et photos

### `fichiers`
*Créée par `core/0004_journal_fichiers_taches` (phase 4), comme `photos`.*

id, uuid CHAR(36) UNIQUE, chemin VARCHAR(255) (relatif à `var/uploads`, `AAAA/MM/<uuid>.jpg|png`), chemin_miniature VARCHAR(255) NULL (320 px), type_mime VARCHAR(100) (`image/jpeg` ou `image/png` après ré-encodage), taille_octets INT UNSIGNED, largeur, hauteur SMALLINT NULL, sha256 CHAR(64) index, nb_references INT UNSIGNED DEFAULT 0, **public TINYINT(1)** (servi sans connexion : logo de l'association ; défaut 0 = connectés seulement), televerse_par FK utilisateurs NULL, is_demo, cree_le.

### `photos`
id, fichier_id FK fichiers, entite_type VARCHAR(40) (qualifié : `stock.objet`, `stock.article`, `stock.intervention`, `stock.regroupement`), entite_id BIGINT UNSIGNED, legende VARCHAR(255) NULL, ordre, principale TINYINT(1), is_demo, cree_le. Index (entite_type, entite_id).

### `fichiers_orphelins`
chemin VARCHAR(255) PK (relatif à `var/uploads`), fichier_uuid CHAR(36) NULL (renseigné pour une ligne `fichiers` que plus rien ne référence ; NULL pour un fichier présent sur le disque sans ligne), taille_octets BIGINT, detecte_le DATETIME, supprime_le DATETIME NULL. Migration `core/0009`. Alimentée par la maintenance quotidienne (les entrées qui ne sont plus orphelines sont retirées) ; suppression par un administrateur après 7 jours, revérifiée au moment de supprimer.

---

## 12. Utilisateurs et sécurité

### `utilisateurs`
*Créée par `core/0002_utilisateurs` (phase 2, pour l'administrateur de l'installation), qui ajoute aussi la clé étrangère `parametres.modifie_par`.*

id, identifiant VARCHAR(50) UNIQUE, email VARCHAR(255) NULL UNIQUE, nom_affiche VARCHAR(100), mot_de_passe_hash VARCHAR(255), role ENUM('lecteur','contributeur','gestionnaire','admin') (`contributeur` s'appelait `benevole` avant `core/0016`, phase 45), actif TINYINT(1), doit_changer_mdp TINYINT(1), derniere_connexion_le DATETIME NULL, anonymise_le DATETIME NULL, version, is_demo, cree_le, modifie_le.

### `sessions`
*Créée par `core/0003_sessions_connexions` (phase 3, ADR 0015).*
id, jeton_hash CHAR(64) UNIQUE (SHA-256 du jeton du cookie, jamais le jeton lui-même), utilisateur_id FK `ON DELETE CASCADE`, jeton_csrf CHAR(64), donnees JSON NULL (messages flash), cree_le, derniere_activite_le (réécrite au plus toutes les 5 minutes), revoquee_le NULL, agent VARCHAR(255) NULL.

### `jetons_reinitialisation`
*Créée par `core/0024_jetons_reinitialisation` (CORE-43, `docs/specifications/mot-de-passe-oublie.md` §7, ADR 0044).*
id, utilisateur_id FK `ON DELETE CASCADE`, nature ENUM('reinitialisation','invitation') (la seconde sert à CORE-44), jeton_hash CHAR(64) UNIQUE (SHA-256, jamais le jeton), cree_le, expire_le (1 heure ; 7 jours pour une invitation), utilise_le NULL, annule_le NULL, ip VARBINARY(16) NULL (adresse de la demande, même format que `tentatives_connexion`). Index (utilisateur_id, nature, cree_le). Invariants : un seul jeton actif par compte et par nature (en créer un annule les précédents) ; usage unique par `UPDATE … WHERE utilise_le IS NULL AND annule_le IS NULL AND expire_le > UTC_TIMESTAMP()` (une ligne attendue) ; un mot de passe provisoire attribué, une désactivation ou une anonymisation annulent les jetons du compte. « Invitation en attente » (CORE-44) : dernière ligne `invitation` ni utilisée ni annulée du compte, expirée ou non (pas de colonne dans `utilisateurs`). Purge des lignes de plus de 30 jours (tâche `core.jetons.purger`), sauf une invitation en attente, gardée pour que l'écran Comptes la signale, mais dont l'`ip` est effacée.

### `tentatives_connexion`
*Créée par `core/0003_sessions_connexions` (phase 3) ; colonne `nature` ajoutée par `core/0024` (CORE-43).*
id, identifiant VARCHAR(50) (minuscules ; vide pour une demande de lien, la saisie n'est pas conservée), ip VARBINARY(16), reussie TINYINT(1), nature ENUM('connexion','reinitialisation') DEFAULT 'connexion', le DATETIME. Index (identifiant, le), (ip, le) et (nature, ip, le). Les demandes de lien (`reinitialisation`) sont comptées à part : elles ne bloquent jamais la connexion, et les échecs de connexion ne bloquent pas les demandes de lien. Purge > 30 jours (tâche planifiée, phase 4).

### `jetons_api` *(évolution)*
id, utilisateur_id FK, libelle, jeton_hash CHAR(64), dernier_usage_le, expire_le NULL, revoque_le NULL.

### `vues_enregistrees` (migration `core/0008`)
id, utilisateur_id FK, cible VARCHAR(40) (liste qualifiée par son composant : `stock.objets`, `stock.articles`, `stock.prets`, `stock.atelier`, `core.tiers`), nom VARCHAR(80), filtres VARCHAR(2000) (chaîne de requête nettoyée : sans pagination ni paramètre vide), partagee TINYINT(1), cree_le. Une vue partagée est visible de tous ; son auteur ou un gestionnaire la retire.

### Fournisseur d'identité (migration `core/0010`, phase 24, ADR 0023)

#### `applications_connectees`
id, nom VARCHAR(100), client_id CHAR(32) UNIQUE (aléatoire, public), secret_hash VARCHAR(255) (`password_hash` du secret, affiché une seule fois), adresses_retour TEXT (JSON, comparées à l'identique), adresse_deconnexion VARCHAR(500) NULL (déconnexion back-channel, `core/0011`), role_minimal ENUM des rôles (défaut `contributeur`, `benevole` avant `core/0016`), active, version, is_demo, cree_le, modifie_le. Suspendue d'abord ; une application **suspendue** peut ensuite être supprimée définitivement (confirmation, journal `suppression` avec nom, `client_id` et nombre de comptes connectés ; codes, jetons et `applications_comptes` supprimés en cascade). `core/0023` (CORE-53, ADR 0049) : profil VARCHAR(100) NULL (code qualifié d'un profil déclaré par un module, « wiki.bookstack » ; NULL = profil par défaut), module_origine VARCHAR(50) NULL (module qui a proposé la création) — champs polymorphes, sans clé étrangère.

#### `oidc_codes` / `oidc_jetons`
identifiant CHAR(80) PK (attribué par `league/oauth2-server`), application_id FK, utilisateur_id FK (`ON DELETE CASCADE` : un compte n'est jamais supprimé, seulement anonymisé), expire_le, revoque. `oidc_codes.nonce` VARCHAR(255) NULL est rendu dans le jeton d'identité. Code : 60 s, usage unique ; jeton d'accès : 10 min. Purgés par la tâche quotidienne une fois expirés.

#### `applications_comptes` (`core/0011`)
application_id FK, utilisateur_id FK (PK commune), premiere_connexion, derniere_connexion : comptes déjà connectés à chaque application, à qui envoyer la déconnexion back-channel. Mis à jour à chaque jeton délivré.

#### `groupes` / `groupes_membres` (`core/0011`, SPECIFICATION.md §17.2)
`groupes` : id, nom VARCHAR(80) UNIQUE, description VARCHAR(255) NULL, actif (archivé = 0 : plus transmis, membres conservés), version, is_demo, cree_le, modifie_le. `groupes_membres` : groupe_id FK, utilisateur_id FK (PK commune), ajoute_le. Les groupes par rôle ne sont pas stockés : ils se déduisent du rôle. Le préfixe transmis est le paramètre `identite.prefixe_groupes`.

#### `evenements_sortants` (`core/0012`, SPECIFICATION.md §17.3, ADR 0024)
Boîte d'envoi des événements diffusés : id, evenement VARCHAR(100) (code déclaré par un module, `stock.objet.confie`), destination VARCHAR(100) (`messagerie.talk`), cible VARCHAR(255) (conversation), donnees TEXT (JSON : code, désignation, lien — **jamais de donnée personnelle**), statut ENUM(`attente`, `envoye`, `abandonne`, `retenu`) (`retenu` depuis `core/0021` : hors production, rien ne part vers Talk ou Paheko, ADR 0043), tentatives, prochain_essai, derniere_erreur VARCHAR(255) NULL (sans secret), cree_le, envoye_le NULL. Écrite dans la transaction de l'écriture métier, une ligne par cible ; réessais à intervalle croissant pendant 24 h ; purge des lignes envoyées ou abandonnées après 30 jours. Rien pour une donnée de démonstration.

#### `courriels_sortants` (`core/0020`, SPECIFICATION.md §17.4, ADR 0042)
Boîte d'envoi des courriels : id, origine VARCHAR(100) (code préfixé du composant, `vestiaire_enfants.demande.nouvelle`), destinataire VARCHAR(190), sujet VARCHAR(200) (sans retour à la ligne), corps TEXT (texte brut, **jamais de secret**), statut ENUM(`attente`, `envoye`, `abandonne`, `retenu`) (`retenu` depuis `core/0021` : hors production, sans adresse de contrôle, ADR 0043), tentatives, prochain_essai, derniere_erreur VARCHAR(255) NULL (sans secret), cree_le, envoye_le NULL. Exception au « jamais de secret » : un courriel d'origine `core.mot_de_passe.lien` (ou `core.compte.invitation`, CORE-44) contient un lien à usage unique, **effacé du corps** (« [lien retiré après envoi] ») dès qu'il est envoyé, abandonné ou retenu (CORE-43, ADR 0044). Écrite dans la transaction de l'écriture métier ; rien quand l'envoi est désactivé ni pour une donnée de démonstration ; réessais à intervalle croissant pendant 24 h ; purge des lignes envoyées ou abandonnées après 30 jours (données personnelles, PRIVACY.md). Réglages dans `parametres` : `courriel.reglages` (JSON sans mot de passe) et `courriel.smtp_secret` (mot de passe **chiffré** par le Chiffreur, masqué dans le journal).

#### `oidc_cles`
kid CHAR(16) PK, cle_publique TEXT (PEM, publiée dans le JWKS), cle_privee TEXT (PEM **chiffré** en AES-256-GCM avec une clé dérivée de `app.cle` : une sauvegarde de la base seule ne permet pas de signer), cree_le, retiree_le NULL. Une seule clé active (retiree_le NULL) ; une clé retirée reste publiée 24 h.

---

## 13. Journal

### `journal` — **ajout seul** (aucun `UPDATE`/`DELETE` par l'application ; l'utilisateur SQL de production peut se voir retirer ces droits sur cette table)
*Créée par `core/0004_journal_fichiers_taches` (phase 4). Écrite uniquement par `JournalWriter`, dans la transaction de l'opération (ADR 0016).*
| Colonne | Type | Notes |
|---|---|---|
| id | PK | |
| le | DATETIME(3) | |
| utilisateur_id | FK utilisateurs NULL | NULL pour système / cron. **Pas de copie du nom** (ADR 0016) : le nom affiché est celui du compte au moment de la lecture ; après anonymisation, « Utilisateur supprimé #n » |
| entite_type | VARCHAR(40) | noyau : `tiers`, `utilisateur`, `champ`, `parametre`, `module`, `systeme` ; Stock : `stock.objet`, `stock.article`, `stock.pret`, `stock.intervention`, `stock.regroupement`, `stock.lieu` |
| entite_id | BIGINT UNSIGNED NULL | |
| entite_code | VARCHAR(100) NULL | `VELO-000123` : lisible même après purge ; clé du paramètre pour `entite_type = parametre` |
| type_evenement | VARCHAR(50) | `creation`, `modification`, `changement_etat`, `changement_lieu`, `pret`, `retour`, `intervention_creee`, `intervention_cloturee`, `sortie`, `depot_confie`, `restitution`, `corbeille`, `restauration`, `suppression_definitive`, `connexion`, `anonymisation`, `migration`, `demo_activee`, `demo_supprimee`… |
| champ | VARCHAR(100) NULL | |
| ancienne_valeur | TEXT NULL | sérialisée lisible ; **NULL pour une donnée personnelle** (identifiant, nom, e-mail d'un compte ; nom, prénom, e-mail, téléphone, adresse, identifiant externe et notes d'un tiers) et pour `cron.jeton_hash` : le journal note le changement, pas la valeur (ADR 0016) |
| nouvelle_valeur | TEXT NULL | |
| commentaire | TEXT NULL | |
| contexte | JSON NULL | identifiants liés (pret_id, intervention_id…) ; `{"donnee_personnelle": true}` quand la valeur est masquée |
| is_demo | TINYINT(1) | |

Index : (entite_type, entite_id, le), (utilisateur_id, le), (type_evenement, le), le.

---

## 14. Système

### `parametres`
*Créée par `core/0001_parametres` (phase 1). La clé étrangère `modifie_par → utilisateurs(id)` est ajoutée par `core/0002_utilisateurs` (phase 2).*

cle VARCHAR(100) PK, valeur JSON, modifie_par FK NULL, modifie_le. Clés initiales : `portail.nom` (`association.nom` avant `core/0016`), `portail.logo`, `association.url`, `modules.actifs` (`["stock"]`), `public.actif` (false), `public.origines_cors` (liste d'origines exactes), `public.publications` (`{"stock.objets": ["pret", "vente"]}` : choix de chaque publication, phase 18), `public.texte_contact`, `public.indexation` (false), `corbeille.retention_jours` (30), `rgpd.retention_jours_par_qualite`, `session.duree` (`"illimitee"` | `"12h"` | `"7j"` | `"30j"`, défaut `"illimitee"`), `association.logo` (UUID d'un fichier public, ou absent), `fichiers.taille_max_mo` (10), `images.largeur_max` (1600), `cron.jeton_hash` (SHA-256 du jeton : le jeton lui-même n'est jamais conservé), `cron.derniere_execution`, `demo.actif`, `app.version_schema`, `environnement.dernier` (dernier environnement du portail constaté, pour journaliser un changement ; l'environnement lui-même est dans `var/config.php`, jamais en base, ADR 0043).

### `modules`
*Créée par `core/0014_modules` (phase 41, `docs/specifications/modules.md` §10, ADR 0036).*

id VARCHAR(30) PK (identifiant du module), origine ENUM('officiel','tiers'), version_installee VARCHAR(20) NULL (version du module lors de la dernière mise à jour appliquée : installation, écran Mettre à jour, `bin/console migrate`), installe_le, active_le, desactive_le DATETIME NULL, modifie_par FK NULL → `utilisateurs(id)` (dernier changement), tiers_accepte_le / tiers_accepte_par FK NULL (phase 43 : acceptation d'un module tiers), version_disponible VARCHAR(20) NULL et verifie_le (phase 44 : catalogue des versions), version (verrouillage optimiste).

- **La liste des modules actifs reste `parametres.modules.actifs`** : une seule source de vérité, et un retour à la 1.10 ne perd aucun changement. La table garde ce que la liste ne dit pas. Écart assumé avec la spécification §10.1, qui prévoyait une colonne `actif`.
- La migration reprend une ligne par module de `modules.actifs` (`JSON_TABLE`) ; sa version est notée à la fin de la mise à jour.
- Chaque activation, désactivation et changement de version produit une ligne de journal (entité `module` : `module_active`, `module_desactive`, `module_mis_a_jour` avec ancienne et nouvelle version), dans la même transaction.

### `modules_auteurs_confiance`
*Créée par `core/0015_modules_auteurs_confiance` (phase 43, ADR 0037).*

id PK, nom VARCHAR(120), cle_publique VARCHAR(64) UNIQUE (Ed25519, base64), empreinte VARCHAR(40), approuve_le, approuve_par FK NULL → `utilisateurs(id)`, retire_le NULL, retire_par FK NULL. Une clé n'est jamais supprimée : on la retire. Une clé retirée puis approuvée de nouveau reprend sa ligne. Journal : `auteur_approuve`, `auteur_retire` (entité `module`).

La même migration ajoute **`modules.tiers_accepte_version`** VARCHAR(20) NULL : version acceptée d'un module tiers. Une autre version n'est pas chargée avant une nouvelle acceptation (journal `module_tiers_accepte`).

### Noyau neutre (`core/0016_noyau_neutre`, phase 45, ADR 0039)
- `utilisateurs.role` et `applications_connectees.role_minimal` : la valeur `benevole` devient `contributeur` (ENUM élargi, mise à jour, puis resserré : aucune perte). Le journal n'est pas réécrit : d'anciennes lignes citent `benevole`, affiché avec le mot en vigueur.
- `parametres` : `association.nom` → `portail.nom`, `association.logo` → `portail.logo`.
- Nouveaux paramètres `vocabulaire.contributeur` et `vocabulaire.personne` (JSON `{singulier, pluriel, un}`), écrits par Paramètres › Vocabulaire ; absents ou `null` : vocabulaire automatique (SPECIFICATION.md §17 bis).

### `catalogue_sources` et `catalogue_versions`
*Créées par `core/0017_catalogue_versions` (phase 47, modules.md §8).* Cache recalculé chaque jour par la tâche `core.modules.versions` : non journalisé, peut être vidé sans perte.
- `catalogue_sources` : source VARCHAR(30) PK (`officiel` ou identifiant d'un module tiers), statut VARCHAR(20) (`ok`, `injoignable`, `signature`, `expire`, `rejeu`, `format`, `cle_absente`), adresse NULL (adresse qui a répondu), sequence BIGINT NULL (dernier numéro accepté : anti-rejeu), publie_le NULL, verifie_le, reussi_le NULL.
- `catalogue_versions` : composant VARCHAR(30) PK (`core` ou identifiant de module), source, version, noyau NULL (contrainte), date_version DATE NULL, nouveautes VARCHAR(500), archive NULL (jalon 9), verifie_le.
- La lecture réussie met aussi à jour `modules.version_disponible` et `modules.verifie_le`.
- *`core/0018_mises_a_jour` (phase 50)* ajoute à `catalogue_versions` : sha256 CHAR(64) NULL, taille INT UNSIGNED NULL, php VARCHAR(30) NULL (champs d'installation du catalogue 1.18, mises-a-jour.md §4.4). Une version n'est installable que si archive, sha256 et taille sont connus.

- *`core/0019_catalogue_modules_disponibles` (phase 51)* ajoute à `catalogue_versions` : officiel TINYINT(1), nom VARCHAR(100) NULL, description VARCHAR(300) NULL, dependances JSON NULL. Le catalogue officiel mémorise désormais **tous** ses composants, y compris les modules officiels pas encore installés (onglet **Disponibles**), jamais un module tiers installé (qui a son propre catalogue).

- *`core/0022_versions_retirees` (phase 64)* ajoute à `catalogue_versions` : retirees JSON NULL (`[{"version": "1.11.0", "motif": "…"}]`, champ `versions_retirees` du catalogue, `docs/specifications/catalogue-blobora.md` §6.4). Une version retirée n'est jamais proposée ; installée, elle est signalée (carte, Maintenance, « À faire »).

### `mises_a_jour`
*Créée par `core/0018_mises_a_jour` (phase 50, mises-a-jour.md §16, ADR 0040).* Historique des opérations de mise à jour, une ligne écrite à la **fin** de l'opération (réussie, échouée ou annulée). L'état d'une opération en cours vit dans `var/mises-a-jour/<uuid>/etat.json`, pas en base, puisque la base peut être restaurée pendant l'opération ; une opération terminée par la page de secours (sans le portail) est reportée ici par la tâche quotidienne `core.mises_a_jour.historique`.
- id PK, uuid CHAR(36) UNIQUE, type VARCHAR(20) (`mise_a_jour` ; `installation`, `televersement`, `retour` aux phases suivantes), statut VARCHAR(20) (`terminee`, `echouee`, `annulee`, `revenue`), plan JSON (`{"core": {"avant", "apres", "archive", "sha256", "taille"}}`), lancee_par FK `utilisateurs` NULL (ON DELETE SET NULL), lancee_le, terminee_le, sauvegarde VARCHAR(255) NULL (dossier `var/sauvegardes/<uuid>`, NULL une fois supprimée), retour_possible_jusqu_au NULL (7 jours après la fin, phase 52), erreur TEXT NULL (message compréhensible, sans secret).
- Chaque opération a une ligne de journal **par composant** (`entite_type = 'mise_a_jour'`, `entite_code` = uuid, `champ` = `version` pour le portail ou `version.<module>`, anciennes et nouvelles versions) : `mise_a_jour_terminee`, `mise_a_jour_echouee`, `mise_a_jour_annulee`. Depuis la phase 51, `plan` liste tous les composants (`{"core": {...}, "stock": {...}}`) et `type` vaut `installation` quand rien n'était installé avant.

### `migrations`
composant VARCHAR(30) (`core`, `stock`…), version VARCHAR(20), description, appliquee_le, duree_ms — PK (composant, version).

### `taches_executions`
*Créée par `core/0004_journal_fichiers_taches` (phase 4).*
id, nom VARCHAR(100) (préfixé par le composant : `core.purge_sessions`, `stock.retards`…), declencheur VARCHAR(20) (`cron` = `bin/console taches`, `web` = `/cron/{jeton}`, `connexion` = mode paresseux, `admin` = bouton), debut_le, fin_le NULL, resultat ENUM('ok','attention','erreur') NULL (NULL = en cours ou interrompue ; `attention` depuis `core/0013_taches_a_regarder`, phase 39 : la tâche a réussi mais une personne doit agir), rapport TEXT NULL (compte rendu rédigé pour un bénévole, `RapportTache`) — trace des tâches planifiées. Exclusion mutuelle par le verrou MariaDB `GET_LOCK('blobora_taches')`.

---

## 15. Règles de dérivation et d'intégrité

**Disponibilité d'un objet** (`disponibilite_cache`, recalculée par `DisponibiliteCalculator`) :

```
si supprime_le IS NOT NULL                                → corbeille
sinon si sortie_id IS NOT NULL                            → sorti
sinon si detention = 'confie' :
     si confie_etape = rendu                                → sorti (rendu au propriétaire ; un « nouveau dépôt » le fait revenir)
     sinon selon confie_etape                               → confie_depose / confie_en_cours / confie_a_recuperer
     (ouvrir une intervention passe l'étape à en_cours ; clôturer la dernière ouverte la passe à a_recuperer ; boutons manuels conservés)
sinon si ∃ prets_lignes active avec pret.statut = en_cours → prete
sinon si ∃ prets_lignes active avec pret.statut = reserve  → reserve
sinon si ∃ interventions bloquante ∧ statut ∈ (a_faire, en_cours) → en_intervention
sinon                                                      → disponible
```

**Invariants garantis par la base** : unicité du code ; une seule ligne de prêt active par objet (`UNIQUE objet_actif_id`) ; un seul ensemble actif par objet ; `proprietaire_id NOT NULL` si `detention = 'confie'` (CHECK) ; `articles_quantites.quantite >= 0` (CHECK ; un ajustement peut l'imposer).

**Invariants garantis par les services (et testés)** : un objet confié n'est ni prêtable ni vendable ; un objet sorti ou en corbeille n'accepte plus de prêt ni d'intervention ; la consommation d'un article par une intervention crée exactement un `mouvements_articles` et met à jour `articles_quantites` dans la même transaction ; tout service d'écriture produit au moins une ligne de journal dans la même transaction ; suppression d'un compte = anonymisation, jamais `DELETE` ; `fichiers.nb_references` cohérent avec `photos` (vérifié par la maintenance).

**Corbeille** (phase 16, ADR 0019) : `supprime_le` marque une fiche à la corbeille (objets, articles, regroupements ; les tiers ne passent pas par la corbeille : leur suppression est l'anonymisation). Rétention : paramètre `corbeille.retention_jours` (7, 30 par défaut, 90, 0 = illimitée), appliquée par la tâche `core.purge_corbeille`.

**Suppression définitive d'un objet** (corbeille → purge, décision du 20/11/2026 : tout supprimer) : suppression des `photos` (décrément de `fichiers.nb_references`, fichier effacé à 0), des `regroupements_objets`, des `interventions` de l'objet et de leurs `interventions_articles`, des `prets_lignes` (un prêt resté sans ligne est supprimé), des `mouvements_objets` ; les `mouvements_articles` restent (quantités inchangées) avec `intervention_id` et `objet_source_id` remis à NULL. **Article** : suppression de ses `interventions_articles`, `mouvements_articles`, `articles_quantites`. **Regroupement** : suppression de sa composition, `prets.regroupement_id` remis à NULL. Le `journal` conserve toutes les lignes avec `entite_code` et note `suppression_definitive`.

**Anonymisation d'un tiers** : `nom = 'Tiers anonymisé #id'`, `prenom/email/telephone/adresse/notes = NULL`, `identifiant_externe = NULL`, `anonymise_le = NOW()` ; toutes les clés étrangères restent ; journalisée.

---

## 16. Tables des modules futurs (réservées, non créées au MVP)

Module Dons : `dons_dons` (tiers_id, date, montant, mode, affectation), `dons_recus` (don_id, numero séquentiel par année, émis le, PDF, **immuable**). Détail dans `modules/adherents/SPECIFICATION.md` et `modules/dons/SPECIFICATION.md`.

---

## 18. Module Caisse (préfixe `caisse_`, phase 32, ADR 0029 et 0030)

Encaissements et remises sont en **ajout seul** : ni `version` ni `supprime_le`. Seules les colonnes d'annulation et de remise (et, en phase 35, d'envoi à Paheko) changent. Les montants sont en **centimes entiers**.

#### `caisse_caisses` (`caisse/0001`)
id, libelle UNIQUE, compte VARCHAR(20) NULL (espèces : 530…), par_defaut, actif, version, modifie_le. `caisse/0002` crée « Caisse atelier » (530, par défaut). La caisse par défaut reste active.

#### `caisse_natures` (`caisse/0001`)
id, code UNIQUE, libelle, compte NULL (produit), libre (proposée dans le formulaire « Encaisser » ; 0 pour la cotisation, réservée au parcours « Adhérer »), nom_obligatoire, systeme (toujours active), actif, ordre, version. `caisse/0002` : don 754, participation 706, vente 707 (nom obligatoire), cotisation 756 (non libre, nom obligatoire), autre.

#### `caisse_sequences` (`caisse/0001`)
(annee, type `ENC`|`REM`) PK, dernier. Incrémenté par `INSERT … ON DUPLICATE KEY UPDATE dernier = LAST_INSERT_ID(dernier + 1)` **dans la transaction** de la pièce : la ligne reste verrouillée jusqu'à la validation, une transaction annulée rend son numéro, donc **aucun trou**.

#### `caisse_encaissements` (`caisse/0001`)
id, numero UNIQUE (`ENC-AAAA-NNNN`, année de la date de l'encaissement), date, montant_centimes (CHECK > 0), nature_id FK, moyen ENUM(especes, cheque, virement, helloasso), cheque_numero, cheque_banque, caisse_id FK NULL (CHECK : renseignée **si et seulement si** espèces ou chèque), tiers_id FK NULL (don anonyme), commentaire, entite_type + entite_id (lien polymorphe qualifié, ex. `stock.sortie`), **lien_actif** VARCHAR UNIQUE (`entite_type:entite_id` tant que non annulé : une seule vente encaissée une fois, même en concurrence ; CHECK de cohérence), encaisse_par FK utilisateurs, cree_le, remise_id FK NULL (espèces et chèques seulement), annule_le, annule_par, motif_annulation (CHECK : motif présent si et seulement si annulé).

#### `caisse_remises` (`caisse/0001`)
id, numero UNIQUE (`REM-AAAA-NNNN`), date, caisse_id FK, reference (bordereau), especes_centimes, cheques_centimes (**gardés après annulation**, pour la contre-écriture), cree_par, cree_le, annule_le, annule_par, motif_annulation. Annuler une remise remet `remise_id` à NULL sur ses encaissements.

#### `caisse_envois` (`caisse/0003`, phase 35)
- **Colonnes** :
  - id, piece UNIQUE : référence de l'écriture, `ENC-…`, `REM-…-ESP|-CHQ`, suffixe `-ANNUL` ;
  - source_type ENUM(encaissement, remise), source_id, date_ecriture ;
  - statut ENUM(attente, envoye, erreur), tentatives, derniere_erreur (message de Paheko, sans secret) ;
  - externe_id (numéro de l'écriture dans Paheko), emis_le, envoye_le.
- **Planification** : une ligne par écriture, créée dans la transaction de l'opération, avec un événement `caisse.ecriture` (interne, destination `caisse.paheko`) dans `evenements_sortants`. L'événement ne porte que la pièce : l'écriture est **recalculée** depuis la caisse au moment de l'envoi.
- **Pas de doublon** : la référence est unique ici, et Paheko est interrogé avant toute création.
- **Paramètres** :
  - `caisse.paheko.adresse`, `caisse.paheko.identifiant` ;
  - `caisse.paheko.secret`, **chiffré** et jamais journalisé ;
  - `caisse.paheko.depuis` ;
  - `caisse.paheko.comptes_valides` (`{par, le}`) : rien n'est planifié sans cette validation.

**Solde d'une caisse** = somme des encaissements de la caisse non annulés et non remis (calculé, jamais stocké).
**Paramètres** : `caisse.comptes` (`{banque, cheque, virement, helloasso}`, défaut 512 / 5112 / 512 / vide), `caisse.seuil_remise_centimes` (défaut 30000).

---

## 19. Module Adhérents (préfixe `adherents_`, phase 33, ADR 0032)

#### `adherents_tarifs` (`adherents/0001`)
id, libelle UNIQUE, montant_centimes (0 : à saisir ; « Adhésion individuelle » créé ainsi, à régler à l'activation), actif, ordre, version, modifie_le. Un tarif utilisé se désactive, il ne se supprime pas ; le dernier tarif actif le reste.

#### `adherents_adhesions` (`adherents/0001`)
id, tiers_id FK, tarif_id FK, montant_centimes, paye_le (date de l'encaissement), debut, fin (CHECK debut ≥ paye_le, fin > debut), encaissement_numero (pièce de la caisse, sans clé étrangère vers une autre table de module), cree_par, cree_le, annule_le, motif_annulation.
- **12 mois glissants** : `fin = debut + 1 an − 1 jour` ; un 29 février finit le 28 février.
- **Renouvellement anticipé** : `debut = lendemain de MAX(fin)` si elle est ≥ paye_le, sinon paye_le.
- **Statut**, calculé et jamais stocké, à partir de `MAX(fin)` des adhésions non annulées : à jour, expire bientôt (moins de `adherents.seuil_jours` jours, 30 par défaut), expirée, jamais.
- **Annulation** : seulement par l'annulation de l'encaissement, en caisse. Les adhésions suivantes du tiers sont redatées (journal `redatee`).
- L'encaissement porte `entite_type = 'adherents.adhesion'`, `entite_id = id`.
- **Paramètre** : `adherents.seuil_jours`.

#### `adherents_annuaire` (`adherents/0002`, phase 34)
- **Colonnes** :
  - tiers_id PK FK ;
  - accord_le, accord_par ENUM(soi, gestionnaire), accord_moyen (obligatoire quand c'est un gestionnaire qui a recueilli l'accord), saisi_par ;
  - texte VARCHAR(140), nom_abrege, montrer_groupes, montrer_email, montrer_telephone ;
  - version, modifie_le.
- **Photo** : dans la table `photos` du noyau (`entite_type = 'adherents.annuaire'`, `entite_id = tiers_id`), une seule, servie par `/annuaire/{id}/photo` avec les droits de l'annuaire. Le contrôle des références de fichiers compte donc ces photos.
- **Fiche visible** : ligne présente, tiers non anonymisé, et adhésion non annulée en cours (`fin ≥ aujourd'hui`) ou compte actif lié (`tiers.utilisateur_id`).
- **Retrait** : supprime la ligne, la photo et le fichier.
- **Anonymisation** : la fiche est aussitôt exclue, puis la tâche `adherents.nettoyage_annuaire` l'efface (toutes les heures).

---

## 20. Module Vestiaire des enfants (préfixe `vestiaire_enfants_`, phase 55, `modules/vestiaire_enfants/SPECIFICATION.md`)

Toutes les tables portent `is_demo`. Les foyers et les personnes sont des **comptes du noyau** (`utilisateurs.id`, clé étrangère) ; le module ne lit jamais les tables du noyau : il passe par `UtilisateurDepot`, `PhotoService`, `JournalWriter`, `Courriels`.

#### `vestiaire_enfants_foyers` (`vestiaire_enfants/0001`)
utilisateur_id PK FK, couleur CHAR(7) (palette fixe, contraste ≥ 4,5 avec le blanc), actif, version, cree_le, modifie_le. Un foyer désactivé reste lié à ses vêtements, il quitte seulement les listes de choix.

#### `vestiaire_enfants_enfants` et `vestiaire_enfants_enfants_foyers` (`vestiaire_enfants/0001`, supprimées par `vestiaire_enfants/0004`)
Anciens enfants du Vestiaire et leur liaison aux foyers (id, famille_enfant_id ajouté par `0003`, prenom, date_naissance, actif, supprime_le, version). **N'existent plus depuis la version 1.3.0 du module (VDE-04).**
- **VDE-03 (module 1.2.0)** : les enfants sont ceux du module Famille, lus par `EnfantsInterface` et repris par `ImportEnfantsInterface` (ADR 0057, `docs/specifications/reprise-enfants-vestiaire.md`). La reprise (tâche, écran, commande, retirés en 1.3.0) a copié chaque enfant dans Famille, rempli `vetements.enfant_ref`, puis vidé les deux tables et `vetements.enfant_id` après contrôle, dans des transactions journalisées (`reprise`, `vidage`, sans prénom) ; paramètre `vestiaire_enfants.enfants_repris` = 1 (resté en base, plus lu).
- **Rétention (`vestiaire_enfants/0004`, VDE-04, module 1.3.0)** : migration PHP qui **contrôle** d'abord que les deux tables sont vides et qu'aucun vêtement n'a encore d'`enfant_id` ; sinon elle échoue sans rien supprimer, avec un message qui demande d'installer d'abord la 1.2.x et de laisser la reprise se terminer (cas d'une mise à jour directe depuis une version antérieure à la 1.2.0 ; décision d'Eric du 12/12/2026). Puis elle supprime `vetements.enfant_id` (et son index), `vestiaire_enfants_enfants_foyers` et `vestiaire_enfants_enfants` (rejouable : tests d’existence compatibles MySQL 8.0). Les lignes de journal de la reprise restent.

#### `vestiaire_enfants_valeurs` (`vestiaire_enfants/0001`)
Listes administrées : liste ENUM(categorie, taille, age, marque, couleur, etat), libelle (80), grille (catégorie : vetements, pointures, aucune ; taille : vetements, pointures), portee (la grille pour une taille, vide sinon), ordre, actif, version.
- **UNIQUE(liste, portee, libelle)** (insensible à la casse par la collation) ; vides au départ.
- Une valeur utilisée se masque (`actif = 0`), elle ne se supprime pas ; la grille d'une taille utilisée ne change plus.

#### `vestiaire_enfants_vetements` (`vestiaire_enfants/0001`)
id, code CHAR(10) UNIQUE (`[A-Za-z0-9]{10}`, lien court `/ve/v/{code}`), nom NULL, enfant_ref NULL (`vestiaire_enfants/0003` : enfant du référentiel commun, **sans clé étrangère**, ADR 0056 ; index `ix_vestiaire_enfants_vetements_enfant_ref` ; l'ancienne colonne `enfant_id` est supprimée par `vestiaire_enfants/0004`), proprietaire_id et localisation_id FK `utilisateurs` (NULL possible), categorie_id FK, taille/age/marque/couleur/etat_id FK NULL, description, statut ENUM(actif, perdu, archive), perdu_le, perdu_commentaire, archive_le, archive_motif (trop_petit, use, donne, revendu, hors_service, autre), archive_commentaire, supprime_le (corbeille), cree_par, version.
- **Photo** : table `photos` du noyau, `entite_type = 'vestiaire_enfants.vetement'`, une seule.
- **Localisation** pendant un prêt : celle de l'emprunteur, non modifiable par la fiche.
- Un vêtement prêté ne s'archive pas et ne va pas à la corbeille.
- **Visibilité** (VDE-03, après la reprise) : un compte ne lit que les vêtements dont `enfant_ref` est un enfant qu'il voit dans le référentiel (rattaché, ou tous pour un gestionnaire de Famille) ; prêts et demandes suivent leurs vêtements. Avant la fin de la reprise, rien ne change.

#### `vestiaire_enfants_prets` (`vestiaire_enfants/0001`)
id, lot_pret CHAR(10) (les vêtements prêtés ensemble), vetement_id FK, proprietaire_id (au moment du prêt), preteur_id, emprunteur_id, prete_le, retour_prevu, rendu_le, statut ENUM(actif, rendu, perdu), commentaire, cree_par, rendu_par, rappele_le, retour_signale_le/par, retour_commentaire.
- **Un seul prêt actif par vêtement** : colonne générée `vetement_actif_id` UNIQUE.
- **Retour en deux temps** : l'emprunteur renseigne `retour_signale_*` ; le propriétaire (ou un superviseur) passe le prêt à `rendu` et le vêtement revient chez le prêteur ; « Pas reçu » efface `retour_signale_*`.
- **En retard** (calculé) : actif, `retour_prevu < aujourd'hui`, retour non signalé. Rappel au plus tous les 7 jours (`rappele_le`).

#### `vestiaire_enfants_mouvements` (`vestiaire_enfants/0001`)
Historique des localisations, en ajout seul : vetement_id, type (creation, deplacement, pret, retour, demande, retrouve, lot), de_id, vers_id, commentaire, le, cree_par.

#### `vestiaire_enfants_regroupements` et `vestiaire_enfants_regroupements_vetements` (`vestiaire_enfants/0001`)
Regroupement : id, type ENUM(ensemble, lot), code CHAR(10) UNIQUE (`/ve/e/{code}`, `/ve/l/{code}`), nom, description, statut ENUM(actif, archive), archive_le, version. Liaison : regroupement_id, vetement_id, type (recopié), ajoute_le.
- **Un vêtement dans un seul lot** : colonne générée `lot_vetement_id` UNIQUE ; le ranger ailleurs le sort de l'ancien lot (journal `lot_quitte`). Plusieurs ensembles possibles.
- Pas de corbeille pour un regroupement : il s'archive.

#### `vestiaire_enfants_demandes` et `vestiaire_enfants_demandes_vetements` (`vestiaire_enfants/0001`)
Demande : id, code CHAR(10) UNIQUE, demandeur_id FK, date_souhaitee, message, statut ENUM(attente, acceptee, refusee, apportee, annulee), reponse, repondu_par, repondu_le, close_le. Lignes : demande_id, vetement_id, detenteur_id et proprietaire_id (au moment de la demande, destinataires), apporte_le.
- « Apporté » note chez le demandeur les vêtements qui ne sont pas prêtés et clôt la demande.

---

## 21. Module Gestion du catalogue (préfixe `catalogue_blobora_`, phase 65, `docs/specifications/catalogue-blobora.md` §7)

Module réservé aux environnements hors production et non distribué. **Aucun secret en base** : clés, phrases secrètes et accès vivent dans `var/cles/catalogue_blobora/`. Les réglages sans secret (hôte SFTP, utilisateur, dossier distant, empreinte de l'hôte, dépôt GitHub, choix de mémorisation faits) sont des `parametres` `catalogue_blobora.*`.

#### `catalogue_blobora_operations` (`catalogue_blobora/0001`, phase 65)
id, uuid CHAR(36) UNIQUE (dossier `var/catalogue_blobora/<opération>/`, fichiers gardés 7 jours après la fin), type ENUM('publication','renouvellement','retrait'), etiquette VARCHAR(60) NULL, sequence BIGINT NULL, etape VARCHAR(30) (prochaine étape, ou `terminee`), etat JSON (étapes faites, composants, dépôts manuels ; jamais de secret), statut ENUM('en_cours','terminee','echouee','abandonnee'), lancee_par NULL FK `utilisateurs` ON DELETE SET NULL (`NULL` pour la tâche planifiée), lancee_le, terminee_le NULL, erreur TEXT NULL (clé de traduction et paramètres, sans secret), version. Une seule opération `en_cours` à la fois. La dernière lecture du catalogue en ligne est mémorisée dans `var/catalogue_blobora/derniere-lecture.json` (pas en base) pour l'« À faire » de l'accueil.

#### `catalogue_blobora_auteurs` (`catalogue_blobora/0002`, prévue en phase 66)
id, nom VARCHAR(120), cle_publique VARCHAR(64) UNIQUE, empreinte VARCHAR(64), premiere_revue_le, derniere_revue_le, version.

#### `catalogue_blobora_revues` (`catalogue_blobora/0002`, prévue en phase 66)
id, auteur_id FK `catalogue_blobora_auteurs`, module_id VARCHAR(30), module_version VARCHAR(20), sha256_recue CHAR(64), sha256_contresignee CHAR(64) NULL, verdict ENUM('acceptee','refusee'), commentaire TEXT, rapport JSON, revu_par FK `utilisateurs`, revu_le. Index (module_id, module_version). Ligne jamais modifiée après sa création.

## 22. Module Famille (préfixe `famille_`, FAM-01, `modules/famille/SPECIFICATION.md`, ADR 0056)

Référentiel commun des enfants, fourni aux autres modules par le contrat du noyau `EnfantsInterface`. Les autres modules gardent l'identifiant d'un enfant **sans clé étrangère** et ne lisent jamais ces tables ; ils revérifient l'enfant par le contrat avant d'écrire. Les comptes sont ceux du noyau (`utilisateurs.id`, clé étrangère) ; le module passe par `UtilisateurDepot`, `PhotoService`, `JournalWriter`.

#### `famille_enfants` (`famille/0001`)
id, prenom VARCHAR(60), date_naissance DATE NULL (jamais publique, jamais dans le futur), couleur CHAR(7) (palette fixe du Vestiaire, contraste ≥ 4,5:1 avec le blanc), ordre INT, actif, compte_id NULL FK `utilisateurs` **UNIQUE** (compte que l'enfant utilise lui-même : un par enfant, un enfant par compte), cree_par NULL FK `utilisateurs` (marquage de la démonstration), supprime_le (corbeille), version, is_demo, cree_le, modifie_le. Index (supprime_le, actif, ordre, prenom).
- **Photo** : table `photos` du noyau, `entite_type = 'famille.enfant'`, une seule ; servie par `/famille/enfants/{id}/photo|miniature` aux seuls comptes qui voient l'enfant.
- **Journal** : l'enfant y est désigné par `E-{id}` ; prénom et date de naissance sont journalisés sans leur valeur.
- Corbeille refusée tant qu'un module actif déclare une utilisation (`LiensEnfantsInterface::utilisations()`) ; la suppression définitive retire photo, rattachements et lien de compte.

#### `famille_rattachements` (`famille/0001`)
enfant_id FK `famille_enfants` (ON DELETE CASCADE), utilisateur_id FK `utilisateurs`, cree_le. PK (enfant_id, utilisateur_id), index sur utilisateur_id.
- Un compte désactivé reste rattaché ; un compte **anonymisé** perd ses rattachements et son lien de compte d'enfant, dans la transaction de l'anonymisation (`AnonymisationCompteInterface`) ; si le module était désactivé, la tâche quotidienne `famille.rattrapage_anonymisations` les retire ensuite et le contrat ignore déjà ces comptes.

## 23. Module Coffre à jouets (préfixe `coffre_jouets_`, JOU-02, `modules/coffre_jouets/SPECIFICATION.md`)

Inventaire familial des jouets. Les enfants viennent du contrat du noyau `EnfantsInterface` (module Famille) : `enfant_id` est gardé **sans clé étrangère** et revérifié par le contrat avant chaque écriture. Les proches sont des `tiers` (clé étrangère, qualité « proche »). Médias dans la table `photos` du noyau. Montants en `DECIMAL(10,2)`, manipulés en centimes dans `Domain/Montant`.

#### `coffre_jouets_coffres` (`coffre_jouets/0001`)
id, nom VARCHAR(80) (gardé tel quel : lisible même pour qui ne voit pas l'enfant), enfant_id NULL (sans FK), commun TINYINT (une ligne « Commun » créée par la migration, jamais archivée), couleur CHAR(7) (palette du Vestiaire), ordre, actif, version, is_demo, cree_le, modifie_le.
- Un seul coffre **actif** par enfant (contrôlé par `GestionCoffres`) ; un coffre qui contient un jouet en possession ne s'archive pas ; un coffre empêche la mise à la corbeille de l'enfant (`LiensEnfantsInterface`).

#### `coffre_jouets_jouets` (`coffre_jouets/0001`)
id, code CHAR(10) UNIQUE (alphanumérique aléatoire, comparé en binaire, futur lien public), nom VARCHAR(150), coffre_id FK, coffre_initial_id FK (jamais modifié), marque, modele, reference, annee SMALLINT, categorie_id / etat_id / occasion_id NULL FK `listes_valeurs`, mode_acquisition ('neuf' | 'occasion' | NULL), achat_direct TINYINT, obtention_date DATE NULL + obtention_precision ('jour' | 'mois' | 'annee'), prix_acquisition / prix_indicatif / valeur_actuelle DECIMAL(10,2) NULL, notice_url, notes TEXT, a_completer TINYINT (dérivé), parts_saisies TINYINT, sortie_type ('donne' | 'vendu' | 'archive' | NULL), sortie_date, sortie_motif_id FK `listes_valeurs`, sortie_tiers_id FK `tiers`, sortie_prix, sortie_commentaire, public TINYINT (JOU-05), statut_cache VARCHAR(16) (dérivé : en_possession, prete, donne, vendu, archive), cree_par FK `utilisateurs`, supprime_le, version, is_demo, cree_le, modifie_le.
- **Dérivés, jamais saisis** : `a_completer` (ni photo, ni catégorie, ni prix, ni origine), `statut_cache` (sortie, puis prêt en cours), l'écart prix indicatif − prix d'acquisition (calculé à l'affichage).
- « Achat direct » et proches s'excluent. Une sortie est refusée si un prêt est en cours ; l'annuler exige un motif et vide les colonnes `sortie_*`.
- **Médias** : `photos.entite_type` = `coffre_jouets.jouet` (photos, une principale), `coffre_jouets.visuel`, `coffre_jouets.notice` ; 20 au plus par sorte.
- **Journal** : jouet désigné par son code ; proches par `T-{id}` ; coffres par leur nom (transfert) ou `C-{id}`.

#### `coffre_jouets_proches` (`coffre_jouets/0001`)
jouet_id FK (ON DELETE CASCADE), tiers_id FK `tiers`, part DECIMAL(10,2) NULL (parts égales par défaut, le reste au premier ; somme = prix si saisie), ordre. PK (jouet_id, tiers_id).

#### `coffre_jouets_mouvements` (`coffre_jouets/0001`)
id, jouet_id FK (CASCADE), type ('creation' | 'transfert' | 'sortie' | 'annulation_sortie' | 'pret' | 'retour'), coffre_avant_id / coffre_apres_id NULL FK, date, auteur_id NULL FK `utilisateurs`, commentaire VARCHAR(500), is_demo, cree_le. Historique visible sur la fiche ; ajout seul.

#### `coffre_jouets_prets` (`coffre_jouets/0001`, écrans depuis JOU-05)
id, jouet_id FK (CASCADE), tiers_id FK `tiers`, date_debut, retour_prevu, retour_le NULL, etat_retour_id NULL FK `listes_valeurs`, commentaire, en_cours (1 ou NULL : l'index unique (jouet_id, en_cours) garantit **un seul prêt en cours** par jouet), dernier_rappel (date du dernier courriel de rappel ; un même prêt au plus une fois par semaine), auteur_id (destinataire du rappel), version, is_demo, cree_le, modifie_le. Paramètre `coffre_jouets.pret_duree` (table `parametres`, 30 jours par défaut) : durée proposée pour un prêt. Aucune migration en JOU-05.

#### Listes de valeurs (`listes`, composant `coffre_jouets`)
`coffre_jouets.occasion`, `coffre_jouets.categorie`, `coffre_jouets.etat`, `coffre_jouets.motif_sortie`, créées par la migration et gérées dans `/admin/listes/{code}` ; la fusion de deux valeurs remplace les références (`ReferencesListesInterface`).

## 24. Module Maison & Patrimoine (préfixe `maison_patrimoine_`, MAI-02, MAI-04, MAI-06, MAI-07, MAI-09, MAI-05, MAI-13, `modules/maison_patrimoine/SPECIFICATION.md`)

Suivi des travaux d'une maison familiale. Montants en `DECIMAL(10,2)`, en euros TTC, manipulés en centimes entiers dans `Domain/Montant`. Le budget et les lignes financières ne sortent du serveur qu'avec la permission `maison_patrimoine.finances`.

#### `maison_patrimoine_pieces` (`maison_patrimoine/0001`)
id, nom VARCHAR(80), niveau ('sous_sol' | 'rez_de_chaussee' | 'etage' | 'combles' | 'toiture' | 'exterieur'), ordre, actif, cree_par NULL FK `utilisateurs`, version, is_demo, cree_le, modifie_le.
- Aucune pièce créée d'office. Une pièce utilisée (chantier ou équipement, corbeille comprise, ou photo) ne se supprime pas : elle s'archive (`actif = 0`).

#### `maison_patrimoine_chantiers` (`maison_patrimoine/0001`)
id, code CHAR(10) UNIQUE (alphanumérique aléatoire, comparé en binaire, seul identifiant dans les adresses), titre VARCHAR(150), type_id NULL FK `listes_valeurs`, description TEXT, etat ('envisage' | 'en_cours' | 'termine' | 'abandonne'), motif_abandon VARCHAR(500) (renseigné si et seulement si abandonné), debut_prevu, fin_prevue, debut_reel, fin_reelle DATE NULL (fin réelle renseignée si et seulement si terminé), budget DECIMAL(10,2) NULL, champs_perso JSON (cible `maison_patrimoine.chantier`), cree_par, supprime_le (corbeille), version, is_demo, cree_le, modifie_le.
- **Année** d'un chantier (filtres) : celle du début réel, sinon du début prévu, de la fin réelle, de la fin prévue, puis de la création.
- **Dérivés, jamais saisis** : avancement (jalons terminés / jalons) et totaux (`Domain/Bilan`).

#### `maison_patrimoine_chantiers_pieces` (`maison_patrimoine/0001`)
chantier_id FK (CASCADE), piece_id FK. PK (chantier_id, piece_id).

#### `maison_patrimoine_jalons` (`maison_patrimoine/0001`)
id, chantier_id FK (CASCADE), libelle VARCHAR(150), ordre, date_prevue, debut_reel, fin_reelle DATE NULL, commentaire VARCHAR(500), version, is_demo, cree_le, modifie_le.
- **État calculé** (`Domain/EtatJalon`) : terminé, en retard (date prévue strictement avant aujourd'hui), en cours, à venir. Aucune date réelle dans le futur ; fin ≥ début.

#### `maison_patrimoine_lignes` (`maison_patrimoine/0001`)
id, chantier_id FK (CASCADE), nature ('devis' | 'facture' | 'avoir' | 'paiement' | 'aide'), libelle VARCHAR(150), tiers_id NULL FK `tiers`, reference VARCHAR(80), date_ligne DATE NULL (obligatoire pour un paiement et une aide perçue), montant DECIMAL(10,2) strictement positif, etat (devis : 'recu' | 'retenu' | 'refuse' ; aide : 'demandee' | 'accordee' | 'percue' | 'refusee' ; sinon NULL), solde (devis : plus de facture attendue), devis_id NULL FK `maison_patrimoine_lignes`, cree_par, version, is_demo, cree_le, modifie_le.
- `devis_id` désigne un devis **retenu du même chantier** ; un devis auquel des lignes sont rattachées reste retenu et ne se supprime pas.

#### `maison_patrimoine_photos` (`maison_patrimoine/0001`)
id, chantier_id FK (CASCADE), photo_id FK `photos` UNIQUE (CASCADE), moment ('avant' | 'pendant' | 'apres'), prise_le DATE, piece_id NULL FK, jalon_id NULL FK (SET NULL), legende VARCHAR(200), version, is_demo, cree_le, modifie_le.
- Complète la photo du noyau (`photos.entite_type = 'maison_patrimoine.chantier'`, photo principale comprise) ; 100 photos au plus par chantier. Le jalon est toujours du même chantier.

#### `maison_patrimoine_comparaisons` (`maison_patrimoine/0001`)
id, chantier_id FK (CASCADE), avant_id et apres_id FK `maison_patrimoine_photos` (CASCADE), titre VARCHAR(150) NULL, ordre, version, is_demo, cree_le, modifie_le.
- Deux photos différentes du même chantier ; retirer l'une d'elles retire la comparaison (après confirmation).

#### `maison_patrimoine_equipements` (`maison_patrimoine/0002`)
id, code CHAR(10) UNIQUE (même règle que les chantiers), nom VARCHAR(150), piece_id NULL FK, chantier_id NULL FK (chantier d'origine, SET NULL), marque, modele, numero_serie VARCHAR(80) NULL, date_pose DATE NULL, cree_par, supprime_le (corbeille), version, is_demo, cree_le, modifie_le.

#### `maison_patrimoine_garanties` (`maison_patrimoine/0002`)
id, equipement_id FK (CASCADE), nature ('constructeur' | 'conformite' | 'commerciale' | 'parfait_achevement' | 'bon_fonctionnement' | 'decennale' | 'autre'), debut DATE, duree_mois (1 à 600), version, is_demo, cree_le, modifie_le.
- **Fin calculée** (`Domain/Echeance`) : même quantième, sinon dernier jour du mois ; le jour de fin est couvert. État par `Domain/EtatGarantie`.

#### `maison_patrimoine_entretiens` (`maison_patrimoine/0002`)
id, equipement_id FK (CASCADE), operation VARCHAR(150), frequence_mois (1 à 600), derniere_realisation DATE NULL (connue avant le suivi), version, is_demo, cree_le, modifie_le.
- **Dernière réalisation effective** : la plus récente entre `derniere_realisation` et les interventions rattachées. **Prochaine date** = cette date, sinon la date de pose, plus la fréquence. Rien de cela n'est enregistré : corriger ou retirer une intervention replanifie.

#### `maison_patrimoine_interventions` (`maison_patrimoine/0002`)
id, equipement_id NULL FK (CASCADE), chantier_id NULL FK (CASCADE), entretien_id NULL FK (SET NULL), date_intervention DATE, tiers_id NULL FK `tiers`, description VARCHAR(2000), cout DECIMAL(10,2) NULL, cree_par, version, is_demo, cree_le, modifie_le.
- Porte sur **un équipement ou un chantier, jamais les deux** (`Domain/Rattachement`). L'entretien est toujours du même équipement. Le coût suit la règle des montants et n'entre pas dans le bilan du chantier.
- Photos : table `photos` du noyau (`entite_type = 'maison_patrimoine.intervention'`), 20 au plus.

#### `maison_patrimoine_frais` (`maison_patrimoine/0003`)
id, code CHAR(10) UNIQUE, libelle VARCHAR(150), categorie_id FK `listes_valeurs` (liste `maison_patrimoine.categorie_frais`), tiers_id NULL FK `tiers`, periodicite ('mensuelle' | 'bimestrielle' | 'trimestrielle' | 'semestrielle' | 'annuelle'), premiere_echeance DATE, fin DATE NULL (résiliation, ≥ première échéance), cree_par, supprime_le (corbeille), version, is_demo, cree_le, modifie_le.
- **Échéances calculées** (`Domain/Echeancier`) : la première, puis tous les 1, 2, 3, 6 ou 12 mois à partir d'elle, quantième gardé ou ramené au dernier jour du mois, jusqu'à `fin` comprise. Total d'une période = somme des échéances qui y tombent.

#### `maison_patrimoine_frais_montants` (`maison_patrimoine/0003`)
id, frais_id FK (CASCADE), date_effet DATE, montant DECIMAL(10,2) > 0, cree_par, is_demo, cree_le. UNIQUE (frais_id, date_effet).
- Jamais modifié : un nouveau montant s'ajoute et vaut pour les échéances à partir de sa date d'effet. Le plus ancien, saisi à la création, prend effet au plus tard à la première échéance et ne se supprime pas.

#### `maison_patrimoine_tarifs` (`maison_patrimoine/0003`)
id, energie ('electricite' | 'gaz' | 'eau' | 'rachat_solaire'), option_tarifaire ('base' | 'heures_pleines' | 'heures_creuses' ; options autres que base pour l'électricité seulement), date_effet DATE, prix_unitaire DECIMAL(10,5) > 0 (€ TTC par kWh, par m³ pour l'eau), abonnement_mensuel DECIMAL(10,2) NULL, tiers_id NULL FK `tiers` (fournisseur), cree_par, version, is_demo, cree_le, modifie_le. UNIQUE (energie, option_tarifaire, date_effet).
- **Validité calculée** (`Domain/GrilleTarifs`) : de la date d'effet à la veille du tarif suivant de même énergie et même option, sans trou ni chevauchement ; aucune date de fin enregistrée. Manipulé en cent-millièmes d'euro entiers (`Domain/PrixUnitaire`).

#### `maison_patrimoine_tarifs_taxes` (`maison_patrimoine/0003`)
id, tarif_id FK (CASCADE), nature ('accise' | 'cta' | 'tva' | 'acheminement' | 'redevance' | 'autre'), porte_sur ('prix' | 'abonnement'), montant DECIMAL(10,5) > 0, is_demo. UNIQUE (tarif_id, nature, porte_sur).
- Pour information : recopié de la facture, aucun taux fourni. La somme des parts ne dépasse ni le prix unitaire ni l'abonnement.

#### `maison_patrimoine_credits` (`maison_patrimoine/0004`)
id, code CHAR(10) UNIQUE, libelle VARCHAR(150), tiers_id NULL FK `tiers` (établissement prêteur), capital DECIMAL(12,2) > 0, date_debut DATE, assurance ('comprise' | 'separee'), cree_par, supprime_le (corbeille), version, is_demo, cree_le, modifie_le.
- **Indicateurs calculés** (`Domain/EcheancierCredit`), jamais enregistrés : payé et encore dû (capital, intérêts, assurance), nombre d'échéances, compte à rebours. Une échéance est supposée payée dès que sa date est passée ou du jour.

#### `maison_patrimoine_echeanciers` (`maison_patrimoine/0004`)
id, credit_id FK (CASCADE), nature ('pret' | 'assurance' ; assurance seulement si le crédit a une assurance séparée), date_effet DATE, ecart_confirme TINYINT(1), cree_par, is_demo, cree_le. UNIQUE (credit_id, nature, date_effet).
- Jamais modifié : un remboursement anticipé ou une renégociation ajoute un échéancier daté. Pour une nature, chacun vaut de sa date d'effet à la veille de celle du suivant ; prêt et assurance s'additionnent par date.

#### `maison_patrimoine_echeances` (`maison_patrimoine/0004`)
id, echeancier_id FK (CASCADE), numero INT NULL, date_echeance DATE (strictement croissantes), capital, interets, assurance DECIMAL(12,2) ≥ 0, restant_du DECIMAL(12,2) NULL, is_demo. UNIQUE (echeancier_id, date_echeance).
- Écrites seulement après l'aperçu et la validation de l'import. Contrôles à 1 € près (`Domain/ControleEcheancier`) : somme du capital = capital restant dû à la date d'effet ; capital restant dû cohérent ligne à ligne. Un écart doit être confirmé (`ecart_confirme`).

#### `maison_patrimoine_compteurs` (`maison_patrimoine/0005`)
id, code CHAR(10) UNIQUE, nom VARCHAR(100), fluide ('electricite' | 'gaz' | 'eau' | 'solaire_production' | 'solaire_injection'), unite ('kwh' | 'm3' ; eau en m³, gaz en m³ ou kWh, le reste en kWh), mode ('index' | 'consommation'), option_tarifaire ('base' | 'heures_pleines' | 'heures_creuses' ; options autres que base pour l'électricité seulement), actif (0 = archivé), ordre, cree_par, version, is_demo, cree_le, modifie_le.
- Fluide, unité et mode ne changent plus après le premier relevé ; un compteur relevé ne se supprime pas, il s'archive.

#### `maison_patrimoine_releves` (`maison_patrimoine/0005`)
id, compteur_id FK (CASCADE), date_releve DATE, valeur DECIMAL(15,3) ≥ 0 (index cumulé ou consommation du jour selon le mode), changement TINYINT(1) (index d'un nouveau compteur), cree_par, is_demo, cree_le. UNIQUE (compteur_id, date_releve) : un relevé par jour, tous conservés (décision d'Eric du 18/12/2026).
- Un index doit croître avec la date, sauf au changement de compteur (`Domain/ConsommationJournaliere::controlerIndex`). Import CSV tout ou rien.
- **Calculé**, jamais enregistré : consommation par jour (écart entre deux index réparti également, au millième, sans perte), autoconsommation (production − injection), valeur en euros avec le tarif en vigueur chaque jour (`finances` seulement). Un jour sans relevé est inconnu, jamais zéro.

#### `maison_patrimoine_sinistres` (`maison_patrimoine/0006`)
id, code CHAR(10) UNIQUE, type ('inondation' | 'degat_des_eaux' | 'incendie' | 'tempete' | 'grele' | 'panne' | 'autre'), survenu_le DATETIME (pas dans le futur ; 00:00 quand l'heure est inconnue), circonstances TEXT, etat ('ouvert' | 'declare' | 'expertise' | 'indemnise' | 'clos', chacun choisissable), numero_dossier VARCHAR(60) NULL, expertise_le DATE NULL, expertise TEXT NULL, cree_par, supprime_le, version, is_demo, cree_le, modifie_le.
- **Suivi d'assurance** (`numero_dossier`, `expertise_le`, `expertise`) : jamais dans la fiche lue par `SinistreDepot::parCode()`, `parId()` ou `tous()` ; écrit par `assurance()`, lu par `assuranceDe()`, avec `finances` seulement.

#### `maison_patrimoine_sinistres_pieces` (`maison_patrimoine/0006`)
sinistre_id FK (CASCADE), piece_id FK `maison_patrimoine_pieces`. PK (sinistre_id, piece_id). Une pièce archivée reste liée ; elle ne s'ajoute plus.

#### `maison_patrimoine_sinistres_montants` (`maison_patrimoine/0006`)
id, sinistre_id FK (CASCADE), nature ('depense' | 'indemnisation'), libelle VARCHAR(150), montant DECIMAL(12,2) > 0, date_montant DATE, percue TINYINT(1) (indemnisation perçue ou seulement annoncée ; toujours 1 pour une dépense), cree_par, is_demo, cree_le. Lu et écrit avec `finances` seulement.
- **Calculé**, jamais enregistré (`Domain/BilanSinistre`) : reste à charge = dépenses − indemnisations perçues ; les indemnisations annoncées sont montrées à part. Avec un montant, mettre le sinistre à la corbeille exige aussi `finances`.

#### `maison_patrimoine_journal` (`maison_patrimoine/0006`)
id, code CHAR(10) UNIQUE, date_entree DATE, titre VARCHAR(150), texte TEXT, cree_par (l'auteur : seul à modifier l'entrée et ses photos ; il ou un compte qui a `gerer` la met à la corbeille), supprime_le, version, is_demo, cree_le, modifie_le. Photos dans `photos` (`maison_patrimoine.journal_maison`). Distinct du journal technique `journal` du noyau.

**Journal** : sinistre, pièces, photos et état sous `maison_patrimoine.sinistre`, visible de `consulter` ; dossier, expertise et montants sous `maison_patrimoine.finance_sinistre`, réservé à `finances`. Entrées du journal de la maison sous `maison_patrimoine.journal_maison`.  
#### `maison_patrimoine_cahiers` (`maison_patrimoine/0007`)
id, chantier_id FK UNIQUE (CASCADE), plan ('abri') NULL, parametres TEXT NULL (JSON des réglages, revérifiés à chaque lecture), cree_par FK `utilisateurs`, version, is_demo, cree_le, modifie_le.
- Planches, sections de bois, quantités et PDF : **calculés**, jamais enregistrés.

#### `maison_patrimoine_rubriques` (`maison_patrimoine/0007`)
id, chantier_id FK (CASCADE), ordre, titre VARCHAR(150), contenu TEXT NULL (10 000 caractères), photo_id NULL FK `maison_patrimoine_photos` (SET NULL, même chantier), version, is_demo, cree_le, modifie_le. INDEX (chantier_id, ordre).
- 40 au plus par chantier. Aucun montant : le cahier est lu avec `consulter`.

**Journal** : cahier, plan et rubriques sous `maison_patrimoine.chantier` (`cahier_ouvert`, `plan_*`, `rubrique_*`).  
**Journal** : compteur et ses relevés sous `maison_patrimoine.compteur` (`releve_ajoute`, `releves_importes`, `releve_supprime`), visible de `consulter` : volumes seulement.  
**Journal** : crédit et ses échéanciers sous `maison_patrimoine.credit`, réservé à `finances`.  
**Journal** : frais fixe et ses montants sous `maison_patrimoine.frais`, tarif et ses taxes sous `maison_patrimoine.tarif` ; ces écrans sont réservés à `finances`.  
**Journal** : équipement, garanties, entretiens et interventions sous `maison_patrimoine.equipement` ; interventions d'un chantier sous `maison_patrimoine.chantier` ; leur coût sous `maison_patrimoine.finance_equipement` ou `maison_patrimoine.finance` ; photos d'une intervention sous `maison_patrimoine.intervention`.  
Chantier, jalons, photos et comparaisons sous `maison_patrimoine.chantier` ; budget et lignes financières sous `maison_patrimoine.finance` (entite_id = chantier), montré seulement avec `finances` ; pièces sous `maison_patrimoine.piece`. Un tiers n'y figure que par `T-{id}`.

**Liste de valeurs** : `maison_patrimoine.type_travaux`, créée par la migration et gérée dans `/admin/listes/{code}` (`ReferencesListesInterface`).

## 25. Module Vie scolaire (préfixe `sco_`, SCO-02, SCO-04, SCO-07, SCO-08 et SCO-09, `modules/sco/SPECIFICATION.md`)

Scolarité des enfants de la famille. Les enfants viennent du contrat du noyau `EnfantsInterface` (module Famille) : `enfant_id` est gardé **sans clé étrangère** et la visibilité de l'enfant est revérifiée par le contrat à chaque requête. Établissements et enseignants sont des `tiers` (clé étrangère, qualités « Établissement » et « Enseignant »). Créneaux, devoirs, fournitures et signalements sont supprimés en cascade avec leur inscription.

#### `sco_annees` (`sco/0001`)
id, libelle VARCHAR(20), debut DATE, fin DATE, version, is_demo, cree_le, modifie_le.
- Deux années ne se chevauchent pas (contrôlé par `GestionAnnees`) : à une date, une seule année est en cours. Une année qui a des inscriptions ne se supprime pas.

#### `sco_inscriptions` (`sco/0001`)
id, code CHAR(10) UNIQUE (alphanumérique aléatoire, comparé en binaire), enfant_id (sans FK), annee_id FK, niveau_id FK `listes_valeurs`, classe VARCHAR(40) NULL, etablissement_id / enseignant_id NULL FK `tiers`, alternance TINYINT, semaine_a DATE NULL (lundi de la semaine A de référence), cree_par FK `utilisateurs`, supprime_le, version, is_demo, cree_le, modifie_le.
- **Une inscription par enfant et par année** hors corbeille (contrôlé par `GestionInscriptions` et à la restauration). Une inscription empêche la mise à la corbeille de l'enfant (`LiensEnfantsInterface`).
- **Journal** : `sco.inscription`, désignée par son code ; les créneaux, devoirs, fournitures et signalements y écrivent leurs opérations.

#### `sco_creneaux` (`sco/0001`)
id, inscription_id FK (CASCADE), jour TINYINT (1 = lundi … 6 = samedi), debut / fin TIME, matiere_id FK `listes_valeurs`, salle VARCHAR(40) NULL, enseignant_id NULL FK `tiers`, semaine ('toutes' | 'A' | 'B'), version, is_demo, cree_le, modifie_le.
- Deux créneaux d'une inscription ne se chevauchent pas sur des semaines compatibles (« toutes » rencontre A et B). La semaine A/B d'une date est **calculée** (`Domain/SemaineAlternee`), jamais enregistrée.

#### `sco_devoirs` (`sco/0001`)
id, inscription_id FK (CASCADE), matiere_id NULL FK `listes_valeurs`, consigne VARCHAR(500), echeance DATE, fait_le DATETIME NULL, fait_par NULL FK `utilisateurs`, cree_par, version, is_demo, cree_le, modifie_le.

#### `sco_fournitures` (`sco/0001`)
id, inscription_id FK (CASCADE), jour DATE, fourniture_id NULL FK `listes_valeurs` ou libelle VARCHAR(100) libre, commentaire VARCHAR(200), cree_par, is_demo, cree_le.

#### `sco_signalements` (`sco/0001`)
id, inscription_id FK (CASCADE), jour DATE, type ('absent' | 'annule' | 'deplace' | 'pas_de_cours'), debut / fin TIME NULL (plage concernée ; vide = toute la journée), arrivee / sortie TIME NULL (heures annoncées par l'établissement), commentaire VARCHAR(300), cree_par, is_demo, cree_le.
- Les heures effectives d'arrivée et de sortie sont **calculées** (`Domain/JourneeScolaire`) à partir des créneaux et des signalements, jamais enregistrées.

#### `sco_acces_enfants` (`sco/0001`)
enfant_id PK (sans FK), liens / documents / notes TINYINT (fermés par défaut ; absence de ligne = tout fermé), version, is_demo, modifie_le. Journal `sco.acces` (un champ par interrupteur).

#### `sco_rappels_coupes` et `sco_rappels_envoyes` (`sco/0001`)
`sco_rappels_coupes` : utilisateur_id PK FK (CASCADE), cree_le — comptes qui ont coupé le rappel de la veille. `sco_rappels_envoyes` : PK (jour, utilisateur_id), cree_le — réservation d'un rappel par jour et par compte (`INSERT IGNORE`), purgée après 30 jours. Paramètre `sco.rappel_heure` (table `parametres`, 18:00 par défaut).

#### `sco_liens`, `sco_liens_niveaux`, `sco_liens_enfants` (`sco/0002`, SCO-04)
`sco_liens` : id, code CHAR(10) UNIQUE (adresse publique), titre VARCHAR(100), adresse VARCHAR(500) (`https://` seulement, sans identifiant dans l'adresse), renvoi VARCHAR(150) NULL (chemin de l'entrée dans le fichier KeePass de la famille ; **jamais un identifiant ni un mot de passe**), ordre INT, cree_par FK `utilisateurs`, supprime_le (corbeille), version, is_demo, cree_le, modifie_le. Journal `sco.lien`.
`sco_liens_niveaux` : PK (lien_id FK CASCADE, niveau_id FK `listes_valeurs`). `sco_liens_enfants` : PK (lien_id FK CASCADE, enfant_id sans FK). Sans ligne dans l'une ou l'autre : le lien concerne tous les enfants, ou tous les niveaux.
- Visibilité calculée (`Domain/PorteeLien`) : gestionnaire, tout ; Contributeur, tout sauf un lien qui ne vise que des enfants qu'il ne voit pas ; Lecteur, seulement si l'interrupteur `liens` d'un enfant visible concerné est ouvert.

#### `sco_sorties` et `sco_sorties_accompagnement` (`sco/0003`, SCO-08)
`sco_sorties` : id, code CHAR(10) UNIQUE, inscription_id FK (CASCADE), titre VARCHAR(100), jour DATE, depart / retour TIME NULL, lieu VARCHAR(200) NULL (texte, lien vers une carte à l'affichage), lien VARCHAR(500) NULL (`https://` seulement), materiel VARCHAR(300) NULL, cout DECIMAL(8,2) NULL (indicatif, sans lien avec la Caisse), reponse_avant DATE NULL (≤ jour), commentaire VARCHAR(500) NULL, cree_par, supprime_le (corbeille), version, is_demo, cree_le, modifie_le. Journal `sco.sortie`.
`sco_sorties_accompagnement` : PK (sortie_id FK CASCADE, utilisateur_id FK CASCADE), statut ('disponible' | 'confirme' | 'indisponible'), is_demo, modifie_le. Une ligne par parent qui a répondu ; montrée aux seuls parents rattachés à l'enfant. Le journal (`accompagnement`) ne garde pas la valeur.
- **Souvenir (`sco/0004`, SCO-09)** : `sco_sorties` reçoit `recit` TEXT NULL (5 000 caractères au plus) et `mots_enfants` TEXT NULL (2 000 au plus), journalisés comme les autres champs. Les photos sont dans la table `photos` du noyau (`entite_type = 'sco.sortie'`, 30 au plus par sortie), servies par le module selon la visibilité de l'enfant, jamais par `/media/{uuid}`. La suppression définitive d'une sortie, d'une inscription (cascade sur ses sorties) ou de la démonstration détache d'abord ces photos, puis efface les fichiers devenus orphelins.

#### `sco_photos_classe`, `sco_photos_classe_inscriptions`, `sco_photos_classe_reperes` (`sco/0005`, SCO-07)
`sco_photos_classe` : id, code CHAR(10) UNIQUE, annee_id FK `sco_annees`, titre VARCHAR(100), jour DATE NULL, cree_par, supprime_le (corbeille), version, is_demo, cree_le, modifie_le. Journal `sco.photo_classe`. L'image est dans la table `photos` du noyau (`entite_type = 'sco.photo_classe'`), servie par le module, jamais par `/media/{uuid}`.
`sco_photos_classe_inscriptions` : PK (photo_id FK CASCADE, inscription_id FK CASCADE), is_demo. Une ou plusieurs inscriptions **de la même année** ; la photo est visible d'un compte qui voit au moins un de ces enfants. À la suppression définitive d'une inscription, les photos qu'elle est seule à porter sont supprimées (image détachée, fichier effacé après validation).
`sco_photos_classe_reperes` : id, photo_id FK CASCADE, x / y DECIMAL(6,5) (0 à 1, relatifs à l'image), type NULL (pas encore nommé) | 'enfant' | 'enseignant' | 'camarade' | 'adulte', enfant_id (référentiel, sans FK), tiers_id FK `tiers` (SET NULL), prenom / nom VARCHAR(60) (camarade, adulte : sans coordonnées), role ('atsem' | 'aesh' | 'autre', adulte), version, is_demo, cree_le, modifie_le. Le journal note l'ajout, la modification ou le retrait d'un repère avec son type, jamais le nom.
- Paramètre `sco.camarades_initiale` (booléen, défaut faux) : « Prénom et initiale du nom » pour les camarades et les adultes saisis en texte, appliqué à l'affichage et à la recherche.

#### Listes de valeurs (`listes`, composant `sco`)
`sco.niveaux` (TPS … Terminale, Études supérieures, dans l'ordre), `sco.matieres` (avec couleur), `sco.fournitures`, créées par la migration et gérées dans `/admin/listes/{code}` ; la fusion de deux valeurs remplace les références (`ReferencesListesInterface`).

## 17. Module Messagerie (préfixe `messagerie_`)

#### `messagerie_diffusions` (`messagerie/0001`, phase 26)
id, evenement VARCHAR(100) UNIQUE (code déclaré par un module), conversation VARCHAR(30) (jeton Talk, `[a-z0-9]{4,30}`), actif, version, modifie_le. Les autres réglages sont des paramètres : `messagerie.adresse`, `messagerie.robot_nom`, `messagerie.robot_secret` (chiffré AES-256-GCM, clé dérivée de `app.cle` ; masqué dans le journal comme toute clé finissant par `_secret`).


## 17 bis. Module Wiki (préfixe `wiki_`, WIK-02)

Aucune table. Les réglages sont des paramètres : `wiki.adresse`, `wiki.jeton_id`, `wiki.jeton_secret` (chiffré AES-256-GCM, usage `wiki.jeton`, clé dérivée de `app.cle` ; masqué dans le journal comme toute clé finissant par `_secret`), `wiki.affichage` (`integre` ou `onglet`).


## Module Sécurité — Inventaire SBOM (SEC-02.2)

Les tables du module Sécurité sont préfixées `securite_` et sont créées par `src/Modules/Securite/migrations/0001_inventaire_sbom.sql`. Elles suivent les conventions InnoDB/utf8mb4 et ne sont jamais supprimées en cascade.

- `securite_projets` : dépôts suivis et politiques de collecte.
- `securite_jetons` : identifiants machine ; seule l'empreinte SHA-256 du secret est persistée.
- `securite_analyses` : historique immuable, provenance, commit, digest et périmètre.
- `securite_sbom_composants` : observations par analyse, sans fusion destructive.
- `securite_sbom_relations` : relations et références de cibles non résolues.
- `securite_consommateurs` : associations aux modules avec origine et preuve.
- `securite_credits_publics` : projection publique indépendante, non publiée par défaut.

Le modèle détaillé et les responsabilités des dépôts PDO sont documentés dans `modules/securite/PERSISTENCE.md`.

## Module Coparentalité (préfixe `coparentalite_`, COP-02)

`coparentalite_plannings` (`src/Modules/Coparentalite/migrations/0001_plannings.sql`) contient au plus un planning actif par `enfant_id` (référence au référentiel d’enfants sans clé étrangère inter-module). Les comptes parents et le créateur référencent `utilisateurs`. Le motif de garde et le partage des vacances sont conservés en JSON; `partage_compte_enfant` garde la consultation par le compte enfant fermée par défaut. La table porte le département, la zone scolaire, le lieu de passage, un numéro de version optimiste et `is_demo`.

COP-03 (`0002_propositions.sql`) ajoute `coparentalite_propositions` (demandes et contre-propositions, planning source versionné, statut courant), `coparentalite_decisions` (historique append-only des actions, sans notes privées) et `coparentalite_exceptions` (une attribution par date acceptée). La modification de statut, l’insertion d’exceptions et le journal Portal partagent une transaction. Une acceptation devenue incompatible avec la version active est marquée obsolète et n’applique aucune exception.
