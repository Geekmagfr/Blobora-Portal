# ROADMAP.md — Plan de développement

**Projet :** Blobora · **Version :** 1.0 — 15 novembre 2026

Le développement avance par **jalons** (versions utilisables par les bénévoles) découpés en **phases** (une branche Git, une pull request, une validation d'Eric sur le VPS). Les critères d'acceptation de chaque phase sont dans `ACCEPTANCE_TESTS.md`. Règles de travail : `CLAUDE.md`.

Légende d'état : ☐ à faire · ◐ en cours ou en revue · ☑ validé et fusionné.

---

## Phase 0 — Analyse et architecture  ☑ (15 novembre 2026)

Livrables : `SPECIFICATION.md` v2.1, `ARCHITECTURE.md` v1.1 (ADR 0001–0013), `DATABASE.md` v1.1, `CLAUDE.md`, `SECURITY.md`, `INSTALLATION.md`, `ROADMAP.md`.
Décisions : portail multi-modules à authentification unique ; monolithe modulaire PHP 8.4 / MariaDB ; rôles globaux ; codes lisibles dans les URL ; Git sur VPS pour les tests, archive pour la distribution ; AGPLv3.

---

## Jalon 1 — Le portail et le stock existent

Objectif : installer le portail sur le VPS, se connecter, créer des vélos et des accessoires, les retrouver, les déplacer, tout tracer, exporter. Première utilisation réelle possible (inventaire initial).

| Phase | Branche | Contenu | Critère de sortie |
|---|---|---|---|
| 1 ☑ | `phase-01-socle` | Structure `src/Core` + `src/Modules`, `composer.json`, autoload, configuration, routeur, middlewares, Twig, PDO, système de migrations par composant, `ModuleRegistry`, journalisation technique, gestion des erreurs, `docker-compose.yml`, `bin/console`, `deploy.sh`, CI (tests + PHPStan) | `docker compose up` sert une page ; `bin/console migrate` crée `migrations` ; CI verte |
| 2 ☑ | `phase-02-installation` | Assistant web : prérequis, test SQL, administrateur, nom de l'association, option démo (vide à ce stade), exécution pas à pas reprenable, `installed.lock` ; `bin/console install` ; page de maintenance quand des migrations attendent (mise à jour par `deploy.sh` / console) | Installation complète sur le VPS sans ligne de commande ; relance refusée ; maintenance puis retour à la normale après `deploy.sh` |
| 3 ☑ | `phase-03-authentification` | Connexion / déconnexion, sessions persistantes en base (durée réglable, illimitée par défaut), CSRF, limitation des tentatives, 4 rôles globaux, `Policy`, permissions agrégées des modules, gestion des comptes (créer, modifier, désactiver, mot de passe provisoire, déconnecter les appareils, anonymiser), gabarit du portail et menu par module, paramètres (association, durée de session), **écran web de mise à jour avec réauthentification** (venu de la phase 2) | Test automatisé : un lecteur reçoit 403 sur toute route d'écriture ; anonymisation conserve le journal |
| 4 ☑ | `phase-04-journal-fichiers-parametres` | `JournalWriter` (ajout seul, même transaction), historique de fiche et journal admin, service fichiers (upload, `finfo`, ré-encodage, EXIF, miniatures, contrôleur `/media`), table `parametres`, écran paramètres, tâches planifiées (`/cron/{jeton}`, mode paresseux) | Photo de smartphone acceptée, redimensionnée, sans EXIF ; journal non modifiable par l'application |
| 5 ☑ | `phase-05-stock-referentiels` | Module Stock : `Module.php`, migrations `stock/0001`, `0002` (valeurs par défaut), familles, catégories, lieux, listes de valeurs (états, destinations…), écrans d'administration de ces listes (désactivation, fusion), activation d'un module depuis les paramètres | Les listes sont administrables par un gestionnaire, immuables pour un bénévole |
| 6 ☑ | `phase-06-objets` | Fiche objet (noyau de champs fixes), code séquentiel, consultation / édition / annulation, verrouillage optimiste, photos, commentaire, création = entrée, action **Déplacer**, historique de fiche, recherche globale, filtres combinables, pagination, liste mobile | Critères Jalon 1 de `SPECIFICATION.md §26` sauf export |
| 7 ☑ | `phase-07-export-tableau-de-bord` | Export CSV des listes filtrées, tableau de bord cadre (widgets déclarés par module) avec indicateurs Stock de base, page « À propos » (versions noyau et modules, licence) | Export ouvert dans LibreOffice ; **version 0.1.0 taguée** |

---

## Jalon 2 — L'atelier travaille

Objectif : prêter, réparer, consommer des pièces, accueillir les vélos des adhérents, vendre et sortir du stock.

| Phase | Branche | Contenu | Critère de sortie |
|---|---|---|---|
| 8 ☑ | `phase-08-tiers` | Entité Tiers (noyau) : personnes et organisations, qualités, fiche avec ses liens, recherche, lien compte ↔ tiers, consentement, anonymisation manuelle | Un tiers anonymisé ne casse aucune référence |
| 9 ☑ | `phase-09-objets-confies` | Nature de détention, propriétaire, flux « vélo confié » (dépôt → en cours → à récupérer → rendu), action **Rendre au propriétaire**, contrainte « confié ≠ prêtable/vendable » | Scénario atelier participatif complet |
| 10 ☑ | `phase-10-prets` | Prêts multi-lignes, réservations, retours partiels, états départ/retour, caution, prolongation, exclusivité garantie par `UNIQUE(objet_actif_id)`, retards sur le tableau de bord, actions **Prêter** / **Retour** | Second prêt sur le même objet refusé, y compris en concurrence |
| 11 ☑ | `phase-11-interventions` | Interventions (type, priorité, statut, bloquante, demandeur, intervenant), vue Atelier, action **Signaler un problème**, proposition d'intervention au retour dégradé, mise à jour de l'état à la clôture | Vue Atelier utilisable sur tablette |
| 12 ☑ | `phase-12-articles` | Articles en quantité, quantités par lieu, mouvements (entrée, sortie, ajustement, transfert), **consommation depuis une intervention**, seuils d'alerte, récupération de pièces sur un objet | Stock décrémenté dans la même transaction que l'intervention |
| 13 ☑ | `phase-13-sorties-ventes` | Sorties définitives (vente, don, destruction, perte, transfert), prix, acquéreur, archives consultables, action **Vendre / Sortir**, `disponibilite_cache` complet et outil de vérification | Fiche vendue archivée avec prix et acquéreur ; **version 0.2.0** |

---

## Jalon 3 — L'association s'organise

| Phase | Branche | Contenu | Critère de sortie |
|---|---|---|---|
| 14 ☑ | `phase-14-champs-personnalises` | `champs_definitions` (noyau), validation par type, rendu consultation/édition, rattachement famille/catégorie, verrouillage du type, index fonctionnels pour les champs filtrables, visibilité publique, champs système déclarés | Champ ajouté → visible, filtrable, exporté ; type verrouillé dès une valeur |
| 15 ☑ | `phase-15-regroupements-qr` | Ensembles et lots, prêt d'un ensemble, QR codes (fiche, regroupement), page d'impression simple | Un ensemble se prête en une opération |
| 16 ☑ | `phase-16-corbeille-vues` | Corbeille (noyau) avec rétention configurable et purge planifiée, restauration, suppression définitive protégée, gestion des références de fichiers, vues enregistrées | Fiche restaurée avec photos et historique |
| 17 ☑ | `phase-17-inventaire-rgpd` | Inventaire par lieu avec pointage et scan QR, écarts → ajustements ; RGPD : durées par qualité, liste « à anonymiser », export des données d'un tiers, `PRIVACY.md` | Inventaire d'un lieu bouclé ; **version 0.3.0** |

---

## Jalon 4 — Le portail s'ouvre

| Phase | Branche | Contenu | Critère de sortie |
|---|---|---|---|
| 18 ☑ | `phase-18-public-api` | Paramètre consultation publique, pages `/public/*`, masquage par champ, API `/api/v1/public/*`, cache HTTP, CORS, `API.md` | Test : aucune donnée non publique dans les réponses |
| 19 ☑ | `phase-19-plugin-wordpress` | `wp-plugin/portail-asso-wp` : réglages, shortcode `[pa_stock]`, bloc Gutenberg, cache, échappement | Vélos à vendre affichés sur le site WordPress de l'association |
| 20 ☑ | `phase-20-demo` | Jeu de données Stock complet (`is_demo`), SVG, bannière, chargement à l'installation ou sur base vide, suppression sécurisée | Désactivation ne supprime que `is_demo = 1` (test avec données mêlées) |
| 21 ☑ | `phase-21-maintenance` | Écran de maintenance : orphelins (rapport, délai de grâce), cohérence base ↔ fichiers, recalcul des disponibilités, exécutions des tâches, procédure de sauvegarde/restauration documentée | Rapport d'orphelins exact ; `INSTALLATION.md` complet |
| 22 ☑ | `phase-22-finalisation` | PWA (manifest, service worker statique), accessibilité RGAA, performances (index, pagination, cache), statistiques simples, revue de sécurité complète, `ACCEPTANCE_TESTS.md` rejoué, documentation finale, archive de distribution par GitHub Actions | **Version 1.0.0** publiée (noyau + Stock) |

---

## Jalon 5 — Le portail se connecte

Authentification unique vers les applications de l'association et module **Messagerie** relié à Nextcloud Talk (`modules/messagerie/SPECIFICATION.md`, ADR 0023 à 0025). Version **1.1.0**.

| Phase | Branche | Contenu | Critère de sortie |
|---|---|---|---|
| 23 ☑ | `phase-23-specification-messagerie` | Spécification : module Messagerie, fournisseur d'identité, groupes, événements diffusés ; ADR 0023–0025 ; critères du jalon 5 | Spécification validée par Eric |
| 24 ☑ | `phase-24-fournisseur-identite` | Noyau : fournisseur OpenID Connect sur `league/oauth2-server` (code + PKCE) et couche OpenID Connect du noyau (découverte, JWKS, jeton d'identité RS256, `userinfo`), clé de signature, Paramètres → Applications connectées, rôles autorisés ; recette automatisée contre un vrai Nextcloud avec `user_oidc` | Connexion à Nextcloud par le portail sur le VPS ; Lecteur refusé |
| 25 ☑ | `phase-25-groupes` | Noyau : groupes par rôle et groupes libres, transmis préfixés ; fin d'accès et déconnexion back-channel ; `INSTALLATION.md` (configuration de Nextcloud) | Changement de groupe visible dans Nextcloud à la connexion suivante ; compte désactivé déconnecté de Nextcloud |
| 26 ☑ | `phase-26-messagerie` | Noyau : événements diffusés (boîte d'envoi, réessais). Module Messagerie : réglages, robot Talk signé, diffusions, lien de menu ; événement Stock « objet confié » ; `PRIVACY.md` | Un objet confié enregistré publie un message dans la conversation choisie ; **version 1.1.0** |

---

## Jalon 6 — Le portail s'organise

Interface et ergonomie (maquettes validées par Eric le 26/11/2026, ADR 0026 et 0027). Versions **1.2.0** (phases 27–28), **1.2.1** (correctifs) et **1.3.0** (phase 29).

| Phase | Branche | Contenu | Critère de sortie |
|---|---|---|---|
| 27 ☑ | `phase-27-espaces-accueil` | Navigation par **espaces** déclarés par les modules ; **accueil du portail** (À faire réunis, actions rapides, tuiles, activité récente) ; tableau de bord du Stock déplacé dans son espace ; page **Administration** regroupée ; en-tête avec **recherche globale** et menu du compte ; fil d'Ariane ; **barre du bas** et pages Ajouter / Plus sur téléphone | Un bénévole trouve sur l'accueil ce qui l'attend, sans réglage dans son menu ; un nouveau module s'ajoute comme un espace sans toucher au noyau ; **version 1.2.0** |
| 30 ☑ | `phase-30-messagerie-integree` | **Talk affiché dans le portail** (cadre, barre du bas et en-tête gardés), connexion automatique par le portail, réglage et vérification de l'autorisation côté Nextcloud (ADR 0028) | Messagerie ouverte au téléphone sans quitter le portail ; **version 1.4.0** |
| 29 ☑ | `phase-29-ajout-rapide` | **Ajout rapide** d'un objet ou d'une pièce (aucun champ obligatoire, valeurs par défaut honnêtes, fiches « à compléter », photos multiples, « Enregistrer + un autre ») ; **galerie** et visionneuse plein écran (ADR 0027) | Un vélo enregistré au téléphone en quelques secondes ; les fiches à compléter visibles sur l'accueil ; **version 1.3.0** |
| 28 ☑ | `phase-28-installation-telephone` | Bandeau « L'app de l'asso sur votre smartphone » sur l'accueil (téléphone) : installation directe sur Android, marche à suivre sur iPhone ; masqué une fois installé ou après « Plus tard » | Portail installé sur un Android et un iPhone depuis le bandeau |

---

## Jalon 7 — L'association tient ses comptes

Encaissements sur le terrain, adhérents, annuaire, comptabilité dans **Paheko** auto-hébergé (`modules/adherents/SPECIFICATION.md`, ADR 0029 et 0030).

| Phase | Branche | Contenu | Critère de sortie |
|---|---|---|---|
| 31 ☑ | `phase-31-specification-adherents` | Spécification : modules Caisse et Adhérents, annuaire, passerelle Paheko ; ADR 0029–0030 ; critères du jalon 7 | Spécification validée par Eric |
| 32 ☑ | `phase-32-caisse` | Encaissements (ajout seul, pièces numérotées), caisses, annulation, remises en banque, soldes, lien vente Stock, export comptable CSV, tuiles et À faire | Un bénévole encaisse au téléphone ; le solde de caisse est exact ; **version 1.5.0** |
| 33 ☑ | `phase-33-adherents` | Tarifs, adhésion et renouvellement (12 mois glissants), statut, listes, « à renouveler », alerte dans le prêt | Adhérer, renouveler, annuler avec des dates exactes ; **version 1.6.0** |
| 34 ☑ | `phase-34-annuaire` | Annuaire des membres consenti (photo, texte, contacts choisis), retrait ; avatar Nextcloud si possible | Aucune fiche sans accord ; Lecteur refusé ; **version 1.7.0** |
| 35 ☑ | `phase-35-passerelle-paheko` | Installation de Paheko documentée, réglages, correspondance des comptes, envois sans doublon, contre-écritures, état des envois ; recette contre un vrai Paheko | Un encaissement donne une seule écriture dans Paheko, même après une panne ; **version 1.8.0** |

---

## Jalon 8 — Le portail s'explique

Aide en ligne : un module **Aide** qui affiche l'aide déclarée par le noyau et par chaque module (`modules/aide/SPECIFICATION.md`, ADR 0034 et 0035).

| Phase | Branche | Contenu | Critère de sortie |
|---|---|---|---|
| 36 ☑ | `phase-36-aide` | Lot 1 : contrat `dossierAide()` et `FournisseurAideInterface`, module Aide (compilation Markdown en mode sûr, filtrage par module et par rôle), centre d'aide `/aide`, bouton Aide et panneau de chaque écran, `bin/console aide:compiler` et `aide:verifier` ; articles du noyau, du Stock, de la Caisse, des Adhérents et de la Messagerie, au vouvoiement | Décocher un module retire son aide sans lien mort ; décocher l'Aide ne laisse aucun bouton ; chaque écran a son article ; **version 1.9.0** |
| 37 ☑ | `phase-37-nettoyage-noyau` | Chaque module nomme ses opérations du journal (`<module>.journal.types.*`, `LibellesJournal`) ; libellés manquants de la Caisse, des Adhérents et du noyau ajoutés ; textes du noyau qui citaient le Stock rendus neutres (application installée, installation, consultation publique) | Aucune opération du journal en clé brute (`LibellesJournalTest`) ; le noyau ne nomme que ses opérations ; **version 1.9.1** |
| 38 ☑ | `phase-38-bouton-ajouter` | **Correctif : bouton « Ajouter » de la barre du bas (mobile)**, signalé le 28/11 : le signe ➕ est un émoji gris posé sur le disque vert foncé, illisible. Le remplacer par une icône dessinée (SVG) blanche et contrastée, vérifier le contraste (RGAA, 3:1 minimum pour un composant) en thème clair et sombre | Icône lisible sur téléphone ; contraste mesuré ≥ 3:1 ; capture avant / après |
| 39 ◐ | `phase-39-parametres-generaux` | **Refonte de Administration → Paramètres généraux** (`docs/specifications/parametres-generaux.md`, maquettes `docs/maquettes/parametres-generaux/`) : sommaire en tuiles avec valeur actuelle, sous-pages avec leur propre bouton Enregistrer (Association, Données et confidentialité, Connexion, Exports, Modules), tâches automatiques déplacées dans Maintenance en cartes avec résultats rédigés, durées de conservation en tableau, logo avec aperçu, titre cohérent | Maquettes validées par Eric avant tout code ; page de sommaire sans défilement sur ordinateur ; aucune perte de réglage ; **version 1.10.0** |
| — ☐ | à placer | Lot 2 : recherche, FAQ (et FAQ publique : page, API, shortcode WordPress), glossaire, « Quoi de neuf », aide d'état vide, aide de champ | voir `modules/aide/SPECIFICATION.md` §9 |
| — ☐ | à placer | Lot 3 : contenus locaux de l'association, vote d'utilité, recherches sans résultat, mise en cache hors ligne | voir `modules/aide/SPECIFICATION.md` §9 |

---

## Jalon 9 — Le portail se met à jour et se personnalise

Idées retenues le 28/11 après comparaison avec les extensions de Paheko (modules Brindille et plugins PHP). Chaque ligne demande d'abord une spécification et une ADR, puis une validation d'Eric. Mises à jour : spécifiées en phase 48 (`docs/specifications/mises-a-jour.md`) ; personnalisations : à spécifier après la phase 53.

| Phase | Branche | Contenu | Critère de sortie |
|---|---|---|---|
| 48 ☑ | `phase-48-specification-mises-a-jour` | **Spécification des mises à jour depuis l'interface** (`docs/specifications/mises-a-jour.md`), ADR 0040 (moteur : archives authentifiées, étapes, sauvegarde, secours) et 0041 (modules officiels publiés séparément). Décisions du 03/12 : jamais automatique ; retour arrière automatique et pendant 7 jours ; modules officiels séparés, téléchargés par l'assistant ; portail et modules mis à jour ensemble si nécessaire ; modules tiers mis à jour et téléversés, signés seulement | Spécification et ADR validées par Eric |
| 49 ☑ | `phase-49-modules-autonomes` | Chaque module officiel regroupé dans son dossier, chargeur PSR-4 du noyau, une archive signée par composant, catalogue avec empreintes, `bin/catalogue publier` et `renouveler`, extraction prudente des archives | Les 5 modules fonctionnent depuis leur seul dossier ; aucune donnée ne bouge ; **version 1.18.0** |
| 50 ☑ | `phase-50-mise-a-jour-noyau` | Moteur d'opération par étapes, contrôles, maintenance, sauvegarde, retour arrière automatique, secours autonome ; mise à jour du portail seul ; `bin/essai-mise-a-jour` pour l'essai réel sur le VPS | Mise à jour réelle sur un mutualisé sans shell ; échec simulé → état d'avant ; **version 1.20.0** |
| 51 ☑ | `phase-51-mise-a-jour-modules` | Mise à jour d'un module, plan combiné, **Tout mettre à jour**, onglet Disponibles, étape Modules de l'assistant d'installation | Module mis à jour seul ; portail + module incompatible ensemble ; **version 1.21.0** |
| 52 ☑ | `phase-52-retour-version-precedente` | **Revenir à la version précédente** (7 jours), journal réinséré, sauvegardes dans Maintenance | Retour réel après une mise à jour réussie ; **version 1.22.0** |
| 53 ☑ | `phase-53-modules-tiers-televersement` | Mise à jour des modules tiers depuis le catalogue de leur auteur ; **Ajouter un module** par téléversement (signé seulement) | Archive non signée ou d'un inconnu refusée ; **version 1.23.0** |
| — ☐ | à placer | **Spécification des personnalisations sans code, à la manière de Brindille** : gabarits modifiables par l'association dans un langage sûr (sans PHP, sans réseau, sans écriture de fichier, sans accès aux secrets) : reçus, étiquettes, textes des courriels et des pages publiques, snippets à des endroits prévus des fiches ; modifications conservées lors des mises à jour, avec « remettre à l'état d'origine », export et import | Spécification et ADR validées : langage choisi (Twig en bac à sable ou autre), périmètre, droits |
| — ☐ | à placer | **Éditeur de gabarits** dans l'interface, selon la spécification | Un trésorier modifie un reçu sans développeur ; la mise à jour du module conserve sa modification |

---

## Jalon 10 — Gestion des modules façon « Extensions » de Paheko (à valider)

Spécification : `docs/specifications/modules.md` (proposée le 28/11/2026). Ce jalon passe **avant** le jalon 9, dont il pose les fondations : manifeste `module.json`, version propre à chaque module, catalogue signé. Décisions du 28/11 : « Modifier le code » devient **Personnaliser** (gabarits sûrs, jalon 9) ; ce jalon **détecte** les nouvelles versions sans les installer ; modules **tiers** acceptés (dossier `extensions/`, niveaux de confiance) ; la présentation d'un module inactif reste lisible par l'administrateur.

| Phase | Branche | Contenu | Critère de sortie |
|---|---|---|---|
| 40 ☑ | `phase-40-specification-modules` | Spécification validée le 28/11, ADR 0036 (manifeste), 0037 (modules tiers), 0038 (Personnaliser), maquettes bureau et téléphone | Spécification, ADR et maquettes validées par Eric |
| 41 ☑ | `phase-41-manifeste-modules` | `module.json` + `icone.svg` des 5 modules, `noyau.json`, `ModuleAbstrait` lit le manifeste, `icone_module()` remplace les émojis, table `modules` + reprise, journal des activations, `modules:verifier` en CI ; outil `bin/catalogue` (clés, signature) et aide administrateur du catalogue (hébergement VPS + GitHub, hôte virtuel, clés) | Versions lues dans les manifestes ; aucune perte de l'état des modules ; **version 1.11.0** |
| 42 ☑ | `phase-42-page-modules` | Page Paramètres → Modules en cartes : badges, accès calculé, Ouvrir / Configurer / Documentation, activer et désactiver avec dépendances et conséquences, présentation d'un module inactif, page Réglages du Stock | Carte lisible sur téléphone ; désactivation qui montre ses conséquences ; **version 1.12.0** |
| 43 ☑ | `phase-43-details-lots-tiers` | Panneau Détails, actions par lot Activer / Désactiver, modules tiers (`extensions/`, chargeur PSR-4, confiance, réauthentification, Auteurs de confiance) | Module tiers d'exemple inactif et sans effet tant qu'il n'est pas accepté ; **version 1.13.0** |
| 44 ☑ | `phase-44-details-notes-de-version` | Panneau Détails : indicateur de volet repliable (triangle vers le bas, vers le haut une fois déplié) ; notes de version propres à chaque module (`versions.json`) tout en bas du panneau | Chaque module officiel a ses notes de version, à jour ; **version 1.14.0** |
| 45 ☑ | `phase-45-blobora` | **Blobora** : nom du produit (interface, À propos, espace de noms `Blobora\`, catalogue `blobora.geekmag.fr`) ; **noyau neutre** (rôle Contributeur, Nom du portail) ; **vocabulaire adaptable** (jetons `[[contributeur]]`, champ `vocabulaire` des manifestes, Paramètres › Vocabulaire) ; ADR 0039 | Sans module associatif, aucun « bénévole » ni « association » dans le noyau ; avec Adhérents, Stock ou Caisse, « Bénévole » revient ; l'administrateur choisit ses mots ; **version 1.15.0** |
| 46 ☑ | `phase-46-logo-blobora` | Logo Blobora : version vectorielle simplifiée (icône, petite icône, logo clair et sombre) dans `docs/marque/` ; favicon, icônes de l'appli (PWA), en-tête, connexion, installateur et page À propos ; icône du noyau dans la page Modules ; `TRADEMARKS.md` (nom et logo hors AGPL, demande de respect pour les forks) | Le logo reste lisible à 16 px ; un fork sait qu'il doit choisir son nom ; **version 1.16.0** |
| 47 ☑ | `phase-47-versions-disponibles` | Catalogue signé Ed25519 (`sodium`), tâche quotidienne, onglet Mises à jour, badges, « À faire » administrateur ; pas d'installation | Catalogue falsifié rejeté ; aucune requête réseau dans une requête utilisateur ; **version 1.17.0** |

---

## Jalon 11 — Le portail de la famille

Décision du 03/12/2026 : l'application **Garde-Robe** (gestion des vêtements des enfants entre plusieurs foyers, version bêta indépendante) devient le module officiel **Blobora: Vestiaire des enfants** (identifiant `vestiaire_enfants` ; décision du 04/12 : « vêtement » est trop générique, d'autres modules vestimentaires suivront, dont une garde-robe adulte), version 1.0.0. Les parents sont des comptes du portail (connexion unique, tous les rôles possibles) ; les enfants vivent dans le module ; les droits suivent les rôles de Blobora ; le noyau apprend à envoyer des courriels. Spécification : `modules/vestiaire_enfants/SPECIFICATION.md`.

| Phase | Branche | Contenu | Critère de sortie |
|---|---|---|---|
| 54 ☑ | `phase-54-courriels` | **Courriels du noyau** (ADR 0042) : boîte d'envoi dans la transaction métier, envoi après la réponse puis tâche planifiée, Paramètres généraux → Courriels (SMTP ou fonction de l'hébergement, mot de passe chiffré, test, derniers envois), configuration par `var/config.php` | Courriel de test reçu sur le VPS ; écriture annulée → rien ne part ; mot de passe jamais lisible ; **version 1.19.0** |
| 55 ☑ | `phase-55-module-vetement` | **Module Blobora: Vestiaire des enfants 1.0.0** : reprise à l'identique des fonctions de Garde-Robe (enfants, vêtements, listes, prêts groupés, retour signalé et validé, rappels, perte, archivage, corbeille, ensembles et lots, liens courts et QR codes, étiquettes, demandes entre foyers, consultation publique, démonstration) aux standards Blobora | Scénario de garde alternée complet sur téléphone ; un Lecteur ne modifie rien ; la démo se supprime sans toucher aux données réelles |
| 56 ☑ | `phase-56-vestiaire-enfants-gestion-enfants` | Enfants gérés depuis le vestiaire : chaque parent gère ceux de son foyer, les gestionnaires tous ; corbeille pour un enfant sans vêtement ; raccourcis Enfants et Réglages | Un parent ajoute et archive les enfants de son foyer sans voir ceux des autres ; **module 1.1.0** |

---

## Jalon 12 — Le portail connaît son environnement

Spécification : `docs/specifications/environnements.md` (décisions d'Eric du 04/12/2026, ADR 0043). Chaque portail déclare dans `var/config.php` s'il est la **production** ou une copie d'essai (**pré-production, recette, qualification, développement**). Hors production, le noyau ne laisse partir aucun effet réel (courriels redirigés, Paheko et Talk retenus, documents « SPÉCIMEN ») et affiche un bandeau de couleur (orange, bleu, violet). Les portails existants déclarent leur environnement une fois, à l'écran de mise à jour.

| Phase | Branche | Contenu | Critère de sortie |
|---|---|---|---|
| 57 ☑ | `phase-57-specification-environnements` | Spécification, ADR 0043, `ROADMAP.md`, `ARCHITECTURE.md §1`, `SPECIFICATION.md §22.6` | Validé par Eric |
| 58 ◐ | `phase-58-environnements-noyau` | Mode d'exécution `app.env` conservé tel quel, nouvelle notion `EnvironnementPortail` ; clé `environnement`, `GardeEnvironnement` ; installateur, étape de l'écran Mettre à jour (message d'information), `environnement:declarer` ; bandeau et préfixes ; Paramètres, Maintenance, « À faire » ; courriels redirigés, boîte d'envoi `retenu`, `noindex` ; aide | VPS déclaré en recette : aucun courriel ni message Talk ne sort, bandeau bleu partout ; un portail en production se comporte comme avant ; **version 1.24.0** |
| 59 ◐ | `phase-59-environnements-modules` | Champ `effets` des manifestes, panneau Détails, passerelle Paheko, filigrane SPÉCIMEN de la Caisse, données d'essai du Stock, guide `DEVELOPPER_UN_MODULE.md` | Encaissement en recette jamais transmis à Paheko ; pièce de caisse en filigrane ; **version 1.25.0** |
| — ☐ | à placer | Détection d'une base copiée depuis la production (spécification §9) | Base de production restaurée sous une autre adresse : effets retenus jusqu'à confirmation |

---

## Jalon 13 — Mot de passe oublié et invitations

Spécification : `docs/specifications/mot-de-passe-oublie.md` (décisions d'Eric du 04/12/2026, ADR 0044). Quand les courriels sont actifs, chacun peut recevoir un lien pour choisir un nouveau mot de passe (identifiant ou adresse, lien valable 1 heure, connexion directe ensuite, administrateurs compris) ; une alerte part à chaque changement de mot de passe ; l'administrateur peut inviter une personne à choisir elle-même son premier mot de passe. Le mot de passe provisoire reste disponible.

| Phase | Branche | Contenu | Critère de sortie |
|---|---|---|---|
| 60 ☑ | `phase-60-specification-mot-de-passe-oublie` | Spécification, ADR 0044, `SPECIFICATION.md §17`, `SECURITY.md §1`, `DATABASE.md`, `ARCHITECTURE.md §1` | Validé par Eric |
| 61 ☐ | `phase-61-mot-de-passe-oublie` | Table `jetons_reinitialisation`, nature des tentatives, pages publiques, courriel du lien effacé après envoi, connexion directe, alertes à chaque changement, repère « sans adresse », purge, aide | Sur le VPS : lien reçu, mot de passe changé, connecté directement, autres appareils déconnectés, alerte reçue ; compte inconnu → même réponse ; **version mineure suivante** |
| 62 ☐ | `phase-62-invitations` | Choix « invitation » ou « mot de passe provisoire » à la création d'un compte, courriel d'invitation (7 jours), état et **Renvoyer l'invitation** dans Comptes, aide | Une personne invitée choisit son mot de passe sans que l'administrateur le connaisse ; **version mineure suivante** |

---

## Jalon 14 — Le catalogue se gère depuis le portail

Spécification : `docs/specifications/catalogue-blobora.md` (décisions d'Eric du 04/12/2026, ADR 0045 à 0047). Un module peut se réserver à certains environnements (champ `environnements` du manifeste) ; hors de ceux-ci, le noyau le marque Indisponible et n'en charge rien. Premier usage : le module **Gestion du catalogue** (`catalogue_blobora`), non distribué et indisponible en production, qui publie et renouvelle le catalogue officiel depuis le Blobora local du mainteneur, et contresigne les modules d'autres auteurs avec une clé de revue (« Vérifié par Blobora »). Dépend du jalon 12.

| Phase | Branche | Contenu | Critère de sortie |
|---|---|---|---|
| 63 ☑ | `phase-63-specification-catalogue` | Spécification, ADR 0045 à 0047, `ROADMAP.md`, `ARCHITECTURE.md §1`, `SPECIFICATION.md §22.7`, `DATABASE.md §21` | Validé par Eric |
| 64 ◐ | `phase-64-environnements-et-revue-noyau` | Champ `environnements` (registre, installation, Maintenance, Détails, `modules:verifier`), champ `distribue`, effet `PUBLICATION_CATALOGUE`, `cle_revue` et champ `revues` de `signature.json`, niveau « Vérifié par Blobora », `versions_retirees` du catalogue, service `planificateur` du `docker-compose.yml`, guide, aide | En production, un module réservé est Indisponible et ne charge rien ; archive contresignée acceptée par un portail ancien et marquée « Vérifié par Blobora » par le nouveau ; **version mineure suivante** |
| 65 ☐ | `phase-65-module-catalogue` | Module `catalogue_blobora` 1.0.0 : Paramètres (clés, accès, mémorisation en option, message d'information), Tableau de bord, Publier une version (GitHub et SFTP, vérification, reprise), Renouveler et tâche quotidienne dès J-10, « À faire », Clés, journal, aide | Publication réelle et renouvellement automatique depuis le poste ; les deux adresses identiques et vérifiées |
| 66 ☐ | `phase-66-revue-modules` | Revue de modules (rapport, différences, essai, contresignature, refus), Auteurs revus, Versions publiées et retrait, Compatibilité et simulation ; module 1.1.0 | Module d'un autre auteur contresigné puis installé « Vérifié par Blobora » sur le VPS ; version retirée signalée |

---

## Jalon 15 — Un véritable intranet familial (idées)

Idées notées par Eric le 05/12/2026 pour un usage **portail de famille**, dans le prolongement du jalon 11 (Vestiaire des enfants, garde alternée). À ce stade : **aucune spécification fonctionnelle ni technique, aucune phase attribuée**. Chaque idée demandera d'abord une spécification et une validation d'Eric ; certaines pourront être regroupées dans un même module.

### Nouveaux modules

| Idée | Contenu envisagé |
|---|---|
| **Chat enfant** | Messagerie pour les enfants, sur le modèle de l'application Xooloo Messenger Kids. Emplacement à préciser (« À mettre dans… » : note incomplète). |
| **Jouets** | Inventaire des jouets : prix, acheté neuf ou d'occasion, occasion de la réception (Noël, anniversaire…), offert par (papa, mamie…), enfant rattaché, catégorie (jeux de société, briques de construction…), date d'acquisition, date et cause de sortie (cassé, perdu, désintérêt) ; galerie photo, recherche, statistiques. |
| **Corvées et monnaie familiale** | Tableau des corvées en missions qui rapportent des points (ranger sa chambre, lire 20 minutes, mettre la table, préparer son sac sans râler) ; **boutique de privilèges** où l'enfant dépense ses points dans un catalogue validé par les parents (choisir le film du vendredi, temps d'écran en plus, choisir le dîner, joker « pas de légumes »). Fonction jugée la plus engageante au quotidien. |

### Côté pratique

| Idée | Contenu envisagé |
|---|---|
| **Pass'Pass — Mission Départ** | Liste des affaires à emporter lors du changement de maison (doudou, cahier de liaison, médicaments, chargeur, devoirs), liée au planning de garde alternée ; l'enfant coche lui-même, animation à 100 % et points gagnés. |
| **Menus et liste de courses** | Chacun propose un plat de la semaine ; choisir un repas ajoute les ingrédients manquants à une liste de courses partagée. |
| **Coffre-fort administratif et santé** | Espace protégé : carnets de vaccination, tailles actuelles (lien avec le Vestiaire des enfants), numéros d'urgence, assurance scolaire, ordonnances. |
| **Argent de poche** | Mini-banque virtuelle : solde, épargne pour un objectif, bonus gagnés. |

### Côté ludique

| Idée | Contenu envisagé |
|---|---|
| **Roue du hasard** | Tirage au sort d'un jeu (filtré par âge ou durée), d'un film ou d'une sortie quand personne ne se décide. |
| **Tournois** | Extension d'une ludothèque (à rapprocher du module Jouets) : scores des parties, classements, badges à débloquer (« Maître du Monopoly », « 10 jeux testés », « Champion de la semaine »). |
| **Boîte à idées et sondages** | Propositions (vacances, activité du dimanche, thème d'anniversaire) et votes. |
| **Capsule temporelle** | Message, photo ou vidéo verrouillé jusqu'à une date choisie (par exemple les 18 ans d'un enfant), lien avec le site WordPress de la famille. |
| **Mur des citations** | Saisie très rapide, depuis l'accueil, des phrases drôles ou touchantes des enfants. |
| **Défi photo de la semaine** | Thème lancé le lundi (« une grimace », « quelque chose de bleu »…), chacun poste sa photo, album de la semaine. |
| **Journal des enfants** | Les enfants rédigent (validation parentale possible) : critiques de livres, films ou jeux (note sur 5 et trois lignes), blague du jour sur l'accueil. |
| **Énigmes et chasse au trésor** | Énigme ou code secret glissé sur l'accueil ; le premier qui trouve gagne un bonus ou un indice. |

### Pour lier le tout

| Idée | Contenu envisagé |
|---|---|
| **Profils personnalisés** | Avatar, couleur de thème de l'interface et « météo du jour » (content, fatigué, excité) visible sur l'accueil. |

---

## Jalons suivants — Nouveaux modules

| Étape | Contenu |
|---|---|
| Spécification Dons | `modules/dons/SPECIFICATION.md` : dons, reçus fiscaux numérotés et immuables (Cerfa), exports comptables |
| Module Dons | `src/Modules/Dons/`, tables `dons_*`, génération PDF des reçus |
| Transverses | Rappels e-mail (retours, cotisations), PDF (contrat de prêt, fiche d'intervention, étiquettes QR), import CSV, rôle par module, API d'écriture authentifiée, statistiques environnementales, multi-associations |

---

## Hors feuille de route tant que non spécifié

PWA hors ligne avec file d'actions ; synchronisation avec d'autres outils associatifs ; caisse / facturation ; visites guidées de l'aide.
