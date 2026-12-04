---
titre: Ajouter un module
resume: Installer ou mettre à jour un module en téléversant son archive .zip signée, sans passer par le catalogue ni par FTP.
ordre: 46
role_min: admin
routes: [core.mises_a_jour.ajouter]
mots_cles: [ajouter un module, téléverser, archive, zip, installer, sans réseau, signature, auteur de confiance, empreinte]
voir_aussi: [core.administration.mises-a-jour, core.administration.modules-tiers, core.administration.modules]
---
**Paramètres généraux → Modules**, onglet **Mises à jour** ou **Disponibles**, bouton **Ajouter un module** : vous téléversez l'archive `.zip` d'un module, le portail la vérifie, vous dit ce qu'elle contient, puis l'installe après votre confirmation.

C'est utile :

- quand le serveur **ne peut pas joindre le catalogue** (hébergeur qui bloque les connexions sortantes) : téléchargez vous-même `blobora-<module>-X.Y.Z.zip` depuis la page *Releases* du projet, puis téléversez-le ;
- pour installer le **module d'un autre auteur**, distribué sous forme d'archive.

## Quelles archives sont acceptées

| Archive | Signée par | Installée dans |
|---|---|---|
| Module officiel (`Stock/`, `Caisse/`…) | la **clé du projet** | `src/Modules/` |
| Module d'un autre auteur (`parrainage/`…) | une clé approuvée dans **Auteurs de confiance**, ou son auteur **et** la revue Blobora (« Vérifié par Blobora ») | `extensions/` |

Toute autre archive est **refusée** avant l'installation : archive non signée, fichier modifié depuis la signature, clé inconnue, module officiel signé par une autre clé que celle du projet, identifiant réservé aux modules officiels utilisé par un autre auteur, ou module **réservé à d'autres environnements** que celui de ce portail. Rien n'est exécuté pendant la vérification.

::: astuce
**Clé inconnue ?** Le message affiche l'**empreinte** de la clé qui a signé l'archive. Si vous faites confiance à l'auteur, comparez-la avec celle qu'il publie (site, courriel), puis approuvez sa clé dans **Auteurs de confiance** et téléversez de nouveau l'archive.
:::

## Pas à pas

1. Cliquez sur **Ajouter un module**, choisissez l'archive (20 Mo au plus, et dans la limite de votre hébergement) puis **Vérifier l'archive**.
2. L'écran affiche le module, sa version, qui l'a signé et l'empreinte de la clé, ainsi que les contrôles habituels (droits d'écriture, espace disque…).
3. Pour un module d'un autre auteur, cochez la case « Je comprends… ». Saisissez votre mot de passe, puis lancez.
4. La page de progression conduit l'opération, comme une mise à jour : maintenance, sauvegarde, installation, base de données.

## Après l'ajout

- **Nouveau module** : il arrive **désactivé**. Activez-le depuis la page **Modules** ; un module d'un autre auteur doit d'abord être **accepté**.
- **Module déjà installé** : l'archive doit porter une version **plus récente** ; elle remplace l'ancienne, avec sauvegarde et **Revenir à la version précédente** possible pendant 7 jours. Un module d'un autre auteur déjà accepté le reste dans sa nouvelle version.
- L'archive téléversée mais pas confirmée est effacée au bout d'un jour.

Le bouton n'apparaît pas pour un portail installé avec Git, ni si les mises à jour depuis l'interface sont désactivées par la configuration du serveur. Les modules d'autres auteurs sont refusés si la configuration les interdit (`modules.tiers`).
