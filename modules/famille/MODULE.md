# MODULE.md — Famille (`famille`, préfixe FAM)

**Version :** 1.1.0 · **Noyau :** `>=1.38 <2` (contrats des enfants et de leur import) · **Dépend de :** aucun module · **Code :** `src/Modules/Famille/` · **Tables :** `famille_enfants`, `famille_rattachements`
Rôle : liste commune des enfants du portail, fournie aux modules familiaux par le contrat du noyau `EnfantsInterface`. Spéc. : `SPECIFICATION.md` (ce dossier), `docs/specifications/referentiel-enfants.md`, ADR 0056.

## Expose au noyau (`Module.php`)
- Espace « Famille » (ordre 20) ; menu Enfants, Réglages ; administration **Famille** (`/admin/famille`).
- Routes : `/famille` (liste), `/famille/enfants/nouveau`, `/famille/enfants` (POST), `/famille/enfants/{id}` (fiche, POST : enregistrer), `…/modifier`, `…/photo/retirer`, `…/corbeille`, `…/photo` et `…/miniature` (servies aux seuls comptes qui voient l'enfant) ; `/admin/famille`, `/admin/famille/enfants/{id}/compte` (POST).
- Permissions : `famille.consulter` (Lecteur+), `famille.enfants` ([[Contributeur]]+), `famille.gerer` (Gestionnaire+).
- Services : remplace `EnfantsInterface` par `ReferentielFamille` et `ImportEnfantsInterface` par `ImportEnfantsFamille` (reprise des enfants d'un autre module, ADR 0057 : chercher, créer, rattacher ; journal `import` et `rattachements`) ; définit `LiensEnfants` (agrège les `liensEnfants()` des modules actifs).
- Événements diffusés : `famille.enfant.archive`, `famille.enfant.reactive`, `famille.enfant.supprime` (données : `E-{id}` et le lien, sans donnée personnelle).
- Tuile « Famille », action rapide « Ajouter un enfant », recherche globale (prénom, enfants visibles), corbeille `famille.enfant`, jeu de démonstration préalable (`JeuDemoPrealableInterface`), suite d'anonymisation (`anonymisationComptes()`) ; tâche planifiée `famille.rattrapage_anonymisations` (quotidienne : détache les comptes anonymisés pendant que le module était désactivé).
- Vocabulaire : [[contributeur]] = « parent ». Aide : `src/Modules/Famille/Aide/fr/`.

## Consomme du noyau
Policy et rôles, JournalWriter, UtilisateurDepot (comptes à rattacher), PhotoService et FichierService (photo), corbeille, démonstration, événements diffusés, déclarations `liensEnfants()` des autres modules (`ModuleRegistry`).

**Modules qui en dépendent :** Vestiaire des enfants (`famille >=1.1`, VDE-03) : lecture par `EnfantsInterface`, reprise de ses anciens enfants par `ImportEnfantsInterface`, vêtements montrés sur la fiche par `liensEnfants()`.

## Règles propres — arbitrées
- Un parent gère les enfants auxquels il est rattaché et le reste toujours ; le gestionnaire les gère tous.
- 0 à n comptes rattachés ; un compte personnel par enfant au plus, un enfant par compte.
- Pas de corbeille pour un enfant qu'un module utilise. Aucune lecture d'une table, d'un dépôt (`Infrastructure/`), d'un contrôleur ni d'un gabarit d'un autre composant (`CLAUDE.md §3`).

## Tenir ce fichier à jour
Dans la même PR que tout changement d'une déclaration de `Module.php` ou de `module.json` (route, permission, espace, tâche, service, dépendance, effet).
