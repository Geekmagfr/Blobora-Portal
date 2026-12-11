# MODULE.md — Stock (`stock`, préfixe STK)

**Version :** 1.12.0 · **Noyau :** >=1.33 <2 · **Dépend de :** aucun module · **Code :** `src/Modules/Stock/` · **Tables :** `stock_*`
Rôle : vélos, accessoires, pièces, prêts, interventions, atelier participatif, ventes. Spéc. : `SPECIFICATION.md` §4–§6, §9–§14 (racine).

## Expose au noyau (`Module.php`)
- Espace « Stock » ; routes `/stock`, `/objets`, `/prets`, `/atelier`, `/interventions`, `/articles`, `/regroupements`, `/inventaires`, `/statistiques`, `/public/*`, `/api/v1/public/*`.
- Permissions `stock.*` : objet (consulter, creer, modifier, deplacer, exporter), photo.gerer, confie (gerer, don), pret, intervention, article, sortie.gerer, regroupement, inventaire (pointer, cloturer), referentiel.gerer, statistiques.consulter.
- Accueil : tuiles, widgets, « À faire », actions rapides ; recherche globale ; liens depuis la fiche Tiers ; corbeilles ; contrôles de Maintenance ; commandes console ; cibles des champs personnalisés ; listes de valeurs (`referencesListes()`) ; jeu de démonstration ; publications (consultation publique, extension WordPress).
- Événement diffusé : `stock.objet.confie` (repris par la Messagerie).
- Qualités des tiers (`qualites_tiers` du manifeste, ADR 0055) : emprunteur, acquéreur, donateur ; proposées seulement quand le module est actif.

## Consomme du noyau
Policy, JournalWriter, TiersDepot / liens Tiers, ListeDepot (listes de valeurs), PhotoService, champs personnalisés, corbeille, consultation publique, contrats `EncaissementsInterface` (encaisser une vente quand la Caisse est active, ADR 0031) et `AdhesionsInterface` (alerte d'adhésion dans le prêt, quand Adhérents est actif), environnement (objets de test).

## Règles propres
- Disponibilité calculée par `DisponibiliteCalculator`, jamais saisie ; un objet confié n'est ni prêtable ni vendable.
- Fonctionne sans la Caisse : la vente s'encaisse par le contrat du noyau. Aucune lecture d'une table, d'un dépôt (`Infrastructure/`), d'un contrôleur ni d'un gabarit d'un autre composant (`CLAUDE.md §3`).

## Tenir ce fichier à jour
Dans la même PR que tout changement d'une déclaration de `Module.php` ou de `module.json` (route, permission, espace, tâche, service, dépendance, effet).
