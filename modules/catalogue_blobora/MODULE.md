# MODULE.md — Gestion du catalogue (`catalogue_blobora`, préfixe CTL)

**État :** 1.0.0 livrée (CTL-01) ; revue de modules à venir (CTL-02) · **Noyau :** >=1.27 <2 · **Dépend de :** aucun module · **Environnements :** tous sauf production · **Distribué :** non (`distribue: false`) · **Effets :** `publication_catalogue` · **Code :** `src/Modules/Catalogue_blobora/` · **Tables :** `catalogue_blobora_*`
Rôle : publier et renouveler le catalogue officiel depuis le Blobora local du mainteneur ; contresigner les modules d'autres auteurs avec la clé de revue. Spéc. : `docs/specifications/catalogue-blobora.md` §4, ADR 0045–0047.

## Exposera au noyau
- Administration → **Gestion du catalogue** : Tableau de bord, Publier une version, Versions publiées, Compatibilité, Revue de modules, Auteurs revus, Clés ; réglages `catalogue_blobora.reglages`.
- Permissions `catalogue_blobora.*` : consulter, publier, reviser, cles — rôle Administrateur seulement.
- Tâche quotidienne de renouvellement (dès J-10) ; « À faire » ; journal.

## Consommera du noyau
Environnement et effet `PUBLICATION_CATALOGUE`, outils du catalogue (`bin/catalogue`, signature Ed25519, `versions_retirees`), clé de revue de `noyau.json`, Policy, JournalWriter.

## Règles propres
- Indisponible en production : le noyau n'en charge rien. Identifiant réservé.
- Jamais de signature d'une archive tierce avec la clé du projet ; rappels dans « À faire » seulement. Aucune lecture d'une table, d'un dépôt (`Infrastructure/`), d'un contrôleur ni d'un gabarit d'un autre composant (`CLAUDE.md §3`).

## Tenir ce fichier à jour
Dans la même PR que tout changement d'une déclaration de `Module.php` ou de `module.json` (route, permission, espace, tâche, service, dépendance, effet).
