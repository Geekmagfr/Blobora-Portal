# ADR 0037 — Modules tiers : emplacement, niveaux de confiance, catalogue signé

- **Statut :** accepté (phase 40, validé par Eric le 28/11/2026)
- **Date :** 28 novembre 2026

## Contexte

Eric a décidé le 28/11 d'ouvrir le portail aux modules d'autres auteurs. Un module PHP s'exécute avec tous les droits du portail : PHP n'offre pas de bac à sable. Le portail doit donc rendre la confiance visible et la laisser à l'administrateur. Il faut aussi annoncer les nouvelles versions sans permettre qu'un tiers falsifie ou rejoue cette annonce.

## Décision

- **Emplacement** : modules officiels dans `src/Modules/`, modules tiers dans `extensions/<id>/`, hors de `src/` (une mise à jour du noyau ne les écrase pas), protégés du web par `.htaccess`. Le noyau leur enregistre un chargeur PSR-4 minimal (pas de Composer sur l'hébergement cible).
- **Identifiants réservés** pour les modules officiels existants et annoncés (`core`, `stock`, `caisse`, `adherents`, `messagerie`, `aide`, `dons`, `vestiaire_enfants`), refusés pour un module tiers.
- **Trois niveaux** : Officiel, Tiers vérifié (signé par une clé d'auteur approuvée par l'administrateur), Tiers non signé. Activer un module tiers demande une réauthentification et une acceptation explicite, journalisées. `MODULES_TIERS = false` les interdit.
- **Signatures Ed25519** vérifiées par l'extension native `sodium` (aucune dépendance ajoutée). La clé privée du projet reste sur le poste du mainteneur, jamais dans GitHub.
- **Catalogue des versions en hébergement mixte** : publié par la CI sur GitHub Releases ; `noyau.json` liste des URL essayées dans l'ordre (d'abord `https://portail-asso.geekmag.fr/catalogue.json`, puis l'URL de téléchargement direct de GitHub, jamais l'API GitHub, limitée en requêtes par adresse IP). Le catalogue porte une date d'expiration et un numéro de séquence ; un catalogue expiré ou plus ancien que le dernier accepté est refusé (anti-rejeu).
- Vérification une fois par jour par tâche planifiée, jamais pendant une requête utilisateur, désactivable (`MISES_A_JOUR_VERIFIER = false`).

## Options écartées

- Exécuter les modules tiers dans un processus séparé : impossible sur un hébergement mutualisé.
- Catalogue sur GitHub seul : dépendance à un seul fournisseur et envoi de l'adresse IP de chaque portail hors UE. Catalogue sur le domaine seul : plus de mises à jour visibles si le domaine tombe.
- Faire confiance au transport HTTPS sans signature : ne protège ni d'un compte compromis ni d'un rejeu.

## Réalisation (phase 43)

- **Rien n'est exécuté avant l'acceptation** : seuls `module.json` et `icone.svg` (assaini) sont lus ; le chargeur PSR-4 n'est enregistré, et `src/Module.php` inclus, qu'après acceptation.
- **Acceptation par version** (`modules.tiers_accepte_version`) : une nouvelle version déposée n'est pas chargée avant une nouvelle acceptation.
- **Signature d'un module** : `signature.json` (empreintes SHA-256 de tous les fichiers + signature Ed25519), écrit par `bin/catalogue signer-module`. « Vérifié » = signature valide par une clé de `modules_auteurs_confiance` non retirée.
- Configuration : `'modules' => ['tiers' => false]` dans `var/config.php`.
- Reporté au jalon 9 : copie des ressources `public/` d'un module tiers vers `public/assets/modules/<id>/` (avec l'installation d'archives).

## Conséquences

- Phases 43 (modules tiers) et 44 (catalogue). L'installation d'une archive signée reste au jalon 9.
- Tables `modules` et `modules_auteurs_confiance` dans le noyau.
