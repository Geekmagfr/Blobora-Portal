# Développer un module pour Blobora

**Version du document :** 1.2 — 5 décembre 2026 (contrat de module 1, noyau ≥ 1.18 : chaque module tient dans son dossier)

Ce guide s'adresse à toute personne qui écrit un module : l'équipe du projet comme un auteur extérieur. Il complète `src/Modules/README.md`, `ARCHITECTURE.md §2.1` et la spécification `docs/specifications/modules.md`.

> **Modules d'autres auteurs** (depuis la 1.13, ADR 0037) : voir §7. La structure décrite ici est la même ; seuls le dossier et l'espace de noms PHP changent.

---

## 1. Structure d'un module

```
src/Modules/<Nom>/
├── module.json         # identité du module (obligatoire)
├── icone.svg           # icône unique (obligatoire)
├── versions.json       # notes de version du module (obligatoire pour un module officiel, §6)
├── Module.php          # classe Module : ce que le module apporte au portail
├── Aide/fr/            # aide en ligne (modules/aide/SPECIFICATION.md)
├── Http/  Domain/  Infrastructure/  Demo/  Service/
├── migrations/NNNN_description.sql
├── templates/          # gabarits, espace de noms Twig "@<id>"
└── translations/fr/<id>.php   # chaînes, dont <id>.module.nom et <id>.module.description
```

Depuis la version 1.18 du portail (ADR 0041), **tout le module tient dans ce dossier** : il est publié dans sa propre archive `blobora-<id>-X.Y.Z.zip` et s'installe ou se met à jour en remplaçant ce seul dossier. Ses classes sont chargées par le chargeur du noyau (`ModuleRegistry::enregistrerChargeur`), jamais par Composer ; un module n'apporte pas de dépendance Composer (`vendor/` appartient au noyau : exigez la version du noyau qui contient la bibliothèque).

## 2. Le manifeste `module.json`

Le manifeste se lit **sans exécuter le code** du module. La page Modules, le catalogue des versions et la vérification des archives s'en servent (ADR 0036).

```json
{
    "id": "parrainage",
    "version": "0.3.0",
    "nom": "parrainage.module.nom",
    "description": "parrainage.module.description",
    "icone": "icone.svg",
    "auteur": { "nom": "La Rustine", "url": "https://larustine.example" },
    "licence": "AGPL-3.0-or-later",
    "noyau": ">=1.15 <2",
    "contrat": 1,
    "dependances": { "adherents": ">=1.2" },
    "liens": {
        "depot": "https://example.org/parrainage",
        "signaler": "https://example.org/parrainage/issues",
        "documentation": "https://example.org/parrainage/doc"
    },
    "services_externes": []
}
```

