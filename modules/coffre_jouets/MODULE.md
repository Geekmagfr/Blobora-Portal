# MODULE.md — Coffre à jouets (`coffre_jouets`, préfixe JOU)

**Version :** 1.3.0 · **Noyau :** `>=1.37 <2` (contrat des enfants, FAM-01) · **Dépend de :** aucun module · **Code :** `src/Modules/Coffre_jouets/` · **Tables :** `coffre_jouets_*` (`DATABASE.md §23`)
Rôle : gestion de stock familiale des jouets — inventaire par coffre d'enfant, proches qui les offrent, médias et notices, transferts, prêts et sorties, tableau de bord des dépenses et des contributions. Spéc. : `SPECIFICATION.md` (ce dossier). Origine : idées ID-47 et ID-08.

## Expose au noyau (`Module.php`)
- **Espace** « Coffre à jouets » (`/coffre-jouets`, tableau de bord pour qui voit les montants, page sans montants sinon) : Coffres, Jouets, Tableau de bord (`montants`), Prêts (`preter`) ; réglages `/admin/coffre-jouets` (Administration et espace).
- **Accueil** : tuile `coffre_jouets.tuile` (coffres et derniers ajouts) ; « À faire » : fiches à compléter (permission `modifier`), prêts en retard (permission `preter`) ; actions rapides « Ajouter un jouet », « Prêter un jouet ».
- **Tâche planifiée** `coffre_jouets.rappels` (quotidienne, « réseau ») : un courriel par auteur de prêt listant ses prêts en retard, un même prêt au plus une fois par semaine, par la boîte d'envoi du noyau (origine `coffre_jouets.pret.rappel`).
- **Publication** `coffre_jouets.coffre` (`PublicationInterface`, ADR 0020) : choix « proposes » (jouets marqués « Proposer au public »), rien par défaut ; fiche par liste blanche (photo principale, nom, catégorie, état).
- **Recherche globale** : nom, marque, modèle, référence, code ; jamais de montant.
- **Corbeille** `coffre_jouets.jouet` : restauration, suppression définitive (médias, mouvements, prêts, proches).
- **Démonstration** `JeuDemoCoffre` : un coffre par enfant de démonstration (par le contrat), 5 proches, 28 jouets illustrés sur deux ans, un transfert, une sortie, un prêt en retard, deux fiches à compléter.
- **Routes** :
  - `GET /coffre-jouets` (accueil), `GET /coffre-jouets/jouets` (liste : vue, q, coffre[], proche[] (dont `direct`), mode[], occasion[], categorie[], etat[], statut[], marque[], modele, reference, annee_min/max, obtention[], prix|indicatif|valeur_min/max (ignorés sans `montants`), photo, notice, a_completer, affichage, tri, sens, page) ;
  - `GET /coffre-jouets/jouets/export` (CSV de la liste filtrée, permission `exporter`, montants seulement avec `montants`) ;
  - vues enregistrées du noyau, cible `coffre_jouets.jouets` ;
  - `GET /coffre-jouets/tableau-de-bord` (permission `montants` ; critères coffre[], annee[], occasion[], mode[], statut, mesure, empile, dimension, periode, duel_a, duel_b) et `GET /coffre-jouets/tableau-de-bord/export?graphique=proches|comparaison|occasions|modes|chronologie` (`montants` + `exporter`) ;
  - `GET /coffre-jouets/jouets/nouveau`, `POST /coffre-jouets/jouets`, `POST /coffre-jouets/transferer` (sélection, 100 au plus, tout ou rien) ;
  - `GET|POST /coffre-jouets/jouets/{code}`, `GET …/modifier`, `POST …/transferer|sortir|annuler-sortie|corbeille|medias`, `POST …/medias/{id}/principale|monter|descendre|supprimer` ;
  - `POST /coffre-jouets/jouets/{code}/public` (case « Proposer au public », `modifier`) ;
  - `GET /coffre-jouets/prets?onglet=en_cours|en_retard|rendus`, `GET /coffre-jouets/prets/nouveau?j[]=…`, `POST /coffre-jouets/prets` (j[], tiers_id ou proche_nom / proche_prenom, date_debut, retour_prevu, commentaire, retour=fiche ; tout ou rien), `POST /coffre-jouets/prets/{id}/retour|prolonger` (permission `preter`) ;
  - publiques : `GET /cj/j/{code}` (lien court : fiche interne, fiche publique ou connexion), `GET /public/coffre-jouets`, `GET /public/coffre-jouets/{code}`, `GET /public/coffre-jouets/{code}/photo` (ConsultationPubliqueMiddleware) ;
  - `GET /admin/coffre-jouets`, `POST /admin/coffre-jouets/coffres`, `POST /admin/coffre-jouets/coffres/{id}`, `POST /admin/coffre-jouets/prets` (durée proposée, paramètre `coffre_jouets.pret_duree`, 30 jours par défaut).
