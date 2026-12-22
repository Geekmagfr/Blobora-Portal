# Spécification — Coparentalité et garde alternée

**Version :** 0.2 · **Statut :** spécification confirmée par Eric le 21/12/2026 · **Identifiant :** `coparentalite` · **Tâches :** COP

## 1. But et limites

Le module donne aux parents rattachés à un enfant un calendrier commun de résidence, des règles de garde compréhensibles, le décompte annuel des jours et des nuits, et un mécanisme tracé pour négocier les changements. Il fournit les jours d'hébergement aux autres composants par le contrat `HebergementEnfantsInterface` du noyau (ADR 0061) ; il ne crée aucune dépendance vers Vie scolaire.

Le planning est un outil d'organisation. Il ne choisit pas un arrangement juridique, ne certifie pas un accord ni une pièce et ne donne pas de conseil juridique.

## 2. Décisions de périmètre proposées

| Sujet | Proposition |
|---|---|
| Identité | Module « Coparentalité », `coparentalite`, préfixe COP, vocabulaire `[[contributeur]]` = « parent ». |
| Enfants | Un planning actif par enfant du référentiel `EnfantsInterface`; chaque compte parent rattaché peut consulter et proposer. Le compte personnel de l'enfant est lecteur en lecture seule si le réglage de partage l'autorise. |
| Données de référence | Les règles de garde, fériés et calendriers scolaires sont séparés. Les calendriers officiels publiés sont des enregistrements versionnés, jamais recalculés à partir d'une URL arbitraire côté navigateur. |
| Échanges | Une proposition est sans effet jusqu'à acceptation. Une contre-proposition est une réponse liée à la proposition initiale; le journal conserve qui, quand, quoi et l'issue. |
| Année | Décompte par année civile en jours équivalents fractionnaires selon le temps d'hébergement; les nuits sont comptées séparément. |
| Territoires | Première version : métropole et Corse. Les territoires ultramarins sont reportés à une version ultérieure; le modèle de données garde le champ territoire extensible. |
| Fériés | Afficher les jours fériés légaux français et marquer le samedi/dimanche. Ils suivent le rythme habituel; des exceptions explicites peuvent être configurées. Le référentiel versionné prend en charge les fériés locaux applicables en métropole et en Corse. |
| Vacances | Chaque enfant choisit le calendrier de sa zone (A, B, C ou Corse) et sa règle de partage : moitié, périodes alternées ou dates personnalisées. Les vacances ne modifient le rythme de base que si une règle de partage est configurée. |
| Export | ICS au niveau module. CORE fournit le PDF annuel et le fichier PMD source à partir du même document structuré. Le PMD ne garantit pas la pagination; son lecteur fait le rendu. |

## 3. Assistant de configuration