| Champ | Obligatoire | Règle |
|---|---|---|
| `id` | oui | minuscules, chiffres, `_`, 2 à 30 caractères ; c'est aussi le préfixe des tables (`<id>_`), des permissions (`<id>.`), des routes et des traductions. Doit correspondre au nom du dossier en minuscules |
| `version` | oui | SemVer (`1.4.0`). **Seule source de la version** : ne pas redéfinir `version()` |
| `nom`, `description` | oui | clé de traduction (`<id>.module.nom`) ou texte. La description tient en une phrase : le rôle du module, montré sur sa carte |
| `icone` | oui | fichier SVG du dossier (§3) |
| `auteur` | oui | `{ "nom": …, "url": "https://…" }` |
| `licence` | oui | identifiant SPDX. Le portail est sous AGPL-3.0-or-later |
| `noyau` | oui | versions du noyau acceptées : bornes séparées par une espace, toutes requises (`>=1.15 <2`). Opérateurs `>=`, `>`, `<=`, `<`, `=` ; `*` pour tout accepter |
| `contrat` | oui | version de `ModuleInterface` visée. Aujourd'hui : `1` |
| `dependances` | non | autres modules requis : `{ "caisse": ">=1.3" }`. Le noyau se déclare dans `noyau`, pas ici |
| `desactivable` | non | `true` par défaut |
| `aide` | non | composant d'aide (par défaut : `id`) |
| `liens` | non | `site`, `depot`, `signaler`, `documentation` ; adresses `https://` |
| `catalogue` | non | adresses du catalogue des versions du module, essayées dans l'ordre (phase 47) |
| `services_externes` | non | services contactés (`"Paheko"`, `"Nextcloud Talk"`), pour la transparence et `PRIVACY.md` |
| `composants` | non | logiciels tiers que le module embarque ou utilise hors de Composer (script, outil du système, bibliothèque C) : `[{"nom": "OpenSSH", "licence": "BSD", "url": "https://www.openssh.com", "usage": "…", "version": "facultative"}]`. Crédités dans **À propos** tant que le module est actif (les bibliothèques Composer le sont automatiquement). Exige `noyau` ≥ 1.27 |
| `effets` | non | effets hors du portail que le module produit : `courriel`, `service_externe`, `document_officiel`, `indexation_publique`, `publication_catalogue` (§8). Affichés dans le panneau Détails ; ne donnent aucun droit. Exige `noyau` ≥ 1.25 (≥ 1.26 pour `publication_catalogue`) |
| `environnements` | non | environnements où le module a le droit d'exister : liste non vide parmi `production`, `preproduction`, `recette`, `qualification`, `developpement` (§8). Absent : tous. Exige `noyau` ≥ 1.26 |
| `distribue` | non | `false` : module officiel sans archive ni entrée au catalogue publié (outil du mainteneur). Refusé pour un module d'un autre auteur. Exige `noyau` ≥ 1.26 |
| `vocabulaire` | non | mots du noyau que votre module propose quand il est actif : `contributeur` et `personne`, chacun avec `singulier`, `pluriel` et `un` (ex. « bénévole », « bénévoles », « un bénévole »). L'administrateur garde le dernier mot (Paramètres › Vocabulaire) |
| `qualites_tiers` | non | qualités des tiers que votre module apporte : `{ "parrain": { "libelle": "Parrain" } }` (code en minuscules, 50 caractères au plus ; libellé de 100 caractères au plus). Le noyau crée la qualité si elle manque et ne la propose que quand votre module est actif ; elle reste sur les fiches qui la portent après sa désactivation. Pour l'attribuer depuis votre code : `GestionTiers::ajouterQualite()`. Exige `noyau` ≥ 1.33 (ADR 0055) |
| `espace_de_noms`, `cle_publique` | modules tiers | racine PSR-4 et clé de signature de l'auteur (phase 43) |

Un champ inconnu est une erreur : cela protège des fautes de frappe.

## 3. L'icône `icone.svg`

- **Un seul fichier**, utilisé partout : espace, barre du bas, menu d'administration, actions rapides, aide, page Modules. Ne déclarez plus d'émoji dans `espace()`, `menu()` ou `actionsRapides()`.
- **Couleurs** permises. Le dessin doit rester lisible à 20 px comme à 80 px : traits d'au moins 1,5 px à 24 px, peu de détails. Le portail pose l'icône sur une pastille de fond qui garantit le contraste (RGAA, 3:1).
- `viewBox` carré (`0 0 48 48` recommandé), sans `width` ni `height` utiles (la page fixe la taille).
- **Balises autorisées** : `svg`, `g`, `path`, `circle`, `rect`, `ellipse`, `line`, `polyline`, `polygon`, `defs`, `linearGradient`, `radialGradient`, `stop`, `title`. Couleurs par `fill`, `stroke`, `stop-color`. **Interdits** : scripts, `style`, gestionnaires `on…`, liens externes, images, textes. Tout le reste est retiré à l'affichage, et `modules:verifier` le signale comme une erreur.
- Dans un gabarit : `{{ icone_module('<id>', 24) }}`. Un quatrième argument donne un texte de repli si l'icône manque.

