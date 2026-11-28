---
titre: Paramètres généraux et modules
resume: Nom et logo de l'association, données et confidentialité, connexion, exports, et activation des modules.
ordre: 30
role_min: admin
routes: [core.parametres, core.parametres.association, core.parametres.donnees, core.parametres.connexion, core.parametres.exports, core.parametres.modules]
mots_cles: [modules, activer, logo, session, déconnexion, conservation, corbeille, csv]
voir_aussi: [core.administration.catalogue-versions]
---
## Le sommaire

**Administration → Paramètres généraux** présente une tuile par sujet, avec sa **valeur actuelle**. Touchez une tuile pour ouvrir sa page. Chaque page a **son propre bouton Enregistrer** et ne modifie que ses réglages. Chaque modification est notée dans le journal.

En bas du sommaire, l'état des **tâches automatiques** est résumé. Le détail se trouve dans **Maintenance**.

## Association

Le nom de l'association, et son logo, affiché dans l'en-tête et sur la page de connexion. Le logo actuel est montré en aperçu. **Remplacer le logo…** ouvre le choix d'une image (JPEG, PNG ou WebP). Cochez **Retirer le logo** pour revenir au nom seul.

## Données et confidentialité

- **Corbeille** : durée pendant laquelle une fiche supprimée peut être restaurée.
- **Durées de conservation des personnes** : un tableau donne, pour chaque qualité (adhérent, emprunteur…), la durée pendant laquelle les coordonnées sont gardées après la dernière interaction. Passé ce délai, la personne est proposée à l'anonymisation.

## Connexion et exports

- **Connexion** : déconnexion automatique après inactivité. Une durée courte est utile sur les appareils partagés de l'atelier.
- **Exports** : séparateur des fichiers CSV. Le point-virgule s'ouvre directement dans LibreOffice et Excel en français.

## Activer ou désactiver un module

Dans **Modules**, cochez les modules à utiliser : Stock, Caisse, Adhérents (qui demande la Caisse), Messagerie, Aide… Après l'activation, le portail applique la mise à jour de la base si besoin. Les liens **Réglages du module** mènent aux réglages propres à chacun.

Désactiver un module masque ses écrans, ses menus **et son aide**, sans toucher aux données : en le réactivant, tout revient. Chaque activation, désactivation et changement de version d'un module est noté dans le **journal**.

Chaque module a sa propre **icône**, la même dans le menu, la barre du bas, l'accueil et l'aide. Une prochaine version présentera les modules en cartes, avec leur auteur, leur version et l'annonce des mises à jour (voir l'article sur le catalogue des versions).
