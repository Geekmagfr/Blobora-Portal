---
titre: Modules d'autres auteurs
resume: Installer un module qui n'est pas livré avec le portail, l'accepter en connaissance de cause, et approuver les auteurs de confiance.
ordre: 36
role_min: admin
routes: [core.modules.accepter, core.modules.auteurs]
mots_cles: [module, tiers, extension, auteur, confiance, signature, vérifié, revue, vérifié par blobora, accepter, clé, mettre à jour, catalogue de l'auteur]
voir_aussi: [core.administration.modules, core.administration.catalogue-versions]
---
Le portail accepte des modules écrits par d'autres personnes ou organisations. Ils se rangent dans le dossier **`extensions/`** du portail, un dossier par module. Une mise à jour du portail ne touche jamais ce dossier.

::: attention
Un module **s'exécute avec tous les droits du portail** : il peut lire et modifier toutes les données (comptes, tiers, stock, caisse, adhérents). Le portail ne peut pas l'en empêcher. N'installez que le module d'un auteur en qui vous avez confiance, obtenu à une source sûre.
:::

## Installer un module

1. Téléversez son archive `.zip` avec **Ajouter un module** (onglet **Mises à jour** ou **Disponibles**) : elle doit être signée par un auteur de confiance (voir l'aide **Ajouter un module**). Sinon, copiez le dossier du module dans `extensions/`, par FTP ou avec Git. Exemple : `extensions/parrainage/`.
2. Ouvrez **Paramètres généraux → Modules** : le module y apparaît **Inactif**, avec son auteur et sa version.
   - **Aucun de ses fichiers de code n'est lu** à ce stade : le portail affiche seulement sa description.
3. Cliquez sur **Accepter…**.
   - La page rappelle le risque et indique si le module est **Vérifié** ou **Non vérifié**.
   - Cochez la case « Je comprends… », puis saisissez **votre mot de passe**.
4. La confirmation d'activation habituelle suit, avec les dépendances et la mise à jour de la base si besoin.

L'acceptation est notée dans le **journal**. Elle vaut pour **une version** : si les fichiers du module sont remplacés par une nouvelle version, le portail ne la charge pas avant une **nouvelle acceptation**. La carte l'annonce.

## Mettre à jour un module d'un autre auteur

Si l'auteur publie un **catalogue signé** (adresse dans le `module.json` du module) et que sa clé est approuvée dans **Auteurs de confiance**, le portail le lit une fois par jour. Quand une version plus récente est annoncée, la carte du module affiche **Mettre à jour** :

- la nouvelle version est téléchargée depuis le catalogue de l'auteur, relu et vérifié au moment de lancer ;
- l'archive doit être signée par **la même clé** que le catalogue, sinon rien n'est installé ;
- la confirmation reprend la case « Je comprends… » pour la **nouvelle version** : après la mise à jour, le module reste accepté et actif ;
- la base et le code sont sauvegardés avant, comme pour le portail : en cas d'échec tout revient comme avant, et **Revenir à la version précédente** reste possible pendant 7 jours.

Un module d'un autre auteur se met à jour **seul**. Si sa nouvelle version demande un portail plus récent, mettez d'abord le portail à jour. Vous pouvez aussi téléverser la nouvelle version avec **Ajouter un module**.

## Vérifié par Blobora, Vérifié ou Non vérifié

- **Vérifié par Blobora** : le module est signé par son auteur, et **cette version** a été relue puis **contresignée** par la revue du projet Blobora. Aucun fichier n'a été modifié depuis. Vous pouvez l'installer sans approuver vous-même la clé de l'auteur ; vous devez toujours l'**accepter** (mot de passe et case « Je comprends… ») : la revue éclaire votre décision, elle ne la prend pas à votre place.
- **Vérifié** : tous les fichiers du module sont **signés** par un auteur que vous avez approuvé (onglet **Auteurs de confiance**), et aucun n'a été modifié depuis.
- **Non vérifié** : le module n'est pas signé, ou il est signé par une clé que vous n'avez pas approuvée. Cela vaut aussi quand un fichier a été ajouté, retiré ou modifié depuis la signature.

« Non vérifié » ne veut pas dire « dangereux ». Cela veut dire que **rien ne prouve** que les fichiers viennent bien de leur auteur, tels qu'il les a publiés.

La revue vaut pour **une version**. Pour un module « Vérifié par Blobora », le portail lit aussi le catalogue de son auteur, et propose ses nouvelles versions. Une nouvelle version **pas encore revue** ne s'installe que si vous avez approuvé la clé de l'auteur ; sinon, la mise à jour s'arrête avant d'installer quoi que ce soit, et le message l'explique.

Pour ne pas tenir compte de la revue Blobora (hébergeur qui veut approuver lui-même chaque auteur), ajoutez `'revue_blobora' => false` dans le tableau `modules` de `var/config.php`.

## Approuver un auteur de confiance

1. Demandez à l'auteur sa **clé publique** et son **empreinte**, par un autre canal que le module lui-même : son site, un courriel, un appel.
2. Onglet **Auteurs de confiance** : saisissez son nom et sa clé publique, puis **Approuver cette clé**.
3. Comparez l'**empreinte** affichée avec celle que l'auteur vous a donnée : elles doivent être identiques.

**Retirer la confiance** rend ses modules « Non vérifié », sans les désactiver. La clé reste dans l'historique, et chaque approbation ou retrait est journalisé.

## Interdire les modules d'autres auteurs

Pour un hébergement où personne ne doit installer de module extérieur, ajoutez la clé `tiers` dans le tableau `modules` de `var/config.php` (s'il existe déjà, ajoutez seulement la ligne `'tiers' => false,`) :

```php
'modules' => ['tiers' => false],
```

Les modules du dossier `extensions/` restent alors affichés, mais ne sont jamais chargés.

## Pour les auteurs de modules

La structure d'un module, son fichier `module.json` et la signature avec `php bin/catalogue signer-module extensions/<id>` sont décrits dans le guide `docs/DEVELOPPER_UN_MODULE.md` du dépôt du portail. Pour obtenir la mention « Vérifié par Blobora », envoyez votre archive signée au mainteneur du projet : il la relit, ajoute sa signature de revue à côté de la vôtre et vous la renvoie. Publiez alors cette archive dans votre catalogue, avec sa nouvelle empreinte.
