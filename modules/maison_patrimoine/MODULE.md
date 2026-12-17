# MODULE.md — Maison & Patrimoine (`maison_patrimoine`, préfixe MAI)

**Version :** aucune (code à créer par MAI-02) · **Dépend de :** aucun module · **Code prévu :** `src/Modules/Maison_patrimoine/` · **Tables prévues :** `maison_patrimoine_*`
Rôle : suivi d'une maison familiale — chantiers et coûts, photos Avant / Après, documents, entretien, sinistres, charges, énergie, crédit, relevés et maquette 3D, livrés par étapes. Spéc. : `SPECIFICATION.md` (ce dossier). Origine : idée ID-48.

Ce fichier décrit ce qui est **prévu** pour la version 1.0.0 ; MAI-02 le remplace par les déclarations réelles.

## Exposera au noyau (MAI-02)
- **Espace** « Maison & Patrimoine » (`/maison-patrimoine`) ; réglages dans *Administration → Maison & Patrimoine*.
- **Accueil** : tuile (chantiers en cours, prochain jalon) ; « À faire » (jalons en retard ou proches) ; actions rapides « Ajouter un chantier », « Ajouter des photos » ; recherche globale sans montant.
- **Permissions** `maison_patrimoine.*` : `consulter` (Lecteur) ; `creer`, `modifier`, `corbeille` ([[contributeur]]) ; `finances`, `gerer` (Gestionnaire) ; puis `coffre` (Gestionnaire, MAI-03).
- **Corbeille** et **démonstration** des chantiers ; `LiensTiersInterface` ; `ReferencesListesInterface`.
- **Qualités des tiers** : Artisan, Assureur, Notaire, Établissement prêteur. **Vocabulaire** : [[contributeur]] = « parent ».
- Aucune page publique.

## Consommera du noyau
Policy et rôles, JournalWriter, tiers, listes de valeurs, champs personnalisés, PhotoService, corbeille, démonstration, aide ; puis documents PDF (CORE-65), coffre documentaire chiffré (CORE-67), Chiffreur et planificateur.

## Règles propres — arbitrées (Eric, 17/12/2026)
- Aucun montant pour un Lecteur ou un [[contributeur]] : `finances` est réservée aux gestionnaires et administrateurs.
- Coffre-fort ouvert aux gestionnaires et administrateurs ; chiffré par le noyau, jamais par le module.
- La visionneuse 3D reste dans le module jusqu'au lancement d'ID-45 (ADR 0060).

## Tenir ce fichier à jour
Dans la même PR que tout changement d'une déclaration de `Module.php` ou de `module.json` (route, permission, espace, tâche, service, dépendance, effet).
