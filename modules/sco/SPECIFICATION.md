# Module Vie scolaire — « Blobora: Vie scolaire »

**Version visée :** 1.0.0 · **Identifiant :** `sco` · **Préfixe des tâches :** `SCO` · **Statut :** spécification validée par Eric le 20/12/2026 (SCO-01) ; version 1.0.0 codée (SCO-02, écarts au §17) ; hébergement du jour en 1.1.0 (SCO-03) ; liens scolaires en 1.2.0 (SCO-04), sorties en 1.3.0 (SCO-08), souvenirs en 1.4.0 (SCO-09) photos de classe en 1.5.0 (SCO-07) et exercices en 1.6.0 (SCO-10), précisions au §17

Module de **suivi de la scolarité des enfants de la famille**, de la Petite Section à la Terminale : années, niveaux et classes ; emploi du temps, devoirs et fournitures ; professeurs absents et cours déplacés ; rappels la veille ; puis liens scolaires, bulletins, photos de classe et sorties. Il est livré par étapes ; la version 1.0.0 couvre le **socle scolaire et le planning de la semaine**.

Origine : idée **ID-49** (cahier des charges, [`docs/idees/ID-49-scolarite.md`](../../docs/idees/ID-49-scolarite.md)). Licence : AGPL-3.0-or-later, comme le portail. Module officiel, auteur Eric Fourchon.

Cette spécification décrit le comportement. Le schéma des données sera écrit dans `DATABASE.md`, avec ses migrations, dans chaque tâche qui le crée. Le §4 est assez détaillé pour coder la version 1.0.0 ; les sections des lots suivants (§5 à §10) fixent les règles et seront relues au début de leur tâche.

---

## 1. Décisions

### 1.1. Décisions d'Eric du 20/12/2026 (qualification d'ID-49 et ouverture de SCO-01)

| Sujet | Décision |
|---|---|
| Nom et identité | Module **« Vie scolaire »**, identifiant technique **`sco`**, tâches **`SCO`** |
| Accès des comptes Lecteur (enfants) | **Réglable par enfant** (§3.3) |
| Module « Carte » | **Optionnel**. Ce module n'existe pas : le module affiche l'**adresse en texte et un lien externe** vers un site de cartes. Une carte intégrée viendra avec ID-36 |
| Garde alternée | **Optionnelle**, par un **contrat du noyau** (CORE-68, ADR 0061) dont l'implémentation neutre n'affiche rien ; un futur module de garde alternée la remplacera, sans dépendance entre modules |
| Rappels | **Oui**, la veille, à une **heure réglable** (18h00 par défaut) |
| Camarades sur les photos de classe | **Nom complet par défaut**, avec une option de masquage partiel (prénom et initiale du nom) |
| Identifiants scolaires (ENT, Pronote…) | **KeePass, version simple** : le portail ne stocke ni ne lit **aucun mot de passe**. Le module range les liens et, pour chacun, un **renvoi** vers l'entrée du fichier KeePass de la famille. Le fichier `.kdbx` peut être déposé dans le **coffre documentaire du noyau** (CORE-67). Le « Vault CORE » de la fiche n'est pas créé |
| Premier lot | Version 1.0.0 = **jalon 1 de la fiche** : années, niveaux, classes, inscriptions ; emploi du temps, devoirs, fournitures, signalements ; rappel la veille ; tuile et « À faire » |

### 1.2. Choix de cette spécification, à relire

