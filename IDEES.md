# IDEES.md — Boîte à idées

**Statut :** en réflexion (4/33 idées basculées en développement)  
**Règle :** une idée n'a ni spécification ni tâche. Quand Eric la bascule en développement, elle reçoit un dossier `modules/<id>/` avec son `MODULE.md` et sa `ROADMAP.md` (tâches `<PRÉFIXE>-01`…, la première étant la spécification à valider) ; elle reste ici, marquée « → <PRÉFIXE>-01 ». Une idée écartée garde son numéro et passe à ⊘ avec la date et la raison.  
Claude ne lit ce fichier que sur demande d'Eric.

Légende : ☐ en réflexion · ☑ basculée en développement · ⊘ écartée

Origine : idées notées par Eric le 05/12/2026 pour un usage **portail de famille**, dans le prolongement du Vestiaire des enfants (ID-01 à ID-16), et anciennes idées « hors feuille de route » (ID-17 à ID-19). Dépendances indicatives : les enfants vivent aujourd'hui dans le Vestiaire des enfants (`VDE`) ; si plusieurs modules familiaux en ont besoin, une tâche du noyau « profils d'enfants partagés » sera ouverte à la première bascule.

---

## Jalon d'idées 1 — Interactions rapides et vie de famille (`0/4`)
*Modules légers à fort effet sur l'accueil du portail, sans dépendance complexe.*

- ☐ **ID-01 Mur des citations** (`citations`) — saisie très rapide, depuis l'accueil, des phrases drôles ou touchantes des enfants (auteur, âge calculé à la date, étiquette) ; tuile « citation au hasard » sur l'accueil. — *Dépend de : CORE (tuiles d'accueil), VDE (enfants)*
- ☐ **ID-02 Roue du hasard** (`roue_hasard`) — tirage au sort d'un jeu (filtré par âge ou durée), d'un film ou d'une sortie quand personne ne se décide. — *Dépend de : ID-08 Jouets (facultatif)*
- ☐ **ID-03 Boîte à idées et sondages** (`sondages`) — propositions (vacances, activité du dimanche, thème d'anniversaire), vote par membre, clôture. — *Dépend de : CORE (comptes)*
- ☐ **ID-04 Profils personnalisés** — avatar, couleur de thème de l'interface et « météo du jour » (content, fatigué, excité) visible sur l'accueil. — *Touche le noyau : à arbitrer (module ou CORE)*

## Jalon d'idées 2 — Expression créative et défis (`0/3`)
*Modules éditoriaux et médias, avec validation parentale.*

- ☐ **ID-05 Journal des enfants** (`journal`) — critiques de livres, films ou jeux (note sur 5, trois lignes), blague du jour sur l'accueil ; validation parentale possible avant publication. — *Dépend de : CORE (rôles, tuiles d'accueil)*
- ☐ **ID-06 Défi photo de la semaine** (`defi_photo`) — thème lancé chaque lundi (« une grimace », « quelque chose de bleu »…), une photo par membre, album de la semaine. — *Dépend de : CORE (photos, tâches planifiées)*
- ☐ **ID-07 Énigmes et chasse au trésor** (`enigmes`) — énigme ou code secret glissé sur l'accueil ; le premier qui trouve gagne un bonus ou un indice. — *Dépend de : CORE (tuiles d'accueil), MSG (annonce du gagnant, facultatif), ID-12 (bonus, facultatif)*

## Jalon d'idées 3 — Organisation de la maison (`0/4`)
*Modules pratiques du quotidien, certains liés au planning de garde alternée.*

- ☐ **ID-08 Jouets** (`jouets`) — inventaire : prix, neuf ou d'occasion, occasion de la réception (Noël, anniversaire…), offert par (papa, mamie…), enfant rattaché, catégorie (jeux de société, briques…), date d'acquisition, date et cause de sortie (cassé, perdu, désintérêt) ; galerie, recherche, statistiques. — *Dépend de : CORE (photos, champs personnalisés), VDE (enfants)*
- ☐ **ID-09 Pass'Pass — Mission Départ** — liste des affaires à emporter au changement de maison (doudou, cahier de liaison, médicaments, chargeur, devoirs), liée au planning de garde ; l'enfant coche lui-même, animation à 100 %, points gagnés. — *Dépend de : VDE (foyers, planning), ID-12 (points, facultatif)*
- ☐ **ID-10 Menus et liste de courses** — chacun propose un plat de la semaine ; choisir un repas ajoute les ingrédients manquants à une liste de courses partagée.
- ☐ **ID-11 Coffre-fort administratif et santé** — espace protégé : carnets de vaccination, tailles actuelles (lien avec le Vestiaire), numéros d'urgence, assurance scolaire, ordonnances. — *Dépend de : CORE (fichiers, droits), VDE (tailles) ; données de santé : `PRIVACY.md` à compléter*

