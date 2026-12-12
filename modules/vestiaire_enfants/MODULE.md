# MODULE.md — Vestiaire des enfants (`vestiaire_enfants`, préfixe VDE)

**Version :** 1.2.0 · **Noyau :** >=1.38 <2 · **Dépend de :** `famille >=1.1` (VDE-03 : seulement par les contrats du noyau `EnfantsInterface` et `ImportEnfantsInterface`) · **Code :** `src/Modules/Vestiaire_enfants/` · **Tables :** `vestiaire_enfants_*`
Rôle : partager la garde-robe d'un enfant entre plusieurs foyers (garde alternée). Spéc. : `SPECIFICATION.md` (ce dossier).

## Expose au noyau (`Module.php`)
- Espace « Vestiaire » ; routes `/vestiaire-enfants/*` ; réglages `/admin/vestiaire-enfants`.
- Permissions `vestiaire_enfants.*` : consulter, creer, modifier, preter, demander, archiver, perte, corbeille, gerer, superviser (`enfants` retirée en 1.2.0 : les anciennes routes `/vestiaire-enfants/enfants*` redirigent vers Famille).
- Reprise des enfants dans Famille (VDE-03) : tâche planifiée `vestiaire_enfants.reprise_enfants` (sans réseau, toutes les 5 minutes, sans effet une fois terminée), route `POST /admin/vestiaire-enfants/reprise` (`gerer`), commande `vestiaire_enfants:reprendre-enfants` ; paramètre `vestiaire_enfants.enfants_repris`.
- `liensEnfants()` : les vêtements d'un enfant sur sa fiche de Famille ; un vêtement (corbeille comprise) empêche de le supprimer.
- Tuiles, « À faire », actions rapides (vêtement, prêt) ; recherche globale ; tâches planifiées (rappels, reprise) ; corbeille des vêtements ; jeu de démonstration ; consultation publique ; vocabulaire « parent ».

## Consomme du noyau
Policy et rôles, JournalWriter, ParametreDepot, PhotoService et téléversements, corbeille, consultation publique, courriels (boîte d'envoi), environnement, UtilisateurDepot ; `EnfantsInterface` (enfants visibles, adresse de gestion) et `ImportEnfantsInterface` (reprise), fournis par Famille.

## Règles propres
- Les parents sont des comptes du portail ; depuis 1.2.0, les enfants sont ceux du module Famille. Après la reprise, un compte ne voit que les vêtements des enfants qu'il voit (décision d'Eric du 12/12/2026) ; avant, rien ne change.
- Un Lecteur ne modifie rien ; la démo se supprime sans toucher aux données réelles. Aucune lecture d'une table, d'un dépôt (`Infrastructure/`), d'un contrôleur ni d'un gabarit d'un autre composant (`CLAUDE.md §3`).

## Tenir ce fichier à jour
Dans la même PR que tout changement d'une déclaration de `Module.php` ou de `module.json` (route, permission, espace, tâche, service, dépendance, effet).
