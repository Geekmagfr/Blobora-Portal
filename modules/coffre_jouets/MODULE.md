# MODULE.md — Coffre à jouets (`coffre_jouets`, préfixe JOU)

**Version :** non créé · **Noyau :** à fixer (contrat des enfants, FAM-01) · **Dépend de :** aucun module · **Code :** `src/Modules/Coffre_jouets/` (à créer) · **Tables :** `coffre_jouets_*`
Rôle : gestion de stock familiale des jouets — inventaire par coffre d'enfant, proches qui les offrent, médias et notices, transferts, prêts et sorties, tableau de bord des dépenses et des contributions. Spéc. : `SPECIFICATION.md` (ce dossier). Origine : idées ID-47 et ID-08.

> Déclarations **prévues** par la spécification (JOU-01) ; le module n'existe pas encore. Ce fichier devient la référence à JOU-02, puis suit chaque tâche qui change une déclaration du module.

## Expose au noyau (`Module.php`) — prévu
- Espace « Coffre à jouets » ; tuile, « À faire » (fiches à compléter, prêts en retard), actions rapides ; recherche globale ; corbeille ; jeu de démonstration ; listes de valeurs (occasions, catégories, états, motifs de sortie) ; cibles des champs personnalisés ; tâche planifiée de rappel des prêts ; consultation publique minimale (fermée par défaut).
- Routes `/coffre-jouets/*`, liens courts publics `/cj/j/{code}`, réglages `/admin/coffre-jouets`.
- Permissions `coffre_jouets.*` : consulter, montants, creer, modifier, transferer, preter, sortir, corbeille, exporter, gerer. Montants et tableau de bord réservés au [[contributeur]] et plus (jamais au Lecteur).
- `LiensTiersInterface` : jouets offerts et prêts sur la fiche d'un tiers ; prêt en cours = engagement qui retarde l'anonymisation.
- Qualité des tiers (`qualites_tiers`, ADR 0055) : **Proche**.
- Vocabulaire (`vocabulaire`) : [[contributeur]] = « parent ».

## Consomme du noyau — prévu
Policy et rôles, JournalWriter, TiersService (proches), listes de valeurs, champs personnalisés, PhotoService et FichierService (photos, visuels, notices ; PDF avec CORE-65), corbeille, consultation publique, courriels, planificateur, démonstration, aide, **référentiel commun des enfants** (contrat du noyau `EnfantsInterface`, fourni par le module Famille, ADR 0056 ; aucune dépendance déclarée).

## Règles propres — arbitrées
- Seuls le nom commercial et le coffre sont obligatoires ; une fiche sans photo, catégorie, prix ni origine est « à compléter ».
- Plusieurs proches pour un jouet : prix réparti à parts égales par défaut, répartition saisissable (somme = prix). Proches = personnes ; sans proche, « Achat direct ».
- Un coffre appartient à un enfant ou à l'espace « Commun », pas à un foyer.
- « Prêté » se déduit d'un prêt en cours ; l'écart prix indicatif − prix d'acquisition est calculé, jamais saisi.
- Données familiales : rien n'est visible sans connexion, sauf la liste minimale que l'administrateur choisit d'ouvrir (photo, nom, état ; jamais enfant, prix, proche).
- Export CSV seulement. Aucune lecture d'une table, d'un dépôt (`Infrastructure/`), d'un contrôleur ni d'un gabarit d'un autre composant (`CLAUDE.md §3`).

## Tenir ce fichier à jour
Dans la même PR que tout changement d'une déclaration de `Module.php` ou de `module.json` (route, permission, espace, tâche, service, dépendance, effet).