## 4. La classe `Module`

```php
namespace Blobora\Modules\Parrainage;

use Blobora\Core\Kernel\Module\ModuleAbstrait;

final class Module extends ModuleAbstrait
{
    public function permissions(): array { … }
    public function matrice(): array { … }
    public function espace(): ?array { return ['libelle' => 'parrainage.espace.libelle', 'ordre' => 70]; }
    // routes(), menu(), widgets(), tuiles(), aFaire(), taches()… : seulement ce que le module utilise.
}
```

- **Étendez toujours `ModuleAbstrait`.** Il lit le manifeste (`id()`, `libelle()`, `version()`, `dependances()` : ne les redéfinissez pas). Il fournit aussi une valeur neutre pour chaque méthode du contrat : si le noyau ajoute une méthode à `ModuleInterface`, votre module reste compatible sans changement.
- **Rôles** dans `matrice()` : `lecteur`, `contributeur`, `gestionnaire`, `admin` (`contributeur` s'appelait `benevole` avant la version 1.15 du noyau). Dans vos textes, ne nommez pas le rôle en dur : écrivez `[[Contributeur]]`, `[[contributeur:pluriel]]`, `[[personne:un]]`… Le portail affiche le mot en vigueur (« Contributeur », « Bénévole », ou celui choisi par l'administrateur).
- Le contrat ne passe à `2` qu'en cas de rupture réelle. Le noyau annonce les contrats qu'il accepte (`Manifeste::CONTRATS_ACCEPTES`).
- **Comptes anonymisés** : si votre module rattache des données à un compte du portail, déclarez `anonymisationComptes()` (une `AnonymisationCompteInterface`) ; elle est appelée dans la transaction de l'anonymisation pour retirer vos propres liens vers ce compte.
- **Démonstration** : un jeu qui fournit un contrat dont les autres démonstrations ont besoin (le référentiel des enfants) implémente `JeuDemoPrealableInterface` ; il est chargé avant les autres.
- Règles d'architecture (`CLAUDE.md §3`) : vos tables uniquement (préfixe `<id>_`), jamais celles d'un autre composant. Passez par les services du noyau (`TiersService`, `JournalWriter`, `FichierService`…). Vérifiez chaque permission côté serveur. Toute écriture produit sa ligne de journal dans la même transaction.

### Téléverser un fichier

Tout nouvel upload, photo ou autre fichier, est stocké sous `var/uploads/<id-module>/` dans l'installation Portal, hors racine web et sur le même système de fichiers. Les photos passent par `PhotoService`/`FichierService`. Les autres fichiers passent par `StockageModuleService::enregistrer()`, `chemin()` et `supprimer()` ; le module valide son format avant de le servir. Ne construisez pas de chemin absolu et n'écrivez jamais dans `public/`, `/tmp` ou un volume externe. Les fichiers déjà enregistrés restent à leur chemin ; aucun script de migration n'est prévu.

### Relier une application par la connexion unique (profil d'application, ADR 0049)

Si votre module relie une application qui se connecte avec le compte du portail (OpenID Connect), déclarez son **profil** ; le noyau garde tout ce qui touche à la sécurité :

```php
use Blobora\Core\Domain\Identite\FormatGroupes;
use Blobora\Core\Domain\Identite\ProfilApplication;

public function profilsApplications(): array
{
    return [new ProfilApplication(
        code: 'parrainage.forum',                  // préfixé par l'identifiant du module
        libelle: 'parrainage.forum.nom',           // clés de traduction
        description: 'parrainage.forum.description',
        cheminRetour: '/oauth/callback',           // ajouté à l'adresse de l'application
        portees: ['openid', 'profile', 'groups'],  // parmi openid, profile, email, groups
        formatGroupes: FormatGroupes::Noms,        // ou Objets (format Nextcloud, par défaut)
        cheminDeconnexion: null,                   // null : l'application ne gère pas la déconnexion back-channel
        configuration: "ISSUER={emetteur}\nCLIENT_ID={client_id}\nCLIENT_SECRET={secret}",
    )];
}
```