- Adresses en **`/vie-scolaire/…`** (lisibles), dossier `src/Modules/Sco/`, tables `sco_*`, permissions `sco.*`.
- [[contributeur]] = « parent », comme dans les autres modules familiaux.
- Les enfants viennent du **référentiel commun** (contrat `EnfantsInterface`, module Famille, ADR 0056). Sans Famille, le module s'active mais n'affiche qu'une invitation à activer Famille : aucune donnée scolaire n'existe sans enfant.
- **Une seule famille** par portail : l'heure du rappel est un réglage du module, pas un réglage par foyer.
- Le rappel part **par courriel** (boîte d'envoi du noyau, ADR 0042), aux parents rattachés à l'enfant qui ont une adresse ; chaque parent peut le **couper pour son compte**. Il n'y a pas de notification mobile : le portail n'en a pas.
- « La veille » est le **jour calendaire précédent** : le rappel d'un lundi part le dimanche.
- L'emploi du temps accepte une **alternance semaine A / semaine B**, facultative (fréquente au collège et au lycée).
- Les **vacances scolaires** ne sont pas gérées en 1.0.0 : l'emploi du temps est une semaine type ; un jour sans cours se signale par un signalement « Pas de cours ».
- Les **camarades** d'une photo de classe ne sont **pas des tiers** du noyau : ce sont des noms rangés par le module, sans coordonnées (§7). Les **enseignants** et **établissements** sont des tiers, avec les qualités « Enseignant » et « Établissement ».
- Le rappel de 1.0.0 porte sur les **fournitures ponctuelles**. Les sorties s'y ajoutent avec SCO-08. Les devoirs non faits apparaissent dans « À faire », pas dans le courriel.

## 2. Ce que le noyau prend en charge

Le module ne réécrit aucune fonction du noyau.

| Besoin | Pris en charge par |
|---|---|
| Comptes, connexion, rôles, contrôle des droits | Noyau (`Policy`, rôles Lecteur, [[Contributeur]], Gestionnaire, Administrateur) |
| Enfants suivis, comptes rattachés, compte personnel d'un enfant | **Référentiel commun des enfants** : contrat `EnfantsInterface` (CORE-64), fourni par le module Famille |
| Enseignants, établissements, accompagnateurs extérieurs | **Tiers** du noyau ; le module apporte les qualités « Enseignant » et « Établissement » (`qualites_tiers`, ADR 0055) |
| Niveaux scolaires, matières, fournitures types, types de signalement, types de document | **Listes de valeurs** du noyau |
| Champs propres à une famille | **Champs personnalisés** du noyau sur l'inscription annuelle |
| Courriels de rappel | **Boîte d'envoi** du noyau (`Courriels`, ADR 0042) et **planificateur** |
| Hébergement de l'enfant chez l'un ou l'autre parent | **Contrat du noyau** `HebergementEnfantsInterface` (**CORE-68**, ADR 0061), implémentation neutre par défaut |
| Bulletins et livrets PDF | **Service de fichiers** du noyau, étendu par **CORE-65** |
| Fichier KeePass de la famille | **Coffre documentaire chiffré** du noyau, **CORE-67** (ADR 0060) |
| Photos de classe et de sorties | **Service de photos** du noyau : type vérifié, ré-encodage, suppression des métadonnées dont le GPS, miniature, visionneuse |
| Historique | **Journal** du noyau, en ajout seul, dans la même transaction que l'écriture |
| Suppression | **Corbeille** du noyau |
| Démonstration | **Jeu de démonstration** du noyau |
| Accueil | **Espace**, **tuile**, **« À faire »**, **actions rapides**, **recherche globale** |
| Export et sauvegarde | Export CSV des listes ; sauvegarde complète du portail. L'archive autonome du module relève d'**ID-43** |
| Aide | Dossier `Aide/fr/` du module |

Le module ne déclare **aucune dépendance** envers un autre module : Famille, la garde alternée et une future carte passent par des contrats du noyau.

## 3. Données et accès

### 3.1. Données prévues

Description fonctionnelle. Toutes les données portent la marque de démonstration ; celles qu'on édite par formulaire portent une version (conflit → 409 et message clair).

| Donnée | Contenu | Tâche |
|---|---|---|
| **Année scolaire** | libellé (`2026-2027`), date de début, date de fin, active / archivée | SCO-02 |
| **Inscription** | enfant (référentiel), année, niveau, nom de classe libre (`5e B`), établissement (tiers), enseignant principal (tiers, facultatif), alternance A/B oui ou non, semaine de référence A | SCO-02 |
| **Créneau** | inscription, jour (lundi à samedi), heure de début, heure de fin, matière, salle, enseignant (tiers, facultatif), semaine (toutes, A, B) | SCO-02 |
| **Devoir** | inscription, matière, consigne, date d'échéance, fait (oui / non, qui, quand) | SCO-02 |
| **Fourniture ponctuelle** | inscription, date, fourniture (liste) ou libellé libre, commentaire | SCO-02 |
| **Signalement** | inscription, date, type (professeur absent, cours annulé, cours déplacé, pas de cours), créneaux concernés ou plage horaire, nouvelle heure d'arrivée ou de sortie, commentaire | SCO-02 |
| **Accès de l'enfant** | enfant, trois interrupteurs (§3.3) | SCO-02 |
| **Lien scolaire** | titre, adresse, niveaux concernés, enfants concernés, renvoi KeePass (texte), ordre | SCO-04 |
| **Document scolaire** | inscription, type (bulletin, livret, évaluation nationale…), période, fichier PDF, note privée des parents | SCO-05 |
| **Photo de classe**, **personne identifiée** | photo, année, classe ; position dans l'image et nom affiché | SCO-07 |
| **Sortie**, **réponse d'accompagnement**, **souvenir** | date, horaires, lieu, matériel ; statut par parent ; photos et récit | SCO-08, SCO-09 |

### 3.2. Qui voit quel enfant

Le module ne montre que les enfants que le contrat `EnfantsInterface` déclare **visibles** du compte (gestionnaires : tous ; sinon enfants rattachés et compte personnel). Chaque route qui porte une inscription, un devoir ou un signalement vérifie côté serveur que l'enfant est visible ; sinon 404, sans révéler son existence.

### 3.3. Accès réglable par enfant

Décision d'Eric : l'accès des comptes Lecteur se règle **enfant par enfant**. Pour chaque enfant, un parent rattaché ou un gestionnaire règle trois interrupteurs, **tous fermés par défaut** :

| Interrupteur | Ouvre au Lecteur | Tâche où il prend effet |
|---|---|---|
| **Liens scolaires** | les liens et leurs renvois KeePass concernant cet enfant | SCO-04 |
| **Bulletins et livrets** | les documents PDF de cet enfant | SCO-05 |
| **Notes privées des parents** | les notes des parents sur ces documents | SCO-05 |

Fermés, ils laissent au Lecteur ce que donne `sco.consulter` : emploi du temps, devoirs, fournitures, signalements, photos de classe et souvenirs de sorties de l'enfant. Les interrupteurs existent dès SCO-02 (écran « Accès de l'enfant ») ; ceux des lots suivants y apparaissent avec leur tâche. Tout changement est journalisé. Les [[contributeurs]] et au-delà ne sont pas concernés par ces interrupteurs.

