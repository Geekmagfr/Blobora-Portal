# Refonte de Administration → Paramètres généraux

État : **validée par Eric le 28/11/2026** (maquettes acceptées) ; réalisée en phase 39 (1.10.0). Version visée : **1.10.0**. Maquettes : `docs/maquettes/parametres-generaux/` (bureau et téléphone).

## 1. Constats (page actuelle, 1.9.1)

- 3 700 px de haut sur ordinateur et 6 300 px sur téléphone. On y trouve, au même niveau :
  - des liens vers d'autres pages ;
  - un long formulaire ;
  - le formulaire des modules ;
  - un tableau technique des tâches.
- Les liens du haut (Consultation publique, Applications, Groupes, Maintenance, Démonstration) doublent les tuiles de la page Administration.
- Un seul bouton « Enregistrer » sert pour le nom de l'association, le séparateur CSV, la corbeille, les durées de conservation et la connexion.
- Le champ logo affiche le bouton du navigateur en anglais (« Choose File ») et ne présente pas toujours le logo actuel.
- « Durée de conservation — » est répété 7 fois.
- Le tableau des tâches déborde sur téléphone, et ses résultats sont techniques (« stock.disponibilites : 1 correction(s) », « Déclenchée par : connexion »).
- Le fil d'Ariane dit « Paramètres généraux » et le titre « Paramètres du portail ».

## 2. Décisions validées par Eric le 28/11

| Sujet | Décision |
|---|---|
| Découpage | **Sous-pages et sommaire** : la page devient un sommaire en tuiles, et chaque tuile ouvre une page courte avec son propre bouton Enregistrer |
| Tâches automatiques | **Déplacées dans Maintenance**. Les Paramètres ne gardent qu'un état résumé avec un lien |
| Modules | **Jalon à part** : refonte profonde sur le modèle de la page Extensions de Paheko. Dans cette refonte, la sous-page Modules reprend le formulaire actuel tel quel |
| Correctifs inclus | Durées de conservation en tableau ; logo avec aperçu et boutons en français ; titre « Paramètres généraux » partout ; résultats des tâches rédigés pour un bénévole |

## 3. Écrans

### 3.1. Sommaire `/admin/parametres` (maquettes `1-sommaire-*`)
- Titre « Paramètres généraux » et une phrase d'introduction.
- Tuiles, sur le modèle de la page Administration, avec en plus la **valeur actuelle** :

| Tuile | Contenu de la sous-page | Valeur affichée sur la tuile |
|---|---|---|
| 🏛 Association | nom, logo | nom de l'association, logo défini ou non |
| 🔒 Données et confidentialité | corbeille, durées de conservation | durée de la corbeille, durée la plus courante pour les personnes |
| 🔐 Connexion | déconnexion automatique | durée choisie |
| 📤 Exports | séparateur CSV | séparateur choisi |
| 🧩 Modules | formulaire actuel des modules | nombre de modules actifs sur le total |

- Carte « Tâches automatiques » : une pastille OK ou « À regarder », une phrase sur le dernier passage et un lien « Voir le détail dans Maintenance ».
- Plus aucun lien vers Consultation publique, Applications, Groupes, Maintenance ou Démonstration : ils sont déjà sur la page Administration.

### 3.2. Sous-pages
- Adresses : `/admin/parametres/association`, `/donnees`, `/connexion`, `/exports`, `/modules`.
- Fil d'Ariane : Accueil › Administration › Paramètres généraux › *sous-page*.
- Un formulaire, un bouton Enregistrer et un lien « ← Retour aux paramètres généraux ».
- Chaque sous-page n'enregistre que ses propres champs : les autres réglages ne sont jamais réécrits.
- **Association** (maquettes `2-association-*`) : nom, puis le logo actuel en aperçu à côté du bouton « Remplacer le logo… » (champ fichier masqué derrière un bouton en français), et une case « Retirer le logo ». Sans logo : seulement le bouton « Ajouter un logo… ».
- **Données et confidentialité** (maquettes `3-donnees-*`) : la corbeille, puis un tableau avec une colonne Qualité et une colonne « Conserver pendant », une ligne par qualité. Chaque liste déroulante a une étiquette accessible complète (« Durée de conservation — Adhérent »).
- **Connexion**, **Exports** : les champs actuels, chacun avec son aide.
- **Modules** : le formulaire actuel, sans changement, en attendant le jalon dédié.

### 3.3. Maintenance → Tâches automatiques (maquettes `4-maintenance-taches-*`)
- Une **carte par tâche**, sur ordinateur comme sur téléphone, sans tableau, **avec la même typographie que les tuiles** (validé par Eric le 28/11) :
  - titre en vert et en gras (`carte-lien__titre`), précédé d'une **icône** déclarée par la tâche (🔑 sessions, 🚪 tentatives de connexion, 🗑 corbeille, 🔧 vérifications, 💬 messagerie, 💶 comptabilité, 🪪 annuaire) ;
  - libellé clair ;
  - pastille « OK », « À regarder » ou « Erreur » ;
  - **résultat rédigé** (« 1 fichier qui ne sert plus à rien attend sa suppression ») ;
  - « Dernier passage il y a 2 h · lancé automatiquement » ou « … · lancé à la main ».
- Le bouton « Lancer toutes les tâches maintenant ».
- Un bloc repliable « Pour l'hébergeur : déclencher les tâches automatiquement », qui contient la ligne crontab, l'adresse secrète et son bouton.
- Chaque tâche fournit une **icône** et un **résultat rédigé**, une phrase en français par résultat, déclarée par le composant de la tâche. Le rapport technique reste dans le journal des exécutions.

## 4. Compatibilité
- L'ancre `/admin/parametres#taches` n'est pas transmise au serveur et ne peut donc pas être redirigée : le sommaire affiche à la place un lien « Voir le détail dans Maintenance » vers `/admin/maintenance#taches`. Les formulaires des tâches passent sous `/admin/maintenance/taches` et `/admin/maintenance/jeton-cron` (permission `core.entretien.gerer`, réservée comme avant aux administrateurs).
- Les liens d'aide existants restent valides : les articles d'aide seront découpés par sous-page.
- Les routes POST actuelles sont remplacées par une route par sous-page. Elles gardent la protection CSRF et la permission `core.parametres.gerer`, et journalisent comme aujourd'hui.

## 5. Hors périmètre
- **Page Modules façon « Extensions » de Paheko** : jalon à part (voir `ROADMAP.md`).
- Le correctif de l'icône « Ajouter » de la barre du bas est une phase distincte (1.9.2).
