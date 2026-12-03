# ADR 0040 — Mises à jour depuis l'interface : archives authentifiées, opération par étapes, secours autonome

- **Statut :** accepté (phase 48, validé par Eric le 03/12/2026, PR #59)
- **Date :** 3 décembre 2026
- **Spécification :** `docs/specifications/mises-a-jour.md`

## Contexte

Depuis la phase 47, le portail sait qu'une version existe, mais il ne sait pas l'installer. Sur un hébergement mutualisé sans shell, remplacer les fichiers par FTP est long et fragile. Le moteur doit donc fonctionner dans plusieurs limites : 30 secondes par requête, pas de cron fiable, pas de commande système. Il doit aussi garantir que seul du code publié par le projet (ou par un auteur approuvé) arrive sur le serveur, et toujours pouvoir revenir à l'état d'avant, même si le nouveau code ne démarre pas.

Décisions d'Eric du 03/12/2026 :
- jamais de mise à jour automatique ;
- retour arrière automatique en cas d'échec, plus un bouton de retour à la version précédente pendant 7 jours ;
- portail et modules mis à jour ensemble quand la compatibilité l'exige.

## Décision

- **Authenticité d'une archive par deux contrôles** :
  - son SHA-256 et sa taille sont inscrits dans le catalogue, qui est signé (Ed25519, phase 47) ;
  - un `signature.json` signé est placé dans l'archive (format de la phase 43) et vérifié après extraction dans une zone de préparation, avant toute copie.

  Aucune nouvelle cryptographie et aucune dépendance : `sodium` et `ZipArchive` suffisent.
- **Opération en étapes courtes** (préparer, maintenance, sauvegarder, remplacer, migrer, vérifier, terminer) :
  - chaque étape est une requête de moins de 20 s, enchaînée par htmx ;
  - l'état de l'opération est gardé dans `var/mises-a-jour/<opération>/etat.json`, pas en base, puisque la base peut être restaurée ;
  - un verrou garantit une seule opération à la fois ;
  - une opération interrompue reste suspendue en maintenance et peut être reprise ou annulée.
- **Remplacement par renommage de dossiers entiers** : l'ancien dossier part vers `var/sauvegardes/`, le nouveau arrive depuis la zone de préparation. Deux versions ne sont jamais mélangées dans un même dossier, et le retour arrière se fait par le renommage inverse.
- **Migrations dans une nouvelle requête**, qui charge donc le nouveau code.
- **Sauvegarde de la base par lots**, en PHP, compressée, gardée 7 jours (3 au plus).
  - Le retour arrière restaure la base, car MariaDB n'annule pas une modification de structure dans une transaction.
  - Le journal est exporté puis réinséré, ce qui préserve la règle « ajout seul ».
- **Fichier de secours autonome**, sans dépendance :
  - copié depuis la version en place vers la zone de l'opération ;
  - appelé par une garde placée en tête de `public/index.php` (contrat stable, testé) quand une opération est en cours et que la requête porte son jeton ;
  - il restaure le code et la base même si le nouveau code ne démarre plus.
- **Exception assumée à « aucune requête réseau pendant une requête utilisateur »** : le téléchargement des archives, lancé explicitement par l'administrateur, uniquement vers des adresses lues dans un catalogue vérifié.
- **Garde-fous** :
  - désactivé pour une installation par Git et par `'mises_a_jour' => ['installer' => false]` ;
  - réservé à la permission `core.mises_a_jour.installer` (administrateur), avec réauthentification ;
  - garde-fous d'archive : un seul dossier racine, pas de `..` ni de lien symbolique, taille et nombre de fichiers bornés.

## Conséquences

- Mettre à jour sur un mutualisé devient un clic, avec sauvegarde et retour arrière.
- Le noyau doit pouvoir écrire dans ses propres dossiers. Si ce n'est pas le cas, le contrôle préalable le dit, et la procédure manuelle reste documentée.
- `public/index.php` porte un contrat stable (la garde de secours) que toutes les versions doivent respecter.
- Le portail est indisponible pendant l'opération, quelques minutes en général.
- La mise à jour réelle doit être testée sur un vrai mutualisé avant la sortie de la phase 50.

## Options écartées

- **Mises à jour automatiques** (même des correctifs) : refusées par Eric le 03/12/2026.
- **Signature détachée `.sig` par archive** : un fichier de plus à téléverser hors ligne. `signature.json` dans l'archive suffit et existe déjà pour les modules tiers.
- **Copie fichier par fichier par-dessus l'ancienne version** : mélange de versions en cas d'interruption, retour arrière incertain. Gardée seulement en repli quand le renommage est impossible (autre disque).
- **Opération en une seule requête** : dépasse les 30 s des mutualisés.
- **Retour arrière par migrations « descendantes »** : chaque migration devrait savoir s'annuler, ce qui est fragile et jamais testé à l'usage. La restauration de la sauvegarde est plus sûre.
- **Requête de contrôle en boucle locale** (le serveur s'appelle lui-même) : souvent bloquée sur les mutualisés. La vérification se fait dans une requête du navigateur.
