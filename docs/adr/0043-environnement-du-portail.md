# ADR 0043 — Environnement du portail déclaré par l'installation

- **Statut :** accepté (phase 57, décisions d'Eric du 04/12/2026) ; réalisé et précisé en phase 58
- **Date :** 4 décembre 2026
- **Spécification :** `docs/specifications/environnements.md`

## Contexte

Le même code Blobora tourne en production, sur le VPS de test et sur les postes de développement. Plusieurs fonctions produisent des effets irréversibles hors du portail : courriels (ADR 0042), écritures dans Paheko (ADR 0033), messages Talk, pièces numérotées de la Caisse. Une recette montée à partir d'une sauvegarde de la production hérite des réglages de ces services et peut les déclencher. Les modules à venir ont besoin d'une règle commune pour savoir ce qu'ils ont le droit de faire.

Le noyau a déjà un mode d'exécution technique (`app.env` : `prod`, `dev`, `test`), toujours écrit à `prod` par l'installateur : il ne dit pas si un portail est réel ou d'essai.

## Options

1. **Environnement stocké dans la table `parametres`**, modifiable depuis l'administration. Simple, mais une base restaurée emporte « production » avec elle, et un clic suffit à changer d'environnement.
2. **Étendre `app.env`** à de nouvelles valeurs. Toutes les installations valent déjà `prod` sans l'avoir choisi, et `test` y désigne PHPUnit : les deux sens se mélangeraient.
3. **Environnement dans `var/config.php`, testé librement par les modules** (`if ($env === Production)`). Sûr vis-à-vis des restaurations, mais chaque module invente ses règles et l'ajout d'un environnement oblige à tout relire.
4. **Environnement dans `var/config.php` et garde des effets dans le noyau** : les modules demandent si un *type d'effet* est autorisé ; la politique est centralisée et surchargeable par installation.

Pour les portails existants, dont la configuration n'a pas la clé : (a) les considérer comme production, (b) les bloquer jusqu'à la modification du fichier, (c) demander l'environnement une fois à l'écran de mise à jour.

## Décision

Option 4, et (c) pour les portails existants.

- `var/config.php` déclare l'environnement (clé `environnement`), avec des identifiants sans accent (`production`, `preproduction`, `recette`, `qualification`, `developpement`), jamais la base, et il ne se modifie pas depuis le web.
- Seule exception : quand la clé manque, l'écran Mettre à jour (réauthentifié) demande l'environnement avec un message d'information explicatif et l'écrit dans `var/config.php` avec le générateur de l'installateur. Si le fichier n'est pas modifiable, ou si la mise à jour passe par la console, le portail est considéré comme production et Maintenance indique la ligne à ajouter ; `bin/console environnement:declarer` fait la même écriture.
- Le noyau définit les types d'effet (`COURRIEL`, `SERVICE_EXTERNE`, `DOCUMENT_OFFICIEL`, `INDEXATION_PUBLIQUE`) et une politique par défaut pour 4 familles d'environnements (recette et qualification partagent la leur), en mode réel, simulé ou bloqué. Les courriels sont redirigés vers une adresse de contrôle en pré-production, recette et qualification.
- Les services du noyau (courriel, boîte d'envoi, PDF) appliquent la garde eux-mêmes. Un module ne la consulte que pour un effet qu'il produit sans eux.
- Hors production : bandeau permanent (orange en pré-production, bleu en recette et qualification, violet en développement) et préfixe du titre et du nom de la PWA.
- Le mode d'exécution `app.env` reste séparé et garde son nom (`Kernel\Environnement`) et tout ce qu'il commande (traces, Twig, transports de test, HTTP local) ; la nouvelle notion s'appelle `EnvironnementPortail`. Renommer l'enum existante aurait cassé les versions publiées des modules officiels qui l'utilisent. Clé absente : `developpement` en mode `dev`, politique de production en mode `test` (comportement des tests inchangé).
- Détection d'une base copiée depuis la production : reportée à une phase ultérieure.

## Conséquences

- Une recette ou une pré-production restaurée depuis la production n'envoie rien hors du portail par défaut.
- Aucun portail existant n'est interrompu par la mise à jour ; un portail resté non déclaré se comporte comme avant et le signale.
- Un nouveau module hérite de la protection en passant par les services du noyau. Le champ facultatif `effets` de `module.json` documente ce qu'il produit, sans changer le contrat de module.
- Un nouveau type d'effet s'ajoute dans le noyau, avec sa ligne de politique. Les modules ne créent pas les leurs.
- La boîte d'envoi des événements gagne l'état `retenu`. Le service de courriel gagne la redirection. L'installateur et l'écran de mise à jour partagent le générateur de `var/config.php`.
- Deux enums voisines (`Kernel\Environnement`, mode d'exécution ; `EnvironnementPortail`) : leurs commentaires renvoient l'une à l'autre.
- Changer d'environnement une fois déclaré demande un accès aux fichiers, ce qui est voulu.