L'assistant est guidé et révisable avant activation : enfant, parents participants, date de départ, parent qui commence, heure et lieu des passages, rythme, vacances/fériés, aperçu et validation. Chaque parent sélectionne l'heure des passages (par exemple 16 h 45 à la sortie de l'école); elle peut varier selon le jour du motif. L'heure exacte alimente les fractions de jours, sans arrondi avant les totaux annuels. Toute étape sauvegardée conserve une version; l'activation est une action explicite.

Rythmes initiaux proposés : semaine/semaine, 2-2-3, 2-2-5-5, 3-4-4-3 et week-end alterné (avec jours fixes optionnels). Le mode personnalisé définit une séquence ordonnée de périodes, leur durée en jours ou semaines, leur parent et l'heure/le lieu de passage. La séquence se répète à partir de la date de départ. Le motif, son fuseau `Europe/Paris` et la convention de démarrage sont conservés sans dépendre de la semaine ISO.

L'aperçu montre au minimum l'année civile, les passages, les jours fériés et vacances concernés, les nuits, les jours par parent et les exceptions. L'utilisateur peut corriger une date ponctuelle par proposition d'échange, sans déformer le rythme récurrent.

## 4. Fériés et vacances

Le référentiel distingue fériés nationaux récurrents, fériés mobiles (calculés selon une règle civile explicite) et fériés territoriaux. Chaque date est marquée comme jour férié, et une seconde marque indique si elle tombe un samedi ou un dimanche. Le rapport annuel compte séparément ces catégories par parent, sans compter deux fois une date ayant plusieurs libellés.

Les calendriers de vacances portent un territoire/zone, une année scolaire, des périodes datées (début et fin inclusifs), une origine et une version. Les semaines de Noël, hiver, printemps, été, Toussaint et autres périodes officielles sont chargées depuis les calendriers officiels et peuvent être révisées par une mise à jour du module. La zone (A, B, C ou Corse) est réglable par enfant; l'outre-mer est hors V1.

La règle de partage des vacances définit le mode (rythme habituel, moitié, périodes alternées ou dates personnalisées) et le parent qui commence. En mode moitié, le premier parent reçoit le premier `ceil(nombre de jours / 2)` jours de la période officielle, puis le second reçoit le reste. En mode alterné, chaque période officielle consécutive revient à un parent différent, à partir du parent choisi. Les plages personnalisées sont inclusives et utilisent le format date ISO; elles remplacent le rythme sur les dates indiquées. La règle ne modifie pas les jours en dehors des périodes concernées. Les fériés à l'intérieur des vacances restent signalés dans le détail, mais sont comptés une seule fois.

## 5. Compteurs et conventions de calcul

Le rapport sélectionne une année civile et présente par parent : jours équivalents (fraction de 24 h d'hébergement), nuits, pourcentage des nuits, jours fériés équivalents, fériés de week-end équivalents, fériés de semaine équivalents, jours de vacances scolaires équivalents, et nombre de passages. Il affiche aussi le total, l'écart de répartition et les dates manquantes/non décidées. Pour chaque férié, la liste conserve la date entière et montre la part attribuée à chaque parent; ainsi une date partagée n'est pas perdue derrière un arrondi.

Convention validée par Eric le 21/12/2026 : le compteur de jours équivalents est fractionné selon les heures de présence. L'heure de passage choisie détermine les intervalles d'hébergement; chaque intervalle contribue sa durée divisée par 24 heures au compteur du parent. Une passation à 16 h 45 donne, pour une journée de 24 heures sans autre passage, 16 h 45 au parent précédent et 7 h 15 au parent suivant. Les fractions restent exactes dans les calculs et ne sont arrondies que pour l'affichage. Une nuit est comptée séparément au parent chez qui l'enfant dort. Les dates sans planning restent « non attribuées » au lieu d'être affectées par défaut.

Un férié suit la même répartition fractionnaire que les heures d'hébergement de sa date, sauf exception convenue; le rapport signale explicitement les fériés tombant le samedi ou le dimanche. Une passation demeure visible avec son heure et son lieu.

## 6. Propositions d'échange

Un parent rattaché peut proposer : (a) un échange ponctuel de périodes, (b) une exception couvrant une plage de dates ou (c) une nouvelle version du rythme récurrent. Le formulaire précise les dates, les parents avant/après, le motif facultatif et la note. Le destinataire peut accepter, refuser ou envoyer une contre-proposition. Tant qu'aucune acceptation explicite ne clôt la proposition, le calendrier actif ne change pas.

Chaque décision est immuable et datée, reliée à la version du planning concernée; toute nouvelle proposition repart d'un état connu. Si le planning de base change entre temps, une proposition devenue incompatible est marquée obsolète et doit être reformulée. Événements journalisés dans la transaction : création, contre-proposition, acceptation, refus, expiration/obsolescence. Aucun envoi de courriel n'est supposé dans COP-01.

## 7. Droits, visibilité et données

Le module s'appuie sur le référentiel commun : aucun enfant non visible ne peut être énuméré ou deviné. Le parent doit être rattaché à l'enfant pour consulter les décisions et participer; un gestionnaire peut administrer les calendriers de référence, mais ne peut pas accepter à la place d'un parent. Un compte enfant n'a pas le droit de proposer ou décider.

Tables préfixées `coparentalite_`; pas d'accès aux tables Famille ou Vie scolaire. Les clés d'enfant ne portent pas de contrainte de clé étrangère vers un autre module et sont revérifiées à chaque requête. Toute écriture est versionnée, protégée contre l'écrasement concurrent, permission-vérifiée côté serveur et journalisée sans exposer de notes personnelles dans les journaux.

Les demandes et notes restent privées aux parents rattachés et gestionnaires autorisés. Les fichiers d'export sont générés à la demande et ne sont pas publiés. Le module n'envoie aucun calendrier à un service externe sans action claire de l'utilisateur.

## 8. Formats et responsabilité du CORE

### ICS

Le module génère un fichier `.ics` pour une période choisie, compatible RFC 5545. Il inclut les plages de garde et les passages, le fuseau Europe/Paris, les modifications acceptées et les dates de calendrier français sélectionnées. Un export est un instantané : une modification ultérieure du planning impose un nouvel export. Par défaut, le nom de l'enfant n'apparaît pas dans les titres d'événements; le parent peut l'inclure explicitement.

### PDF et Portable Markdown

Le module fournit au noyau un modèle documentaire typé : titre, année, résumé, tableau jours/nuits/fériés, calendrier journalier, provenance/version du calendrier scolaire. Le noyau prend en charge le moteur PDF afin que Vie scolaire, Dons, Stock et d'autres modules puissent le réutiliser; la réponse PDF est construite à la demande et le noyau n'en conserve pas de copie. Le prénom de l'enfant est absent par défaut. Les contrôles d'accès au PDF sont ceux de la fiche du planning.

PMD (`.pmd`) est un format UTF-8 dont le corps utilise un dialecte Markdown. Le format 0.1 est un brouillon; les règles de style et de pagination sont une proposition 0.2. L’implémentation de référence est en Rust sous MIT, sans bibliothèque PHP dédiée retenue. Le noyau écrit donc le conteneur et les blocs Markdown en PHP, sans appeler de binaire. L’export livré n’ajoute ni styles, ni polices, ni disposition enregistrée : l’application qui lit le `.pmd` calcule le rendu et la pagination peut varier. Le rapport reste éditable; le PDF demeure disponible pour une sortie paginée fixe.

Décision : modèle documentaire neutre du noyau, avec adaptateurs PDF et PMD. Le module fournit un document structuré et ne dépend pas directement de `pmd-rs`.

Avec COP-04 et CORE-47, ICS, PDF et PMD sont téléchargeables; le prénom de l’enfant est absent par défaut.

## 9. Découpage proposé

| Tâche | Contenu | Dépendances |
|---|---|---|
| COP-01 | Spécification, module manifeste/documentation, ADR sur PDF/PMD du noyau | Demande d'Eric |
| COP-02 | Assistant, moteur déterministe, référentiels France, calendrier, compteurs jours/nuits, service `HebergementEnfantsInterface` | COP-01 validée |
| COP-03 | Propositions, contre-propositions, consentement bilatéral et historique | COP-02 |
| COP-04 | ICS par le module; raccordement au modèle documentaire du noyau pour l’export PDF annuel | COP-02, COP-03, CORE-47 |

## 10. Critères d'acceptation globaux

- Aucune date sans planning n'est devinée; des totaux annuels vérifiables distinguent jours équivalents fractionnaires et nuits.
- Fériés mobiles et territoriaux, recouvrement vacances/fériés, années bissextiles et heures de passage sont calculés sans double compte.
- Les parents ne voient et ne modifient que les plannings d'enfants auxquels ils sont rattachés; les contre-propositions ne modifient rien avant acceptation.
- Le service d'hébergement du noyau ne renvoie que des `HebergementJour` aux comptes qui voient l'enfant, triés et uniques.
- L'ICS est valide, échappe le texte hostile, utilise des identifiants stables, fuseaux corrects et saute les notes privées.
- PDF et PMD partagent le même modèle documentaire et les mêmes droits; le PDF fixe la pagination, le PMD fournit une source éditable sans disposition de page.
- Les écrans, changements et exports ont des pages d'aide et des journaux pertinents; pas de test juridique revendiqué.
