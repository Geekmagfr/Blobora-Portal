# extensions/ — modules d'autres auteurs

Déposez ici un module tiers, un dossier par module : `extensions/<id>/` avec `module.json`, `icone.svg`, `src/Module.php` et, s'il en a, `migrations/`, `templates/`, `translations/`, `Aide/`, `public/`.

- Un module déposé ici apparaît **inactif** dans *Administration → Paramètres généraux → Modules*. **Aucun de ses fichiers PHP n'est lu** tant qu'un administrateur ne l'a pas **accepté** (mot de passe redemandé). Une nouvelle version doit être acceptée de nouveau.
- Il est **Vérifié** si ses fichiers sont signés (`signature.json`, `php bin/catalogue signer-module`) par un auteur que l'administrateur a approuvé ; sinon **Non vérifié**.
- Ce dossier n'est jamais remplacé par une mise à jour du portail, et le web ne peut pas y accéder.
- La clé `'tiers' => false` dans le tableau `'modules'` de `var/config.php` interdit tout module de ce dossier.

Guide pour les auteurs : `docs/DEVELOPPER_UN_MODULE.md`. Décision : `docs/adr/0037-modules-tiers-et-confiance.md`.
