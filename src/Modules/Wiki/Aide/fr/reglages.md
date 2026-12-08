---
titre: Régler le wiki
resume: Relier le portail à BookStack, essayer la connexion et l'afficher dans le portail.
ordre: 20
role_min: admin
routes: [wiki.reglages]
mots_cles: [bookstack, wiki, jeton, api, iframe, cadre, ALLOWED_IFRAME_HOSTS]
---
**Administration › Wiki** réunit les réglages du wiki :

1. **Adresse de BookStack**, par exemple `https://wiki.exemple.fr`.
2. **Jeton d'API** : dans BookStack, ouvrez **Mon compte › Jetons d'API** et créez un jeton avec un compte dont le rôle a la permission « Accéder à l'API du système ». Recopiez son identifiant et son secret. Le secret est chiffré et n'est plus jamais affiché ; laissez le champ vide pour le garder.
3. **Le wiki s'ouvre** dans le portail (recommandé) ou à la place de la page du portail.

**Essayer la connexion** demande à BookStack la liste de ses livres, sans rien modifier, et dit ce qui ne va pas : adresse injoignable, jeton refusé ou permission manquante.

## Afficher BookStack dans le portail

BookStack refuse par défaut d'être affiché dans un autre site. Ajoutez dans son fichier `.env` la ligne indiquée sur la page (`ALLOWED_IFRAME_HOSTS="…"`, avec l'adresse du portail), puis rechargez BookStack.

::: attention
BookStack et le portail doivent être sur le **même domaine** (par exemple `wiki.exemple.fr` et `portail.exemple.fr`). Sinon, le navigateur bloque la session de BookStack dans le cadre : choisissez alors « à la place de la page du portail ».
:::

Les appels à BookStack sont réels dans tous les environnements, y compris en recette ou en pré-production : reliez-y plutôt un BookStack de test.
