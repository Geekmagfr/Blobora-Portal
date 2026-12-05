# MODULE.md — Caisse (`caisse`, préfixe CAI)

**Version :** 1.8.0 · **Noyau :** >=1.25 <2 · **Dépend de :** aucun module · **Effets :** `service_externe`, `document_officiel` · **Code :** `src/Modules/Caisse/` · **Tables :** `caisse_*`
Rôle : encaissements sur le terrain, caisses, remises en banque, passerelle vers Paheko. Spéc. : `modules/adherents/SPECIFICATION.md`, ADR 0029–0033.

## Expose au noyau (`Module.php`)
- Espace « Caisse » ; routes `/caisse`, réglages sous `/admin`.
- Permissions `caisse.*` : encaisser, voir_tout, annuler, remettre, configurer.
- Remplace `EncaissementsInterface` du noyau par `EncaissementsCaisse` (ADR 0031) ; API publique pour les modules dépendants : `ContributeurCaisseInterface`, `Service\`, valeurs de `Domain\`.
- Événement diffusé « écriture » et destination Paheko (boîte d'envoi du noyau) ; tuiles, « À faire », actions rapides, tâches planifiées, liens depuis la fiche Tiers.

## Consomme du noyau
Policy, JournalWriter, TiersDepot, ParametreDepot, événements diffusés, environnement (SPÉCIMEN et Paheko retenu hors production).

## Règles propres
- Encaissements en ajout seul, pièces numérotées ; une annulation est une contre-pièce (ADR 0030).
- Un encaissement donne une seule écriture dans Paheko, même après une panne. Aucune lecture d'une table, d'un dépôt (`Infrastructure/`), d'un contrôleur ni d'un gabarit d'un autre composant (`CLAUDE.md §3`).

## Tenir ce fichier à jour
Dans la même PR que tout changement d'une déclaration de `Module.php` ou de `module.json` (route, permission, espace, tâche, service, dépendance, effet).
