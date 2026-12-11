# MODULE.md — Adhérents (`adherents`, préfixe ADH)

**Version :** 1.7.0 · **Noyau :** >=1.33 <2 · **Dépend de :** `caisse` >=1.3 (ADR 0032) · **Code :** `src/Modules/Adherents/` · **Tables :** `adherents_*`
Rôle : tarifs, adhésions et renouvellements, annuaire des membres consenti. Spéc. : `SPECIFICATION.md` (ce dossier, commune avec la Caisse).

## Expose au noyau (`Module.php`)
- Espace « Adhérents » ; routes `/adherents`, `/annuaire`, réglages sous `/admin`.
- Permissions `adherents.*` : voir, adherer, exporter, annuaire.voir, annuaire.gerer, configurer.
- Implémente le contrat du noyau `AdhesionsInterface` (statut d'adhésion, lu par le Stock pour l'alerte de prêt) ; liaisons de la Caisse (`liaisonsCaisse()`) ; tuiles, « À faire », actions rapides, tâches planifiées, liens depuis la fiche Tiers ; vocabulaire associatif (« Bénévole », « Membre ») ; qualités des tiers adhérent et bénévole (`qualites_tiers` du manifeste, ADR 0055), la première attribuée par `GestionTiers::ajouterQualite()` à chaque adhésion.

## Consomme
- Du noyau : Policy, JournalWriter, TiersDepot / GestionTiers, ParametreDepot, courriels.
- De la Caisse (dépendance déclarée) : `ContributeurCaisseInterface`, `Service\GestionEncaissements`, `Service\LiaisonEncaissementInterface`, valeurs de `Domain\` (Montant, Moyen, Nature, ReglesEncaissement).
- **Écart à corriger (ADH-05)** : `Caisse\Infrastructure\ReferentielsCaisseDepot` est utilisé directement.

## Règles propres
- Une adhésion est payée par un encaissement de la Caisse, dans la même transaction ; désactiver la Caisse désactive Adhérents.
- L'annuaire n'affiche aucune fiche sans accord ; un Lecteur n'y a pas accès. Aucune lecture d'une table, d'un dépôt (`Infrastructure/`), d'un contrôleur ni d'un gabarit d'un autre composant (`CLAUDE.md §3`).

## Tenir ce fichier à jour
Dans la même PR que tout changement d'une déclaration de `Module.php` ou de `module.json` (route, permission, espace, tâche, service, dépendance, effet).