## 4. Version 1.0.0 — Socle scolaire et planning (SCO-02)

### 4.1. Années et inscriptions

- **Années scolaires** gérées dans *Administration → Vie scolaire* (`sco.gerer`). Une seule année est « en cours » à une date donnée : dates sans chevauchement. L'année en cours est proposée par défaut partout.
- **Niveaux** : liste de valeurs pré-remplie et ordonnée, administrable : TPS, PS, MS, GS, CP, CE1, CE2, CM1, CM2, 6e, 5e, 4e, 3e, 2de, 1re, Terminale, puis « Études supérieures ». Un niveau utilisé se désactive et ne se supprime pas.
- **Inscription** : un enfant a **au plus une inscription par année**. Création par un parent rattaché (`sco.creer`) ; nom de classe libre ; établissement choisi parmi les tiers « Établissement » ou créé à la volée (contrôle des doublons du noyau). L'adresse de l'établissement s'affiche **en texte, avec un lien externe** vers un site de cartes (adresse encodée dans l'URL, ouverture dans un nouvel onglet).
- **Reprise d'une année** : « Préparer l'année suivante » propose pour chaque enfant le niveau suivant dans la liste, l'établissement et rien d'autre ; rien n'est créé sans validation.

### 4.2. Emploi du temps

- Grille de la semaine par inscription : un créneau a un jour, une heure de début et de fin, une matière, et facultativement une salle et un enseignant.
- Deux créneaux d'une même inscription ne se chevauchent pas sur la même semaine (toutes, A ou B) : refus avec message.
- **Semaine A / B** : si l'inscription l'active, la semaine de référence A fixe la parité ; la semaine d'une date est **calculée** (`Domain/SemaineAlternee`), jamais saisie.
- Couleur par matière, prise de la liste de valeurs ; le texte de la matière reste toujours affiché (pas d'information portée par la seule couleur).

### 4.3. Devoirs, fournitures et signalements

- **Devoir** : matière, consigne, échéance. Case « Fait » cochable par un compte qui a `sco.modifier` **ou par le compte personnel de l'enfant** (seule écriture ouverte à un Lecteur, limitée à ses propres devoirs). Qui a coché et quand est journalisé.
- **Fourniture ponctuelle** : pour une date, une ou plusieurs fournitures de la liste (compas, calculatrice, blouse ou tube de peinture, instrument de musique, tenue d'EPS, tenue de piscine, livre de bibliothèque…) ou un libellé libre.
- **Signalement** : professeur absent, cours annulé, cours déplacé ou pas de cours, pour une date ; il désigne des créneaux de la grille ou une plage horaire. Il peut préciser une **nouvelle heure d'arrivée** ou **de sortie**. Les heures effectives de la journée (`Domain/JourneeScolaire`) sont **calculées** à partir de la grille et des signalements, jamais saisies.

### 4.4. Vues « Aujourd'hui », « Demain » et « Semaine »

- **Semaine** : grille multi-enfants, un onglet ou une colonne par enfant visible ; signalements superposés aux créneaux.
- **Aujourd'hui / Demain** : une carte par enfant avec heures effectives d'arrivée et de sortie, cours, signalements, devoirs dus, fournitures.
- **« Préparer le cartable »** (Demain) : sur une seule carte, les matières du lendemain, les devoirs dus et non faits, les fournitures ponctuelles.
- **Hébergement** : si le contrat `HebergementEnfantsInterface` est disponible (CORE-68 et un module qui l'implémente), chaque jour affiche chez qui dort l'enfant (« chez Papa », « chez Maman »…). Sinon, **rien** n'est affiché, sans message d'erreur. Cet affichage arrive avec SCO-03 ; SCO-02 ne dépend pas de CORE-68.
- Mobile d'abord : à 375 px, la vue par défaut est « Aujourd'hui », puis « Demain » à partir de 17h00.

### 4.5. Rappel la veille

- Tâche planifiée `sco.rappels` (intervalle : 15 minutes). À partir de l'**heure réglée** (*Administration → Vie scolaire*, 18h00 par défaut), elle prépare pour chaque parent concerné **un seul courriel par jour** listant, par enfant, les fournitures ponctuelles du lendemain ; s'il n'y a rien, aucun courriel.
- Un rappel déjà préparé pour une date et un compte ne l'est jamais une seconde fois (`Domain/RappelVeille`, clé date + compte), même si le planificateur passe plusieurs fois ou en retard. Après minuit, les rappels non partis de la veille sont abandonnés.
- Destinataires : comptes actifs rattachés à l'enfant, avec `sco.consulter`, une adresse, et sans avoir coupé le rappel dans leurs préférences. Le compte personnel de l'enfant ne reçoit rien en 1.0.0.
- Le courriel contient les prénoms, les dates et les fournitures ; ni classe, ni établissement, ni enseignant.
- L'environnement du portail (ADR 0043) s'applique : une copie d'essai n'envoie rien.

### 4.6. Accueil et espace

- **Espace** « Vie scolaire » (`/vie-scolaire`) : Aujourd'hui, Demain, Semaine, Devoirs, Années et inscriptions ; réglages dans *Administration → Vie scolaire*.
- **Tuile** : pour chaque enfant visible, heures effectives du jour, hébergement (SCO-03), fournitures du lendemain, signalements des deux prochains jours.
- **« À faire »** : devoirs non faits dus aujourd'hui ou demain ; inscription manquante pour l'année en cours d'un enfant visible.
- **Actions rapides** : « Ajouter un devoir », « Ajouter une fourniture », « Signaler un professeur absent ».
- **Recherche globale** : consignes des devoirs et noms de classe, limitée aux enfants visibles.
- **Saisie mobile** : formulaires en deux temps, champs essentiels d'abord (enfant, date, matière), options repliées.

### 4.7. Historique

Journal du noyau pour : années, inscriptions, créneaux, devoirs (dont « Fait »), fournitures, signalements, accès de l'enfant, réglage de l'heure. Les devoirs et fournitures dont la date est passée de plus d'un an peuvent être purgés par un gestionnaire (corbeille), jamais automatiquement en 1.0.0.

## 5. Hébergement du jour (SCO-03)

- Branche les vues du §4.4 et la tuile sur `HebergementEnfantsInterface` (CORE-68). Aucune donnée n'est enregistrée par le module.
- Le contrat applique la même visibilité que `EnfantsInterface`. Une erreur du fournisseur n'empêche jamais l'affichage du planning : la ligne d'hébergement est omise.

## 6. Liens scolaires et renvois KeePass (SCO-04, SCO-06)

- **Annuaire de liens** : ENT, Pronote, ÉcoleDirecte, site de l'école, cantine, Rallye Lecture… Chaque lien a un titre, une adresse `https://` (autres schémas refusés), des niveaux et des enfants concernés, et un **renvoi KeePass** facultatif : un texte libre comme « Scolarité/ENT collège », qui dit où trouver l'identifiant dans le fichier de la famille.
- **Aucun mot de passe** n'est saisi, stocké ni affiché par le module. Le formulaire le rappelle à côté du champ de renvoi, et l'aide explique quoi y écrire (le chemin de l'entrée, jamais l'identifiant ni le mot de passe). Le portail ne peut pas détecter un secret saisi par erreur : c'est une règle d'usage, pas une protection technique.
- Visible des [[contributeurs]] et plus ; d'un Lecteur seulement si l'interrupteur « Liens scolaires » de l'enfant est ouvert (§3.3).
- **Fichier KeePass** (SCO-06, après CORE-67) : un gestionnaire peut déposer le fichier `.kdbx` de la famille dans le coffre documentaire du noyau, pour le retrouver ou le sauvegarder avec le portail. Le portail ne l'ouvre jamais et ne connaît pas son mot de passe principal. Téléchargement réservé à `sco.coffre`, journalisé.

## 7. Bulletins, livrets et évaluations (SCO-05)

- Dépôt d'un PDF par inscription, avec type, période (trimestre, semestre, année) et date. Fichier servi en téléchargement, jamais public (CORE-65).
- **Documents attendus** : selon le niveau, la liste indique ce qui manque pour l'année (par exemple trois bulletins trimestriels) ; « À faire » le signale aux parents.
- **Note privée des parents** sur chaque document ; visible d'un Lecteur seulement avec l'interrupteur correspondant.
- **Vue comparative** : documents d'un enfant classés par année, consultables côte à côte.

## 8. Photos de classe (SCO-07)

- Photo par inscription ou par classe (plusieurs enfants de la famille dans une même photo possible), avec année, niveau, classe, établissement, date.
- **Identification** : un parent place un repère sur un visage et saisit un nom. Coordonnées **relatives** à l'image (0 à 1), indépendantes de la taille d'affichage. Les enfants de la famille sont choisis dans le référentiel ; les enseignants parmi les tiers ; les camarades sont saisis en texte.
- **Format des noms** (décision d'Eric) : **nom complet par défaut** ; réglage du module « Prénom et initiale du nom » qui masque à l'affichage, partout, le nom des camarades (pas celui des enfants de la famille).
- **Modes** : groupe (tous les repères), individu (une personne surlignée), photo seule (aucun repère). Équivalent accessible : liste des noms identifiés.
- **Filtres** : par enfant, année, établissement, personne identifiée. « À faire » : photos récentes avec des visages non identifiés.

## 9. Sorties scolaires (SCO-08)

- Annonce d'une sortie dans le planning : date, heures de départ et de retour, lieu (adresse en texte et lien externe), matériel à prévoir (pique-nique, casquette, sac à dos…), coût éventuel, date limite de réponse.
- **Accompagnement** : chaque parent indique son statut (Disponible, Confirmé, Indisponible), visible des autres parents de l'enfant.
- Le rappel de la veille (§4.5) inclut la sortie et son matériel. « À faire » : sorties sans réponse d'accompagnement avant la date limite.

## 10. Souvenirs de sorties (SCO-09)

- Après la date, la sortie devient une **fiche souvenir** : photos et vidéos courtes du service de médias, récit, mots d'enfants.
- **Carnet de l'année** : vue chronologique des sorties d'une année, consultable en famille, exportable en PDF quand CORE-47 (génération de PDF) le permettra.

## 10 bis. Exercices (SCO-10, SCO-11)

- Onglet **Exercices**, rubrique **Mathématiques**, page **Calcul mental**. Addition, soustraction, multiplication et division, une ou plusieurs par exercice, à parts égales.
- **Contenu** : le programme d'une classe (tableau ci-dessous), ou des tables au choix de 1 à 10, chacune de 0 à 10, pour les quatre opérations.
- **Réglages** : une seule table d'une seule opération donne ses 11 calculs, dans l'ordre ou au hasard ; sinon 10, 20, 30 ou 50 calculs mélangés ; réponse écrite (entière ou décimale) ou QCM ; chronomètre désactivé par défaut, 5, 10, 15, 20 ou 30 secondes par calcul. Temps proposé : 10 pour les tables ; 20 au CP et 15 ensuite pour une classe. Il vient du repère de fin d'année du cycle 2 (9, 12 puis 15 résultats en 3 minutes au CP, au CE1 et au CE2), ramené à un choix de la liste ; le programme de cycle 3 n'en fixe pas.
- **Jeu** : une opération à la fois ; on passe à la suivante après la réponse ou quand le temps est écoulé. Un temps écoulé compte comme une erreur. La bonne réponse reste affichée 2 secondes après une erreur. Le chronomètre s'arrête quand la page est cachée.
- **QCM** : 4 réponses différentes, une seule bonne ; les autres sont des erreurs plausibles.
- **Fin** : score, animation de Blobby (`blobby_reussite` dès 80 %, `blobby_ecrit` dès 50 %, sinon `blobby_try_again`), opérations à revoir, « Revoir mes erreurs », « Rejouer ».
- **Aucun enregistrement** : le jeu se déroule dans le navigateur, sans écriture ni donnée d'enfant ; il est ouvert à tout compte qui a `sco.consulter`, même sans module Famille. Un historique par enfant demanderait une décision sur qui voit quoi.

### Compétences par classe

Sources : programme de mathématiques du cycle 2 (BO n° 41 du 31 octobre 2024) et du cycle 3 (BO n° 16 du 17 avril 2025). La liste exacte est dans `calcul-mental-moteur.js` (`NIVEAUX`).

| Classe | Addition | Soustraction | Multiplication | Division |
|---|---|---|---|---|
| CP (≤ 100) | tables et trous, +1, +2, +9, unités, dizaines, complément à la dizaine, deux nombres | −1, −2, tables, dizaines | doubles | moitiés |
| CE1 (≤ 1 000) | tables, dizaines et centaines, +9, +19, +29 | dizaines et centaines, unités, −9 | tables, doubles, multiples de 25, × 10, de 11 à 19 | moitiés, tables à trou |
| CE2 (≤ 10 000) | tables, dizaines et centaines, +8 à +39 | dizaines et centaines, unités, −9 à −39 | tables, doubles, × 10 et × 100, × 4 et × 8, dizaines, deux chiffres par un chiffre | tables (÷), moitiés, 60 et multiples de 25 |
| CM1 | tables, +8 à +39, chiffre ajouté à un décimal | −8 à −39, chiffre retiré à un décimal | tables, × 10 à × 1 000, décimal × 10, dizaines et centaines, × 4, × 5, × 8, deux chiffres | tables, ÷ 10 |
| CM2 | +8 à +99, entier et décimal, deux décimaux | −8 à −99, entier retiré à un décimal | tables, décimal × 10 à × 1 000, × 5, × 50, dizaines à milliers, double d'un décimal | tables, ÷ 10 à ÷ 1 000, ÷ 4, ÷ 8, moitiés d'impairs et de décimaux |
| 6e | +8 à +99, deux décimaux | −8 à −99, deux décimaux | tables, décimal × 10 à × 1 000, × 0,1 à × 0,001, deux décimaux | tables, ÷ 10 à ÷ 1 000, décimal ÷ un chiffre |

- **Choix d'interprétation** : le signe ÷ n'est introduit qu'au CE2 ; avant, la case « Division » propose les moitiés et les égalités à trou. En 6e, le programme ne donne comme automatismes que × et ÷ par 1, 10, 100 et 1 000 : le reste vient de ses « capacités attendues », avec des nombres simples, et de l'entretien du CM2.
- **Non couvert** : fractions, estimation, calculs à plusieurs étapes, division avec reste.

## 11. Droits

| Permission | Accordée à | Usage | Tâche |
|---|---|---|---|
| `sco.consulter` | Lecteur et plus | planning, devoirs, fournitures, signalements, photos de classe, sorties et souvenirs des enfants visibles ; case « Fait » de ses propres devoirs pour le compte personnel d'un enfant | SCO-02 |
| `sco.creer` | [[Contributeur]] et plus | inscription, créneau, devoir, fourniture, signalement ; puis lien, document, photo, sortie | SCO-02 |
| `sco.modifier` | [[Contributeur]] et plus | modifier ces éléments, cocher « Fait », régler l'accès d'un enfant rattaché, identifier des visages, répondre à une sortie | SCO-02 |
| `sco.corbeille` | [[Contributeur]] et plus | mettre à la corbeille | SCO-02 |
| `sco.gerer` | Gestionnaire et plus | années, listes de valeurs, heure du rappel, format des noms, réglages | SCO-02 |
| `sco.coffre` | Gestionnaire et plus | déposer et télécharger le fichier KeePass | SCO-06 |

- Les permissions `identifiants.lire` et `documents.consulter` de la fiche ne sont pas reprises : les interrupteurs par enfant (§3.3) et `consulter` les remplacent.
- Chaque permission est vérifiée **côté serveur** par `Policy`, puis la visibilité de l'enfant par le contrat ; masquer un bouton n'est jamais une protection.
- Un parent ne règle l'accès que des enfants auxquels il est rattaché ; un gestionnaire, de tous.
- Les droits nominatifs relèvent d'ID-52. Les permissions ci-dessus n'auront pas à changer.

## 12. Vocabulaire, aide et démonstration

- **Vocabulaire** : [[contributeur]] = « parent ». Écrans : « année scolaire », « inscription », « classe », « créneau », « devoir », « fourniture », « signalement », « sortie ». Chaînes dans `translations/fr/sco.php`, au vouvoiement.
- **Aide** (`src/Modules/Sco/Aide/fr/`), un article par écran. Pour SCO-02 : présentation ; années et inscriptions ; emploi du temps et semaines A/B ; devoirs ; fournitures et rappel de la veille ; signaler un professeur absent ; préparer le cartable ; accès de l'enfant ; réglages.
- **Démonstration** de SCO-02 (par le contrat des enfants de démonstration de Famille) : deux enfants, l'un en CE2 sans alternance, l'autre en 5e B avec semaines A/B ; une semaine complète de créneaux ; trois devoirs dont un fait ; une fourniture pour demain ; un professeur absent cette semaine. Chaque lot complète la démonstration.

## 13. Sécurité (`SECURITY.md`)

- Toutes les routes exigent une connexion. **Aucune consultation publique**.
- Écritures : `Policy`, visibilité de l'enfant, refus de GET, jeton CSRF, validation serveur (dates dans l'année, heures cohérentes, appartenance aux listes, créneau et signalement de la même inscription).
- Code aléatoire dans les adresses, jamais la clé interne.
- Liens scolaires : schéma `https` seul, affichés avec `rel="noopener noreferrer"`.
- Exports CSV : valeurs commençant par `=`, `+`, `-` ou `@` neutralisées.
- Écriture métier et ligne de journal dans la même transaction.
- Tests de droits sur chaque route : anonyme → connexion ; Lecteur → 403 en écriture sauf « Fait » de ses propres devoirs ; enfant non visible → 404 ; interrupteurs fermés → 404 sur liens et documents.

## 14. Données personnelles (`PRIVACY.md`)

- Les données concernent des **mineurs** : emploi du temps et établissement révèlent où se trouve un enfant à une heure donnée. Aucune consultation publique, aucun export hors gestionnaires, courriels sans établissement ni classe.
- **Enseignants et établissements** : tiers du noyau (information, conservation, export, anonymisation). Le module déclare par `LiensTiersInterface` les inscriptions liées.
- **Camarades** (SCO-07) : noms seulement, sans coordonnées ; masquage partiel possible ; supprimés avec la photo. L'aide rappelle de ne pas diffuser les photos de classe hors de la famille.
- **Identifiants** : jamais dans le portail ; le fichier KeePass déposé reste chiffré par KeePass et par le coffre du noyau.
- `PRIVACY.md` reçoit une section « Vie scolaire » dans SCO-02, complétée à chaque lot.

## 15. Dépendances et découpage

| Tâche | Contenu | Dépend de |
|---|---|---|
| **SCO-02** | Version 1.0.0 : années, niveaux, inscriptions, emploi du temps, devoirs, fournitures, signalements, vues, rappel la veille, accès de l'enfant, intégration au portail, démonstration, aide (§4) | SCO-01, module Famille (contrat CORE-64 ☑) |
| **SCO-03** | Hébergement du jour (§5) | SCO-02, CORE-68 |
| **SCO-04** | Liens scolaires et renvois KeePass (§6) | SCO-02 |
| **SCO-05** | Bulletins, livrets et évaluations PDF (§7) | SCO-02, CORE-65 |
| **SCO-06** | Fichier KeePass dans le coffre du noyau (§6) | SCO-04, CORE-67 |
| **SCO-07** | Photos de classe et identification (§8) | SCO-02 |
| **SCO-08** | Sorties scolaires et accompagnement (§9) | SCO-02 |
| **SCO-09** | Souvenirs de sorties et carnet de l'année (§10) | SCO-08 |
| **SCO-10** | Exercices de calcul mental, multiplications (§10 bis) | SCO-02 |
| **SCO-11** | Calcul mental : quatre opérations et niveaux du CP à la 6e (§10 bis) | SCO-10 |

Hors du module : **CORE-68** (contrat d'hébergement de l'enfant, nouvelle tâche du noyau, ADR 0061), **CORE-65** (documents PDF) et **CORE-67** (coffre documentaire chiffré), tâches du noyau à placer. SCO-04, SCO-07 et SCO-08 n'en dépendent pas et peuvent passer avant si Eric le décide.

## 16. Critères d'acceptation

**SCO-02**
- [ ] Un enfant non visible du compte n'apparaît nulle part (pages, tuile, « À faire », recherche, courriels) ; son adresse directe renvoie 404.
- [ ] Deux inscriptions d'un même enfant sur une même année sont refusées ; deux créneaux qui se chevauchent aussi.
- [ ] La semaine A/B d'une date est juste de part et d'autre d'un changement d'année civile et sans alternance.
- [ ] Les heures effectives d'arrivée et de sortie tiennent compte d'un professeur absent en première ou en dernière heure.
- [ ] Le rappel part une seule fois par jour et par parent, à partir de l'heure réglée, même si le planificateur passe plusieurs fois ; aucun courriel s'il n'y a rien ; aucun envoi depuis une copie d'essai ; un parent qui a coupé le rappel ne reçoit rien.
- [ ] Le compte personnel d'un enfant coche « Fait » sur ses devoirs et rien d'autre ; toute autre écriture d'un Lecteur → 403.
- [ ] Les interrupteurs de l'accès de l'enfant sont fermés par défaut et leur changement est journalisé.
- [ ] Sans module Famille, l'espace affiche une invitation et aucune erreur.
- [ ] Deux modifications simultanées donnent un conflit 409 et un message clair.
- [ ] La démonstration se charge et se supprime sans toucher aux données réelles.
- [ ] Chaque écran a son article d'aide (`ContenuAideTest`) et reste utilisable à 375 px de large.

**SCO-03** — [ ] Sans fournisseur d'hébergement, aucune ligne ni message ; une erreur du fournisseur n'empêche pas l'affichage.

**SCO-04** — [ ] Un lien non `https` est refusé. [ ] Interrupteur fermé : aucun lien ni renvoi pour un Lecteur, y compris dans la recherche.

**SCO-05** — [ ] Un PDF piégé est refusé ou neutralisé par CORE-65. [ ] Les notes privées ne sortent jamais pour un Lecteur sans l'interrupteur.

**SCO-06** — [ ] Le fichier KeePass n'est ni ouvert ni analysé par le portail ; chaque téléchargement est journalisé.

**SCO-07** — [ ] Les repères restent en place quelle que soit la taille d'affichage. [ ] Le réglage « Prénom et initiale » masque le nom des camarades partout, recherche comprise.

**SCO-08** — [ ] Le statut d'accompagnement d'un parent est visible des autres parents de l'enfant et de personne d'autre.

**SCO-09** — [ ] Chaque média du souvenir est servi selon la visibilité de l'enfant.

## 17. Écarts de la version 1.0.0 (SCO-02), à valider

- **Signalement** : il désigne une **plage horaire** (début et fin, ou toute la journée), pas une sélection de créneaux ; les créneaux qui chevauchent la plage sont concernés. Les types (absent, annulé, déplacé, pas de cours) sont une **énumération fixe**, pas une liste de valeurs.
- **Établissement et enseignant** : choisis parmi les tiers existants ; la création d'un tiers depuis le formulaire d'inscription est reportée (l'aide invite à l'ajouter d'abord dans les tiers).
- **Préparer l'année suivante** : la proposition (niveau suivant, même établissement) se fait enfant par enfant, à l'ouverture du formulaire d'inscription ; pas d'écran groupé.
- **Champs personnalisés** sur l'inscription : reportés.
- **Purge des devoirs et fournitures anciens** (§4.7) : non livrée en 1.0.0 ; ils restent attachés à leur inscription et disparaissent avec elle.
- **Préférence du rappel** : coupée ou rétablie depuis la vue « Demain » (le portail n'a pas d'écran de préférences par module).

### Précisions de la version 1.2.0 (SCO-04), à valider

- **Portée d'un lien** : sans enfant ni niveau coché, il concerne tous les enfants. Le niveau d'un enfant est celui de son inscription de l'année en cours.
- **Visibilité** : un [[contributeur]] voit tous les liens, sauf ceux qui ne visent que des enfants qu'il ne voit pas ; il ne peut viser que des enfants qu'il voit, et ceux qu'il ne voit pas sont conservés à la modification. Un Lecteur voit un lien si l'interrupteur « Liens scolaires » d'un enfant visible concerné est ouvert.
- **Adresse** : `https://` avec un hôte, sans identifiant ni mot de passe dans l'adresse (`https://nom:secret@…` refusé).
- Pas de fiche par lien : la liste montre tout, la modification se fait depuis la liste. Un lien qui vise un enfant empêche la suppression de cet enfant, comme une inscription.

### Précisions de la version 1.3.0 (SCO-08), décisions d'Eric du 20/12/2026

- **Une sortie concerne un seul enfant** : elle est rattachée à son inscription et disparaît avec elle ; pour deux enfants, elle se saisit deux fois. Sa date tombe dans l'année scolaire de cette inscription.
- **Réponses d'accompagnement** visibles des **seuls parents rattachés** à l'enfant : ni le compte de l'enfant, ni un gestionnaire non rattaché ne les voient (ils voient la sortie). Chaque parent répond pour lui-même, jusqu'au jour de la sortie inclus ; « Confirmé » est déclaré par le parent quand l'école a retenu son aide. Le journal note qu'une réponse a été donnée, sans sa valeur.
- **Coût indicatif** : montant affiché, sans lien avec la Caisse ni suivi de paiement.
- **Lieu** : texte libre et lien « Voir sur une carte » (OpenStreetMap), comme l'adresse de l'établissement ; lien externe facultatif en `https` seulement.
- **« À faire »** : sortie sans réponse du parent connecté, jusqu'à la date de réponse incluse, ou jusqu'à la veille de la sortie sans date de réponse.

### Précisions de la version 1.4.0 (SCO-09), à valider

- **Le souvenir existe à partir du jour de la sortie** (inclus) : avant, sa page et ses photos sont introuvables.
- **Photos** : 30 au plus par sortie, par le `PhotoService` du noyau (JPEG, PNG, WebP ré-encodés, métadonnées retirées). Elles sont servies **par le module**, après vérification que le compte voit l'enfant, en `private, no-store`, jamais par `/media/{uuid}`. Le compte de l'enfant les voit ; seuls les [[contributeur]] et au-dessus les ajoutent ou les retirent.
- **Écart : pas de vidéos.** Le service de fichiers du noyau ne reçoit que des images ; les vidéos courtes du §10 attendent une tâche du noyau à placer.
- **Écart : pas d'export PDF du carnet**, qui attend CORE-47 (service PDF du noyau) ; le carnet l'annonce.
- **Carnet** : sorties passées des enfants visibles comprises dans les dates de l'année choisie (par défaut l'année du jour), de la plus ancienne à la plus récente, filtrables par enfant, avec la première photo et le début du récit.
- La suppression définitive d'une sortie, d'une inscription ou de la démonstration efface ses photos et leurs fichiers devenus orphelins.

### Précisions de la version 1.5.0 (SCO-07), décisions d'Eric du 21/12/2026

- **Une photo, plusieurs enfants** : une photo porte une ou plusieurs inscriptions de la **même année** ; elle est visible d'un compte qui voit au moins un de ces enfants. Un [[contributeur]] ne coche que des enfants qu'il voit ; les autres sont conservés à la modification. Une photo part quand plus aucune inscription ne la porte. Classe, niveau et établissement viennent des inscriptions.
- **« À identifier »** : la photo a au moins un repère sans nom, ou n'a aucun repère depuis moins de 60 jours. Elle apparaît dans « À faire » pour qui peut la modifier, et dans le filtre.
- **Autres adultes de l'école** (ATSEM, AESH, autre) : prénom et nom en texte avec leur rôle, **masqués comme les camarades** par le réglage « Prénom et initiale du nom ». Seuls les enseignants sont pris parmi les tiers.
- **Repères** : posés d'un toucher sur la photo, ou saisis en pourcentage (équivalent clavier) ; dessinés dans un calque SVG aux proportions de l'image, sans style en ligne. Un enfant de la famille qu'un compte ne voit pas n'est pas nommé pour lui ; ce compte peut déplacer son repère sans perdre l'identification.
- **Image** : type déclaré dans `photosRestreintes()` (noyau 1.48), comme les photos de souvenirs ; `/media/{uuid}` la refuse à tous.
- **Filtre « personne identifiée »** : texte cherché dans les noms tels qu'ils s'affichent ; le niveau et la classe ne sont pas des filtres séparés (ils figurent sur chaque photo).
- Le journal note l'ajout, la modification et le retrait des repères avec leur type, jamais le nom d'un camarade.

### Précisions de la version 1.6.0 (SCO-10), décisions d'Eric du 21/12/2026

- QCM à **4 réponses dont une bonne** ; scores **non enregistrés** dans cette version ; chronomètre désactivé par défaut ; un seul onglet « Exercices », la rubrique Mathématiques étant sur sa page.
