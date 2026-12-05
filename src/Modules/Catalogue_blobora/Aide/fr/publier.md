---
titre: Publier une version
resume: Signer les archives d'une version construite par GitHub, puis publier son catalogue.
ordre: 20
role_min: admin
routes: [catalogue_blobora.publier]
mots_cles: [publier, version, étiquette, signer, archives, github, release, catalogue]
voir_aussi: [core.administration.catalogue-versions]
---
Quand vous posez une étiquette (`v1.27.0` pour le portail, `stock-v1.12.0` pour un module), GitHub construit les archives et un catalogue **non signé**, puis les joint à la page de la version. La publication les signe et les met en ligne.

1. **Publier une version** : indiquez l'étiquette. Les fichiers sont récupérés et **contrôlés** : catalogue lisible, archives présentes, modules compatibles avec le portail publié. Rien n'est encore signé.
2. **Confirmer** : donnez votre mot de passe et les secrets non mémorisés. Chaque archive reçoit son `signature.json`, le catalogue est complété (empreintes, tailles, dates) puis signé avec la clé du projet.
3. Les archives, puis le catalogue et sa signature, remplacent ceux de la page de version sur GitHub ; le catalogue et sa signature sont déposés sur le serveur du catalogue.
4. Les deux adresses sont relues comme le ferait un portail.

Une seule opération à la fois. Un module marqué « non distribué » (comme celui-ci) n'est jamais publié.

::: astuce
Dans un environnement où la publication n'est pas réelle (surcharge de la configuration), les fichiers signés vous sont proposés au téléchargement, avec les commandes `gh` et `scp` à lancer vous-même.
:::
