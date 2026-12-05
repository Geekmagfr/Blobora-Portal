---
titre: Régler le wiki
resume: Relier le portail à BookStack, s'y connecter avec le compte du portail et l'afficher dans le portail.
ordre: 20
role_min: admin
routes: [wiki.reglages]
mots_cles: [bookstack, wiki, jeton, api, iframe, cadre, ALLOWED_IFRAME_HOSTS, openid, connexion unique, rôles, groupes]
---
**Administration › Wiki** réunit les réglages du wiki :

1. **Adresse de BookStack**, par exemple `https://wiki.exemple.fr`.
2. **Jeton d'API** : dans BookStack, ouvrez **Mon compte › Jetons d'API** et créez un jeton avec un compte dont le rôle a la permission « Accéder à l'API du système ». Recopiez son identifiant et son secret. Le secret est chiffré et n'est plus jamais affiché ; laissez le champ vide pour le garder.
3. **Le wiki s'ouvre** dans le portail (recommandé) ou à la place de la page du portail.

**Essayer la connexion** demande à BookStack la liste de ses livres, sans rien modifier, et dit ce qui ne va pas : adresse injoignable, jeton refusé ou permission manquante.

## Se connecter avec le compte du portail

Dans **Connexion par le compte du portail**, touchez **Créer la connexion unique** : le portail récapitule ce qu'il va créer (application « BookStack », adresse de retour, informations transmises), vous choisissez le rôle minimal, puis vous validez. Il affiche alors, **une seule fois**, le bloc à recopier dans le fichier `.env` de BookStack (connexion OpenID Connect, connexion automatique, groupes, affichage dans le portail). Redémarrez BookStack ensuite.

Si vous avez perdu ce bloc, ouvrez l'application connectée et renouvelez son secret : la configuration complète s'affiche à nouveau.

Chaque membre reçoit dans BookStack les rôles qui portent le **même nom que ses groupes** dans le portail (rôles et groupes libres, avec le préfixe), par exemple « LET — Contributeurs ». Créez ces rôles dans BookStack (**Paramètres › Rôles**) et donnez-leur les permissions voulues.

::: attention
Il faut BookStack 24.02 ou plus récent. Chaque membre doit avoir une **adresse courriel** dans le portail : BookStack en a besoin pour créer son compte. Désactiver un compte dans le portail empêche toute nouvelle connexion à BookStack, mais une session déjà ouverte y reste valable jusqu'à son expiration.
:::

## Afficher BookStack dans le portail

BookStack refuse par défaut d'être affiché dans un autre site. Ajoutez dans son fichier `.env` la ligne indiquée sur la page (`ALLOWED_IFRAME_HOSTS="…"`, avec l'adresse du portail), puis rechargez BookStack.

::: attention
BookStack et le portail doivent être sur le **même domaine** (par exemple `wiki.exemple.fr` et `portail.exemple.fr`). Sinon, le navigateur bloque la session de BookStack dans le cadre : choisissez alors « à la place de la page du portail ».
:::

Les appels à BookStack sont réels dans tous les environnements, y compris en recette ou en pré-production : reliez-y plutôt un BookStack de test.
