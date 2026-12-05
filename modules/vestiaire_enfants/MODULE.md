# MODULE.md — Vestiaire des enfants (`vestiaire_enfants`, préfixe VDE)

**Version :** 1.1.0 · **Noyau :** >=1.19 <2 · **Dépend de :** aucun module · **Code :** `src/Modules/Vestiaire_enfants/` · **Tables :** `vestiaire_enfants_*`
Rôle : partager la garde-robe d'un enfant entre plusieurs foyers (garde alternée). Spéc. : `SPECIFICATION.md` (ce dossier).

## Expose au noyau (`Module.php`)
- Espace « Vestiaire » ; routes `/vestiaire-enfants/*` ; réglages `/admin/vestiaire-enfants`.
- Permissions `vestiaire_enfants.*` : consulter, creer, modifier, preter, demander, archiver, perte, corbeille, enfants, gerer, superviser.
- Tuiles, « À faire », actions rapides (vêtement, prêt) ; recherche globale ; tâches planifiées (rappels) ; corbeilles ; jeu de démonstration ; consultation publique ; vocabulaire « parent ».

## Consomme du noyau
Policy et rôles, JournalWriter, PhotoService et téléversements, corbeille, consultation publique, courriels (boîte d'envoi), environnement, UtilisateurDepot.

## Règles propres
- Les parents sont des comptes du portail ; les enfants vivent dans le module. Un parent ne gère que les enfants de son foyer, les gestionnaires tous.
- Un Lecteur ne modifie rien ; la démo se supprime sans toucher aux données réelles. Aucune lecture d'une table, d'un dépôt (`Infrastructure/`), d'un contrôleur ni d'un gabarit d'un autre composant (`CLAUDE.md §3`).

## Tenir ce fichier à jour
Dans la même PR que tout changement d'une déclaration de `Module.php` ou de `module.json` (route, permission, espace, tâche, service, dépendance, effet).
