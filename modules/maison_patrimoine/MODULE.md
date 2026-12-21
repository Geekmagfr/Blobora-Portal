# MODULE.md — Maison & Patrimoine (`maison_patrimoine`, préfixe MAI)

**Version :** 1.6.0 · **Dépend de :** aucun module · **Code :** `src/Modules/Maison_patrimoine/` · **Script :** `public/assets/js/maison-patrimoine/comparateur.js` · **Tables :** `maison_patrimoine_*` (DATABASE.md §24)
Rôle : suivi d'une maison familiale — chantiers et coûts, photos Avant / Après, équipements, garanties et entretien ; puis documents, sinistres, charges, énergie, crédit, relevés et maquette 3D, livrés par étapes. Spéc. : `SPECIFICATION.md` (ce dossier). Origine : idée ID-48.

## Expose au noyau
- **Espace** « Maison & Patrimoine » (`/maison-patrimoine`, ordre 28) : vue d'ensemble, chantiers, coûts des travaux, équipements, relevés et tableau de bord quotidien, frais fixes et crédit immobilier (gestionnaires) ; réglages dans *Administration → Maison & Patrimoine* (`/admin/maison-patrimoine`).
- **Permissions** `maison_patrimoine.*` : `consulter` (Lecteur) ; `creer`, `modifier`, `corbeille` ([[contributeur]]) ; `finances`, `gerer` (Gestionnaire).
- **Accueil** : tuile `maison_patrimoine.chantiers` ; « À faire » `maison_patrimoine.jalons` (en retard ou dans les 7 jours) et `maison_patrimoine.equipements` (entretiens en retard ou dans les 15 jours, garanties qui finissent dans les 60 jours) ; actions rapides « Ajouter un chantier » et « Ajouter des photos de chantier » ; recherche globale sur les chantiers (titre, description) et les équipements (nom, marque, modèle, numéro de série), sans montant.
- **Routes** : `/maison-patrimoine/chantiers/{code}` et ses sous-adresses `jalons`, `cahier` (et `cahier/pdf`, `cahier/planches/{n}`, `cahier/plan`, `cahier/rubriques`), `photos`, `images`, `comparaisons`, `couts`, `interventions` ; `/maison-patrimoine/equipements/{code}` et ses sous-adresses `garanties`, `entretiens`, `interventions` ; `/maison-patrimoine/couts` et son export ; `/maison-patrimoine/frais/{code}` et ses sous-adresses `montants`, `corbeille` ; `/maison-patrimoine/tarifs/{id}` ; `/maison-patrimoine/credits/{code}` et ses sous-adresses `import`, `import/apercu`, `echeanciers`, `corbeille` — frais, tarifs et crédits exigent tous `finances` ; `/maison-patrimoine/releves` (`consulter`, saisie avec `creer`) et `/maison-patrimoine/releves/compteurs/{code}` avec ses sous-adresses `modifier`, `supprimer` (`gerer`), `import`, `import/apercu` (`creer`), `releves/{id}/supprimer` (`modifier`). Toutes demandent un compte ; aucune page publique, aucune API.
- **Corbeilles** `maison_patrimoine.chantier`, `maison_patrimoine.equipement`, `maison_patrimoine.frais` et `maison_patrimoine.credit` ; **démonstration** ; `LiensTiersInterface` (chantiers et équipements d'un tiers, engagement en cours) ; `ReferencesListesInterface` et listes `maison_patrimoine.type_travaux` et `maison_patrimoine.categorie_frais` ; cible de **champs personnalisés** `maison_patrimoine.chantier`, sans les types « montant » et « lieu ».
- **Qualités des tiers** : Artisan, Assureur, Notaire, Établissement prêteur. **Vocabulaire** : [[contributeur]] = « parent ».
- **Journal** : entités `maison_patrimoine.chantier`, `maison_patrimoine.finance` (tout ce qui touche aux montants), `maison_patrimoine.piece`, `maison_patrimoine.equipement`, `maison_patrimoine.finance_equipement` (coûts d'intervention), `maison_patrimoine.intervention` (photos), `maison_patrimoine.frais`, `maison_patrimoine.tarif`, `maison_patrimoine.credit`, `maison_patrimoine.compteur` (relevés, sans montant).
- Aucune tâche planifiée, aucun service exposé à un autre module.

## Consomme du noyau
Policy et rôles, JournalWriter et JournalLecteur, TiersDepot, ListeDepot, ChampsPersonnalises, PhotoService et FichierService, corbeille, démonstration, export `Csv`, aide. À venir : documents PDF (CORE-65), coffre documentaire chiffré (CORE-67).

## Règles propres — arbitrées (Eric, 17/12/2026)
- Aucun montant pour un Lecteur ou un [[contributeur]] : `finances` est réservée aux gestionnaires et administrateurs. Le budget n'est jamais dans la fiche lue par `ChantierDepot` ; il se demande à part. Un budget envoyé sans ce droit est refusé (403).
- Le bilan est calculé par `Domain/Bilan`, jamais enregistré ; l'état d'un jalon par `Domain/EtatJalon`.
- Fin de garantie, dernière réalisation et prochaine date d'un entretien ne sont jamais enregistrées : `Domain/Echeance`, `EtatGarantie`, `EtatEntretien`, et les interventions rattachées.
- Le coût d'une intervention n'est jamais dans la ligne lue par `InterventionDepot` et n'entre pas dans le bilan du chantier.
- Frais fixes et tarifs : réservés à `finances`, libellés compris ; absents de la recherche, de la page d'un tiers et de « À faire ». Un nouveau montant ou un nouveau tarif vaut à partir de sa date d'effet : les totaux passés ne changent jamais (`Domain/Echeancier`, `GrilleTarifs`). Les taxes sont recopiées, jamais calculées ; les effets volume et prix (`Domain/EffetsVolumePrix`) attendent l'écran de comparaison (MAI-09, MAI-10).
- Relevés : un relevé par jour, tous conservés ; un index ne recule pas sauf au changement de compteur ; import tout ou rien ; consommation par jour, autoconsommation et valeur en euros (`finances` seulement) calculées à l'affichage (`Domain/ConsommationJournaliere`, `Service/SuiviReleves`). Un jour sans relevé est inconnu, jamais zéro.
- Crédit : un échéancier n'est écrit qu'après l'aperçu ; le tableau lu revient dans le formulaire et est relu et recontrôlé à l'enregistrement. Il n'est jamais modifié : une renégociation en ajoute un, daté (`Domain/EcheancierCredit`, `ControleEcheancier`).
- Cahier des charges : lu avec `consulter`, écrit avec `modifier`, donc **sans aucun montant**. Les planches et le PDF ne sont jamais enregistrés : `Domain/Plan/CalculAbri` recalcule tout depuis les réglages, et refuse un abri impossible (`PlanImpossible`). `Domain/Plan` ne connaît ni HTTP, ni base, ni Twig ; un nouveau plan s'ajoute par un cas de `Domain/PlanCahier`, un calcul et ses planches.
- Le PDF est écrit par `Domain/Plan/RenduPdf`, limité à ce module (texte, traits, photos JPEG) ; à remplacer par CORE-65 quand il sera livré.
- Les images sont servies par le module, après vérification qu'elles appartiennent à la fiche de l'adresse.
- Coffre-fort (MAI-03) ouvert aux gestionnaires et administrateurs ; chiffré par le noyau, jamais par le module.
- La visionneuse 3D reste dans le module jusqu'au lancement d'ID-45 (ADR 0060).

## Tenir ce fichier à jour
Dans la même PR que tout changement d'une déclaration de `Module.php` ou de `module.json` (route, permission, espace, tâche, service, dépendance, effet).
