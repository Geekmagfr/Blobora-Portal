# ADR 0049 — Profils d'application connectée fournis par les modules

- **Statut :** accepté (décisions d'Eric du 05/12/2026, PR #81)
- **Date :** 5 décembre 2026
- **Tâches :** CORE-53 (noyau), utilisé par WIK-03 (module Wiki)

## Contexte

Le portail est fournisseur d'identité OpenID Connect depuis le jalon 5 (ADR 0023) : applications connectées déclarées par l'administrateur, code d'autorisation avec PKCE, `sub` propre à chaque application, groupes (SPECIFICATION.md §17.2), déconnexion back-channel déclenchée par la fin d'accès d'un compte (`FinAcces`).

Ce fournisseur a été construit pour une seule application, Nextcloud : `GroupesTransmis` produit la revendication `groups` sous forme d'objets `{"gid", "displayName"}`, format attendu par `user_oidc`, pour toutes les applications. Le module Wiki (WIK-03) doit relier **BookStack**, qui attend une **liste de noms** dans la revendication de groupes, ne prend pas en charge la déconnexion back-channel et se configure par un fichier `.env`. Eric a par ailleurs décidé que le module Wiki **crée lui-même** l'application connectée en indiquant ce qu'il fait.

Question posée : laisser le fournisseur d'identité dans le noyau, ou le déplacer dans un module généraliste qui porterait les particularités de chaque application ?

## Options

1. **Déplacer le fournisseur d'identité dans un module** (« Connexion unique »). Allège le noyau de `league/oauth2-server` sur les portails qui ne s'en servent pas. Mais le fournisseur dépend de tout le cycle de vie des comptes (désactivation, retrait de rôle, fermeture des sessions, anonymisation) : le module devrait s'accrocher à chacun de ces actes, et un oubli laisserait un compte désactivé se connecter ailleurs. Décocher ce module couperait toutes les applications à la fois ; Messagerie et Wiki en dépendraient (cas 2 de l'ADR 0048 au lieu du cas 1). Clés, découverte à la racine et émetteur `app.url` resteraient de toute façon liés à l'installation. Migration coûteuse d'un composant testé.
2. **Réglage par application dans le noyau** (format des groupes choisi à la main dans Applications connectées). Simple, mais chaque nouvelle application ajoute des réglages techniques que l'administrateur doit connaître ; ne règle ni la création par un module ni la configuration à recopier.
3. **Fournisseur dans le noyau + profils d'application fournis par les modules** (contrat du noyau, cas 1 de l'ADR 0048).

## Décision

Option 3. **Le noyau garde tout ce qui touche à la sécurité** (clés, découverte, flux, PKCE, `sub`, rôles autorisés, fin d'accès, secrets, journal). **Un module décrit l'application qu'il relie** par un profil.

- **Déclaration** : nouvelle méthode `ModuleInterface::profilsApplications(): list<ProfilApplication>` (vide par défaut dans `ModuleAbstrait`). `ProfilApplication` (`src/Core/Domain/Identite/`) est une **valeur**, pas une interface : aucun code du module ne s'exécute pendant le flux. Le registre ignore un profil mal déclaré (code non préfixé par l'identifiant du module, chemin qui n'est pas un chemin, portées hors `openid profile email groups` ou sans `openid`). Le noyau ne connaît aucun profil par son nom.
- **Contenu d'un profil** (valeurs, pas de code exécuté pendant le flux OpenID Connect) :
  - code qualifié (`wiki.bookstack`), libellé, **description de ce que fait l'application**, affichée à l'administrateur ;
  - adresses de retour et de déconnexion calculées à partir de l'adresse de l'application (`<adresse>/oidc/callback`) ;
  - portées demandées ;
  - **format des groupes**, choisi parmi ceux que le noyau sait produire : `objets` (`{gid, displayName}`, comportement actuel) ou `noms` (liste des `displayName`). Un module ne peut pas ajouter de revendication libre : le noyau reste seul à fabriquer les jetons ;
  - prise en charge de la déconnexion back-channel (oui / non), pour l'aide et l'écran de l'application ;
  - modèle du **bloc de configuration à recopier** côté application, rempli par le noyau : marqueurs `{emetteur}`, `{client_id}`, `{secret}`, `{portail}`, `{application}`, `{portees_sans_openid}`. Il s'affiche avec le secret, à la création et à chaque renouvellement.
- **Profil par défaut** : sans profil, une application garde exactement le comportement actuel (format `objets`). Aucun changement pour les applications déjà déclarées, dont Nextcloud.
- **Création par un module** : un module propose une application par un lien vers `/admin/applications/proposee?profil=<code>&adresse=<adresse de l'application>&retour=<page du module>` (`retour` : chemin local seulement) ; l'administrateur arrive sur un **écran du noyau** qui récapitule ce qui sera créé (profil et sa description, adresses, portées, format des groupes, rôles autorisés modifiables, origine « module Wiki »), valide, puis voit **une seule fois** le secret et le bloc de configuration. Le secret ne passe jamais par le code du module. Création journalisée avec le module d'origine. L'application se gère ensuite comme les autres (suspendre, supprimer, renouveler le secret).
- **Schéma** : `applications_connectees.profil VARCHAR(100) NULL` (code qualifié, `NULL` = profil par défaut) et `applications_connectees.module_origine VARCHAR(50) NULL`, migration `core/0023` (lecture tolérante tant qu'elle n'est pas passée) ; références polymorphes, sans clé étrangère vers un module (`DATABASE.md`, règles).
- **Module d'origine désactivé ou désinstallé** : la connexion n'est pas coupée (elle relève du noyau) ; l'application repasse au profil par défaut et l'écran Applications connectées le signale (accord d'Eric du 05/12/2026).

## Conséquences

- Le fournisseur d'identité reste dans le noyau ; il devient capable de servir plusieurs familles d'applications sans connaître aucune d'elles.
- La question des groupes pour BookStack est réglée par son profil (format `noms`), sans réglage manuel.
- Le module Wiki dépend de CORE-53 (WIK-03). La Messagerie peut, sans obligation, déclarer plus tard un profil `messagerie.nextcloud` (même format que le profil par défaut) pour proposer la création guidée de l'application Nextcloud.
- `docs/DEVELOPPER_UN_MODULE.md`, `API.md §2`, `SPECIFICATION.md §17.1`, `DATABASE.md` et l'aide « Applications connectées » seront mis à jour par CORE-53.
- Les portails sans application connectée ne voient aucun changement ; `league/oauth2-server` reste une dépendance du noyau (ADR 0023).
