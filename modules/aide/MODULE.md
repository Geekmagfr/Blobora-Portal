# MODULE.md — Aide (`aide`, préfixe AID)

**Version :** 1.5.0 · **Noyau :** >=1.18 <2 · **Dépend de :** aucun module · **Code :** `src/Modules/Aide/`
Rôle : afficher l'aide déclarée par le noyau et chaque module (centre d'aide, bouton et panneau de chaque écran). Spéc. : `SPECIFICATION.md` (ce dossier), ADR 0034–0035.

## Expose au noyau (`Module.php`)
- Routes `/aide` ; permission `aide.consulter`.
- Remplace `FournisseurAideInterface` du noyau (sans le module, `aide_contexte()`, `aide_centre()`, `aide_url()` ne rendent rien).
- Commandes `bin/console aide:compiler` et `aide:verifier`.

## Consomme du noyau
`SourcesAide` (dossiers `Aide/fr/` de chaque composant actif), ModuleRegistry, Policy et rôles (filtrage), vocabulaire (jetons), Traducteur.

## Règles propres
- Markdown converti uniquement par `ConvertisseurMarkdown` (mode sûr) ; jamais de lien d'aide écrit en dur.
- Décocher un module retire son aide sans lien mort ; décocher l'Aide ne laisse aucun bouton. Aucune lecture d'une table, d'un dépôt (`Infrastructure/`), d'un contrôleur ni d'un gabarit d'un autre composant (`CLAUDE.md §3`).

## Tenir ce fichier à jour
Dans la même PR que tout changement d'une déclaration de `Module.php` ou de `module.json` (route, permission, espace, tâche, service, dépendance, effet).
