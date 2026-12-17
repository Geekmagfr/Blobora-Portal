# ADR 0060 — Coffre documentaire chiffré dans le noyau, visionneuse 3D dans le module

**Statut :** proposé (principe décidé par Eric le 17/12/2026 ; mise en œuvre à valider dans CORE-67) · **Date :** 17/12/2026

## Contexte

Le module Maison & Patrimoine (ID-48) a besoin d'un coffre pour des documents sensibles et d'une visionneuse 3D. ID-11 (coffre administratif et santé) demande le même coffre ; ID-45 (domotique) demande aussi de la 3D.

Aujourd'hui, `FichierService` n'accepte que des images et les ré-encode. `StockageModuleService` (ADR 0059) range d'autres formats, sans chiffrement. Le `Chiffreur` chiffre de courts secrets, entièrement en mémoire, avec une clé dérivée de `app.cle`.

## Options

1. **Coffre dans le noyau, 3D dans le module.**
2. **Les deux dans le noyau** : pas de reprise plus tard, mais un contrat 3D conçu sans second usage réel.
3. **Les deux dans le module** : noyau inchangé, mais du chiffrement dupliqué dans chaque module.

## Décision

Option 1.

- Le **coffre documentaire** est un service du noyau (**CORE-67**), après les documents PDF (**CORE-65**). Le noyau chiffre, range, sert et journalise ; le module apporte ses métadonnées et sa permission.
- La **visionneuse 3D** reste interne à Maison & Patrimoine. Si ID-45 est lancée, une nouvelle décision dira s'il faut l'extraire.

Exigences pour CORE-67 :

- chiffrement authentifié du contenu **et** du nom d'origine, avec un format versionné ; un fichier altéré est refusé ;
- clé dérivée de `app.cle`, propre à l'usage ; traitement par blocs, compatible avec la mémoire d'un hébergement mutualisé ;
- vérification du type avant chiffrement, aucune copie en clair conservée, aucune miniature en clair ;
- accès refusé par défaut, décidé par le module propriétaire ; document jamais public ; consultation et téléchargement journalisés ;
- sauvegarde, restauration et changement de `app.cle` documentés et testés.

## Conséquences

- ID-11 pourra réutiliser le coffre sans dépendre de Maison & Patrimoine.
- Le coffre-fort de la maison (MAI-03) attend deux tâches du noyau ; la version 1.0.0 du module n'en dépend pas.
- **Perdre `app.cle` (`var/config.php`) rend les documents définitivement illisibles.** La sauvegarde doit comprendre ce fichier, et l'écran du coffre doit le rappeler.
- Le chiffrement protège une copie des fichiers ou de la base. Il ne protège pas d'une personne qui contrôle le serveur, puisque la clé s'y trouve.
- Pas de recherche dans le contenu des documents : un index en clair annulerait la protection.