## Jalon d'idées 4 — Motivation et argent (`0/3`)
*Ludification du quotidien ; jugé le plus engageant.*

- ☐ **ID-12 Corvées et monnaie familiale** (`corvees`) — missions qui rapportent des points (ranger sa chambre, lire 20 minutes, mettre la table, préparer son sac sans râler) ; **boutique de privilèges** validée par les parents (choisir le film du vendredi, temps d'écran en plus, choisir le dîner, joker « pas de légumes »). — *Dépend de : VDE (enfants)*
- ☐ **ID-13 Argent de poche** — mini-banque virtuelle : solde, épargne pour un objectif, bonus gagnés. — *Dépend de : ID-12 (facultatif)*
- ☐ **ID-14 Tournois et badges** (`tournois`) — scores des parties, classements familiaux, badges à débloquer (« Maître du Monopoly », « 10 jeux testés », « Champion de la semaine »). — *Dépend de : ID-08 Jouets (catalogue des jeux)*

## Jalon d'idées 5 — Souvenirs et communication (`0/2`)

- ☐ **ID-15 Capsule temporelle** (`capsule`) — message, photo ou vidéo verrouillé jusqu'à une date choisie (par exemple les 18 ans d'un enfant), lien avec le site WordPress de la famille. — *Dépend de : CORE (fichiers, extension WordPress), VDE (date de naissance)*
- ☐ **ID-16 Chat enfant** — messagerie pour les enfants, sur le modèle de Xooloo Messenger Kids. Emplacement à préciser (note d'origine incomplète : « À mettre dans… »). — *Dépend de : MSG (à étudier)*

## Jalon d'idées 6 — Socle technique (`0/3`)
*Anciennes idées « hors feuille de route tant que non spécifié ».*

- ☐ **ID-17 PWA hors ligne avec file d'actions** — saisir sans réseau, envoyer au retour de la connexion. — *Touche CORE*
- ☐ **ID-18 Synchronisation avec d'autres outils associatifs** — *Touche CORE*
- ☐ **ID-19 Visites guidées de l'aide** — *Touche AID*

## Jalon d'idées 7 — Connecteur Wiki Bookstack (`4/4`)
*Basculé en développement le 05/12/2026 : module `wiki` (préfixe `WIK`), dossier `modules/wiki/` (plutôt que `modules/bookstack/`, pour garder `remplissage-auto/` comme sous-dossier).*

- ☑ ID-20 : Créer la structure du module Bookstack dans `modules/bookstack/` → WIK-01, WIK-02
- ☑ ID-21 : Mettre en place le pont d'authentification entre Blobora Portal et Bookstack (via OIDC / OAuth2 / SSO) → WIK-03
- ☑ ID-22 : Développer le panneau de paramètres du module avec les outils d'administration → WIK-02
- ☑ ID-23 : Intégrer les interactions avec le dossier `modules/wiki/remplissage-auto` (sans modifier ses fichiers sources) → WIK-04

## Jalon d'idées 8 — Objets connectés
- ☐ ID-24 : Redonner vie au Nabaztag en s'appuyant sur Pynab (`modules/nabaztag/`)
- ☐ ID-25 : Récupérer les informations des stations météo Netatmo (`modules/weather/`)
- ☐ ID-26 : Récupérer les statistiques d'applications (Deezer, Kodi, Plex) (`modules/media-stats/`)

## Jalon d'idées 9 — Amélioration de Blobora Portal
- ☐ ID-27 : Implémenter la gestion des groupes utilisateurs dans le portail
- ☐ ID-28 : Intégrer l'authentification au portail via LDAP
- ☐ ID-29 : Transformer l'interface en widgets avec agencement personnalisable (bureau virtuel)
- ☐ ID-30 : Transformer la partie "à propos" en module de personnalisation
- ☐ ID-31 : Rendre le portail thématisable (gestion des thèmes graphiques)
- ☐ ID-32 : Mettre en place la gestion globale des sauvegardes (y compris des outils tiers)
- ☐ ID-33 : Étendre l'API REST du portail

Note : l'ancienne ligne « caisse / facturation » est retirée, la Caisse existe depuis la version 1.5.0.