- **Permissions** `coffre_jouets.*` : `consulter` (Lecteur) ; `montants`, `creer`, `modifier`, `transferer`, `preter`, `sortir`, `corbeille`, `exporter` ([[contributeur]]) ; `gerer` (Gestionnaire). Montants et tableau de bord jamais au Lecteur ; le Lecteur voit qu'un jouet est prêté, jamais à qui.
- **`LiensTiersInterface`** : jouets offerts et prêtés sur la fiche d'un tiers ; prêt en cours = engagement qui retarde l'anonymisation.
- **`LiensEnfantsInterface`** : un coffre empêche la mise à la corbeille de l'enfant.
- **`ReferencesListesInterface`** : utilisations et fusion des valeurs de ses quatre listes.
- **Listes de valeurs** (migration) : `coffre_jouets.occasion`, `coffre_jouets.categorie`, `coffre_jouets.etat`, `coffre_jouets.motif_sortie`.
- **Qualité des tiers** (`qualites_tiers`, ADR 0055) : **Proche**.
- **Vocabulaire** (`vocabulaire`) : [[contributeur]] = « parent ».

## Consomme du noyau
Policy et rôles, `Courriels` (boîte d'envoi), `ConsultationPublique` et `ConsultationPubliqueMiddleware`, tâches planifiées, `JournalWriter` / `JournalLecteur`, `GestionTiers` et `TiersDepot` (proches, création rapide avec contrôle des doublons), `ListeDepot`, `PhotoService` (trois types d'entité : `coffre_jouets.jouet`, `.visuel`, `.notice`), corbeille, démonstration, aide, **référentiel commun des enfants** (contrat `EnfantsInterface`, fourni par le module Famille, ADR 0056 ; aucune dépendance déclarée : sans Famille, seul le coffre Commun existe).

## Règles propres — arbitrées
- Seuls le nom commercial et le coffre sont obligatoires ; une fiche sans photo, catégorie, prix ni origine est « à compléter ».
- Plusieurs proches pour un jouet : prix réparti à parts égales par défaut (le reste au premier), répartition saisissable (somme = prix) ; si le prix ou les proches changent ensuite, retour aux parts égales avec un avertissement. Proches = personnes ; sans proche, « Achat direct » (exclusif).
- Un coffre appartient à un enfant ou à l'espace « Commun », pas à un foyer ; un seul coffre actif par enfant ; un coffre non vide ne s'archive pas.
- « Prêté » se déduit d'un prêt en cours ; l'écart prix indicatif − prix d'acquisition est calculé, jamais saisi.
- Transfert : garde le coffre initial, mouvement + journal ; refusé vers le même coffre ou pour un jouet sorti. Sortie refusée si prêté ; annulation avec motif, retour au coffre (ou au Commun s'il est archivé).
- Données familiales : rien n'est visible sans connexion, sauf la consultation publique minimale des jouets proposés, fermée par défaut.
- Prêt : un seul en cours par jouet (index unique), pas de réservation, tout ou rien pour une sélection ; l'état au retour devient l'état du jouet ; un jouet prêté cesse d'être proposé au public.
- Export CSV seulement (JOU-03). Aucune lecture d'une table, d'un dépôt (`Infrastructure/`), d'un contrôleur ni d'un gabarit d'un autre composant (`CLAUDE.md §3`).

## Prévu (tâches suivantes)
- Notices en PDF : quand CORE-65 (documents PDF du noyau) sera livré ; en attendant, notices en images.

## Tenir ce fichier à jour
Dans la même PR que tout changement d'une déclaration de `Module.php` ou de `module.json` (route, permission, espace, tâche, service, dépendance, effet).