Pour proposer la création, envoyez l'administrateur sur `/admin/applications/proposee?profil=parrainage.forum&adresse=<adresse de l'application>&retour=/admin/parrainage`. Le noyau récapitule ce qui sera créé, attend sa validation, affiche une seule fois le secret et la configuration remplie ; votre code ne voit jamais le secret. Si votre module est désactivé, l'application garde sa connexion avec le profil par défaut.

## 4 bis. Parler à un autre module

Trois cas seulement, du préféré au toléré (ADR 0048, `CLAUDE.md §3`) :

1. **Contrat du noyau** : une interface dans `src/Core/`, avec une implémentation neutre par défaut, que votre module remplace dans `services()` (exemples : `EncaissementsInterface` remplacée par la Caisse, `AdhesionsInterface` par Adhérents, `EnfantsInterface` par Famille) ; ou **événement diffusé** (`evenements()`). Aucune dépendance entre modules.
2. **Dépendance déclarée** dans `dependances` : vous n'utilisez que l'**API publique** du module cible — ses services (`Service/`), ses valeurs (`Domain/`), ses interfaces à la racine — jamais son `Infrastructure/`, ses tables, ses contrôleurs ni ses gabarits. Désactiver le module cible désactive le vôtre.
3. Interdit : lire les tables ou les fichiers internes d'un autre composant, ou utiliser un module non déclaré.

**Enfants** (ADR 0056) : un module familial lit les enfants par `EnfantsInterface` (`visibles()`, `enfant($compte, $id)`…), qui applique déjà la visibilité ; il garde l'identifiant de l'enfant sans clé étrangère et le revérifie avant d'écrire. Sans module Famille, `disponible()` est faux : indiquez-le dans vos écrans. Déclarez `liensEnfants()` (une `LiensEnfantsInterface`) pour montrer ce que vous rattachez à l'enfant sur sa fiche et empêcher sa suppression tant que vous l'utilisez. Un module qui tenait ses propres enfants les reprend par `ImportEnfantsInterface` (ADR 0057) : `chercher()` un enfant correspondant, sinon `creer()` (valeur `EnfantAImporter`), et `rattacher()` pour ajouter les comptes qui manquent, sans jamais en retirer. Le contrat ne vérifie aucune permission : appelez-le seulement depuis une tâche, une commande ou un écran d'administration que vous protégez, dans votre propre transaction si vous écrivez aussi chez vous. Sans Famille, chaque opération lève `ImportRefuse` (clé de traduction à afficher).

**Hébergement de l'enfant** (ADR 0061) : `HebergementEnfantsInterface::hebergements($compte, $enfantId, $du, $au)` donne, pour chaque jour connu, une valeur `HebergementJour` (date, libellé court prêt à afficher comme « chez Papa », tiers ou compte facultatifs) ; un jour inconnu est absent, jamais deviné, et un enfant non visible du compte donne une liste vide. L'implémentation neutre n'a aucun jour (`disponible()` faux) : n'affichez alors rien, sans message. Traitez une exception du fournisseur comme « inconnu », sans bloquer votre écran. Un module de garde alternée fournit le contrat en le remplaçant dans `services()`.

**Photos à accès restreint** (noyau 1.48) : une photo ajoutée par `PhotoService` est lisible par tout compte connecté à l'adresse `/media/{uuid}`. Si tous ne doivent pas la voir, déclarez son type d'entité dans `photosRestreintes()` (ex. `['sco.photo_classe']`) : `/media` la refuse alors à tous, même quand votre module est inactif. Servez-la par une route de votre module, qui vérifie la visibilité et répond en `private, no-store`. Ne pas afficher l'UUID ne suffit pas : il figure aussi dans le journal.

## 4 ter. Fichiers de pilotage (modules officiels)

Chaque module officiel a, hors de son dossier de code, un dossier `modules/<id>/` (non distribué) avec `MODULE.md` (ce que le module expose au noyau et ce qu'il en consomme, une vingtaine de lignes), `ROADMAP.md` (tâches `<PRÉFIXE>-xx`) et sa spécification. Un module d'un autre auteur peut suivre le même modèle ; ce n'est pas obligatoire.

## 5. Vérifier son module

```bash
php bin/console modules:verifier
```

La commande contrôle, sans base de données :

- le manifeste et sa cohérence avec le dossier et la classe ;
- l'héritage de `ModuleAbstrait` ;
- la compatibilité du contrat et du noyau ;
- l'icône (aucun élément retiré par l'assainissement) ;
- les traductions du nom et de la description ;
- les dépendances (présentes et dans la bonne version).

La CI du projet la lance à chaque pull request. Lancez aussi `composer test`, `composer analyse` et `bin/console aide:verifier`.

## 6. Publier une version

1. Augmentez `version` dans `module.json` : correctif → dernier chiffre, évolution → chiffre du milieu. Ne passez jamais à la version majeure suivante sans décision explicite.
1. bis. Ajoutez **en tête** de `versions.json` une entrée pour cette version. C'est le journal simplifié affiché aux administrateurs, tout en bas du panneau Détails :

   ```json
   { "version": "1.8.0", "date": "2026-11-28", "notes": "Ce qui change, en une ligne de 300 caractères au plus." }
   ```

   Entrées de la plus récente à la plus ancienne. `modules:verifier` exige, pour un module officiel, que la première entrée soit la version du manifeste. Pour un module tiers, ce fichier est facultatif mais conseillé.
2. Ajoutez la note des utilisateurs dans `Aide/fr/nouveautes.md` et la ligne technique dans `CHANGELOG.md`.
3. Le catalogue des versions (phase 47) annonce la nouvelle version aux portails installés. Pour le projet, sa publication et sa signature sont décrites dans l'article d'aide « Catalogue des versions : hébergement et signature » (Administration, rubrique Maintenance).

## 7. Module d'un autre auteur (`extensions/<id>/`)

Un module qui n'est pas livré avec le portail se range **entièrement dans son propre dossier** :

```
extensions/<id>/
├── module.json         # avec "espace_de_noms": "Rustine\\Parrainage\\" (obligatoire)
├── icone.svg
├── versions.json       # notes de version (conseillé)
├── signature.json      # écrit par bin/catalogue signer-module (recommandé)
├── src/Module.php      # classe <espace_de_noms>Module, qui étend ModuleAbstrait
├── src/…               # autres classes, chargées en PSR-4 depuis src/
├── migrations/NNNN_description.sql
├── templates/          # espace de noms Twig "@<id>"
├── translations/fr/<id>.php
└── Aide/fr/
```

- **Identifiant** : le nom du dossier. Les identifiants des modules officiels (`core`, `stock`, `caisse`, `adherents`, `messagerie`, `aide`, `dons`, `vestiaire_enfants`, `catalogue_blobora`) sont refusés.
- **Espace de noms** propre à l'auteur, jamais `Blobora\`. Le portail enregistre un chargeur limité à ce préfixe et à `src/`. Pas de Composer : un module tiers n'apporte pas de dépendance (à revoir au jalon 9).
- **Aucun code n'est exécuté** avant l'acceptation par un administrateur, qui redonne son mot de passe. Jusque-là, seuls `module.json` et `icone.svg` sont lus : dans `module.json`, préférez donc un **nom et une description en texte** plutôt que des clés de traduction. L'acceptation vaut pour une **version** ; changer `version` demande une nouvelle acceptation.
- **Signature** : générez une fois votre paire de clés (`php bin/catalogue cles`), puis signez le dossier à chaque publication :

  ```bash
  php bin/catalogue signer-module extensions/<id>
  ```

  `signature.json` liste l'empreinte de chaque fichier et porte votre signature. Un fichier ajouté, retiré ou modifié rend le module « Non vérifié ». Donnez votre **clé publique** et son **empreinte** (`php bin/catalogue empreinte`) aux administrateurs, par votre site ou par courriel : en l'approuvant (onglet *Auteurs de confiance*), ils voient votre module « Vérifié ».
- **Revue Blobora** (ADR 0046) : envoyez votre archive signée au mainteneur. Après relecture, il ajoute sa signature de revue dans le champ `revues` de `signature.json`, **à côté** de la vôtre (`php bin/catalogue contresigner-module`). Votre module devient « Vérifié par Blobora » sur tous les portails à jour, sans que chaque administrateur ait à approuver votre clé ; il doit toujours l'accepter. La revue vaut pour une version : faites revoir chaque nouvelle version, sinon elle ne s'installe que chez les administrateurs qui ont approuvé votre clé. Recalculez l'empreinte de l'archive contresignée dans votre catalogue. Déclarez votre clé dans `cle_publique` du manifeste : c'est elle que la revue reconnaît pour lire votre catalogue.
- Exemple complet, utilisé par les tests : `tests/Fixtures/extensions/parrainage/`.

## 8. Environnements : production ou copie d'essai

Un portail déclare dans `var/config.php` s'il est le portail réel (`production`) ou une copie d'essai (`preproduction`, `recette`, `qualification`, `developpement`). Hors production, rien ne doit joindre une vraie personne ni une autre application (`docs/specifications/environnements.md`, ADR 0043).

- **Passez par les services du noyau** : `Courriels::programmer()` (courriels redirigés ou retenus), `EvenementsDiffuses::emettre()` (envois vers d'autres applications retenus). Votre module hérite de la garde sans rien écrire.
- **Pour un effet que vous produisez vous-même** (appel direct à une API, document officiel), demandez le mode à la garde avant d'agir :

  ```php
  use Blobora\Core\Domain\Environnement\Effet;
  use Blobora\Core\Domain\Environnement\ModeEffet;
  use Blobora\Core\Kernel\GardeEnvironnement;

  match ($garde->mode(Effet::ServiceExterne)) {
      ModeEffet::Reel => $client->envoyer($ecriture),
      ModeEffet::Simule => $this->garderPourPlusTard($ecriture), // rien ne part, l'état le montre
      ModeEffet::Bloque => null,
  };
  ```

  Dans un gabarit : `{% if not effet_autorise('document_officiel') %}` pour afficher la mention « SPÉCIMEN » (classes `specimen` et `carte--specimen` du thème).
- **Ne testez jamais le nom de l'environnement** (`EnvironnementPortail::Production`) ni le mode d'exécution (`app.env`) pour décider d'un effet : une installation peut surcharger chaque effet dans sa configuration. `environnement()->estProduction()` reste permis pour ce qui n'est pas un effet (refuser de créer des données de test sur le portail réel, par exemple).
- **Déclarez vos effets** dans `module.json` (`effets`) : l'administrateur voit dans le panneau Détails ce qu'ils deviennent dans l'environnement courant.
- Il n'existe pas d'effet propre à un module : s'il vous en faut un nouveau, il s'ajoute au noyau, avec sa politique.
- **Module réservé à certains environnements** (ADR 0045) : un module qui n'a rien à faire sur le portail réel (outil de test, de publication…) le **déclare** dans `module.json` :

  ```json
  "environnements": ["preproduction", "recette", "qualification", "developpement"]
  ```

  Ailleurs, le noyau le marque **Indisponible** et n'en charge rien (routes, services, menus, tâches, commandes) ; il refuse aussi de l'installer. Ne testez **jamais** l'environnement dans votre code pour décider si le module fonctionne : déclarez-le. Ce champ ne remplace pas la garde des effets : un module autorisé en recette y voit toujours ses courriels redirigés.

