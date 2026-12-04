# ADR 0046 — Contresignature des modules d'autres auteurs par une clé de revue

- **Statut :** proposé (phase 63, décisions d'Eric du 04/12/2026)
- **Date :** 4 décembre 2026
- **Spécification :** `docs/specifications/catalogue-blobora.md` §4.6 et §6

## Contexte

Un module d'un autre auteur est vérifié par la clé de son auteur, que **chaque administrateur** doit approuver dans Auteurs de confiance (ADR 0037, phase 43). Quand un auteur confie son module au mainteneur pour relecture, rien ne permet d'attester cette relecture auprès des portails.

Signer l'archive avec la **clé du projet** a été envisagé puis abandonné le 04/12/2026 : le module passerait pour officiel, alors que les modules officiels sont construits par la CI à partir du dépôt, et la séparation entre officiel et autres auteurs (ADR 0041, phase 53) serait brouillée.

## Options

1. **Clé du projet** sur l'archive de l'auteur. Abandonnée (ci-dessus).
2. **Clé de revue remplaçant la signature de l'auteur.** Format inchangé, mais on perd la preuve que l'archive vient de l'auteur.
3. **Clé de revue ajoutée à la signature de l'auteur**, dans un nouveau format 2 de `signature.json`. Les portails déjà installés, qui exigent le format 1, refuseraient les archives revues.
4. **Clé de revue ajoutée dans un champ facultatif `revues` du format 1.** Le lecteur actuel ignore les champs inconnus, et `signature.json` est exclu des empreintes : la signature de l'auteur reste valide.

Diffusion de la clé publique de revue : (a) livrée dans `noyau.json`, (b) approuvée à la main par chaque administrateur (la contresignature n'aurait alors presque aucun effet).

## Décision

Option 4 et (a).

- `noyau.json` porte `cle_revue`, distincte de `cle_publique`. Elle ne vaut que pour les modules d'autres auteurs, jamais pour le catalogue officiel ni les modules officiels. La clé du projet ne signe jamais une archive d'un autre auteur.
- La signature de revue porte sur la charge de l'auteur **et** sur la clé de l'auteur : elle atteste les fichiers et leur origine.
- Nouveau niveau de confiance **« Vérifié par Blobora »** : signature de l'auteur valide et revue valide. Une telle archive s'installe sans que la clé de l'auteur soit approuvée localement ; l'acceptation du module (réauthentification et case à cocher) reste obligatoire.
- La revue vaut pour une version. La clé d'auteur qu'elle désigne sert aussi à lire le catalogue de l'auteur pour ce module ; une nouvelle version non revue n'est installable que si l'administrateur a approuvé la clé de l'auteur.
- `'modules' => ['revue_blobora' => false]` permet à un hébergeur d'ignorer la clé de revue.

## Conséquences

- Les portails déjà installés acceptent une archive revue exactement comme avant (signature de l'auteur) ; seuls les portails à jour affichent « Vérifié par Blobora ».
- `SignatureModule`, `ConfianceModules`, le téléversement et la mise à jour d'un module d'un autre auteur sont étendus.
- La revue engage le mainteneur : elle est tracée (rapport, verdict, commentaire) dans le module Gestion du catalogue.
- Changer ou révoquer la clé de revue demande une mise à jour du noyau ; la révocation d'une revue précise est hors périmètre pour l'instant.
