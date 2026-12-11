# MODULE.md — Famille (`famille`, préfixe FAM)

**Version :** non créé · **Noyau :** version qui apporte le contrat des enfants (FAM-01) · **Dépend de :** aucun module · **Code :** `src/Modules/Famille/` (à créer) · **Tables :** `famille_*`
Rôle : liste commune des enfants du portail, fournie aux modules familiaux par le contrat du noyau `EnfantsInterface`. Spéc. : `SPECIFICATION.md` (ce dossier), `docs/specifications/referentiel-enfants.md`, ADR 0056.

> Déclarations **prévues** par la spécification (CORE-64) ; le module n'existe pas encore. Ce fichier devient la référence à FAM-01.

## Expose au noyau (`Module.php`) — prévu
- Espace « Famille » ; routes `/famille/*` ; administration `/admin/famille`.
- Permissions `famille.*` : consulter, enfants, gerer.
- Service : remplace `EnfantsInterface` (implémentation neutre du noyau) dans `services()`.
- Événements diffusés : `famille.enfant.archive`, `famille.enfant.reactive`, `famille.enfant.supprime`.
- Tuile, action rapide « Ajouter un enfant », recherche globale, corbeille, jeu de démonstration ; vocabulaire « parent ».

## Consomme du noyau — prévu
Policy et rôles, JournalWriter, UtilisateurDepot (comptes à rattacher), PhotoService, corbeille, démonstration, événements diffusés, déclarations `liensEnfants()` des autres modules.

## Règles propres — arbitrées
- Un parent gère les enfants auxquels il est rattaché ; le gestionnaire les gère tous.
- 0 à n comptes rattachés ; un compte personnel par enfant au plus.
- Pas de suppression d'un enfant qu'un module utilise. Aucune lecture d'une table, d'un dépôt (`Infrastructure/`), d'un contrôleur ni d'un gabarit d'un autre composant (`CLAUDE.md §3`).

## Tenir ce fichier à jour
Dans la même PR que tout changement d'une déclaration de `Module.php` ou de `module.json` (route, permission, espace, tâche, service, dépendance, effet).
