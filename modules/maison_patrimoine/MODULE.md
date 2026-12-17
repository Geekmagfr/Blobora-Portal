# MODULE.md — Maison & Patrimoine (`maison_patrimoine`, préfixe MAI)

**Version :** 1.0.0 · **Dépend de :** aucun module · **Code :** `src/Modules/Maison_patrimoine/` · **Script :** `public/assets/js/maison-patrimoine/comparateur.js` · **Tables :** `maison_patrimoine_*` (DATABASE.md §24)
Rôle : suivi d'une maison familiale — chantiers et coûts, photos Avant / Après ; puis documents, entretien, sinistres, charges, énergie, crédit, relevés et maquette 3D, livrés par étapes. Spéc. : `SPECIFICATION.md` (ce dossier). Origine : idée ID-48.

## Expose au noyau
- **Espace** « Maison & Patrimoine » (`/maison-patrimoine`, ordre 28) : vue d'ensemble, chantiers, coûts des travaux ; réglages dans *Administration → Maison & Patrimoine* (`/admin/maison-patrimoine`).
- **Permissions** `maison_patrimoine.*` : `consulter` (Lecteur) ; `creer`, `modifier`, `corbeille` ([[contributeur]]) ; `finances`, `gerer` (Gestionnaire).
- **Accueil** : tuile `maison_patrimoine.chantiers` ; « À faire » `maison_patrimoine.jalons` (en retard ou dans les 7 jours) ; actions rapides « Ajouter un chantier » et « Ajouter des photos de chantier » ; recherche globale sur le titre et la description, sans montant.
- **Routes** : `/maison-patrimoine/chantiers/{code}` et ses sous-adresses `jalons`, `photos`, `images`, `comparaisons`, `couts` ; `/maison-patrimoine/couts` et son export. Toutes demandent un compte ; aucune page publique, aucune API.
- **Corbeille** `maison_patrimoine.chantier` ; **démonstration** ; `LiensTiersInterface` (chantiers d'un tiers, engagement en cours) ; `ReferencesListesInterface` et liste `maison_patrimoine.type_travaux` ; cible de **champs personnalisés** `maison_patrimoine.chantier`, sans les types « montant » et « lieu ».
- **Qualités des tiers** : Artisan, Assureur, Notaire, Établissement prêteur. **Vocabulaire** : [[contributeur]] = « parent ».
- **Journal** : entités `maison_patrimoine.chantier`, `maison_patrimoine.finance` (tout ce qui touche aux montants), `maison_patrimoine.piece`.
- Aucune tâche planifiée, aucun service exposé à un autre module.

## Consomme du noyau
Policy et rôles, JournalWriter et JournalLecteur, TiersDepot, ListeDepot, ChampsPersonnalises, PhotoService et FichierService, corbeille, démonstration, export `Csv`, aide. À venir : documents PDF (CORE-65), coffre documentaire chiffré (CORE-67).

## Règles propres — arbitrées (Eric, 17/12/2026)
- Aucun montant pour un Lecteur ou un [[contributeur]] : `finances` est réservée aux gestionnaires et administrateurs. Le budget n'est jamais dans la fiche lue par `ChantierDepot` ; il se demande à part. Un budget envoyé sans ce droit est refusé (403).
- Le bilan est calculé par `Domain/Bilan`, jamais enregistré ; l'état d'un jalon par `Domain/EtatJalon`.
- Les images sont servies par le module, après vérification qu'elles appartiennent au chantier de l'adresse.
- Coffre-fort (MAI-03) ouvert aux gestionnaires et administrateurs ; chiffré par le noyau, jamais par le module.
- La visionneuse 3D reste dans le module jusqu'au lancement d'ID-45 (ADR 0060).

## Tenir ce fichier à jour
Dans la même PR que tout changement d'une déclaration de `Module.php` ou de `module.json` (route, permission, espace, tâche, service, dépendance, effet).
