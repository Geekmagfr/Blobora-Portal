# CHANGELOG.md

Format inspiré de [Keep a Changelog](https://keepachangelog.com/fr/). Versions selon [SemVer](https://semver.org/lang/fr/). Le noyau et chaque module ont leur propre numéro de version ; ce fichier suit la version du portail (archive de distribution).

## [Non publié]

### CORE-47 — Service documentaire commun et export PDF pilote

- Ajoute un modèle documentaire structuré et borné, un service PDF central fondé sur `tc-lib-pdf` et un export annuel Coparentalité protégé par les droits du planning.
- Le PDF comprend la répartition des jours et nuits, un calendrier jour par jour, les fériés et vacances ainsi que leur provenance; le prénom de l’enfant est exclu par défaut. Le noyau renvoie les octets sans les conserver.
- Diffère Portable Markdown jusqu’à qualification de son format et de son intégration.

### MAI-15 — Maison & Patrimoine 1.9.0 : abri sur cuve enterrée, situation et abri renforcé

- Nouveau réglage **Fondations** du plan d'abri : plots béton, ou **pieux et poutres IPE au-dessus d'une cuve enterrée** (`Domain/Plan/FondationsCuve`). Dimensions de la cuve et du regard saisies, cuve 4rain de 4 100 L proposée. Six pieux à 1 m au moins de la cuve, IPE choisie pour la contrainte et la flèche, trappe du plancher au-dessus du regard, chevêtre et solives coupées. Une cuve impossible est refusée avec le réglage à changer.
- Deux planches de plus sur cuve (neuf au lieu de sept) : **pieux et plancher**, **cuve et fouille**, puis **situation par rapport à la maison** (côté et distance réglés) avec le tracé de l'arrivée, du filtre et du trop-plein. Plan, façades, coupe, liste de débit et fournitures suivent les fondations.
- Réglage **Abri renforcé contre le vol**, sur plots comme sur cuve : OSB de 18 mm, tôle, serrure 3 points et pentures anti-dégondage, battue et verrous avec deux vantaux, deux ancrages au sol.
- Maquette 3D : pieux, platines, poutres IPE, trappe, calques **Cuve enterrée** et **Façade de la maison et tuyaux**.
- Route `cahier/planches/{1-9}`. Les cahiers existants gardent leurs plots et leurs sept planches : réglages en JSON, valeurs par défaut pour les nouvelles clés. Aucune migration ni dépendance.

### COP-01 — Spécification confirmée de Coparentalité

- Nouveau module proposé : assistant de planning par enfant, rythmes courants/personnalisés, calendrier français et compteurs annuels séparés jours/nuits.
- Les échanges restent en attente jusqu'à décision explicite de l'autre parent; le module fournira l'hébergement au contrat `HebergementEnfantsInterface`.
- Eric confirme les règles : métropole et Corse, fériés selon le rythme hors exception, vacances configurées par enfant, compteurs en jours équivalents selon les heures et nuits séparées.
- ICS reste spécifique au module. PDF et Portable Markdown passent par le modèle documentaire du CORE (CORE-47); PMD 0.1 doit d'abord être qualifié.

### COP-02 — Assistant et calendrier de garde

- Module Portal initial : rythmes standards et personnalisés, heures/lieux de passage, calendrier français et périodes scolaires officiellement publiées.
- Compteurs annuels jours/nuits, fériés de week-end et modes de partage des vacances; contrat `HebergementEnfantsInterface` fourni par le module.
- Migration de planning versionnée; tests unitaires ciblés ajoutés. Échanges et exports restent aux jalons suivants.

### COP-03 — Propositions d'échange et décisions bilatérales

- Un parent peut proposer un changement ponctuel; le destinataire peut accepter, refuser ou contre-proposer. Les exceptions ne touchent au calendrier qu'après acceptation.
- Chaque décision est conservée dans un historique append-only; une proposition liée à une version de planning dépassée devient obsolète.
- Le compte enfant reste exclu des négociations; le partage de son planning est une option fermée par défaut.

### COP-04 — Export ICS du calendrier de garde

- Téléchargement par année civile des plages de résidence, des passations horodatées, des jours fériés français et des exceptions acceptées. Les identifiants sont stables pour un même instantané et le fichier ne contient ni note privée ni prénom d'enfant par défaut.
- Ajout du prénom seulement via un lien explicite. L'accès applique les droits du planning partagé, y compris pour le compte enfant lorsque le partage est activé.
- Les sorties PDF et Portable Markdown attendent le service documentaire CORE-47; aucune route ne les annonce avant la livraison du noyau.

### MAI-14 — Maison & Patrimoine 1.8.0 : maquette 3D du plan d'abri

- Le cahier des charges d'un chantier qui porte un plan d'abri à vélos montre une **maquette 3D** tirée des mêmes cotes que les planches (`Domain/Plan/MaquetteAbri`) : plots, plancher, ossature avec ses montants à tête biaise, OSB, bardage, porte, charpente, toiture végétalisée, rampe et encombrement des engins, en 11 calques.
- **Visionneuse** dans la page (`public/assets/js/maison-patrimoine/maquette.js`) : rotation, zoom et déplacement à la souris, au doigt ou au clavier, cinq points de vue, calques à masquer. Chargée seulement au clic, poids annoncé ; rendu à la demande.
- **Téléchargement pour SketchUp** au format COLLADA 1.4.1 (`.dae`, millimètres, z vers le haut), un groupe par calque et une pièce nommée par volume ; Blender et FreeCAD l'ouvrent aussi.
- Routes `cahier/maquette` (données) et `cahier/maquette/sketchup`, en lecture avec `consulter`. Aucune migration.
- **Dépendance** : three.js 0.180.0 (MIT), embarqué dans `public/assets/vendor/three/` (version minifiée publiée sur npm, avec `OrbitControls` et la licence), crédité dans « À propos ». Retenu par Eric pour MAI-12 le 18/12/2026 ; la dernière version publiée (0.188.0) ne fournit plus de fichier minifié.

### Vie scolaire 1.7.1 — corrections du calcul mental (SCO-11)

- À la première visite, le chronomètre propose 20 secondes par calcul, le temps prévu au CP ; il restait sur 10.
- Avec des tables au choix, les opérations cochées reviennent à parts égales, comme dans un exercice de classe : 10 calculs d'addition et de division en donnent 5 de chaque.
- Aucune migration ni dépendance.

### MAI-05 — Maison & Patrimoine 1.7.0 : sinistres et journal de la maison

- **Sinistres** (`consulter`, déclaration avec `creer`, modification et photos avec `modifier`) : type (inondation, dégât des eaux, incendie, tempête ou arbre tombé, grêle, panne majeure, autre), date et heure, pièces touchées, circonstances, photos du **constat** et de la **remise en état**, état (Ouvert, Déclaré, Expertisé, Indemnisé, Clos), historique.
- **Suivi d'assurance** (`finances` seulement) : numéro de dossier, expertise, dépenses de réparation et indemnisations, perçues ou annoncées ; **reste à charge** calculé (`Domain/BilanSinistre`). Rien n'en sort sans `finances`, ni sur la fiche, ni dans l'historique ; la corbeille d'un sinistre qui a des montants l'exige aussi.
- **Journal de la maison** : entrées datées avec titre, texte et photos, visibles de tous les membres ; seul l'auteur modifie la sienne, l'auteur ou un gestionnaire la met à la corbeille.
- Corbeilles `maison_patrimoine.sinistre` et `maison_patrimoine.journal_maison`, démonstration (deux sinistres, trois entrées), aide en ligne. Migration `maison_patrimoine/0006_sinistres_et_journal`. Aucune dépendance ajoutée.

### MAI-13 — Maison & Patrimoine 1.6.0 : cahier des charges et plan d'abri à vélos

- Chaque chantier peut porter un **cahier des charges** : rubriques ordonnées avec listes, sous-titres, tableaux et photo du chantier, proposées au départ puis libres.
- **Plan d'abri à vélos paramétrable** : dimensions, porte, pente, substrat, neige, plancher, rampe, plots et deux engins à ranger. Sept planches cotées (sol, plots et plancher, façades, coupe, murs à plat, toiture, débit et fournitures) recalculées à chaque réglage. Un abri qui ne tiendrait pas est refusé avec le réglage à changer.
- **PDF** réunissant rubriques (A4) et planches (A3), calculé à la demande, jamais enregistré, sans dépendance ajoutée. Prédimensionnement simplifié, à faire valider par un charpentier : c'est écrit à l'écran, dans le PDF et sur les planches.
- Nouveau modèle de chantier **Abri à vélos**, qui ouvre le cahier et son plan. Démonstration et deux articles d'aide.
- Lecture avec `maison_patrimoine.consulter`, écriture avec `modifier` ; aucun montant dans le cahier. Migration `maison_patrimoine/0007_cahier_des_charges`.

### SCO-11 — Vie scolaire 1.7.0 : quatre opérations et niveaux du CP à la 6e

- Calcul mental : **addition, soustraction et division** s'ajoutent à la multiplication ; une ou plusieurs opérations par exercice, à parts égales.
- **Le programme d'une classe** : CP, CE1, CE2, CM1, CM2 ou 6e. Les 62 compétences viennent des programmes de mathématiques en vigueur (BO du 31 octobre 2024 pour le cycle 2, du 17 avril 2025 pour le cycle 3) ; « Ce qui sera travaillé » en donne la liste. Le signe ÷ n'apparaît qu'au CE2, les nombres décimaux au CM1.
- **Des tables au choix** : les tables de 1 à 10 existent pour les quatre opérations.
- Réponses décimales acceptées, avec virgule ou point ; égalités à trou ; nombres écrits à la française ; temps par calcul proposé selon la classe (chronomètre toujours facultatif).
- Toujours aucun enregistrement, aucune migration ni dépendance.

### SCO-10 — Vie scolaire 1.6.0 : exercices de calcul mental

- Nouvel onglet **Exercices**, rubrique Mathématiques, page **Calcul mental** : tables de multiplication de 1 à 10. Addition, soustraction et division annoncées « Bientôt ».
- Une table (11 opérations, dans l'ordre ou au hasard) ou plusieurs tables mélangées (10, 20, 30 ou 50 opérations) ; réponse écrite ou choix parmi 4 ; chronomètre facultatif de 5 à 30 secondes, avec une barre qui passe du violet au jaune.
- Correction affichée après une erreur ou un temps écoulé ; score final, animation de Blobby selon trois paliers, liste des opérations à revoir et « Revoir mes erreurs ».
- Tout se passe dans le navigateur : aucun score enregistré, aucune donnée d'enfant, aucune migration ni dépendance. Animations jouées une fois, remplacées par une image fixe si l'appareil réduit les animations.

### SCO-07 — Vie scolaire 1.5.0 : photos de classe et identification

- Nouvel onglet **Photos de classe** : une photo, un titre, une date et un ou plusieurs enfants de la famille inscrits la même année (frères et sœurs dans la même classe). Classe, niveau et établissement viennent des inscriptions.
- **Identification** : un repère par visage, posé d'un toucher sur la photo ou saisi en pourcentage au clavier ; enfant de la famille, enseignant (tiers), camarade ou autre adulte de l'école (ATSEM, AESH…) saisis en texte, ou repère sans nom en attendant. Les positions sont relatives à l'image : le calque SVG suit toutes les tailles d'affichage.
- Trois affichages (tous les noms, une personne, photo seule) et la liste numérotée des personnes ; filtres par enfant, année, établissement, personne et photos à identifier ; « À faire » et recherche globale.
- Réglage **« Prénom et initiale du nom »** (*Administration → Vie scolaire*) pour les camarades et les adultes saisis en texte, appliqué partout, recherche comprise.
- Image servie par le module selon la visibilité des enfants (`private, no-store`) ; le journal ne garde aucun nom de camarade. Corbeille (`sco.photo_classe`) ; une photo part avec la dernière inscription qui la porte. Démonstration avec une photo dessinée.
- **Noyau 1.48.0** : un module déclare les photos qu'il se réserve (`ModuleInterface::photosRestreintes()`). `/media/{uuid}` et sa miniature les refusent à tous (403), même avec leur identifiant et même si le module est désactivé. Appliqué aux photos de classe et aux **photos de souvenirs** de la 1.4.0, jusque-là accessibles par cette adresse à tout compte connecté qui en connaissait l'identifiant.
- La position d'un repère est toujours un pourcentage : un visage à moins de 1 % du bord n'est plus déplacé au milieu de la photo. Le repère d'un enfant que le compte ne voit pas se déplace sans perdre son identification.
- Vie scolaire demande désormais le noyau 1.48 ou plus. Migration `sco/0005_photos_classe`. Aucune dépendance ajoutée.

### Correctif de sécurité — Twig 3.32.1 (noyau 1.47.1)

- **`twig/twig` passe de 3.31.1 à 3.32.1** : quatre avis publiés le 21/12/2026 touchent toutes les versions antérieures. Deux concernent le bac à sable (CVE-2026-156287, gravité haute ; CVE-2026-156288, moyenne), deux l'échappement des macros et des blocs `embed` placés dans une balise `autoescape` (CVE-2026-156286 et CVE-2026-156285, faibles).
- Le portail n'était pas exposé : il n'utilise ni le bac à sable de Twig (l'éditeur de gabarits « Personnaliser » de l'ADR 0038 n'est pas livré), ni les balises `autoescape` et `embed`. Aucun gabarit ni code n'est modifié.
- La CI (« Audit de sécurité des dépendances ») échouait sur toutes les branches depuis la publication des avis.

### SCO-09 — Vie scolaire 1.4.0 : souvenirs de sorties et carnet de l'année

- À partir du jour de la sortie, sa fiche porte une partie **Souvenir** : photos (30 au plus, métadonnées retirées), récit et mots d'enfants, modifiables par un parent (verrou optimiste, journal `sco.sortie`).
- Les photos sont servies **par le module**, après vérification que le compte voit l'enfant, en `Cache-Control: private, no-store` ; leur adresse publique de fichier n'apparaît jamais. Le compte de l'enfant les voit sans pouvoir les modifier.
- **Carnet de l'année** (`/vie-scolaire/carnet`) : sorties passées d'une année, dans l'ordre chronologique, filtrables par enfant, avec la première photo et le début du récit.
- Suppression définitive d'une sortie, d'une inscription ou de la démonstration : photos détachées et fichiers orphelins effacés.
- Vidéos reportées (le service de fichiers du noyau ne reçoit que des images) ; export PDF du carnet reporté à CORE-47.
- Migration `sco/0004_souvenirs`. Aucune dépendance ajoutée.

### SCO-08 — Vie scolaire 1.3.0 : sorties scolaires et accompagnement

- Nouvel onglet **Sorties** : une sortie par enfant, avec date, heures de départ et de retour, lieu (lien vers une carte), matériel à prévoir, coût indicatif, date de réponse et lien `https` facultatif. Fiche, modification (verrou optimiste) et corbeille (`sco.sortie`).
- **Accompagnement** : chaque parent rattaché répond Disponible, Confirmé ou Indisponible jusqu'au jour de la sortie ; les réponses ne sont visibles que des parents rattachés à l'enfant, et le journal ne garde pas leur valeur.
- La sortie apparaît dans Aujourd'hui, Demain et Semaine ; le **rappel de la veille** l'annonce avec son matériel ; **« À faire »** signale une sortie sans votre réponse.
- Démonstration (sortie « Ferme pédagogique »), aide « Sorties scolaires et accompagnement ».
- Migration `sco/0003_sorties`. Aucune dépendance ajoutée.

### SCO-04 — Vie scolaire 1.2.0 : liens scolaires et renvois KeePass

- Nouvel onglet **Liens** : ENT, Pronote, site de l'école, cantine… Chaque lien a un titre, une adresse `https://` (autres schémas et adresses avec identifiant refusés), des enfants et des niveaux visés (aucun : tous), un ordre et un **renvoi KeePass** facultatif qui dit où trouver l'identifiant dans le fichier de la famille.
- **Aucun mot de passe** n'est saisi ni stocké : le formulaire et l'aide le rappellent.
- L'interrupteur « Liens scolaires » de l'écran **Accès de l'enfant** prend effet : un compte en lecture ne voit un lien, y compris dans la recherche, que s'il est ouvert pour un enfant concerné.
- Liens dans la recherche globale, corbeille (`sco.lien`), journal, démonstration (adresses fictives), aide « Liens scolaires et renvois KeePass ».
- Migration `sco/0002_liens`. Aucune dépendance ajoutée.

### SCO-03 — Vie scolaire 1.1.0 : hébergement du jour

- Quand un module fournit l'hébergement de l'enfant (contrat du noyau `HebergementEnfantsInterface`, CORE-68), Aujourd'hui, Demain, Semaine et la tuile de l'accueil indiquent où dort l'enfant (« Nuit : chez Papa »).
- Sans fournisseur, rien ne s'affiche. Une erreur du fournisseur est journalisée et la ligne omise, sans bloquer la page. Rien n'est enregistré par le module ; le rappel de la veille n'en dit rien.
- Vie scolaire demande désormais le noyau 1.47 ou plus. Aucune migration.

### CORE-68 — Contrat d'hébergement de l'enfant (noyau 1.47.0)

- Nouveau contrat du noyau `HebergementEnfantsInterface` (ADR 0061) : chez qui dort un enfant, jour par jour, avec la même visibilité que le référentiel des enfants. Valeur `HebergementJour` (date, libellé court, tiers ou compte facultatifs).
- Implémentation neutre par défaut, sans aucun jour connu : aucun écran ne change. Un futur module de garde alternée la remplacera ; Vie scolaire l'affichera avec SCO-03.
- Aucune migration, aucune dépendance ajoutée.

### SCO-02 — Vie scolaire 1.0.0 : socle scolaire et planning (noyau 1.46.0)

- Nouveau module **Blobora: Vie scolaire** (`sco`, `/vie-scolaire`) pour les enfants du module Famille ; sans Famille, l'espace affiche une invitation.
- **Années scolaires** sans chevauchement (*Administration → Vie scolaire*) ; **inscriptions** : une par enfant et par année, niveau (liste TPS … Études supérieures), classe, établissement et enseignant choisis parmi les tiers ; niveau suivant et même établissement proposés d'une année sur l'autre.
- **Emploi du temps** par inscription, avec **semaines A et B** calculées ; créneaux qui se chevauchent refusés ; couleur par matière, libellé toujours affiché.
- **Devoirs** avec case « Fait », cochable aussi par le **compte de l'enfant** (sa seule écriture) ; **fournitures ponctuelles** ; **signalements** (professeur absent, cours annulé ou déplacé, pas de cours) avec plage horaire et heures annoncées.
- Vues **Aujourd'hui**, **Demain** (« Préparer le cartable ») et **Semaine** : heures effectives d'arrivée et de sortie calculées. L'espace s'ouvre sur Demain à partir de 17 h.
- **Rappel de la veille** (tâche `sco.rappels`, toutes les 15 minutes, à partir de l'heure réglée, 18 h par défaut) : un courriel par jour et par parent rattaché, avec les fournitures du lendemain, sans classe ni établissement ; coupable par chaque parent.
- **Accès de l'enfant** : trois interrupteurs (liens, bulletins, notes) fermés par défaut et journalisés, qui prendront effet avec SCO-04 et SCO-05.
- Tuile, « À faire », actions rapides, recherche (consignes, classes), corbeille, démonstration (CE2 et 5e B avec semaines A/B), aide en ligne de chaque écran.
- La vue Semaine retrouve l'inscription de chaque jour quand elle chevauche deux années scolaires. Désactiver l'alternance A/B est refusé tant que des créneaux sont réservés à la semaine A ou B.
- Noyau : dans un tableau qui défile (`.tableau-defilant`), les libellés réservés aux lecteurs d'écran ne débordent plus de l'écran sur mobile.
- Migration `sco/0001_initial`. Aucune dépendance ajoutée.

### SCO-01 — Spécification du module Vie scolaire (documentation)

- L'idée ID-49 est convertie : `modules/sco/` (spécification, `MODULE.md`, `ROADMAP.md`, tâches SCO-01 à SCO-09). Version 1.0.0 prévue : années, inscriptions, emploi du temps, devoirs, fournitures, professeurs absents, rappel la veille.
- Décisions d'Eric du 20/12/2026 : identifiant `sco` ; accès des Lecteurs réglable par enfant ; carte remplacée par adresse et lien externe ; garde alternée par un contrat du noyau (nouvelle tâche CORE-68, ADR 0061) ; aucun mot de passe dans le portail, renvois vers le fichier KeePass de la famille, déposable dans le coffre CORE-67. Spécification validée par Eric le 20/12/2026. Aucun code modifié.

### MAI-09 — Maison & Patrimoine 1.4.0 : compteurs, relevés et tableau de bord quotidien (noyau 1.45.0)

- **Compteurs** (gérés avec `gerer`) : électricité, gaz, eau, production et injection solaires ; en **index** ou en **consommation du jour** ; option tarifaire pour l'électricité. Un compteur relevé garde son type et s'archive au lieu d'être supprimé.
- **Relevés** (`creer`) : un par jour, tous conservés ; un index ne recule pas, sauf **changement de compteur**. **Import CSV** ou tableau collé, avec aperçu, doublons signalés, **tout ou rien**. Retrait d'un relevé avec `modifier`, journalisé.
- **Tableau de bord** : aujourd'hui, hier, mois en cours, même période l'an passé, par mesure, avec l'**autoconsommation** (production − injection). Écart entre deux index réparti également sur les jours ; un jour sans relevé est « Pas de relevé », jamais zéro.
- **Volumes** visibles de tous ; **valeur en euros** avec `finances` seulement, au tarif en vigueur chaque jour.
- Aide en ligne ; pas de données de démonstration pour les compteurs (décision d'Eric). Migration `maison_patrimoine/0005_compteurs_et_releves`. Aucune dépendance ajoutée.

### MAI-07 — Maison & Patrimoine 1.3.0 : crédit immobilier (noyau 1.44.0)

- **Crédits** : libellé, établissement prêteur, capital emprunté, date de début, assurance comprise ou séparée ; plusieurs crédits possibles (prêt principal, prêt à taux zéro).
- **Import de l'échéancier** depuis un fichier CSV (UTF-8 ou Windows-1252, séparateur deviné) ou un tableau collé depuis un tableur : colonnes devinées puis choisies, **aperçu**, rien n'est enregistré avant la validation.
- **Contrôles** : dates strictement croissantes ; capital amorti et capital restant dû cohérents à 1 € près ; un écart doit être confirmé.
- **Renégociation** ou remboursement anticipé : un nouvel échéancier daté remplace l'ancien pour les échéances suivantes seulement. L'assurance séparée s'additionne par date.
- **Indicateurs du jour** : déjà remboursé et encore dû (capital, intérêts, assurance), échéances payées et restantes, compte à rebours ; le décompte de la banque fait foi.
- Réservé à la permission `maison_patrimoine.finances`. Corbeille, journal, démonstration (deux crédits, dont un renégocié) et aide en ligne.
- Migration `maison_patrimoine/0004_credit_immobilier`. Aucune dépendance ajoutée. MAI-08 (lecture d'un PDF) reportée.

### MAI-06 — Maison & Patrimoine 1.2.0 : frais fixes, tarifs et taxes de l'énergie (noyau 1.43.0)

- **Frais fixes** : libellé, catégorie (liste modifiable), organisme, périodicité de mensuelle à annuelle, première échéance et fin de contrat facultative. Les échéances se calculent depuis la première, fins de mois comprises.
- **Montants successifs** datés : un nouveau montant vaut à partir de sa date d'effet ; les totaux des années passées ne changent pas. Totaux par frais, par catégorie et au total, avec l'année précédente.
- **Tarifs de l'énergie** : électricité (base, heures pleines, heures creuses), gaz, eau et rachat solaire ; prix à cinq décimales, abonnement mensuel, fournisseur. Chaque tarif court jusqu'à la veille du suivant, sans trou ni chevauchement.
- **Taxes** détaillées à titre d'information (accise, CTA, TVA, acheminement, redevances, autre), sur le prix ou sur l'abonnement ; le portail ne connaît aucun taux.
- Calcul des effets volume et prix (sans écran : il viendra avec la comparaison des consommations).
- Tout est réservé à la permission `maison_patrimoine.finances` : rien dans la recherche, sur la page d'un tiers ni dans « À faire ». Corbeille, journal, démonstration et aide en ligne.
- Migration `maison_patrimoine/0003_frais_fixes_et_tarifs`. Aucune dépendance ajoutée.

### MAI-04 — Maison & Patrimoine 1.1.0 : équipements, garanties et entretien (noyau 1.42.0)

- **Équipements** de la maison : pièce, chantier d'origine, marque, modèle, numéro de série, date de pose ; liste avec recherche, corbeille, recherche globale.
- **Garanties** : la fin est calculée à partir du début et de la durée, fins de mois comprises.
- **Entretien préventif** : la prochaine date part de la dernière réalisation réelle. « Fait » note l'intervention du jour et replanifie ; corriger ou retirer l'intervention recalcule la date.
- **Interventions** sur un équipement ou un chantier : date, intervenant, description, photos. Leur coût est réservé aux gestionnaires et aux administrateurs.
- « À faire » : entretiens en retard ou dus dans les 15 jours, garanties qui finissent dans les 60 jours.
- Migration `maison_patrimoine/0002_equipements_et_entretien`. Aucune dépendance ajoutée.

### MAI-02 — Maison & Patrimoine 1.0.0 : pièces et chantiers (noyau 1.41.0)

- Nouveau module **Blobora: Maison & Patrimoine**, sans dépendance envers un autre module et sans page publique. Pièces et zones de la maison ; chantiers vides ou créés depuis cinq modèles ; jalons dont l'état est calculé, avec les retards dans « À faire ».
- Photos Avant, Pendant et Après ; comparateur à glissière (horizontale ou verticale) ou en fondu, à la souris, au doigt et au clavier ; sans script, les deux photos restent affichées.
- Coûts : budget, devis, factures, avoirs, paiements et aides ; coût attendu, reste à payer, coût net, écart au budget ; page « Coûts des travaux » et export CSV. Réservés aux gestionnaires et aux administrateurs : aucun montant n'est envoyé aux autres comptes.
- Accueil, tuile, recherche, champs personnalisés, corbeille, démonstration et aide en ligne. Qualités des tiers : Artisan, Assureur, Notaire, Établissement prêteur.
- Migration `maison_patrimoine/0001_initial`. Aucune dépendance ajoutée. Les fichiers des devis et factures attendent CORE-65 et MAI-03.

### CLD-33 — Réparer la CI du module Cloud (Cloud 0.17.1)

- Articles d'aide ajoutés pour **Entretiens et rappels** et **Documentation VAN**.
- Textes en dur de ces deux écrans et des signaux IDEN du simulateur déplacés dans les traductions françaises du module ; l'affichage est inchangé.
- `CatalogueVan` : valeurs de repli jamais atteintes retirées ; style PHP corrigé.
- Test des six thèmes : il prend en compte les 21 widgets VAN que la maquette ajoute d'office depuis la PR #201, et vérifie que cet ajout ne déplace pas les widgets déjà placés.

### MAI-01 — Spécification du module Maison & Patrimoine (documentation)

- L'idée ID-48 est convertie : `modules/maison_patrimoine/` (spécification, `MODULE.md`, `ROADMAP.md`, tâches MAI-01 à MAI-12). Version 1.0.0 prévue : pièces, chantiers, jalons, coûts, photos et comparateur Avant / Après.
- Décisions d'Eric du 17/12/2026 : montants et coffre-fort réservés aux gestionnaires et administrateurs ; coffre documentaire chiffré dans le noyau (nouvelle tâche CORE-67, ADR 0060) ; visionneuse 3D dans le module. Aucun code modifié.

### Boîte à idées réorganisée (documentation)

- `IDEES.md` ne garde qu'un résumé par idée, avec une case (faite ou non), un logo d'avancement et un sommaire ; le détail passe dans une fiche par idée, `docs/idees/ID-xx-….md`, au format d'ID-49. Aucun contenu retiré.
- ID-23 (WIK-04, reportée), ID-34 et ID-38 ne sont plus cochées : elles sont basculées en développement, pas terminées.
- Le numéro ID-45 était attribué à deux idées : la gestion des utilisateurs, profils et droits d'accès devient ID-52 ; la domotique garde ID-45. `docs/IDEES-GOUVERNANCE.md` et `ROADMAP.md` mis à jour. Aucun code modifié.

### CLD-24 — Simulateur lié vitesse, régime et rapport ; pack voiture complet (Cloud 0.17.0)

- Mode lié par défaut : la vitesse engage le rapport adapté (montée, descente avec hystérésis, repli sur la 1re) et donne le régime ; point mort à l’arrêt, embrayage patiné au démarrage, rapport imposé avec ralenti ou coupure d’injection, marche arrière calculée quand le pack la décrit (307 : pignons 12 × 40, 9,17 km/h à 1 000 tr/min, jusqu’à la coupure à 44 km/h), sinon limitée à 25 km/h à régime inconnu ; marche arrière non synchronisée : engagée ou quittée seulement à l’arrêt, avec un message. Mode libre conservé.
- Sélecteur R · N · 1 … n avec le rapport engagé en surbrillance (fond inversé, contour épais), bouton Auto, navigation au clavier et annonce aux lecteurs d’écran.
- Le pack ZIP format 1 peut contenir `vehicle.json` et `powertrain.json` : rapports, courses des curseurs, graduations et seuils du compte-tours s’adaptent ; un `powertrain.json` invalide n’empêche pas le rendu 3D. La configuration du pack importé alimente enfin le simulateur (clé locale `blobora.cloud.vehiclePack`).
- Session en ligne : commande `setDrive` (état lié synthétique, validé et borné).
- Tests : `node --test tests/js/cloud/` (21 tests, première utilisation de l’exécuteur de tests intégré à Node, aucune dépendance ajoutée) et `CloudTest`.

#### Spécification (PR #184)

- Spécification du mode lié (rapport automatique ou imposé, régime calculé, ralenti, patinage, coupure), du mode libre, du sélecteur R · N · 1 … n avec surbrillance du rapport engagé et des valeurs par défaut sans pack (6 rapports synthétiques, 220 km/h, 6 000 tr/min).
- Le pack ZIP format 1 accepte `vehicle.json` et `powertrain.json` ; fichiers de référence de la Peugeot 307 1.6 HDi 110 (boîte BE4R/5L, combiné 220 km/h / 6 000 tr/min) dans `modules/cloud/packs/peugeot-307-sw-gris-fer/`. Documentation seule ; aucun code modifié.

### CLD-30 — Diagnostic Android simulé (Cloud 0.16.0)

- Le menu Outils / Diagnostic ouvre la maquette du diagnostic natif LCH-28, avec saisie facultative, sections, choix clair/sombre et FR/EN. Aucune mesure, sonde, collecte, import privé ni partage réel. Noyau inchangé.

### CLD-32 — Quatre thèmes alternatifs (Cloud 0.15.0)

- Ajoute Pulse, Heritage, Touring et Vision au registre de présentation du Launcher et aux deux sélecteurs existants ; compositions et palettes originales, clair/sombre indépendant.
- Conservation de tous les widgets, bureaux, paramètres et données ; repli Origin par thème indisponible, tests du moteur et test navigateur étendu. Aucun changement de contrat serveur ni migration. Qualification web avant report Android.

### CLD-31 — Thèmes Origin et Horizon (Cloud 0.14.0)

- Nomme Origin le rendu historique par défaut et ajoute Horizon, un rendu original avec le média et les actions en colonne. Sélection FR/EN persistante depuis Personnaliser et Paramètres, indépendante du mode clair/sombre.
- Aucun widget recréé ni donnée modifiée lors d'une bascule ; repli sur Origin si le thème est inconnu, mode vitrine isolé. Première qualification web avant le portage Android. La version 0.13.0 avait été réservée à CLD-30, reportée en 0.16.0 après intégration des thèmes ; noyau fonctionnel inchangé.

### CLD-29 — Maquette Launcher bilingue (Cloud 0.12.1)

- Étend la préférence FR/EN aux volets, parcours d’apprentissage, messages et libellés accessibles. Les identifiants et états d’apprentissage restent indépendants de la langue.
- Qualification de la bascule et de la persistance par test navigateur Chrome. Noyau inchangé.

### CLD-28 — Menus et parcours d'apprentissage dans la maquette (Cloud 0.12.0)

- Nouveau volet **Portes et ordinateur de bord** dans la maquette du Launcher, ouvert depuis Véhicule et Paramètres, avec trois apprentissages : « Apprendre ma voiture », « Ordinateur de bord sans application », « Ordinateur de bord de l'application véhicule ».
- « Apprendre ma voiture » suit les ouvrants du simulateur ou un bouton « Simuler le geste ». Les autres recherches sont simulées et signalées comme telles ; aucun autoradio n'est lu. Les états restent dans le navigateur.
- Référence visuelle des tâches LCH-25 à LCH-27 d'Automotive. Noyau inchangé.

### CLD-27 — Écran de démarrage simulé dans la maquette (Cloud 0.11.0)

- Au chargement, la maquette du Launcher affiche pendant environ 3 secondes un aperçu de l'écran de démarrage de l'application Android : logo, étape en cours, puis une ligne qui indique le logo retenu et le véhicule du pack. Un toucher, un clic, Échap, Entrée ou Espace le ferme ; il disparaît au plus tard après 10 secondes.
- Logo affiché : logo de marque choisi dans le Launcher, sinon logo contenu dans le pack voiture du navigateur, sinon logo Blobora. Une image illisible est remplacée par le logo Blobora.
- La durée des étapes est simulée ; rien n'est enregistré ni envoyé. Absent de la galerie des widgets. Noyau inchangé.

### CLD-26 — Planification : pack et cadrans transmis au Mode Autoradio d’un autre appareil

- Nouvelle tâche « à placer » dans la roadmap Cloud : une session en ligne transportera les graduations, seuils et rapports du pack de la page Contrôle vers le Mode Autoradio d’un autre appareil (limite relevée par la revue de la PR #185, CLD-24). Spécification d’abord ; touche aussi le contrat `simulator-control` d’Automotive. Documentation seule.

### CLD-25 — Galerie des widgets en mode démo (Cloud 0.10.0)

- Nouveau panneau **Galerie des widgets** sur le poste de travail Auto Cloud, rangé par l'organiseur. Une carte par widget, filtrable par catégorie : vignette WebP animée (image fixe en mouvement réduit, pause globale mémorisée), nom, fonction et gestes avec leurs équivalents clavier.
- **Essayer** remplace la vignette par le vrai widget, rendu par la maquette en mode vitrine (`index.html?vitrine=<type>`) et animé par un cycle de démo propre à chaque widget, à ± 10 % de variation, sans les glissières du simulateur. Une seule carte active ; Pause, Échap ou « Revenir à la vignette » ; démo arrêtée hors écran ou onglet masqué ; paliers de 2 s en mouvement réduit.
- Mode vitrine isolé : aucune écriture dans le stockage du navigateur, snapshot du simulateur ignoré, aucun sélecteur de fichier. Signal de démo du vu-mètre (sans micro ni lecteur) et clip Pioneer suivant pilotés par la galerie.
- Vignettes produites par `tools/cloud/vignettes-widgets.mjs` (Chromium sans fenêtre et `img2webp`) ; tests `node --test` et PHPUnit ; la CI exécute désormais les tests JavaScript de `tests/js/` (job « Tests JavaScript (Node) »). Aide « Essayer les widgets dans la galerie ». Noyau inchangé (1.38.0).

### Garage Auto Cloud et stockage des uploads par module
- Le Poste de travail liste les archives de packs voiture du serveur et lit `pack.json` pour afficher marque, modèle, aperçu, disponibilité du rendu 3D, logo constructeur et type de bus.
- Le bouton charge l'archive dans la visionneuse 3D existante. L'import ZIP local reste disponible pour les essais ; l'upload serveur est réservé aux administrateurs.
- Le Garage stocke les archives sous `var/uploads/cloud/vehicle-packs/`. `StockageModuleService` fournit la règle générique `var/uploads/<id-module>/` aux autres uploads.
- Les nouveaux fichiers suivent cette règle sur le système de fichiers de l'installation Portal ; les fichiers historiques restent à leur chemin, sans migration.

### CLD-23 — Sélecteur de widgets dans la maquette de référence (Cloud 0.8.0)
- Le sélecteur de widgets du Mode Autoradio reprend LCH-21 : grande fenêtre (96 % de l’écran), catégories filtrantes avec compteurs et dernier filtre mémorisé, tuiles de même largeur sur plusieurs colonnes, vignettes ; la mention répétée « Ajouter un widget » disparaît, « Déjà sur ce bureau » signale un widget présent. Le widget Voiture est rangé dans Identité.
- Dernière reprise Automotive → Portal (ADR 0058), par fusion à trois voies qui conserve les ajouts Portal. Aide, `UI_REFERENCE.md` mis à jour. Noyau inchangé.

### Auto Cloud — Maquette de référence dans Portal (ADR 0058)
- Décision d’Eric du 14/12/2026 : la maquette de référence de l’écran du Launcher est la copie Portal du Mode Autoradio. Les évolutions visuelles se font d’abord dans Auto Cloud ; la synchronisation va de Portal vers Automotive, jamais l’inverse. Les exigences fonctionnelles restent dans Automotive.
- `UI_REFERENCE.md`, README de la maquette, spécification Cloud et `ARCHITECTURE.md` mis à jour. Documentation seule.

### CLD-22 — Widget Voiture : vue de conduite côte à côte (Cloud 0.7.0)
- Dans un widget Voiture au moins 1,6 fois plus large que haut, la voiture qui roule glisse contre le bord gauche pendant sa rotation vers l’arrière et le compteur de vitesse apparaît en fondu à droite ; arrêt, rotation manuelle, figeage ou ouvrant la recentrent. Format plus carré : comportement inchangé.
- Cadrage : la scène du widget a désormais une cellule de grille de taille définie, ce qui corrige l’image qui débordait par le bas (bas de caisse tronqué) ; la voiture est au besoin légèrement dézoomée d’après sa silhouette mesurée, l’antenne étant ignorée.
- Aide, spécification, `UI_REFERENCE.md` mises à jour. Noyau inchangé (1.38.0).

### CLD-21 — Orientation dynamique du widget Voiture (Cloud 0.6.0)
- Le widget Voiture du Launcher et la visionneuse suivent la vitesse synthétique : vue arrière au-delà de 5 km/h, profil après 3 s sous 2 km/h ; en roulant, retour à la vue arrière 5 s après une rotation manuelle.
- Un tap ou un clic fige l’orientation (badge « Figée », bouton Figer/Libérer dans la visionneuse), un nouveau tap la libère ; le double-tap garde le mode déplacement du Launcher. Les ouvrants restent prioritaires et l’angle est retrouvé à leur fermeture.
- `pack.json` accepte `config.rearView` et `config.sideView` (facultatifs) ; à défaut, profil = `homeView` + un sixième de tour et arrière = profil + un quart de tour, ce qui donne le vrai profil et le vrai arrière des packs CarLauncher existants. Transitions image par image, instantanées si le mouvement réduit est demandé. Marche arrière non gérée.
- Aide, spécification, `UI_REFERENCE.md` mises à jour. Noyau inchangé (1.38.0).

### CLD-20 — Synchronisation de la maquette Launcher (Cloud 0.5.0)
- La copie Portal de la maquette Launcher reprend le `main` Automotive après LCH-17 (`473598a`) en gardant le widget Voiture et l’import du pack : heure du serveur, widgets Animation Pioneer et vu-mètre stéréo, lecteur audio local (howler.js 2.2.4, MIT, crédité dans « À propos »).
- Nouvelle route `GET /cloud/api/v1/clock` (`cloud.acceder`) : heure du serveur dans le fuseau du portail, au format de la maquette Automotive.
- Les clips Pioneer `.lkd` ne sont pas distribués (licence non déterminée) : chacun importe les siens depuis la galerie du widget ; ils restent dans IndexedDB du navigateur.
- Aide « Ouvrir Auto Cloud » complétée ; `UI_REFERENCE.md` décrit les écarts de la copie Portal et la méthode de synchronisation.

### CLD-14 — Poste de travail Auto Cloud (Cloud 0.4.1)
- Accueil pleine largeur avec maquette Launcher 16:9, simulateur web local, console des messages et diagramme animé cohérents avec l’esthétique Launcher.
- Corrections d’affichage : défilement des pages Auto Cloud, aperçu Launcher à taille validée aligné à gauche avec simulateur à droite sur écran large, widgets sans dessin de remplacement et menu Outils en barre inférieure.
- Les sliders du simulateur plafonnent par défaut à 220 km/h et 6 000 tr/min, maxima ajustables par pack ; préférences partagées Launcher/Cloud pour unités métriques ou impériales et français/anglais.
- Le simulateur transmet aussi la température extérieure ; l’alerte verglas apparaît en haut à droite à 3 °C ou moins, se ferme au toucher ou après 30 s, avec pictogramme agrandi. Le compte-tours colore ses plages 800/3 000/4 000/5 000 tr/min ; à 5 200 tr/min, le cerclage clignote et l’alerte de risque moteur reste présente jusqu’à baisse du régime. Les packs peuvent définir leurs seuils.
- Arborescence des quatre parcours Auto Cloud dans le menu latéral global Portal, sans seconde colonne de navigation dans les pages Cloud.
- Vue Interface de l’autoradio avec actions web et inventaire visuel des réglages attendus avec leur état d’implémentation.
- Roadmap des jalons/PR, glossaire technique et canal de test Android prévu dans un jalon distinct non bloquant.
- Launcher : nouveau widget Voiture rotatif sans commandes; les commandes des six ouvrants sont dans le simulateur et pilotent aussi la visionneuse. Import ZIP conservé localement dans IndexedDB, sans transfert au serveur.
- Correction de l’échange répété du pack entre le Launcher intégré et le Poste de travail; les états d’ouvrants identiques ne relancent plus le rendu animé. Migration des anciennes dispositions vers Launcher + simulateur en tête. La corbeille « Retirer de l’accueil » s’affiche pendant un glisser.

### VDE-04 — Vestiaire des enfants 1.3.0 : migration de rétention des anciens enfants
- Migration `vestiaire_enfants/0004` (PHP) : contrôle que la reprise dans Famille est terminée (anciennes tables vides, aucun vêtement lié à un ancien enfant), puis supprime `vestiaire_enfants_enfants`, `vestiaire_enfants_enfants_foyers` et `vestiaire_enfants_vetements.enfant_id`. Si la reprise n'est pas terminée (mise à jour directe depuis une version antérieure à la 1.2.0), elle échoue sans rien supprimer et dit d'installer d'abord la 1.2.x (décision d'Eric du 12/12/2026).
- Code de reprise retiré : service, tâche `vestiaire_enfants.reprise_enfants`, commande, route `POST /admin/vestiaire-enfants/reprise` et son écran, double lecture selon le paramètre `vestiaire_enfants.enfants_repris`. Le vestiaire lit les enfants uniquement par `EnfantsInterface` et `enfant_ref`. Les réglages gardent le lien « Gérer les enfants dans Famille ».
- Aide (enfants, réglages, présentation, nouveautés), `DATABASE.md`, `MODULE.md` mis à jour. Noyau inchangé (1.38.0).

### VDE-03 — Vestiaire des enfants 1.2.0 : enfants repris dans le module Famille
- Le Vestiaire dépend désormais de Famille (`famille >=1.1`, noyau 1.38) et lit ses enfants par `EnfantsInterface`. Migration `vestiaire_enfants/0003` de schéma seul (colonne `enfant_ref` sans clé étrangère, ancienne clé étrangère retirée) : elle ne bloque ni la mise à jour ni l'administration.
- Reprise automatique par la tâche planifiée `vestiaire_enfants.reprise_enfants` (aussi : bouton « Relancer la reprise » dans Administration → Vestiaire des enfants, commande `bin/console vestiaire_enfants:reprendre-enfants`) : une transaction par enfant, rapprochement d'un enfant déjà présent (comptes ajoutés, aucun retiré) ou création par `ImportEnfantsInterface`, journal sans prénom ; puis contrôle, bascule et vidage des anciennes tables. Avant la bascule, le vestiaire fonctionne comme avant.
- Après la bascule, chacun ne voit que les vêtements des enfants qu'il voit dans Famille (listes, fiches, prêts, demandes, recherche, API, tuile, « À faire ») ; les gestionnaires voient tout. La fiche d'un enfant dans Famille montre ses vêtements, et un enfant qui en a ne peut pas être supprimé.
- Écrans, corbeille et permission `vestiaire_enfants.enfants` retirés : les anciennes adresses mènent à Famille. Démonstration : enfants de Famille, plus Jade créée par le contrat d'import.
- Correctif : le formulaire « Ajouter un vêtement » ne plante plus hors production quand des catégories existent.
- Suite : la migration de rétention `vestiaire_enfants/0004` (suppression des tables vides) viendra avec la version suivante du module.

### CORE-66 — Contrat d'import des enfants (noyau 1.38.0, Famille 1.1.0)
- Noyau : contrat `ImportEnfantsInterface` (ADR 0057) avec `chercher` (prénom sans casse, accents ni espaces, même date de naissance, un compte commun), `creer` (valeur `EnfantAImporter` : état, corbeille, démonstration, comptes) et `rattacher` (ajout seul) ; implémentation neutre `AucunImportEnfants` qui refuse (`ImportRefuse`, message traduit). Sans permission propre : l'appelant protège sa tâche, sa commande ou son écran.
- Famille 1.1.0 : `ImportEnfantsFamille` remplace l'implémentation neutre ; mêmes règles que la fiche, première couleur libre, comptes inexistants ou anonymisés ignorés, journal `import` et `rattachements` sans prénom. Famille demande désormais le noyau 1.38.
- Préalable au code de VDE-03 (reprise des enfants du Vestiaire). Tâche inscrite le même jour sur décision d'Eric.

### VDE-03 — Spécification : reprise des enfants du Vestiaire dans Famille (validée le 12/12/2026)
- `docs/specifications/reprise-enfants-vestiaire.md` et ADR 0057 (acceptée) : contrat d'import du noyau `ImportEnfantsInterface` (chercher, créer, rattacher) ; Famille devient obligatoire pour le Vestiaire (ADR 0056 amendée) ; migration de schéma sans condition puis reprise automatique par une tâche planifiée (aucun blocage de la mise à jour ni de l'administration) ; rapprochement d'un enfant existant avec fusion des comptes rattachés ; première couleur libre ; permission `vestiaire_enfants.enfants` retirée ; anciennes tables vidées par la reprise après contrôle, structure supprimée par une migration de rétention à la version suivante. Aucun code ni migration dans cette étape.

### JOU-05 — Coffre à jouets 1.3.0 : prêts, rappels, consultation publique minimale (fusionnée en pilotage automatique le 12/12/2026)
- Prêts : depuis la fiche ou pour une sélection (tout ou rien), emprunteur existant ou créé à la volée, pas de réservation, durée proposée réglable (30 jours par défaut) ; retour (l'état au retour devient l'état du jouet) et prolongation ; liste « Prêts » avec onglets En cours, En retard, Rendus ; action rapide « Prêter un jouet ». Un seul prêt en cours par jouet (index unique). Le Lecteur voit qu'un jouet est prêté, jamais à qui.
- Retards dans « À faire » et sur l'accueil de l'espace ; tâche quotidienne `coffre_jouets.rappels` : un courriel par auteur de prêt, au plus une fois par semaine pour un même prêt, par la boîte d'envoi du noyau.
- Consultation publique minimale, fermée par défaut : case « Proposer au public » sur la fiche ; publication `coffre_jouets.coffre` réglée dans la consultation publique du portail ; fiche par liste blanche (photo principale, nom, catégorie, état) ; lien court stable `/cj/j/{code}`.
- Notices PDF reportées jusqu'à CORE-65 (les notices restent en images). Démonstration : un prêt en retard.

### JOU-04 — Coffre à jouets 1.2.0 : tableau de bord et comparateur (fusionnée en pilotage automatique le 12/12/2026)
- Tableau de bord des parents (accueil de l'espace pour qui voit les montants, `/coffre-jouets/tableau-de-bord`) : critères à cocher (coffres, années d'obtention dont « Date inconnue », occasions groupées, mode, statut), mis à jour sans recharger la page et reflétés dans l'adresse ; indicateurs (jouets, dépensé, valeur indicative, économie et remise moyenne) ; podium des proches, global et par enfant, avec l'écart direct en euros et en pourcentage ; duel de deux proches.
- Graphiques SVG dessinés par le portail (aucune bibliothèque ajoutée) : proches × enfants (groupés ou empilés, mesure au choix), dépensé / prix indicatif par proche, enfant ou mode, anneaux par occasion et neuf / occasion, chronologie par année ou par mois ; chacun avec libellés directs, tableau des valeurs et export CSV.
- Règles de calcul dans `Domain/Statistiques` (testées unitairement) ; Lecteur : 403 sur le tableau de bord et ses exports.

### JOU-03 — Coffre à jouets 1.1.0 : filtres, vues enregistrées, export CSV (fusionnée en pilotage automatique le 12/12/2026)
- Liste des jouets : filtres complets et cumulables (ET entre critères, OU entre valeurs) — coffre, proche ou achat direct, neuf / occasion, occasion, catégorie, état, statut, marque, modèle, référence, année de fabrication, année d'obtention, photo, notice, à compléter ; fourchettes de prix d'acquisition, de prix indicatif et de valeur actuelle pour qui voit les montants (ignorées sinon). Filtres dans l'adresse, compteur, réinitialisation.
- Vues enregistrées du noyau sur la liste (`coffre_jouets.jouets`).
- Export CSV de la liste filtrée (UTF-8 avec BOM, séparateur du portail), permission `coffre_jouets.exporter`, montants seulement pour qui les voit.

### JOU-02 — Module Coffre à jouets 1.0.0 (fusionnée en pilotage automatique le 12/12/2026)
- **Nouveau module Blobora: Coffre à jouets 1.0.0** : un coffre par enfant (enfants du module Famille, par le contrat du noyau) et un coffre « Commun ». Saisie rapide sur smartphone (nom, coffre, prix, proches ou achat direct, photos avec l'appareil photo), puis tous les détails (marque, modèle, référence, année, catégorie, état, neuf ou occasion, occasion, date d'obtention au jour, au mois ou à l'année, prix indicatif, valeur actuelle, notice, notes). Prix réparti à parts égales entre proches ou saisi ; écart avec le prix indicatif calculé. Fiches « à compléter » dans « À faire ». Trois galeries (photos, visuels, pages de notice). Liste en grille ou en tableau, recherche pendant la frappe, filtres par coffre, tri, sélection. Transferts (tout ou rien), sorties (donné, vendu, archivé) et leur annulation, corbeille, historique. Réglages des coffres et des quatre listes de valeurs. Tuile, action rapide, recherche globale, démonstration illustrée, aide en ligne (douze articles), qualité de tiers « Proche ».
- Sécurité : montants invisibles d'un Lecteur partout (pages, recherche) ; écritures vérifiées par permission côté serveur ; création d'un proche réservée aux rôles autorisés à créer des tiers ; journal sans nom de proche (`T-12`) ; médias ré-encodés par le service du noyau ; lien de notice en `noopener noreferrer`.
- Documentation : `DATABASE.md` §23, `PRIVACY.md` (Jouets), `modules/coffre_jouets/MODULE.md`.

### FAM-01 — Module Famille 1.0.0 et contrat du noyau des enfants (noyau 1.37.0, validée le 12/12/2026)
- **Nouveau module Blobora: Famille 1.0.0** : la liste commune des enfants. Un parent ajoute ses enfants (prénom, date de naissance, couleur, ordre, photo), y est rattaché d'office et rattache d'autres comptes ; il ne voit que les enfants auxquels il est rattaché. Les gestionnaires voient tout et choisissent le compte de l'enfant (Administration → Famille). Un compte anonymisé pendant que le module était désactivé est détaché ensuite (tâche quotidienne ; le contrat l'ignore dès la lecture). Archivage, corbeille refusée tant qu'un module utilise l'enfant, suppression définitive par la corbeille du portail. Tuile, action rapide, recherche globale, démonstration (deux enfants), aide en ligne (six articles), vocabulaire « parent ».
- **Noyau** : contrat `EnfantsInterface` (valeur `Enfant`, implémentation neutre `AucunReferentielEnfants`) et `LiensEnfantsInterface` déclarée par `ModuleInterface::liensEnfants()` (ADR 0056) ; point d'extension `anonymisationComptes()` appelé dans la transaction d'anonymisation d'un compte ; `JeuDemoPrealableInterface` pour charger la démonstration du fournisseur d'un contrat avant les autres ; traductions `core.dates.age.*`.
- Sécurité : enfant non visible = 404 ; photo servie aux seuls comptes qui le voient (jamais publique) ; journal sans prénom ni date de naissance (`E-12`).
- Documentation : `DATABASE.md` §22, `PRIVACY.md` (Enfants), `docs/DEVELOPPER_UN_MODULE.md`, ADR 0056 (mise en œuvre), `modules/famille/MODULE.md`.

### ID-48 — Idée « Maison & Patrimoine » (documentation)
- Nouvelle fiche `docs/idees/ID-48-maison-patrimoine.md` (cahier des charges d'Eric du 12/12/2026) et entrée dans `IDEES.md` : chantiers de rénovation, budget et énergie, crédit immobilier, sinistres, domotique, visionneuse 3D Sweet Home 3D, coffre-fort documentaire. Six questions ouvertes avant conversion en MAI-01.

### CORE-64 — Référentiel commun des enfants : spécification et ADR 0056 (documentation, validée le 11/12/2026)
- Décisions d'Eric du 11/12/2026 : un nouveau module **Famille** (`famille`, préfixe `FAM`) tient la liste commune des enfants derrière un contrat du noyau en lecture seule (`EnfantsInterface`, implémentation neutre sans enfant, `LiensEnfantsInterface`) ; les parents gèrent leurs enfants, le gestionnaire tous ; 0 à n comptes rattachés ; prénom, date de naissance, couleur, photo et compte de l'enfant.
- `docs/specifications/referentiel-enfants.md`, `modules/famille/` (spécification, `MODULE.md`, `ROADMAP.md` avec FAM-01), ADR 0056.
- Le Coffre à jouets (JOU-02) et la reprise du Vestiaire (VDE-03) dépendent désormais de FAM-01.

### JOU-01 — Spécification du module Coffre à jouets (documentation, validée le 11/12/2026)
- `modules/coffre_jouets/SPECIFICATION.md` : coffres par enfant ou « Commun », jouets en deux champs obligatoires avec fiche « à compléter », proches (tiers « Proche ») et répartition du prix entre eux, photos, visuels et notices, transferts, sorties, corbeille, prêts avec rappels, filtres ET / OU, tableau de bord et comparateur des proches par enfant (règles de calcul), consultation publique minimale, export CSV, droits (montants réservés aux parents et plus), sécurité, données personnelles, critères d'acceptation de JOU-02 à JOU-05.
- Nouvelle tâche noyau **CORE-65** (documents PDF dans le service de fichiers), pour les notices.

### JOU-01 — Ouverture de la spécification du module Coffre à jouets (documentation)
- Idées ID-47 (cahier des charges « Coffre à jouet ») et ID-08 (Jouets) converties en module **Coffre à jouets** (`coffre_jouets`, préfixe `JOU`) : `modules/coffre_jouets/MODULE.md` (provisoire) et `ROADMAP.md` (JOU-01 à JOU-05) ; JOU-01 entre au sprint.
- Arbitrages d'Eric du 11/12/2026 consignés dans la fiche ID-47 (§9) : référentiel commun des enfants au noyau, coffre par enfant ou « Commun », proches en tiers de qualité « Proche », montants réservés aux parents et plus, prêts avec rappels, fiche « à compléter », liste publique minimale ouvrable, export CSV.
- Nouvelles tâches à placer : **CORE-64** (référentiel commun des enfants, préalable à JOU-02) et **VDE-03** (reprise des enfants du Vestiaire dans ce référentiel).

### CTL-01 — Clôture du module Gestion du catalogue 1.0.0 (documentation)
- Tâche close sur décision d'Eric : le module (PR #79, portail 1.27.0) est branché sur un compte SFTP dédié du serveur du catalogue, connexion vérifiée ; la première publication réelle par le module reste à faire.
- Aide « Clés et accès » : préparer sur le serveur un compte réservé au dépôt du catalogue (SFTP seul, enfermé dans le dossier du catalogue), plutôt que `root`.

### GIT-01C — Consultation des dépôts Git dans le portail (noyau 1.36.0, Gestion Git 0.3.0)
- Nouvel espace **Gestion Git**, réservé aux administrateurs et aux environnements hors production : page **Dépôts** (dépôts déclarés et leur disponibilité), page d'un dépôt avec les onglets **État**, **Branches**, **Historique** et **Modifications**, et page **Diagnostic** (validité de la configuration serveur, code de chaque dépôt indisponible). Tout est en lecture seule.
- Le service `AccesGit` revérifie `git.consulter` ou `git.diagnostiquer` avant tout lancement de Git, même appelé hors d'une route : un refus ne lance aucun processus.
- Verrou applicatif par dépôt (`var/git/verrous/`, hors du dépôt et de la racine Web) : les lectures se croisent sans s'attendre ; une opération exclusive (GIT-02) les fait attendre, puis renoncer après 3 secondes (`OPERATION_TIMEOUT`, raison `repository_locked`).
- Journal : chaque consultation, chaque diagnostic et chaque refus (type `git.depot`), avec l'acteur, l'identifiant de requête, l'opération, le dépôt, l'environnement, le résultat, le code d'erreur et la durée ; jamais de chemin, de commande, de sortie ni de contenu du dépôt.
- Une configuration absente ou invalide n'empêche plus l'affichage : les pages le signalent et le diagnostic en donne la raison, sans chemin.
- Aide : « Consulter un dépôt Git », « Diagnostiquer la configuration Git » ; présentation du module mise à jour.
- Version : noyau 1.36.0, Gestion Git 0.3.0.

### CORE-63 — Nouvelle clé de signature du catalogue (noyau 1.35.0)
- La phrase secrète de la clé du catalogue (empreinte 3791 2DB0 CF9B 8EBD 10D0 8707 5337 E79E) est perdue : une nouvelle paire Ed25519 la remplace. `noyau.json` livre la nouvelle clé publique, empreinte **FC75 E868 47DB 17B9 2187 20CE 1EB5 E3A3**.
- **À faire sur chaque portail installé en 1.34.1 ou avant** : il refuse désormais le catalogue officiel (signature inconnue). Une mise à jour par remplacement des fichiers (archive 1.35.0, ou `git pull` puis `./deploy.sh`) lui apporte la nouvelle clé ; les mises à jour automatiques reprennent ensuite.
- L'ancienne clé privée est retirée du serveur maître et n'est plus utilisée. La clé de revue des modules (`cle_revue`) ne change pas.
- Aide « Catalogue des versions » : nouvelle empreinte et consigne de mise à jour.
- Version : noyau 1.35.0.

- **CLD-04 en cours** : API Portal du simulateur synthétique multi-appareils selon J2-02 ; aucune donnée véhicule réelle. PR et CI à suivre.
- **CLD-03 livré** (Portal PR #144, commit `a845c0f`) : UI commune intégrée au Mode Autoradio ; CI PHP et revue visuelle locale Safari réussies le 11/12/2026.


### Correctif — Construction des archives avec un dossier de module sans manifeste (noyau 1.34.1)
- `bin/construire-archive` écarte, avec un avertissement, un dossier de `src/Modules/` qui n'a pas de `module.json` : il n'a pas d'archive et ne reste pas dans celle du noyau. Le dossier `src/Modules/Securite/` (persistance SEC-02.2, manifeste prévu avec SEC-02.3) faisait échouer la publication de `v1.33.0` et `v1.34.0` (« Securite/module.json sans id ni version »).
- Le chargeur de modules, `bin/console modules:verifier`, le générateur du catalogue et `bin/essai-mise-a-jour` ne partent que de `Module.php` ou de `module.json` : ils ignoraient déjà ce dossier.
- Version : noyau 1.34.1.

### GIT-01B — Exécuteur Git et opérations de lecture (noyau 1.34.0, Gestion Git 0.2.0)
- Le module **Gestion Git** sait désormais consulter, côté serveur, les dépôts déclarés : `repository.list`, `repository.inspect`, `branch.list`, `history.list` et `diff.summary` du contrat Blobora Git Core v1 (service `ConsultationGit`). Aucune page n'est encore proposée : l'interface, les permissions vérifiées à chaque action, le journal et les verrous arrivent avec GIT-01C.
- Exécution sans shell : `proc_open` avec un tableau d'arguments issus d'une table blanche par opération ; entrée standard fermée ; sorties lues sans blocage et plafonnées ; délai strict, surveillé jusqu'à la fin du processus même s'il a fermé ses sorties ; processus tué au-delà (`OPERATION_TIMEOUT`, `OUTPUT_LIMIT_EXCEEDED`).
- Environnement reconstruit de zéro (aucune variable du portail transmise) ; configuration système et globale de Git ignorées ; pager, hooks, fsmonitor, verrous facultatifs, maintenance automatique et protocoles réseau désactivés ; `--no-ext-diff`, `--no-textconv`, `--no-show-signature`. Les filtres de contenu (`filter.<nom>.clean`, `smudge`, `process`) du dépôt, y compris dans un fichier inclus, sont vidés avant chaque lecture ; un nom de filtre impossible à neutraliser fait refuser la lecture. Des tests vérifient qu'un `core.fsmonitor`, un `core.pager`, un `diff.external`, un filtre ou un hook piégés dans le dépôt ne lancent rien.
- Requêtes et réponses conformes à l'enveloppe v1 ; codes d'erreur stables ; aucun chemin absolu, commande, sortie brute ni contenu de diff dans les réponses. Les noms de branches et de fichiers, auteurs et messages sont traités comme des données non fiables (UTF-8 vérifié, caractères de contrôle retirés, longueur bornée) ; l'adresse électronique des auteurs n'est pas reprise.
- Configuration : option par dépôt `accept_foreign_owner` (booléen, faux par défaut) quand le compte PHP n'est pas propriétaire du dépôt ; sinon Git refuse le dépôt (« dubious ownership »). Git 2.32 ou plus récent requis.
- Version : noyau 1.34.0, Gestion Git 0.2.0.

### CLD-03 — UI commune dans le Mode Autoradio (Cloud 0.2.0)
- Réutilise les styles et la structure sémantique livrés par Launcher LCH-03 dans le Mode Autoradio de Portal.
- Affiche clairement l'état non connecté du véhicule et garde vitesse, carburant et ouvrants indisponibles sans source autorisée.
- Conserve le dialogue plein écran avec ouverture utilisateur, retour clavier/tactile et repli utilisable si l'API plein écran n'est pas disponible.

### CORE-62 — Qualités des tiers fournies par les modules (noyau 1.33.0, Stock 1.12.0, Adhérents 1.7.0, ADR 0055)
- Le noyau ne propose plus que des qualités neutres : **Partenaire** et **Fournisseur**. Chaque module actif ajoute les siennes : Stock apporte *Emprunteur*, *Acquéreur* et *Donateur* ; Adhérents apporte *Adhérent* et *Bénévole*.
- Nouveau champ facultatif `qualites_tiers` du manifeste (`{ code: { libelle } }`) ; un module qui l'emploie exige le noyau ≥ 1.33. Le noyau crée les qualités déclarées qui manquent, à l'activation du module et avant chaque saisie, sans jamais modifier un libellé renommé ni une valeur désactivée ou fusionnée.
- Une qualité dont le module est désactivé n'est plus proposée pour un nouveau tiers, mais reste sur les fiches qui la portent, dans l'export des données et dans le calcul de la durée de conservation. La démonstration n'attribue que les qualités proposées.
- **Listes** : pastille « Module » ; une qualité apportée par un module se renomme, se désactive et se fusionne, mais ne se supprime pas.
- Migration `core/0025` : colonne `listes_valeurs.fournie_par_module` ; adhérent, bénévole, donateur, emprunteur et acquéreur, créés jusqu'ici par le noyau, sont marqués comme apportés par les modules. Rien n'est supprimé.
- Aide : Tiers (nouvelle section « Les qualités »), Listes et champs, Paramètres ; présentations du Stock et des Adhérents.

### Documentation — Tiers dans le noyau neutre
- SPECIFICATION.md §2, §8 et §21 : le tiers est défini sans vocabulaire associatif ; ses références (prêts, objets confiés…) sont présentées comme déclarées par les modules actifs (`LiensTiersInterface`) ; les droits parlent du contributeur ; la finalité RGPD et les engagements qui retardent l'anonymisation dépendent des modules actifs. Aucun changement de code.

### CORE-44 — Invitations des nouveaux comptes (noyau 1.30.0, ADR 0044)
- **Nouvel utilisateur** : choix du premier mot de passe, **Envoyer une invitation par courriel** (par défaut quand les courriels sont actifs et l'adresse du portail connue) ou **Mot de passe provisoire** (seul choix sinon, ou sans adresse). L'administrateur ne connaît jamais le mot de passe d'un compte invité.
- Courriel « Votre compte sur … » : identifiant et lien valable **7 jours**, à usage unique, effacé de la boîte d'envoi après l'envoi. La page du lien est celle de « Mot de passe oublié », titrée « Choisir votre mot de passe » ; ensuite, connexion directe, sans alerte.
- Le compte invité ne peut pas se connecter avant d'avoir choisi son mot de passe (empreinte d'un mot de passe aléatoire que personne ne connaît).
- **Comptes** : « Invitation envoyée le … » ou « Invitation expirée », dans la liste et sur la fiche ; **Renvoyer l'invitation** (l'ancien lien ne fonctionne plus). Un mot de passe provisoire, une désactivation ou une anonymisation annulent l'invitation.
- **Renvoyer l'invitation** vérifie et remplace l'invitation en attente dans une seule transaction, l'invitation verrouillée : si la personne accepte au même moment, le renvoi est refusé, jamais un second lien pour un compte déjà accepté.
- Adresse e-mail d'un compte : 190 caractères au plus, la limite de l'envoi des courriels (une adresse plus longue faisait échouer la création par invitation) ; une adresse plus longue déjà enregistrée ne reçoit ni lien ni alerte, sans erreur.
- Journal : `invitation_envoyee` (l'administrateur), `invitation_acceptee` (le compte). La purge des liens garde une invitation en attente (sans son adresse IP).
- Aide : Gérer les comptes, Courriels. Version : noyau 1.30.0.

### CLD-02 — Première maquette Blobora Auto Cloud (noyau 1.31.0, Cloud 0.1.0)
- Nouveau module officiel **Auto Cloud** (`cloud`) intégré à la navigation de Portal, avec accès par `cloud.acceder` contrôlé côté serveur et accordé à Contributeur et aux rôles supérieurs.
- Page privée **Hello World**, bouton **Mode Autoradio** plein écran et retour au portail ; repli dans une boîte de dialogue si le navigateur refuse l'API plein écran.
- Icône autoradio, traductions françaises, aide contextuelle et spécification de périmètre livrées avec le module.
- Aucun compte Cloud distinct, rôle véhicule, donnée véhicule, stockage ou API n'est ajouté.

### CORE-43 — Mot de passe oublié (noyau 1.29.0, ADR 0044)
- **Mot de passe oublié ?** sur la page de connexion, quand les courriels sont actifs, l'adresse du portail (`app.url`) connue et, en production, le portail en HTTPS ; sinon la page répond 404 et la page de connexion renvoie vers un administrateur. **Maintenance › Informations** dit si la fonction est proposée et pourquoi.
- Identifiant ou adresse saisi : même réponse que le compte existe ou non ; un courriel part seulement pour un compte actif, non anonymisé, hors démo, avec une adresse. Lien valable **1 heure**, à usage unique, un seul actif par compte ; 3 liens par compte et 10 demandes par adresse IP et par heure, sans jamais bloquer la connexion.
- Nouveau mot de passe : anciennes sessions fermées, accès aux applications connectées coupé, connexion directe, journal (`lien_mot_de_passe_envoye`, `mot_de_passe_reinitialise`) sans le jeton. Lien expiré, utilisé, annulé ou inconnu : même message (410).
- **Alerte** par courriel à chaque changement de mot de passe (par lien, par la personne, mot de passe provisoire), sans lien ni mot de passe.
- Le lien est effacé de `courriels_sortants` dès l'envoi (ou la retenue, l'abandon) ; pages en `no-store` et `no-referrer` ; chemin masqué dans les logs du portail et ligne d'accès sans chemin dans les VirtualHost Apache fournis (aussi pour `/cron/…`). Désactivation, anonymisation et mot de passe provisoire annulent les liens.
- Comptes : repère « Sans adresse de courriel ». Tâche quotidienne `core.jetons.purger` (liens de plus de 30 jours).
- Migration `core/0024_jetons_reinitialisation` (table `jetons_reinitialisation`, `tentatives_connexion.nature`).
- Aide : Mot de passe oublié (nouvel article), Changer son mot de passe, Utilisateurs, Courriels. Version : noyau 1.29.0.

### WIK-03 — Connexion unique à BookStack (Wiki 1.1.0)
- Les membres se connectent à BookStack avec leur compte du portail. **Administration › Wiki › Créer la connexion unique** propose l'application connectée « BookStack » (profil `wiki.bookstack`, CORE-53) : le noyau récapitule, l'administrateur valide, puis le bloc à recopier dans le `.env` de BookStack s'affiche une seule fois (OpenID Connect, connexion automatique dans le cadre, groupes, `ALLOWED_IFRAME_HOSTS`).
- Les groupes du portail (rôles et groupes libres, avec le préfixe) arrivent dans BookStack en liste de noms : ils donnent les rôles BookStack du même nom.
- Réglages : état de l'application (active, suspendue), lien pour la gérer, rappel des prérequis (BookStack 24.02+, adresse courriel de chaque membre, pas de déconnexion à distance).
- Aide : Régler le wiki, Ouvrir le wiki, Présentation. Version : Wiki 1.1.0 (noyau ≥ 1.28).

### CORE-53 — Profils d'application connectée fournis par les modules (noyau 1.28.0, ADR 0049)
- Un module peut déclarer le **profil** d'une application qu'il relie par la connexion unique (`ModuleInterface::profilsApplications()`, valeur `ProfilApplication`) : description, chemin de retour, portées, **forme des groupes** (`objets`, format Nextcloud, ou `noms`, liste des noms affichés), déconnexion back-channel gérée ou non, bloc de configuration à recopier. Le fournisseur d'identité reste dans le noyau, qui seul fabrique les jetons.
- **Application proposée par un module** : `/admin/applications/proposee` récapitule ce qui sera créé ; rien n'est créé avant la validation de l'administrateur ; le secret et la configuration remplie s'affichent une seule fois (aussi à chaque renouvellement du secret). Mention « Créée par le module … » ; module désactivé : connexion maintenue avec le profil par défaut, « Profil indisponible » dans la liste.
- Migration `core/0023_profils_applications` (`applications_connectees.profil`, `module_origine`).
- Aide « Groupes et applications connectées », `docs/DEVELOPPER_UN_MODULE.md` §4, `API.md §2`, `SPECIFICATION.md §17.1`, `DATABASE.md`.
- Version : noyau 1.28.0.

### Phase 65 — Module Gestion du catalogue 1.0.0 (portail 1.27.0)
- **Nouveau module officiel non distribué `catalogue_blobora`** (« Gestion du catalogue », ADR 0047), disponible partout sauf en production, absent des archives et du catalogue : outil du mainteneur, dans une installation par Git.
- **Tableau de bord** : catalogue en ligne aux deux adresses (signature, séquence, expiration en vert, orange à J-10, rouge à J-3), alerte si les deux copies diffèrent, versions publiées, dernières opérations ; **Actualiser**.
- **Publier une version** : fichiers de la version GitHub récupérés et contrôlés (catalogue, archives, compatibilité des modules), puis, après confirmation avec mot de passe, archives et catalogue signés, déposés sur GitHub (archives d'abord) et sur le serveur du catalogue (signature d'abord), puis les deux adresses relues.
- **Renouveler** : depuis le catalogue en ligne, relu et vérifié ; à la main, ou par la tâche quotidienne `catalogue_blobora.renouvellement` dès J-10 si tout est mémorisé ; « À faire » de l'accueil sinon, ou en cas d'échec (urgent à J-3).
- **Reprise** : une opération interrompue reprend à l'étape où elle s'est arrêtée, en redonnant les secrets non mémorisés ; **Abandonner**. Une seule opération à la fois.
- **Paramètres** : serveur SFTP, clé publique de l'hôte (empreinte affichée), dépôt GitHub ; clés de signature importées (refusées si ce n'est pas la clé de `noyau.json`), clé SSH, phrases et jeton **saisis par défaut, mémorisés seulement sur demande**, jamais en base ; message d'information sur le tableau de bord tant que le choix n'est pas fait ; **Oublier**, **Télécharger le fichier chiffré**. Chaque changement est journalisé, sans le secret.
- **Clé SSH dédiée générée par le portail** : paire Ed25519 au format OpenSSH (libsodium, sans `ssh-keygen`), sans phrase et gardée ; ligne `restrict …` à coller dans `authorized_keys` ; clé privée téléchargeable **une seule fois**, avec le conseil de la ranger dans KeePass ; **Tester la connexion** (liste le dossier du catalogue sans rien écrire). Conseil KeePass aussi pour les clés de signature.
- Garde `publication_catalogue` : effet non réel (surcharge) → fichiers signés à télécharger, avec les commandes `gh` et `scp`.
- **À propos › Logiciels libres utilisés** : les bibliothèques PHP installées par Composer (lues dans `vendor/composer/installed.json`, sans les outils de développement), et les autres composants déclarés dans le nouveau champ `composants` de `noyau.json` (jsQR, libsodium) et des manifestes des modules actifs (OpenSSH pour la Gestion du catalogue), avec licence, lien et usage. Règle ajoutée à `CLAUDE.md`.
- **Noyau 1.27.0** : `ClientHttpInterface::envoyer()` (requête HTTPS quelconque, corps lu dans un fichier) pour les dépôts sur GitHub ; image Docker de développement avec `openssh-client`.
- Migration `catalogue_blobora/0001_operations`. Aide du module : présentation, suivre et renouveler, publier une version, clés et accès.

### WIK-02 — Module Wiki 1.0.0 (noyau 1.27.0)
- Nouveau module officiel **Wiki** (`wiki`) : relie le portail à un wiki **BookStack** installé à part.
- Page **Wiki** (`/wiki`, à partir de Contributeur) : BookStack affiché dans le portail, comme Talk, avec lien de secours « Ouvrir le wiki dans un nouvel onglet » ; ou ouverture à la place de la page, au choix de l'administrateur. Seule l'origine de BookStack est admise dans le cadre (CSP `frame-src`). Tuile sur l'accueil et action rapide.
- **Administration › Wiki** : adresse de BookStack, jeton d'API (secret chiffré, jamais réaffiché ni journalisé ; laissé vide = conservé ; « Retirer le jeton »), mode d'affichage, **Essayer la connexion** (lecture de la liste des livres, messages pour jeton refusé, permission manquante, adresse injoignable ou qui n'est pas BookStack), ligne `ALLOWED_IFRAME_HOSTS` à recopier dans le `.env` de BookStack. Appels réels dans tous les environnements.
- Noyau 1.27.0 : `wiki` rejoint les identifiants réservés ; classe CSS neutre `cadre-integre` pour une application affichée dans le portail ; la trace des requêtes de test masque aussi l'en-tête `Token`.
- Aide : Ouvrir le wiki, Régler le wiki, Présentation du module. `DATABASE.md` (paramètres du module), `modules/wiki/MODULE.md`.
- Version : noyau 1.27.0, Wiki 1.0.0.

### ID-34-01 — Classification et découverte des applications (spécification en cours)
- L'idée ID-34 est basculée en développement après son archivage intégral dans `IDEES.md` (PR #96, fusionnée).
- Création du dossier de pilotage `modules/id-34/`, de la spécification d'architecture et de l'ADR 0052 proposée.
- La spécification articule le futur contrat de métadonnées avec le manifeste existant, le catalogue signé et Blobora Workspace ; aucune implémentation n'est incluse.

### WIK-01 — Module Wiki (BookStack) : bascule et spécification (documentation)
- Les idées ID-20 à ID-23 (jalon d'idées 7, connecteur BookStack) deviennent le module **Wiki** (`wiki`, préfixe `WIK`) : `modules/wiki/MODULE.md`, `ROADMAP.md` (WIK-01 à WIK-04) et brouillon de `SPECIFICATION.md` (réglages, connexion unique par le fournisseur d'identité du portail, interactions avec `remplissage-auto/`, questions ouvertes).
- `modules/wiki/remplissage-auto/` exclu des archives de distribution (`.gitattributes`) : licence non décidée, documents tiers non redistribuables.
- Décisions : le module crée lui-même l'application connectée BookStack en indiquant ce qu'il fait ; `remplissage-auto/` ignoré pour l'instant (WIK-04 à placer).
- **ADR 0049 — Profils d'application connectée fournis par les modules** : le fournisseur d'identité OpenID Connect reste dans le noyau ; un module décrit l'application qu'il relie (description, adresses, portées, format des groupes `objets` ou `noms`, déconnexion back-channel, configuration à recopier) et peut en proposer la création, validée par l'administrateur sur un écran du noyau. Nouvelle tâche du noyau **CORE-53** ; règle la transmission des groupes à BookStack.
- Décisions complémentaires : appels à BookStack réels hors production ; pas d'outils d'administration en plus des réglages pour l'instant ; BookStack affiché dans un cadre du portail, comme Talk (`ALLOWED_IFRAME_HOSTS`, même domaine requis pour les cookies). Spécification validée, WIK-01 ☑, WIK-02 et WIK-03 précisées.
- `ROADMAP.md` (composant Wiki 1/4, noyau 42/53), `CURRENT_SPRINT.md` (WIK-01), `IDEES.md` (4/33 idées basculées).

### Réorganisation de la feuille de route (documentation, ADR 0048)
- `ROADMAP.md` devient une **roadmap maître** courte : tableau des composants avec leur progression, jalons ouverts, une ligne par jalon livré. Les anciens jalons 9 et 10 sont permutés pour suivre l'ordre des versions.
- Roadmap par composant : `noyau/ROADMAP.md` et `modules/<id>/ROADMAP.md` (Stock, Adhérents, Caisse, Messagerie, Aide, Vestiaire des enfants, Gestion du catalogue, Dons), tâches identifiées `CORE-xx`, `STK-xx`, `ADH-xx`, `CAI-xx`, `MSG-xx`, `AID-xx`, `VDE-xx`, `CTL-xx`, `DON-xx` ; états ☑ ◐ ☐ —, plus ⊘ (abandonnée) et `[!]` (bloquée) ; ligne de progression.
- `MODULE.md` dans chaque dossier `modules/<id>/` : ce que le module expose au noyau et ce qu'il en consomme.
- `CURRENT_SPRINT.md` (CORE-43, CORE-44, CTL-01, avec fichiers prévus et critères) et `IDEES.md` (19 idées `ID-xx` en 6 jalons d'idées, dont l'ancien jalon 15).
- Ancienne roadmap archivée dans `docs/historique/ROADMAP-jusqu-a-1.26.md` ; `docs/historique/CORRESPONDANCE_PHASES.md` (phases 0 à 66 → identifiants).
- États corrigés : phases 39, 58, 59 et 64 (CORE-20, 39, 40, 46) validées.
- `CLAUDE.md` : tâches au lieu de phases, lecture minimale, branches `<préfixe>-<nn>-…`, règle entre modules en trois cas, mise à jour des états dans la PR du code ; nouvelle tâche ADH-05 (Adhérents n'utilise plus le dépôt de la Caisse).
- `ACCEPTANCE_TESTS.md` (titres avec identifiant), `docs/DEVELOPPER_UN_MODULE.md` §4 bis et §4 ter, `README.md`, `SPECIFICATION.md`, spécifications ouvertes, CI (noms de branches).

### Phase 64 — Modules réservés à certains environnements, revue Blobora, versions retirées (version 1.26.0)
- **Modules réservés à certains environnements** (ADR 0045) : champ facultatif `environnements` du manifeste. Hors de ces environnements, le module est **Indisponible** (raison sur sa carte) et rien de lui n'est chargé : ni routes, ni services, ni menus, ni tâches, ni commandes. Activation refusée ; installation depuis **Ajouter un module** ou une opération refusée avant toute écriture (une mise à jour d'un module déjà présent reste possible). Un module resté actif dans la base (base de recette restaurée sur la production) le reste, n'est pas chargé et est signalé dans **Maintenance › Environnement** ; enregistrer les modules ne le retire pas de la liste. Un module qui dépend d'un module réservé l'est aussi. Ligne **Environnements** dans le panneau Détails. Aucun module existant n'est restreint.
- **Champ `distribue`** (modules officiels seulement) : `false` = ni archive (`bin/construire-archive`), ni entrée au catalogue (`bin/catalogue generer`), publication refusée (`bin/catalogue publier`). Refusé pour un module d'un autre auteur.
- **Effet `publication_catalogue`** (ADR 0047) : bloqué en production, réel ailleurs, sans relâcher les autres protections ; le bandeau rappelle « Publication du catalogue : réelle » quand un module actif le déclare. Surchargeable comme les autres effets.
- **Revue Blobora des modules d'autres auteurs** (ADR 0046) : clé de revue distincte de la clé du projet, livrée dans `noyau.json` (`cle_revue`, empreinte `B9C6 C29F B140 8338 A452 5633 9E4E FB57`). La signature de revue s'ajoute dans le champ `revues` de `signature.json` (format 1 inchangé : les portails déjà installés vérifient l'archive comme avant) et porte sur les fichiers et la clé de l'auteur. Nouveau niveau **Vérifié par Blobora** (carte, Détails, acceptation, téléversement) : installation sans approuver la clé de l'auteur, acceptation toujours exigée ; la clé de l'auteur ainsi reconnue sert à lire son catalogue pour ce module ; une nouvelle version non revue n'est installée que si la clé de l'auteur est approuvée. Option `'modules' => ['revue_blobora' => false]`. Commande `php bin/catalogue contresigner-module DOSSIER --fichier CLE` (refuse la clé du projet).
- **Versions retirées** : champ `versions_retirees` de chaque composant du catalogue (format 1 inchangé). Une version retirée n'est jamais proposée ni installée ; installée, elle est signalée sur la carte, dans **Maintenance** et par un « À faire » de l'administrateur.
- `catalogue_blobora` rejoint les identifiants réservés.
- `docker-compose.yml` : service facultatif `planificateur` (`docker compose --profile planificateur up -d`), qui lance les tâches toutes les heures.
- Migration `core/0022_versions_retirees` (`catalogue_versions.retirees`).
- Aide : Modules, Modules d'autres auteurs, Ajouter un module, Environnement du portail, Catalogue des versions ; guide `DEVELOPPER_UN_MODULE.md`, `INSTALLATION.md §8`, `SECURITY.md`, `DATABASE.md`, `environnements.md` (effet ajouté).
- Version : noyau 1.26.0 ; aucun module ne change de version.

### Jalon 15 — Un véritable intranet familial (documentation)
- `ROADMAP.md` : jalon 15, liste d'idées pour un portail de famille (Chat enfant, Jouets, corvées et monnaie familiale, Mission Départ, menus et courses, coffre-fort, argent de poche, idées ludiques, profils), sans spécification ni phase attribuée.

### Phase 63 — Spécification de la Gestion du catalogue (documentation)
- `docs/specifications/catalogue-blobora.md` : modules réservés à certains environnements (champ `environnements` du manifeste, module Indisponible ailleurs) ; module officiel non distribué **Gestion du catalogue** (`catalogue_blobora`), indisponible en production : publication automatique sur GitHub et `blobora.geekmag.fr`, renouvellement automatique dès J-10 si les clés et accès sont mémorisés (option), « À faire » sinon ; contresignature des modules d'autres auteurs par une clé de revue (« Vérifié par Blobora »), la clé du projet ne signant jamais une archive d'un autre auteur ; effet `PUBLICATION_CATALOGUE` ; versions retirées du catalogue.
- ADR 0045 (modules réservés à certains environnements), 0046 (contresignature par une clé de revue), 0047 (publication du catalogue depuis un portail hors production).
- `ROADMAP.md` : jalon 14, phases 63 à 66 ; `SPECIFICATION.md §22.7`, `DATABASE.md §21`, `ARCHITECTURE.md §1`.

### Phase 59 — Environnement du portail, côté modules (version 1.25.0)
- **Manifeste** : champ facultatif `effets` (`courriel`, `service_externe`, `document_officiel`, `indexation_publique`), validé par le lecteur de manifestes et `modules:verifier`. Le panneau **Détails** (section Confidentialité) indique ce que deviennent ces effets dans l'environnement courant.
- **Gabarits** : fonction `effet_autorise('…')` et classes `specimen`, `carte--specimen` du thème, pour marquer un document officiel hors production.
- **Caisse 1.8.0** : hors production, pièces et bordereaux de remise marqués « SPÉCIMEN » (mention et filigrane), exports CSV nommés `SPECIMEN-caisse-…` ; la passerelle Paheko n'écrit jamais dans Paheko (y compris par un appel direct), la pièce reste « à envoyer », le rattrapage quotidien ne réémet rien ; message dans les réglages de la Caisse. `effets` : `service_externe`, `document_officiel`.
- **Messagerie 1.8.0** : `effets` : `service_externe`.
- **Stock 1.11.0** : les objets de test (`stock:fixtures-objets`) ne sont refusés que sur le portail réel (environnement `production`), plus selon le mode d'exécution : une recette peut en recevoir.
- Guide `docs/DEVELOPPER_UN_MODULE.md` : section « Environnements » et champ `effets`.
- Version : noyau 1.25.0 ; Caisse 1.8.0, Messagerie 1.8.0 et Stock 1.11.0, qui demandent le noyau 1.25 (1.24 pour le Stock).

### Phase 58 — Environnement du portail, côté noyau (version 1.24.0)
- **Environnement du portail** déclaré dans `var/config.php` (clé `environnement`, ou `PORTAIL_ENVIRONNEMENT`) : `production`, `preproduction`, `recette`, `qualification`, `developpement` (ADR 0043). Un nom inconnu empêche le démarrage, avec la raison dans le journal technique.
- **Garde des effets** (`GardeEnvironnement`) : courriels, envois vers d'autres applications, documents officiels, indexation ; modes réel, simulé ou bloqué ; 4 politiques par défaut, surcharges par installation (`environnement.effets`). Les modules demandent un type d'effet, jamais le nom de l'environnement.
- **Courriels** hors production : redirigés vers l'adresse de contrôle (`environnement.courriel_controle`), objet préfixé (« [Recette] … »), destinataire d'origine en tête ; sans adresse, **retenus**. **Événements** vers Talk et Paheko : **retenus**, y compris ceux d'une base restaurée de la production. Nouvel état `retenu` des deux boîtes d'envoi (migration `core/0021`).
- **Repère visuel** hors production : bandeau non masquable (orange en pré-production, bleu en recette et qualification, violet en développement), titre de l'onglet et nom de l'application installée préfixés ; rien en production. `X-Robots-Tag: noindex` et `/robots.txt` qui refuse tout hors production.
- **Déclaration** : choix sans valeur présélectionnée dans l'assistant d'installation et `bin/console install --environnement` ; pour un portail installé avant, étape « Environnement de ce portail » de l'écran **Mettre à jour le portail**, avec un message d'information, qui réécrit `var/config.php` en gardant tout le reste (copie `var/config.php.avant-environnement`, relecture) ; repli avec la ligne à copier si le fichier n'est pas modifiable ; nouvelle commande `bin/console environnement:declarer` ; rappel dans `deploy.sh`.
- **Écrans** : section **Environnement** de la page Maintenance (politique effet par effet, surcharges, envois retenus et **Abandonner les envois retenus**, avertissements « non déclaré » et « traces d'erreur en production ») ; ligne en lecture seule dans Paramètres généraux et À propos (administrateurs) ; « À faire » de l'administrateur tant que l'environnement n'est pas déclaré.
- Journal : `environnement_declare`, `environnement_change` (constaté après la réponse), `envois_retenus_abandonnes`.
- Le mode d'exécution technique (`app.env` : prod, dev, test) reste distinct et inchangé ; clé absente : `developpement` en mode `dev`, comportement de production en mode `test`.
- Aide **Environnement du portail** (nouvelle). `docker-compose.yml` : `PORTAIL_ENVIRONNEMENT=developpement`.
- `deploy.sh` lancé en root : toute l'arborescence est rendue au compte du serveur web à la fin (`UTILISATEUR_WEB`, `GROUPE_WEB` en tête du script) ; git autorisé pour root sur ce seul dossier. `environnement:declarer` réécrit `var/config.php` sur place (propriétaire et groupe conservés).
- Version : noyau 1.24.0 ; Messagerie 1.7.1 (libellé « Retenue » des messages non publiés hors production).

### Phase 60 — Spécification du mot de passe oublié et des invitations (documentation)
- `docs/specifications/mot-de-passe-oublie.md` : lien « Mot de passe oublié » par courriel (identifiant ou adresse, 1 heure, usage unique, connexion directe, administrateurs compris), alerte sans lien à chaque changement de mot de passe, invitation des nouveaux comptes (7 jours) ; le mot de passe provisoire reste disponible.
- ADR 0044 (liens à usage unique envoyés par courriel).
- `ROADMAP.md` : jalon 13, phases 60 à 62 ; `SPECIFICATION.md §17`, `SECURITY.md §1`, `DATABASE.md` (`jetons_reinitialisation`, `tentatives_connexion.nature`), `ARCHITECTURE.md §1`.

### Phase 53 — Modules d'autres auteurs et téléversement (version 1.23.0)
- **Mise à jour d'un module d'un autre auteur** depuis le catalogue signé de son auteur (bouton **Mettre à jour** sur sa carte, une fois le module accepté et la clé approuvée dans Auteurs de confiance) : catalogue relu et vérifié avec la clé approuvée au lancement ; archive `extensions/<id>/` signée par **la même clé** ; case « Je comprends… » pour la nouvelle version, qui est acceptée pendant l'opération (le module reste chargé et actif). Toujours seul, et seulement si la nouvelle version accepte le portail installé ; « Tout mettre à jour » reste réservé au portail et aux modules officiels.
- **Ajouter un module** (Paramètres → Modules, onglets Mises à jour et Disponibles) : téléversement d'une archive `.zip` de 20 Mo au plus, extraite et vérifiée sans rien exécuter, puis écran de confirmation (module, version, signataire, empreinte de la clé, contrôles). Forme officielle (`<Nom>/Module.php`) signée par la **clé du projet** → `src/Modules/` (installation sans accès au catalogue, y compris d'un module officiel plus récent que le portail) ; forme `<id>/src/Module.php` signée par un **auteur de confiance** → `extensions/`. Refus expliqués : non signée, signature invalide, clé inconnue (avec son empreinte et le lien vers Auteurs de confiance), identifiant réservé, portail trop ancien, version pas plus récente, modules d'autres auteurs interdits par la configuration.
- Déjà installé : mise à jour (version plus récente exigée) par le même moteur (opération de type `televersement`, sauvegarde, retour arrière, **Revenir à la version précédente**) ; sinon le module arrive désactivé (à accepter d'abord pour un autre auteur). L'archive n'est jamais téléchargée : elle est déposée dans l'opération. Archive non confirmée effacée après un jour.
- Le retour à la version précédente d'un module d'un autre auteur remet aussi l'acceptation de sa version d'avant (base restaurée).
- Aide **Ajouter un module** (nouvelle) ; aides Modules d'autres auteurs et Mettre à jour mises à jour ; `INSTALLATION.md §7 bis`. Aucune migration.
- Version : noyau 1.23.0 ; aucun module ne change de version. Le jalon 9 (mises à jour depuis l'interface) est complet.

### Correctif de sécurité — PHPMailer 7.4 (version 1.22.1)
- **`phpmailer/phpmailer` passe de ^6.12 à ^7.4** (7.4.1) : 8 avis de sécurité publiés le 04/12/2026 touchent toutes les versions avant 7.4.0, sans correctif dans la branche 6 (injections d'en-têtes par `Priority`, `type` ou les champs DKIM, données lues après STARTTLS, adresses IDN mal encodées, injection d'adresse avec SMTPUTF8 et `mail()`, ReDoS dans `html2text()`, noms de pièces jointes). Le portail n'utilisait aucune des fonctions exposées les plus directement (pas de `Priority`, de DKIM ni de pièce jointe), mais la STARTTLS et l'envoi par `mail()` le concernent. Aucun changement de code : les propriétés et méthodes utilisées par `TransportPhpMailer` sont inchangées en 7.4.
- La CI (« Audit de sécurité des dépendances ») échouait sur toutes les branches depuis la publication des avis.
- Version : noyau 1.22.1.

### Phase 57 — Spécification de l'environnement du portail (documentation)
- `docs/specifications/environnements.md` : chaque portail déclare dans `var/config.php` s'il est la production ou une copie d'essai (pré-production, recette, qualification, développement) ; garde des effets dans le noyau (courriels redirigés, Paheko et Talk retenus, documents « SPÉCIMEN », pages non indexées) ; bandeau de couleur hors production ; déclaration unique à l'écran de mise à jour pour les portails existants, avec un message d'information ; mode d'exécution `app.env` conservé et renommé `ModeExecution`.
- ADR 0043 (environnement du portail).
- `ROADMAP.md` : jalon 12, phases 57 à 59 ; `SPECIFICATION.md §22.6` ; `ARCHITECTURE.md §1`.

### Phase 52 — Revenir à la version précédente (version 1.22.0)
- **Bouton « Revenir à la version précédente »** (onglet **Mises à jour** de Paramètres généraux → Modules, et page de mise à jour), pendant **7 jours** après une mise à jour ou une installation réussie, tant que sa sauvegarde existe et qu'aucune autre opération n'a eu lieu : un seul niveau de retour. Réservé aux administrateurs (`core.mises_a_jour.installer`).
- **Confirmation** : ce qui revient en arrière (versions, module retiré), **ce qui sera perdu** avec un décompte par type tiré du journal, case à cocher et mot de passe.
- **Déroulé** par le même moteur d'étapes et la même page de progression : vérification de la sauvegarde, maintenance, **sauvegarde de la base actuelle**, restauration de la base d'avant, **réinsertion du journal**, remise du code d'avant (ce que la mise à jour avait ajouté est retiré), fin. Toutes les écritures en base ont lieu **avant** la remise du code, qui termine l'opération dans la même requête : l'ancienne version n'a rien à connaître du retour.
- **Journal conservé** : les lignes de `journal` et de `mises_a_jour` écrites depuis la sauvegarde sont réinsérées avec leurs identifiants ; une ligne dont l'auteur a été créé depuis est réinsérée sans auteur (identifiant gardé dans `contexte.utilisateur_absent`). L'opération défaite passe en « revenue », le retour est enregistré (`retour_version_precedente`).
- **Retour qui échoue** : la base actuelle, sauvegardée au début, revient (page de secours) ; le retour échoué est reporté dans l'historique et un nouvel essai reste possible.
- **Maintenance → Sauvegardes de mise à jour** (administrateurs) : date, versions, taille ; **téléchargement de la base** avec mot de passe (journalisé `sauvegarde_telechargee`, envoi par morceaux) ; **suppression** confirmée (journalisée `sauvegarde_supprimee`, plus de retour possible). La purge quotidienne met aussi l'historique à jour.
- Toute opération note désormais, dans son `etat.json`, les entrées de code remplacées (`remplacees`) et les repères du journal (`reperes`, `reperes_fin`) : le retour n'est proposé que pour les opérations faites à partir de la 1.22.0.
- Aide **Mettre à jour le portail et les modules** (retour, sauvegardes) et aide Maintenance mises à jour. Aucune migration.
- Correctifs trouvés par l'essai réel : un module dont le dossier contient un trait de soulignement (`Vestiaire_enfants`) ne pouvait pas être mis à jour depuis l'interface (« L'archive ne contient pas le module ») ; les heures de l'historique des mises à jour étaient affichées en UTC au lieu du fuseau du portail.
- Version : noyau 1.22.0 ; aucun module ne change de version.

### Phase 51 — Mettre à jour et installer les modules depuis l'interface (version 1.21.0)
- **Modules officiels mis à jour d'un clic** (bouton **Mettre à jour** sur leur carte), **Tout mettre à jour** (onglet Mises à jour), **installation** d'un module officiel (nouvel onglet **Disponibles**) ; un module installé arrive désactivé.
- **Plan combiné** (`PlanMiseAJour`, spécification §10) : un module qui demande un portail plus récent entraîne le portail ; un nouveau portail entraîne les modules actifs qui ne l'accepteraient plus ; installer un module installe ses dépendances ; blocage expliqué si un module actif n'a pas de version compatible ; modules inactifs incompatibles signalés. Une seule opération, une sauvegarde, un retour arrière.
- Le plan est **recalculé** au lancement à partir du catalogue relu et vérifié ; une étape de préparation par composant ; un module se remplace toujours en entier (`src/Modules/<Nom>`).
- **Assistant d'installation** : bouton **Voir les modules disponibles** ; les modules cochés (et leurs dépendances) sont téléchargés, vérifiés, rangés dans `src/Modules/` et activés avec le portail. Sans accès au catalogue, l'assistant le dit et continue (§11.3).
- Catalogue : `dependances` des modules ; le cache mémorise aussi les modules officiels non installés (`officiel`, `nom`, `description`, `dependances` : migration `core/0019`).
- Historique et journal : une ligne de journal par composant de l'opération ; type `installation` pour une installation.
- Code : `LecteurCatalogue` (lecture signée sans base), `PreparationComposant` (téléchargement, empreinte, extraction, signature), `InstallationModules` ; `MiseAJourPortail` devient `MisesAJour`.

### Phase 50 — Mettre à jour le portail depuis l'interface (version 1.20.0)
- **Bouton « Mettre à jour le portail »** (Paramètres généraux → Modules), réservé aux administrateurs (permission `core.mises_a_jour.installer`), pour une installation par archive (jamais par Git) ; désactivable par `'mises_a_jour' => ['installer' => false]` ou `PORTAIL_MISES_A_JOUR_INSTALLER=false`.
- **Contrôles avant toute écriture** : installation par archive servie depuis `public/`, configuration, opération déjà en cours, version installable (adresse, empreinte, taille), PHP et extensions, droits d'écriture, espace disque, migrations en attente, temps d'exécution.
- **Opération par étapes courtes** conduite par la page de progression (JSON, sans gabarit) : télécharger et vérifier l'archive (empreinte du catalogue signé **et** `signature.json` de la clé du projet), maintenance, sauvegarde de la base par tranches, remplacement du code par renommage de dossiers entiers (jamais `var/`, `extensions/`, `src/Modules/`), migrations par le nouveau code, vérification, fin. Le catalogue est relu et vérifié au lancement, jamais pris dans le cache.
- **Retour arrière** : échec avant le remplacement → rien n'a changé ; pendant → ancien code remis aussitôt ; après → **page de secours** autonome (`/mise-a-jour/secours`, garde en tête de `public/index.php`) qui remet la base puis le code, même si le nouveau code ne démarre plus. Annulation possible depuis la page de secours (navigateur de l'opération ou identifiants d'un administrateur).
- **Sauvegarde de mise à jour** (`var/sauvegardes/<opération>/` : base et code remplacé), gardée 7 jours, 3 au plus ; **historique** (table `mises_a_jour`, migration `core/0018`) et journal ; tâche quotidienne `core.mises_a_jour.historique`.
- Catalogue : `sha256`, `taille` et `php` mémorisés (`catalogue_versions`).
- `bin/essai-mise-a-jour` : prépare un essai réel sur le VPS (installation par archive à côté, fausse version suivante signée par une clé de test, catalogue de test).
- Aide **Mettre à jour le portail** ; aide Modules mise à jour.
- Modules : la mise à jour depuis l'interface viendra en phase 51 ; aucun module ne change de version.

### Phase 56 — Vestiaire des enfants : gestion des enfants (module 1.1.0)
- **Enfants dans l'espace du module** (`/vestiaire-enfants/enfants`) : un parent (nouvelle permission `vestiaire_enfants.enfants`, rôle Contributeur) ajoute, modifie et archive les enfants **de son foyer**, qui reste coché ; un enfant d'un autre foyer lui est introuvable. Les gestionnaires gèrent tous les enfants. Les anciens écrans `/admin/vestiaire-enfants/enfants…` sont retirés ; la page des réglages garde la vue d'ensemble.
- **Corbeille** pour un enfant sans aucun vêtement (migration `vestiaire_enfants/0002`, colonne `supprime_le`) : restauration et suppression définitive par les gestionnaires depuis la Corbeille du portail, journalisées sans le prénom. Un enfant avec des vêtements s'archive.
- Boutons **Enfants** et **Réglages** sur l'accueil du vestiaire et dans son menu ; lien vers les enfants depuis le formulaire d'un vêtement quand il en manque.
- Aide « Ajouter, modifier ou retirer un enfant » ; aide des réglages et nouveautés mises à jour. Icône du module intitulée « Vestiaire des enfants ».
- Version : module Vestiaire des enfants 1.1.0 ; le noyau ne change pas (1.19.0).

## [1.19.0] — 2026-12-04 — Courriels du noyau et module Vestiaire des enfants 1.0.0

### Phase 55 — Module Blobora: Vestiaire des enfants (module 1.0.0, application officielle)
- **Nouveau module `vestiaire_enfants`** (« Blobora: Vestiaire des enfants », version 1.0.0, auteur Eric Fourchon) : la garde-robe des enfants partagée entre deux foyers en garde alternée. Reprise à l'identique des fonctions de gestion des vêtements de la bêta Garde-Robe, sans le noyau qu'elle embarquait. Nom et identifiant propres à cette fonction : d'autres modules vestimentaires suivront (garde-robe adulte…). Les **parents sont des comptes du portail** (connexion unique, rôles Blobora) déclarés comme **foyers** avec leur couleur ; les **enfants vivent dans le module**.
- Vêtements (photo sans EXIF, listes administrées par lot, grilles de tailles et pointures, filtres, recherche, sélection multiple) ; **prêts groupés** et **retour en deux temps** (signalé par l'emprunteur, validé par le propriétaire, « Pas reçu ») ; **demandes entre foyers** (« Je l'apporte », « Impossible », « Apporté ») ; **ensembles** et **lots exclusifs** (prêter ou déplacer tout le lot) ; perte, archivage avec motif, **corbeille du portail** ; historique des déplacements.
- **Liens courts et QR codes** (`/ve/v/`, `/ve/e/`, `/ve/l/`), étiquettes à imprimer ; **consultation publique** facultative (fiche minimale, rien de publié par défaut) ; API en lecture `/api/v1/vestiaire-enfants/vetements|ensembles|lots`.
- **Courriels** par le noyau (phase 54) : demandes et réponses, retour signalé ou refusé, rappel hebdomadaire des prêts en retard (tâche `vestiaire_enfants.rappels`).
- Accueil : tuile, « À faire », action rapide, recherche ; **démonstration** (3 foyers, 3 enfants, 12 vêtements dessinés) supprimable sans toucher aux données réelles.
- Migration `vestiaire_enfants/0001` ; aide en ligne (`src/Modules/Vestiaire_enfants/Aide/fr/`) ; `modules/vestiaire_enfants/SPECIFICATION.md`, `DATABASE.md §20`, `PRIVACY.md`.
- Pas de reprise des données de la bêta (code seulement). Le noyau reste en 1.19.0.

### Phase 54 — Courriels du noyau (version 1.19.0)
- **Le portail sait envoyer des courriels** pour le compte des modules (ADR 0042) : boîte d'envoi `courriels_sortants` (migration `core/0020` ; les numéros 0018 et 0019 sont pris par les phases 50 et 51, encore en attente) écrite dans la transaction de l'écriture métier, envoi juste après la réponse, puis tâche planifiée **Courriels** toutes les 5 minutes, réessais pendant 24 h, abandon visible et renvoyable, purge après 30 jours. Rien n'est programmé quand l'envoi est désactivé, ni pour la démonstration.
- **Paramètres généraux → Courriels** (administrateur) : activation, expéditeur, serveur SMTP (STARTTLS ou TLS, port, identifiant, mot de passe chiffré, jamais réaffiché ni journalisé) ou fonction d'envoi de l'hébergement ; port SMTP **25** et expéditeur `noreply@<domaine du portail>` proposés par défaut ; **courriel de test** vers le destinataire de votre choix, avec un message libre prérempli ; derniers envois avec adresse masquée en partie. Réglages possibles dans `var/config.php` ou par les variables `PORTAIL_COURRIEL_*` (écran en lecture seule).
- Nouvelle dépendance : `phpmailer/phpmailer` ^6.12 (LGPL-2.1, sans dépendance).
- Aide « Envoyer des courriels depuis le portail » ; `SPECIFICATION.md §17.4`, `DATABASE.md`, `PRIVACY.md`, `INSTALLATION.md §8 bis bis`.
- Version : noyau 1.19.0. Les phases 50 à 53 du jalon 9 décalent leur version d'un cran (1.20.0 à 1.23.0).

### Phase 49 — Modules autonomes (version 1.18.0)
- **Chaque module officiel tient dans son dossier** `src/Modules/<Nom>/` (ADR 0041) : ses migrations (`migrations/`), gabarits (`templates/`) et traductions (`translations/`) y ont été déplacés depuis les dossiers communs du projet. Aucune table ni aucune donnée ne change.
- **Chargement des modules sans Composer** : chargeur du noyau confiné à `src/Modules/` ; les modules ne sont plus dans la *classmap* de l'archive (seulement dans `autoload-dev`, pour les tests et l'analyse).
- **Une archive par composant** : `blobora-X.Y.Z.zip` (noyau seul) et `blobora-<module>-X.Y.Z.zip` ; la CI les construit toutes à chaque étiquette `vX.Y.Z` ou `<module>-vX.Y.Z`.
- **Catalogue** : adresse, empreinte SHA-256 et taille de chaque archive, nom et description lisibles des modules, version de PHP exigée ; le portail les lit (`installable()`) sans encore rien installer.
- **`bin/catalogue publier`** : signe chaque archive (`signature.json`), complète et signe le catalogue, refuse un module incompatible avec le portail publié ; **`bin/catalogue renouveler`** pour le renouvellement mensuel.
- **Extraction prudente des archives** (`ExtracteurArchive`) : un seul dossier racine, ni remontée, ni lien symbolique, taille et nombre de fichiers bornés.
- Aide « Catalogue des versions » : publication pas à pas avec `publier`, renouvellement mensuel, schéma mis à jour.
- CI : `actions/checkout@v5`.
- Versions : noyau 1.18.0 ; Adhérents 1.6.0, Aide 1.5.0, Caisse 1.7.0, Messagerie 1.7.0, Stock 1.10.0 (tous exigent le portail ≥ 1.18).
- **Mise à jour par archive depuis la 1.17** : remplacer le portail **et chaque module** (voir `INSTALLATION.md §7`).

### Phase 48 — Spécification des mises à jour depuis l'interface (documentation)
- `docs/specifications/mises-a-jour.md` : mise à jour du portail et des modules d'un clic de l'administrateur (jamais automatique), archives authentifiées par le catalogue signé et `signature.json`, opération par étapes courtes, sauvegarde de la base et du code, retour arrière automatique et pendant 7 jours, fichier de secours autonome, plan combiné portail + modules, installation des modules officiels depuis l'interface et l'assistant, modules tiers mis à jour et téléversés (signés seulement).
- ADR 0040 (moteur de mise à jour) et 0041 (modules officiels publiés séparément).
- `ROADMAP.md` : phases 49 à 53 ; phase 47 terminée.

### Phase 47 — Versions disponibles (version 1.17.0)
- **Catalogue signé des versions**, lu une fois par jour par la tâche `core.modules.versions` :
  - adresses de `noyau.json` essayées dans l'ordre (`blobora.geekmag.fr`, puis GitHub en secours) ;
  - signature Ed25519 vérifiée avec `sodium` ;
  - catalogue expiré ou plus ancien que le dernier accepté refusé (anti-rejeu) ;
  - HTTPS seulement, trois redirections au plus, 256 Ko au plus, 10 s par adresse.
- **Jamais de réseau pendant une requête de personne** : la tâche n'est pas lancée par le secours « à la connexion ».
- **Paramètres → Modules** :
  - badge « Mise à jour disponible » ou « nécessite le portail … », avec les nouveautés ;
  - onglet **Mises à jour** avec son compteur ;
  - état de la vérification sur la carte du portail ;
  - version disponible dans le panneau Détails.
- **Ailleurs** :
  - « À faire » de l'administrateur sur l'accueil ;
  - contrôle « Vérification des versions disponibles » dans Maintenance.
- **Catalogues des modules tiers** : leurs adresses dans le manifeste, signés par une clé d'auteur approuvée ; chacun n'annonce que son module.
- **Publication** :
  - `php bin/catalogue generer` produit le catalogue (versions du dépôt, valable 30 jours), joint par la CI à chaque version ;
  - le mainteneur le signe sur son poste.
- **Configuration** : `'mises_a_jour' => ['verifier' => false]` coupe la vérification.
- Clé publique du projet livrée dans `noyau.json` (empreinte 3791 2DB0 CF9B 8EBD 10D0 8707 5337 E79E).
- Migration `core/0017_catalogue_versions`.

### Phase 46 — Logo de Blobora et charte du nom (version 1.16.0)
- **Logo vectoriel** dans `docs/marque/`, redessiné en SVG d'après le logo officiel :
  - icône complète, petite icône lisible jusqu'à 16 px, logo clair et sombre ;
  - le mot BLOBORA est dessiné en tracés, sans police à installer.
- **Dans le portail** :
  - icône du noyau (page Modules, centre d'aide) ;
  - favicon et icônes de l'appli smartphone quand le portail n'a pas de logo (le vélo par défaut disparaît) ;
  - petite icône dans l'en-tête sans logo et dans le pied de page ;
  - logo sur la page de connexion (sans logo du portail), dans l'installateur et sur la page À propos.
- **`TRADEMARKS.md`** : le nom et le logo désignent le projet d'origine, maintenu par Eric de GeekMag.fr, et ne sont pas couverts par l'AGPL (article 7 e). Un fork est invité à choisir son propre nom ; « basé sur Blobora » reste permis. Mention et lien dans le README et la page À propos.
- La vérification des versions disponibles (catalogue) passe en **phase 47** (version 1.17.0).

### Phase 45 — Blobora : noyau neutre et vocabulaire adaptable (version 1.15.0)
- **Le portail s'appelle Blobora** (ADR 0039). Le nom vient du blob, organisme sans forme fixe qui s'adapte à son environnement, et du latin *ōra*, le rivage. Devise : « Un noyau. Des modules. Une infinité de formes. »
  - Page **À propos** : présentation courte. Le texte complet est dans `docs/PRESENTATION_BLOBORA.md`.
  - Code : espace de noms `Blobora\`, paquet `geekmagfr/blobora`, archive `blobora-X.Y.Z.zip`, catalogue `blobora.geekmag.fr`, dépôt `Geekmagfr/Blobora-Portal`.
  - Plugin WordPress 1.1.0 : nouveaux libellés ; shortcode, bloc et réglages inchangés.
- **Noyau neutre** :
  - le rôle Bénévole devient **Contributeur**, identifiant compris (`contributeur`, migration `core/0016`). Le groupe envoyé à Nextcloud devient `role-contributeur` ;
  - « Nom de l'association » devient **Nom du portail** (Paramètres › Nom et logo, installateur). L'option `--nom` remplace `--association`, qui reste acceptée ;
  - les phrases du noyau qui parlaient de « l'association » sont reformulées : accueil, PWA, RGPD, consultation publique, aide.
- **Vocabulaire adaptable** (SPECIFICATION.md §17 bis) :
  - les textes portent des jetons `[[contributeur]]`, `[[personne:pluriel]]`… ;
  - avec Adhérents, Stock ou Caisse (champ `vocabulaire` de leur manifeste), le portail dit « Bénévole » et « membre » ;
  - nouvelle page **Paramètres › Vocabulaire**, où l'administrateur choisit ses propres mots (journalisé) ;
  - l'aide est recompilée quand le vocabulaire change.
- La vérification des versions disponibles (catalogue) passe en **phase 46** (version 1.16.0).
- Noyau 1.15.0 ; Stock 1.9.0, Caisse 1.6.0, Adhérents 1.5.0, Messagerie 1.6.0, Aide 1.4.0 (exigent le noyau `>=1.15 <2`).

### Phase 44 — Volets et notes de version des modules (version 1.14.0)
- **Panneau Détails** :
  - chaque section porte un **indicateur de volet**, un petit triangle qui pointe vers le bas quand la section est repliée et vers le haut quand elle est dépliée ;
  - une nouvelle section **Notes de version**, tout en bas, après Confidentialité, donne une ligne par version : « **Version 1.5.0** (28/11/2026) — ce qui change ».
- **Notes de version propres à chaque module** : `versions.json` à côté de `module.json`, lisible sans exécuter le code du module (spécification §6.1). Chaque module évolue indépendamment du noyau et des autres modules.
  - Les journaux des 5 modules officiels sont reconstitués depuis l'historique Git.
  - `modules:verifier` exige, pour un module officiel, que la première entrée soit la version du manifeste.
- La vérification des versions disponibles (catalogue) passe en **phase 45** (version 1.15.0).
- Noyau 1.14.0 ; Stock 1.8.0, Caisse 1.5.0, Adhérents 1.4.0, Messagerie 1.5.0, Aide 1.3.0.

### Phase 43 — Détails, actions par lot, modules d'autres auteurs (version 1.13.0)
- **Modules d'autres auteurs** dans `extensions/<id>/` (ADR 0037) :
  - un module déposé apparaît **inactif**, sans qu'**aucun de ses fichiers PHP ne soit lu** : seuls `module.json` et l'icône le sont ;
  - **Accepter…** : rappel du risque, case à cocher et **mot de passe** redemandé, acceptation journalisée. Le module est ensuite chargé (chargeur PSR-4 limité à son espace de noms et à son dossier) avec ses migrations, gabarits, traductions et aide ;
  - l'acceptation vaut pour **une version** : une nouvelle version demande une nouvelle acceptation ;
  - identifiants des modules officiels réservés ; un `'modules' => ['tiers' => false]` dans la configuration interdit ces modules.
- **Confiance** : pastilles **Officiel / Vérifié / Non vérifié**. « Vérifié » = tous les fichiers signés (`signature.json`, nouvelle commande `bin/catalogue signer-module`) par un **auteur de confiance** approuvé. Nouvel onglet **Auteurs de confiance** (approuver une clé publique, comparer son empreinte, retirer), journalisé. Table `modules_auteurs_confiance` (migration `core/0015`).
- **Panneau Détails** : présentation, version et dates, dépendances, ce que le module ajoute (dont la dernière exécution de ses tâches), droits par rôle, données, confidentialité. Il s'ouvre dans une boîte de dialogue, ou comme une page sans JavaScript.
- **Actions par lot** : cases à cocher, « Tout sélectionner », Activer ou Désactiver avec une seule confirmation qui réunit les conséquences.
- Dossier `extensions/` protégé (inaccessible au web, ignoré par Git), avec son mode d'emploi. Guide `docs/DEVELOPPER_UN_MODULE.md` §7 et module d'exemple `tests/Fixtures/extensions/parrainage`.
- Aide : article « Modules d'autres auteurs » ; l'article « Activer et désactiver les modules » couvre maintenant Détails et lots.
- Noyau 1.13.0 (modules inchangés).

### Phase 42 — Page Modules en cartes (version 1.12.0)
- **Paramètres généraux → Modules** devient une page à la manière des Extensions de Paheko. Elle présente une **carte par module** :
  - grande icône, nom et description ;
  - auteur avec lien et version installée ;
  - pastilles Actif / Inactif / Officiel / Indisponible ;
  - **accès calculé** à partir des droits (« Lecteurs et plus », « Administration seulement »…, Public) ;
  - modules nécessaires et modules qui en dépendent.

  En tête, la carte du noyau donne la version du portail et mène aux nouveautés. Des onglets **Tous / Actifs / Inactifs** filtrent la liste.
- **Boutons** : **Ouvrir** (espace du module), **Configurer** (réglages du module ; pour le Stock, ses référentiels), **Documentation** (aide du module), **Activer / Désactiver**.
- **Activer** passe par une confirmation. Elle nomme les modules activés en même temps (Adhérents active la Caisse) et annonce la mise à jour de la base.
- **Désactiver** montre d'abord ce qui disparaît : modules dépendants désactivés en cascade, espaces, tuiles et « À faire », actions rapides, tâches, contenus publics, messages automatiques, aide. Elle rappelle que les données sont conservées. Chaque changement est journalisé.
- **Présentation d'un module inactif** : depuis sa carte, l'administrateur lit la présentation du module (`presentation.md`) et les titres de son aide, pour décider de l'activer. Le centre d'aide continue de l'ignorer. Un article `presentation.md` est ajouté à chaque module.
- Un manifeste invalide rend le module **indisponible**, affiché avec sa raison, au lieu d'arrêter le portail.
- Nouvelle permission **`core.module.gerer`** (administrateur).
- Aide : article « Activer et désactiver les modules ».
- Noyau 1.12.0 ; Stock 1.7.0, Caisse 1.4.0, Adhérents 1.3.0, Messagerie 1.4.0, Aide 1.2.0.

### Phase 41 — Manifestes et icônes des modules (version 1.11.0)
- **Manifeste `module.json`** pour chaque module, et **`src/Core/noyau.json`** pour le noyau : identifiant, version, nom, description, icône, auteur (Eric Fourchon, geekmag.fr), licence, noyau compatible (`>=1.11 <2`), contrat, dépendances, liens, services externes, adresses du catalogue des versions (ADR 0036). `ModuleAbstrait` y lit `id()`, `libelle()`, `version()` et `dependances()` : les modules ne les écrivent plus. Contraintes à plusieurs bornes (`>=1.11 <2`) comprises par `ModuleRegistry`.
- **Icône unique par module**, dessinée pour le projet, en couleurs (dessins des maquettes validées), assainie avant affichage (`AssainisseurSvg` : ni script, ni gestionnaire, ni style, ni lien externe). La fonction de gabarit `icone_module()` remplace les émojis dans le menu, la barre du bas, l'accueil, l'administration, les actions rapides et le centre d'aide.
- **Table `modules`** (migration `core/0014_modules`) : version installée, dates d'activation et de désactivation, auteur du dernier changement. Les modules actifs sont repris à la mise à jour. La liste des modules actifs reste dans les paramètres, pour un retour arrière sans perte. Journal : « Module activé », « Module désactivé », « Module mis à jour » (ancienne et nouvelle version).
- **`bin/console modules:verifier`** (lancé par la CI) : manifestes, cohérence avec le code, contrat et noyau compatibles, icônes, traductions, dépendances. Guide `docs/DEVELOPPER_UN_MODULE.md`.
- **Catalogue des versions** (préparation de la phase 44) : outil du mainteneur `bin/catalogue` (paire de clés Ed25519, clé privée chiffrée par phrase secrète, signature et vérification, avec l'extension native `sodium`), exclu de l'archive de distribution. Nouvel article d'aide administrateur « Catalogue des versions : hébergement et signature » : double hébergement (serveur du projet, GitHub en secours), sous-domaine `portail-asso.geekmag.fr`, hôte virtuel Apache complet HTTP et HTTPS testé avant et après le certificat, commandes Apache et certbot, rôle et placement des clés.
- Aide : **bouton « Copier »** sur chaque bloc de code des articles, et blocs de code mis en forme.
- `bin/verifier-archive` contrôle la présence des manifestes et des icônes.
- Style : ordre des `use` corrigé dans `TiersController` (`composer cs`).
- Noyau 1.11.0 ; Stock 1.6.0, Caisse 1.3.0, Adhérents 1.2.0, Messagerie 1.3.0, Aide 1.1.0.

### Phase 40 — Spécification de la gestion des modules (documentation)
- Spécification `docs/specifications/modules.md` : page Modules façon « Extensions » de Paheko (cartes, accès calculé, Ouvrir / Configurer / Documentation / Personnaliser, Détails, désactivation en cascade avec ses conséquences, actions par lot), manifeste `module.json`, modules tiers et niveaux de confiance, détection des versions par catalogue signé.
- ADR 0036 (manifeste), 0037 (modules tiers, catalogue `portail-asso.geekmag.fr` puis GitHub Releases), 0038 (Personnaliser), acceptés le 28/11 ; maquettes `docs/maquettes/modules/` ; jalon 10 réécrit dans `ROADMAP.md`. Aucun code modifié.

### Phase 39 — Refonte des Paramètres généraux (version 1.10.0)
- **Sommaire en tuiles** (`/admin/parametres`) : Association, Données et confidentialité, Connexion, Exports, Modules. Chaque tuile affiche la **valeur actuelle** (« Corbeille : 30 jours · personnes : 3 ans »). Les liens qui doublaient la page Administration disparaissent, et le titre devient « Paramètres généraux », comme dans le fil d'Ariane.
- **Une sous-page par sujet**, avec son propre bouton Enregistrer et un lien de retour. Elle n'écrit que ses réglages : une page ne réécrit plus ceux des autres.
- **Association** : le logo actuel en aperçu, un bouton « Remplacer le logo… » en français à la place de « Choose File », et le nom du fichier choisi affiché.
- **Données et confidentialité** : les durées de conservation passent en **tableau** (Qualité / Conserver pendant), sans « Durée de conservation — » répété sept fois.
- **Tâches automatiques déplacées dans Maintenance**, en **cartes** avec la typographie des tuiles : icône et titre vert, pastille OK, À regarder ou Erreur, compte rendu rédigé (« 1 fichier qui ne sert plus à rien attend sa suppression. ») et moment du dernier passage (« il y a 2 h · lancé automatiquement »). La ligne crontab et l'adresse secrète sont repliées dans « Pour l'hébergeur ». Le sommaire des Paramètres en montre l'état résumé.
- **Contrat des tâches** (noyau) : `TacheInterface` demande une `icone()`, et `executer()` renvoie un `RapportTache` (texte rédigé, indicateur « à regarder »). Une tâche réussie qui demande une action est enregistrée `attention` et n'est pas relancée avant son intervalle. Migration `core/0013_taches_a_regarder`.
- Les comptes rendus des 7 tâches sont rédigés au singulier ou au pluriel, avec un message quand il n'y a rien à faire. Les libellés des tâches sont raccourcis (« Corbeille : suppression des fiches trop anciennes »).
- Fil d'Ariane : une page peut ajouter sa propre étape (`fil_suite`), par exemple Paramètres généraux › Connexion.
- Aide : l'article « Paramètres généraux et modules » couvre chaque sous-page, et l'article Maintenance explique les cartes des tâches.
- Noyau 1.10.0, Caisse 1.2.1 et Adhérents 1.1.1 (tâches au nouveau format, dépendance au noyau ≥ 1.10).

### Phase 38 — Bouton « Ajouter » lisible (version 1.9.2)
- Barre du bas du téléphone : le bouton « Ajouter » affichait un émoji ➕ gris sur le disque vert foncé, illisible. Il montre maintenant un signe + dessiné (SVG) en blanc, avec un contraste de 6,5:1 (RGAA : 3:1 minimum pour un composant d'interface), identique sur tous les téléphones.
- Test : la barre du bas contient le signe dessiné. Noyau 1.9.2. Aucune migration.

### Phase 37 — Nettoyage du noyau (version 1.9.1)
- **Journal** : les opérations de la Caisse, des Adhérents et de l'ajout d'une qualité s'affichaient en clé brute (`core.journal.types.ajout_caisse`, `modification_tarif`, `qualite_ajoutee`…). Elles ont maintenant un libellé : « Caisse ajoutée », « Tarif modifié », « Écriture renvoyée vers Paheko », « Fiche retirée de l'annuaire »…
- **Chaque module nomme ses opérations** dans `<module>.journal.types.*`. Le noyau ne garde que les siennes : les 37 opérations du Stock (prêt, entrée en stock, intervention…) et les 2 de la Messagerie quittent `core.php`. Le journal cherche le libellé dans le module de la fiche, puis au noyau, puis dans les autres modules actifs (`LibellesJournal`, fonction de gabarit `operation_journal()`). Sans libellé, il affiche le code rendu lisible, jamais une clé.
- La fiche « Comptabilité (Paheko) » a son nom dans le journal.
- **Paramètres dans le journal** : une modification de réglage affichait la clé de traduction (`core.journal.champs.caisse_paheko_comptes_valides`). Chaque module nomme maintenant ses paramètres (`<module>.journal.parametres.*`, « validation de la correspondance des comptes », « adresse de Paheko »…), le noyau les siens (durées de conservation, consultation publique…). Sans libellé, la clé du paramètre s'affiche telle quelle.
- **Sécurité** : le mot de passe d'API de Paheko (`caisse.paheko.secret`) n'était pas reconnu comme secret, et sa valeur **chiffrée** était recopiée dans le journal. Le masquage reconnaît désormais toute clé dont le dernier segment est `secret`. Les lignes déjà écrites restent (journal en ajout seul) ; elles sont illisibles sans la clé du serveur, mais changez le mot de passe d'API dans Paheko par précaution.
- **Textes du noyau rendus neutres** : description de l'application installée sur téléphone (« stock, prêts, atelier »), message de l'installation sans module (« le module Stock arrivera… »), présentation de la consultation publique.
- Les qualités de tiers (Adhérent, Emprunteur, Acquéreur…) restent au noyau (SPECIFICATION.md §8).
- Test `LibellesJournalTest` : chaque opération écrite par le code a un libellé, et chaque fiche journalisée a son nom. Noyau 1.9.1. Aucune migration.

### Phase 36 — Aide en ligne (version 1.9.0)
- **Nouveau module Aide** (actif par défaut à l'installation, désactivable dans Paramètres → Modules) :
  - **bouton ❓ Aide** dans l'en-tête de chaque écran : il ouvre l'article de cet écran dans un panneau (plein écran sur téléphone), sans quitter la page ni perdre une saisie ; touche **?** sur ordinateur ; sans script, c'est un lien vers l'article ;
  - entrée **❓ Centre d'aide** dans le menu latéral, sous les espaces, et dans « Plus » sur téléphone ;
  - **centre d'aide** `/aide` : une carte par sujet (Bien démarrer, Stock et atelier, Adhérents, Caisse, Messagerie, Utiliser l'aide), pages de sujet, articles avec sommaire, encadrés, « Ouvrir l'écran concerné », « Voir aussi », article précédent et suivant ;
  - **46 articles** au vouvoiement, pour le noyau et chaque module existant ; chaque écran a le sien. Les articles de la Messagerie décrivent Talk affiché dans le portail (phase 30) : connexion automatique, lien de secours, réglage de l'affichage et lignes Apache.
- **Chaque module porte son aide** (`src/Modules/<Nom>/Aide/fr/`, noyau : `src/Core/Aide/fr/`) : un module décoché ne laisse aucune rubrique, aucun résultat, aucun lien mort ; le réactiver fait revenir son aide. Un article réservé à un rôle n'est ni listé ni accessible aux autres.
- **Markdown en mode sûr** (`league/commonmark`, ADR 0034) : le HTML écrit dans un article est échappé, les liens dangereux neutralisés ; blocs `::: astuce`, `::: attention`, `::: gestionnaires`, `::: si-module …`, liens `aide:clé`.
- `bin/console aide:compiler` et `bin/console aide:verifier [--strict]` (fichiers, liens, routes citées, écrans sans article). Le catalogue compilé est gardé dans `var/cache/aide/` et recompilé seulement quand les fichiers changent.
- Noyau 1.9.0 : `ModuleInterface::dossierAide()`, contrat `FournisseurAideInterface` (implémentation vide sans le module), fonctions de gabarit `aide_contexte()`, `aide_centre()` et `aide_url()`. Aide 1.0.0. Permission `aide.consulter` (Lecteur et plus). Aucune migration. ADR 0034 et 0035, `modules/aide/SPECIFICATION.md`.
- **Portail déjà installé** : cochez **Aide** dans Paramètres → Modules (seules les nouvelles installations l'ont d'office).

### Phase 35 — Comptabilité dans Paheko (version 1.8.0)
- **Administration → Caisse → Comptabilité (Paheko)** :
  - adresse, identifiant et mot de passe d'API (conservé chiffré), date de début ;
  - **Vérifier la connexion** : exercice ouvert, comptes présents dans le plan comptable ;
  - **Valider et commencer les envois**, après vérification des comptes par la personne qui tient les comptes.
- **Chaque encaissement, remise en banque ou annulation devient une écriture dans Paheko** :
  - la pièce du portail sert de référence ;
  - recette : trésorerie au débit, produit au crédit ;
  - remise : virement interne vers la banque ;
  - annulation : contre-écriture.
- **Rien ne se perd, rien ne se double** :
  - si Paheko est arrêté, l'écriture attend et la boîte d'envoi réessaie ; une tâche réémet après 24 h ;
  - « Renvoyer » est disponible dans la liste des envois, et l'accueil signale les écritures en erreur ;
  - une écriture déjà présente dans Paheko est retrouvée par sa référence.
- Recette contre un vrai Paheko 1.3.19 (plan comptable associatif 2025) : écriture, coupure, renvoi sans doublon, contre-écriture.
- Noyau 1.8.0 (requête HTTP avec réponse ; événements internes non proposés à Talk), Caisse 1.2.0, Messagerie (filtre des événements internes). Migration `caisse/0003`. ADR 0033.

### Phase 34 — Annuaire des membres (version 1.7.0)
- **Annuaire des membres** (Adhérents → Annuaire) :
  - une grille de photos (ou d'initiales) avec le nom et ce que fait chacun, une recherche, un filtre par groupe, et une fiche agrandie au toucher ;
  - visible par les comptes Bénévole et plus, jamais en public.
- **Uniquement avec l'accord de la personne** :
  - « Ma fiche dans l'annuaire » depuis son compte ;
  - ou un gestionnaire qui a recueilli l'accord, avec la date et la manière (fiche adhérent → « Fiche d'annuaire ») ;
  - y figurent les adhérents à jour et les membres qui ont un compte actif.
- **Chacun choisit ce qu'il montre** : photo, texte de 140 caractères, nom réduit à l'initiale, groupes, e-mail et téléphone (rien par défaut).
- **Retirer sa fiche** l'efface aussitôt, photo comprise. Une personne anonymisée disparaît de l'annuaire, et sa fiche est effacée par une tâche planifiée.
- La photo est ré-encodée, sans EXIF ni GPS, et servie seulement aux membres qui voient l'annuaire.
- Adhérents 1.1.0. Migration `adherents/0002`. Non fait : la photo comme avatar dans Nextcloud (il faudrait une adresse d'image publique, ce qui va contre le « jamais public »).

### Phase 33 — Adhérents (version 1.6.0)
- **Nouveau module Adhérents** (🪪, il demande le module Caisse) :
  - **adhérer ou renouveler** en un formulaire : la personne (ou une nouvelle), le tarif, le montant (modifiable), le moyen de paiement. La cotisation est encaissée dans la caisse en même temps ;
  - **12 mois glissants** : un renouvellement fait en avance commence le lendemain de la fin. Le formulaire annonce la date de fin ;
  - **statut** : à jour, expire bientôt (30 jours, réglable), expirée, pas encore adhérent. Il s'affiche sur la liste, la fiche, la fiche du tiers et le prêt ;
  - **annuler la cotisation** dans la caisse annule l'adhésion et recalcule les suivantes ;
  - **listes** : filtres par statut et par nom, « À renouveler », export CSV (gestionnaire). L'accueil a une tuile, et les gestionnaires voient « À renouveler » dans leur À faire ;
  - **Administration → Adhérents** : tarifs et alerte avant expiration.
- **Prêt** : si l'emprunteur n'est pas à jour, une alerte s'affiche avec « Adhérer maintenant », qui revient au prêt. Le prêt reste possible, et le journal en garde la trace.
- **Barre du bas sur téléphone** : Accueil, Stock, **Messagerie**, Ajouter, Plus. **Caisse** et **Adhérents** sont dans « Plus ». Chaque module déclare sa priorité dans la barre (`barre`).
- Noyau 1.6.0 (contrat `AdhesionsInterface`, qualité ajoutée par un module, priorité de la barre du bas), Caisse 1.1.0, Stock 1.5.0, Adhérents 1.0.0. Migration `adherents/0001`. ADR 0032.

### Phase 32 — Caisse (version 1.5.0)
- **Nouveau module Caisse** (espace 💶, action rapide « Encaisser ») :
  - **encaisser au téléphone** : montant, pour quoi (don, participation à l'atelier, vente, autre), moyen (espèces, chèque, virement, HelloAsso / carte), caisse, qui paie (facultatif pour un don), avec un numéro de pièce `ENC-2026-0042` sans trou ;
  - **jamais modifié** : une erreur s'**annule** avec un motif, et la ligne reste visible. Le bénévole annule le sien pendant 15 minutes ; ensuite, c'est le gestionnaire ;
  - **remises en banque** : on coche les espèces et les chèques déposés ; le **solde des caisses** est calculé. L'accueil des gestionnaires signale « Remise en banque à faire » au-delà de 300 € (réglable) ;
  - un bénévole voit **ses** encaissements ; le gestionnaire voit tout, filtre et **exporte** (liste, et **écritures comptables** prêtes pour Paheko ou un tableur) ;
  - **Administration → Caisse** : caisses, natures et leurs comptes du plan comptable associatif, comptes des moyens de paiement, seuil ;
  - fiche d'un tiers : ses encaissements.
- **Stock** : une **vente** peut être **encaissée en même temps** (« Encaisser maintenant », moyen, caisse). Sinon, la fiche archivée propose d'encaisser plus tard, avec le formulaire prérempli. L'annulation d'une vente encaissée rappelle d'annuler l'encaissement.
- Noyau 1.5.0 (contrat `EncaissementsInterface`, ADR 0031), Stock 1.4.0, Caisse 1.0.0. Migrations `caisse/0001` et `caisse/0002`.

### Phase 31 — Spécification Caisse, Adhérents et passerelle Paheko
- **Spécification** `modules/adherents/SPECIFICATION.md` :
  - **caisse** : encaissements sur le terrain, remises en banque, lien avec les ventes du Stock ;
  - **adhérents** : 12 mois glissants, alerte dans le prêt ;
  - **annuaire** des membres avec accord ;
  - **comptabilité dans Paheko** auto-hébergé, alimentée par l'API, dans un seul sens.
- ADR 0029 (Paheko pour les comptes) et 0030 (encaissements en ajout seul) ; jalon 7 dans la feuille de route (phases 32 à 35). Aucun code.

### Phase 30 — Talk dans le portail (version 1.4.0)
- **« Messagerie » ouvre Talk dans le portail** : l'en-tête et la barre du bas (Accueil, Stock, Ajouter…) restent visibles, sur ordinateur comme au téléphone et dans l'application installée. Un lien « Ouvrir Talk dans un nouvel onglet » reste disponible en secours.
- **Connexion automatique** : avec le numéro du fournisseur `user_oidc` (Administration → Messagerie), Talk s'ouvre directement, connecté avec le compte du portail.
- **Administration → Messagerie → Affichage dans le portail** :
  - le choix « dans le portail » ou « Nextcloud à la place de la page » ;
  - les **lignes Apache à ajouter côté Nextcloud**, déjà remplies ;
  - le bouton **Vérifier l'affichage dans le portail**, qui lit les en-têtes de Nextcloud.
- Sécurité : l'origine de Nextcloud n'est admise dans un cadre que sur la page Messagerie, avec caméra, micro et partage d'écran pour les appels. Le portail reste non encadrable.
- Noyau 1.4.0 (lecture d'en-têtes par le client HTTP, cadre autorisé par page), Messagerie 1.2.0. Aucune migration.

## [1.3.0] — 2026-11-27 — Ajout rapide et galerie de photos

Ajouter un objet ou une pièce en quelques secondes, fiches « à compléter », galerie et visionneuse de photos. Noyau 1.3.0, Stock 1.3.0. Migration `stock/0013`.

### Phase 29 — Ajout rapide et galerie de photos
- **Ajouter un objet en quelques secondes** :
  - plus aucun champ obligatoire : ce qui reste vide prend une valeur qui dit qu'on ne sait pas encore (état **« À vérifier »**, destination « Indéterminée », catégorie « Autre », don, date du jour, lieu de votre dernier objet) ;
  - la désignation se construit toute seule (« Vélo VTT Rockrider noir », ou « Vélo à décrire ») ;
  - seul un objet **confié** exige son propriétaire ;
  - une fiche « à compléter » **ne se prête pas** avant d'être complétée.
- **Nouveau formulaire** :
  - les photos d'abord, plusieurs à la fois ;
  - type et catégorie en puces à toucher ;
  - « Déjà rempli pour vous » ;
  - « Plus de détails » replié ;
  - **« Enregistrer + un autre »** ;
  - le propriétaire n'apparaît que pour un objet confié.
- **Pièces** : seule la désignation se saisit (même elle est facultative) ; quantité 1 au lieu habituel, boutons − / +, « Enregistrer + une autre pièce ».
- **À compléter** :
  - les fiches remplies par défaut sont signalées dans « À faire » sur l'accueil, avec un filtre dans les listes et un bandeau sur la fiche ;
  - la première correction retire la marque.
- **Galerie de photos** :
  - grande photo avec flèches, compteur et vignettes ;
  - **Agrandir** ouvre une visionneuse plein écran (glisser, flèches du clavier, zoom au doigt, télécharger) ;
  - gestion des photos repliée ;
  - ajout de plusieurs photos d'un coup.
- Téléphone : barre d'enregistrement compacte (deux boutons côte à côte).
- Migration `stock/0013_ajout_rapide` (valeur système `stock.etat/a_verifier`, colonnes `a_completer`). Noyau 1.3.0, Stock 1.3.0.

## [1.2.1] — 2026-11-26

### Corrigé
- Téléphone : le bouton **Enregistrer** des formulaires d'objet (création et modification) était caché sous la nouvelle barre du bas ; la barre d'enregistrement se place désormais au-dessus.
- Edge (et tout navigateur qui gardait l'ancienne feuille de style) : menu **blanc sur blanc** après la mise à jour 1.2. Les adresses des feuilles de style et des scripts portent maintenant une empreinte (`portail.css?v=…`) qui change avec le fichier : le navigateur recharge toujours la bonne version.

## [1.2.0] — 2026-11-26 — Jalon 6 : le portail s'organise

Nouvel accueil du portail, navigation par espaces, page Administration, recherche globale, barre du bas sur téléphone et installation de l'app sur le téléphone. Le noyau passe en **1.2.0**, le module Stock en 1.2.0, le module Messagerie en 1.1.0. Aucune migration.

### Phase 28 — Installer l'app sur le téléphone
- Sur l'accueil, au téléphone : bandeau **« L'app de l'asso sur votre smartphone »** avec **Installer** et **Plus tard**.
- **Installer** ouvre directement l'installation sur Android (Chrome, Edge, Samsung Internet) ; sur iPhone et iPad, une fenêtre montre les trois gestes dans Safari.
- Le bandeau disparaît une fois le portail installé ou après « Plus tard » ; la page **Installer le portail** reste accessible depuis **Plus**.
- Sur iPhone, le portail installé s'ouvre en plein écran et porte le nom de l'association.

### Phase 27 — Espaces et accueil du portail (version 1.2.0)
- **Nouvel accueil du portail** : bonjour et date, **actions rapides** (Enregistrer un objet, Nouveau prêt, Ouvrir la messagerie, Nouveau tiers), **À faire** qui réunit tous les espaces (prêts en retard, réservations à remettre, interventions ouvertes (urgentes ou bloquantes en premier), pièces à commander, tiers à anonymiser, notifications Talk non publiées), une **tuile** par espace (Stock : disponibles, prêts en cours, atelier ; Messagerie : dernières notifications) et l'**activité récente** du journal (administrateurs).
- **Navigation par espaces** : Accueil, *Stock et atelier* (Tableau de bord, Objets, Pièces, Prêts, Atelier, Kits et lots, Inventaires, Statistiques), *Messagerie* (ouvre Talk), *Tiers*, puis **Administration**. Les entrées d'un espace ne se déplient que dans cet espace. **Fil d'Ariane** sur chaque page.
- Le tableau de bord du Stock devient la page d'arrivée de son espace (`/espaces/stock`) ; l'accueil `/` est celui du portail.
- **Page Administration** (gestionnaire et plus) : utilisateurs, groupes, applications connectées, tiers à anonymiser, réglages des espaces (référentiels du Stock, Messagerie), listes, champs, corbeille, journal, paramètres, consultation publique, maintenance, démonstration — chaque carte selon ses droits. Ces réglages quittent le menu de tous les jours.
- **En-tête** : recherche globale (objets, pièces, tiers ; un code complet ouvre la fiche) et **menu du compte** (mot de passe, à propos, déconnexion).
- **Téléphone** : barre en bas (Accueil, Stock, Messagerie, **Ajouter**, **Plus**) ; l'accueil s'affiche tout de suite, sans menu à faire défiler.
- Pour les modules : `espace()`, `tuiles()`, `aFaire()`, `actionsRapides()`, `recherches()` et entrées de menu `section: administration` (ADR 0026) ; noyau 1.2.0, Stock 1.2.0, Messagerie 1.1.0. Nouvelle permission `core.administration.acceder` (gestionnaire). Aucune migration.
- Corrigé au passage : heures des notifications Talk affichées en UTC dans les réglages de la Messagerie ; libellés manquants de quelques événements du journal (diffusion, démonstration, maintenance, groupes, secret renouvelé).

### Corrigé
- Publication : une release créée depuis le site GitHub (tag créé en même temps) reçoit désormais l'archive au lieu d'échouer (« release already exists ») ; bouton « Run workflow » pour republier un tag existant.

### Ajouté
- **Supprimer définitivement une application connectée** (Paramètres → Applications connectées → fiche) : seulement une fois suspendue, avec une case de confirmation ; codes, jetons et liste des comptes connectés supprimés avec elle ; trace dans le journal.

## [1.1.0] — 2026-11-26 — Jalon 5 : le portail se connecte

Connexion à Nextcloud avec le compte du portail, groupes et déconnexion à distance, module **Messagerie** relié à Nextcloud Talk. Le noyau passe en **1.1.0**, le module Stock en 1.1.0, le module Messagerie en 1.0.0.

### Phase 26 — Module Messagerie
- Nouveau **module Messagerie** (à activer dans Paramètres → Modules) : lien **« Messagerie »** dans le menu (Bénévole et plus), qui ouvre Talk dans Nextcloud.
- **Paramètres → Messagerie** réunit toutes les options : adresse de Nextcloud, connexion par le compte du portail (application connectée), **préfixe des groupes**, **robot Talk** (secret généré, chiffré, montré une seule fois avec les commandes `occ` à copier), **notifications** par événement et conversation, **message d'essai**, dernières notifications avec leur état et « Renvoyer ».
- **Notification des objets confiés** : à l'enregistrement d'un objet confié, un message signé est publié dans la conversation choisie — code, désignation et lien vers la fiche, **sans nom ni coordonnées du déposant**.
- Noyau : **événements diffusés** par une boîte d'envoi (ADR 0024) — écrits dans la transaction, envoyés après la réponse, réessayés pendant 24 h par la nouvelle tâche « Envoi des notifications » (toutes les 5 min), puis abandonnés et signalés ; purge après 30 jours ; rien pour la démonstration. Les modules déclarent leurs événements et leurs destinations.
- Paramètres → Modules : lien vers les réglages d'un module actif qui en a.
- Recette contre un vrai Nextcloud étendue à **Talk 25** : robot installé avec le secret du portail, message d'essai accepté (signature vérifiée par Talk) et lu dans la conversation.
- Migrations `core/0012_evenements_sortants`, `messagerie/0001_diffusions` ; permissions `messagerie.acceder`, `messagerie.configurer`.
- Sécurité : `twig/twig` 3.31.1 (correctifs du bac à sable publiés le 24/11/2026 ; le portail n'utilise pas le bac à sable de Twig, mise à jour par précaution et pour garder `composer audit` propre).

### Phase 25 — Groupes et déconnexion à distance
- **Paramètres → Groupes** (administrateur) : **préfixe** des groupes (par défaut les initiales de l'association, « LET — »), aperçu des groupes transmis, **groupes libres** (Bureau, Atelier…) avec leurs membres, archivage.
- Les applications connectées reçoivent les **groupes** de chaque membre (portée `groups`) : un par rôle (un gestionnaire est aussi « Bénévoles » et « Lecteurs ») et ses groupes libres, avec un identifiant stable — renommer un groupe ou changer le préfixe ne casse pas les conversations Talk.
- **Déconnexion à distance** : adresse de déconnexion par application ; désactiver, anonymiser, rétrograder un compte, lui donner un mot de passe provisoire ou fermer ses sessions ferme aussitôt ses sessions Nextcloud (OpenID Connect Back-Channel Logout). Un compte désactivé quitte ses groupes.
- Recette contre un vrai Nextcloud étendue : groupes créés avec le préfixe, groupe libre ajouté, session fermée par la désactivation.
- Migration `core/0011_groupes` ; permission `core.groupe.gerer`.

### Phase 24 — Fournisseur d'identité
- Le portail devient **fournisseur d'identité OpenID Connect** : les applications connectées (Nextcloud avec `user_oidc`…) proposent « Se connecter avec le portail ».
- **Paramètres → Applications connectées** (administrateur) : nom, adresses de retour, **rôle minimal** (Bénévole et plus par défaut), suspension, secret **affiché une seule fois** et renouvelable ; adresse de découverte à recopier.
- Sécurité : flux « code d'autorisation » seulement, **PKCE obligatoire**, code de 60 s à usage unique, identifiant opaque propre à chaque application, clé de signature chiffrée en base, refus clair (sans retour vers l'application) pour un rôle non autorisé ou une demande inconnue.
- **Diagnostic pour l'administrateur** sur la page de refus d'une connexion : adresse de retour reçue, découpée (schéma, domaine, port, chemin), différences avec les adresses autorisées, et chemin exact pour l'ajouter dans Paramètres → Applications connectées (sans bouton d'ajout en un clic, par prudence).
- `.htaccess` : les fichiers cachés restent interdits, sauf `/.well-known/` (Apache répondait 403 à l'adresse de découverte).
- Recette automatisée contre un **vrai Nextcloud 35 avec user_oidc** (`tests/e2e/nextcloud.sh`, job de CI).
- Migration `core/0010_applications_connectees` ; permission `core.application.gerer` ; dépendances `league/oauth2-server` et `nyholm/psr7` (ADR 0023) ; `INSTALLATION.md` § 8 ter, `API.md` § 2.

### Phase 23 — Spécification de la messagerie
- Nouveau **module Messagerie** spécifié (`modules/messagerie/SPECIFICATION.md`) : connexion à **Nextcloud Talk** avec son compte du portail, conversations selon les rôles et les groupes, notification des objets confiés.
- Noyau spécifié (SPECIFICATION.md §17.1–§17.3) : **fournisseur d'identité OpenID Connect** et applications connectées, **groupes** (par rôle et libres), **événements diffusés** par une boîte d'envoi.
- ADR 0023 (`league/oauth2-server` pour le cœur OAuth 2, couche OpenID Connect écrite dans le noyau), 0024 (boîte d'envoi), 0025 (intégrer Talk par un adaptateur plutôt que développer une messagerie).
- ROADMAP : jalon 5 (phases 23 à 26, version 1.1.0) ; critères d'acceptation du jalon 5.

## [1.0.0] — 2026-11-21 — Jalon 4 : le portail s'ouvre

Consultation publique et API, plugin WordPress, mode démonstration, maintenance, statistiques, application installable. Première version stable : le portail et le module Stock passent en **1.0.0**.

### Phase 22 — Finalisation
- **Application installable (PWA)** : manifeste au nom de l'association, icônes tirées du logo (vélo par défaut), service worker qui ne garde en cache que les styles, scripts et la page « Hors ligne » — jamais une page connectée ni une donnée personnelle.
- **Statistiques** (gestionnaire et plus) : année choisie, mois par mois, entrées et sorties d'objets par type, montant des ventes, **taux de réemploi** (vendus + donnés / sortis), prêts, interventions, pièces consommées ; export CSV.
- **Performances** : contrôle des disponibilités de la maintenance en trois requêtes (4,8 s → moins de 0,1 s sur 10 000 objets) ; toutes les pages mesurées sous 0,1 s sur ce volume.
- **Accessibilité** : audit axe-core (WCAG 2.1 A et AA) des 28 pages principales, sans erreur ; page courante de la navigation plus contrastée et soulignée.
- **Sécurité** : revue complète contre `SECURITY.md`, consignée dans `docs/revue-securite-1.0.0.md` ; `composer audit` propre ; dernière requête à identifiant concaténé passée en requête préparée.
- Documentation finale (README, recette de la 1.0.0 dans `ACCEPTANCE_TESTS.md`).

### Phase 21 — Maintenance
- **Paramètres → Maintenance** (administrateur) : informations (versions, fichiers, espace libre), contrôles de cohérence, fichiers orphelins, dernières tâches, rappel de la sauvegarde.
- **Contrôles** : photos et fichiers introuvables sur le disque, compteurs d'utilisation des fichiers, disponibilité des objets, quantités de pièces, photos de fiches disparues ; écarts détaillés, bouton « Réparer » (journalisé).
- **Maintenance quotidienne** (nouvelle tâche planifiée) : corrige seule les disponibilités, quantités et compteurs ; recherche les fichiers orphelins.
- **Fichiers orphelins** : liste avec date de détection ; suppression par l'administrateur, avec confirmation, après un délai de grâce de 7 jours, revérifiée et journalisée.
- `INSTALLATION.md` : sauvegarde (VPS et mutualisé), restauration pas à pas avec contrôle de cohérence, exercice de restauration, écran de maintenance.
- Migration `core/0009_fichiers_orphelins` ; permission `core.entretien.gerer` ; ADR 0022.

### Phase 20 — Mode démonstration
- **Paramètres → Démonstration** (administrateur), option de l'assistant d'installation et commandes `bin/console demo:charger --admin <id>` / `demo:supprimer --admin <id>`.
- Jeu complet : 6 lieux, 35 objets (disponibles, prêtés dont un en retard, réservé, en intervention, confiés aux trois étapes, vendus, donné, détruit), 16 pièces avec entrées, ventes et consommations, 5 prêts dont un prêt de kit, interventions ouvertes et clôturée, un kit et un lot, 10 personnes et organisations fictives (adresses en example.org), photos dessinées.
- **4 comptes de démo** (un par rôle) aux mots de passe aléatoires affichés une seule fois. Tout ce qu'ils créent fait partie de la démo.
- **Bannière** « Mode démonstration » sur toutes les pages, y compris publiques.
- Chargement seulement sans donnée réelle ; **suppression** refusée tant qu'une fiche réelle est liée à la démo (la page dit lesquelles), puis limitée aux lignes de démo : données réelles inchangées (vérifié par empreinte), comptes de démo anonymisés, journal conservé, fichiers effacés, numérotation reprise après le dernier objet réel.
- Noyau : `ModuleInterface::jeuxDemo()`, `GestionDemo`, `ImagesDemo`, permission `core.demo.gerer` ; ADR 0021.

### Phase 19 — Plugin WordPress
- Nouveau plugin **`wp-plugin/portail-asso-wp`** (GPLv2+, version 1.0.0, WordPress 6.0+, PHP 7.4+), indépendant du code du portail : il lit l'API publique.
- **Réglages → Portail-asso** : adresse du portail, durée du cache (5 minutes par défaut), texte du lien ; boutons « Tester la connexion » et « Vider le cache ».
- **Shortcode `[pa_stock]`** et **bloc « Catalogue portail-asso »** (réglages dans la barre latérale, aperçu dans l'éditeur) : grille responsive (photo, désignation, destination, catégorie, taille, prix), attributs `liste`, `famille`, `categorie`, `taille`, `colonnes`, `par_page`, `filtres`.
- **Fiche sur la même page** du site, avec un lien vers la fiche publique du portail ; **filtres** Catégorie et Taille en option ; **pages numérotées**.
- Cache des réponses, et **copie de secours** affichée 24 h si le portail ne répond pas ; message sobre pour le visiteur, détail pour les administrateurs.
- Toutes les données reçues sont échappées ; les adresses de photos et de liens ne sont acceptées que si elles pointent vers le portail réglé ; aucune écriture, aucun compte, aucune donnée personnelle.
- Test de bout en bout contre un vrai WordPress (`PluginWordpressTest`), vérification PHP 7.4 en CI, archive `portail-asso-wp-X.Y.Z.zip` jointe aux releases. `INSTALLATION.md` § 8 bis.

### Phase 18 — Consultation publique et API
- **Paramètres → Consultation publique** (administrateur) : activer ou non (désactivée par défaut), choisir les **destinations publiées** (Prêt et Vente par défaut), texte de contact, autorisation d'indexation par les moteurs de recherche (non par défaut), sites autorisés à appeler l'API depuis le navigateur (CORS). Chaque réglage est journalisé.
- **Pages publiques** `/public/objets` (filtres destination, catégorie, taille ; grille de cartes avec photo) et `/public/objets/VELO-000123` (photos, champs publics, prix, texte de contact). Seuls les objets de l'association, disponibles, à destination publiée. Lien « Voir le catalogue » sur la page de connexion ; pastille « Visible sur le catalogue public » sur la fiche interne d'un objet publié.
- **API publique** en lecture seule : `GET /api/v1/public/objets`, `/objets/{code}`, `/categories`, `/sante` ; pagination, `X-Total-Count`, `Link` ; décrite dans le nouveau `API.md`.
- Jamais publics : tiers, numéros de série et de marquage, lieux, commentaires, légendes des photos. Un champ personnalisé de type tiers ou lieu ne peut plus être marqué « Visible en public ».
- Cache HTTP (`public, max-age=300`, `ETag`, réponse 304) sans aucun cookie pour les visiteurs ; aperçu non mis en cache pour les comptes connectés quand la consultation est désactivée.
- Noyau : `ModuleInterface::publications()`, `ConsultationPubliqueMiddleware`, ADR 0020.

## [0.3.0] — Jalon 3 : l'association s'organise

Champs personnalisés, kits et lots avec QR codes, corbeille et vues enregistrées, inventaire des lieux et outils RGPD. Le portail passe en 0.3.0, le module Stock en 0.4.0.

### Phase 17 — Inventaire et RGPD
- **Inventaires** (menu) : ouvrir l'inventaire d'un lieu (bénévole) ; objets attendus figés (hors objets prêtés, sortis, à la corbeille ou rendus) ; **pointage** par la **caméra du téléphone** (lecture des QR codes, scan à la chaîne), une douchette, la saisie du code ou un bouton « Trouvé » ; objets d'un autre lieu signalés ; annulation d'un pointage ; **comptage des pièces** du lieu.
- **Clôture** (gestionnaire) : pour chaque objet non trouvé, « Perdu ou volé » (sortie), « Il est ailleurs » (déplacement) ou « Laisser » ; pour chaque objet venu d'ailleurs, « Le ranger ici » ou « Laisser » ; ajustement des pièces comptées. Tout ou rien, journalisé. Un seul inventaire en cours par lieu ; annulation possible.
- **Durées de conservation** des tiers par qualité dans les paramètres (1 à 10 ans, 3 par défaut).
- **Tiers à anonymiser** : liste des tiers dont la durée est écoulée, anonymisation par lot avec confirmation ; les tiers encore engagés (prêt, objet confié, intervention, compte actif) sont mis à part ; rappel sur l'accueil des gestionnaires.
- **Exporter ses données** (fiche d'un tiers, gestionnaire) : fichier JSON avec la fiche, les qualités, ce qui le concerne dans le stock et son historique (droit d'accès) ; export journalisé.
- `PRIVACY.md` : ce que le portail conserve, droits des personnes, modèle de mention d'information et de fiche du registre des traitements.
- Permissions `stock.inventaire.pointer` (bénévole) et `stock.inventaire.cloturer` (gestionnaire). Migration `stock/0012_inventaires`. Bibliothèque jsQR (Apache 2.0) livrée avec le portail.

### Phase 16 — Corbeille et vues enregistrées
- **Mettre à la corbeille** un objet ou un article saisi par erreur (bénévole ; fiche archivée : gestionnaire), un kit ou un lot (gestionnaire). Refusé pour un objet prêté, réservé ou en intervention. La fiche disparaît des listes, des choix et du tableau de bord.
- Page **Corbeille** (gestionnaire) : fiches de tous les modules, date de mise à la corbeille et de purge prévue ; **Restaurer** (photos, historique, kits et lots, quantités reviennent) ; **Supprimer définitivement** avec case de confirmation : la fiche et ce qui en dépend sont effacés (photos et fichiers compris), le journal garde la trace.
- **Rétention** réglable dans les paramètres (7, 30, 90 jours ou illimitée ; 30 par défaut), appliquée par la nouvelle tâche planifiée « Purge de la corbeille ».
- **Vues enregistrées** sur les listes Stock, Pièces, Prêts, Atelier et Tiers : enregistrer les filtres courants sous un nom, pour soi ou partagés avec l'équipe ; une vue partagée se retire par son auteur ou un gestionnaire.
- Les tiers ne passent pas par la corbeille : leur suppression reste l'anonymisation.
- Permissions `core.corbeille.gerer` et `core.vue.partagee.gerer` (gestionnaire). Migration `core/0008_vues_enregistrees`.

### Phase 15 — Kits, lots et QR codes
- **Kits et lots** (menu « Kits et lots ») : un **ensemble** réunit des objets prêtés ensemble (un objet n'est que dans un seul ensemble actif) ; un **lot** rassemble des objets pour une opération (un objet peut être dans plusieurs lots). Codes `ENS-000001`, `LOT-000001`.
- Ajout d'objets par leurs codes, saisis ou scannés (l'adresse lue dans un QR code est acceptée), avec la liste des codes refusés et leur motif ; ajout depuis la fiche d'un objet ; retrait ; clôture (un ensemble clos libère ses objets) et réouverture. La fiche de l'objet montre ses kits et lots ; ajouts et retraits figurent dans son historique.
- **Prêter l'ensemble** : un seul prêt avec les objets disponibles du kit ; ceux qui ne partent pas sont signalés.
- **QR codes** sur la fiche d'un regroupement et **planche d'étiquettes** imprimable (regroupement et ses objets, ou un objet en plusieurs exemplaires).
- Permissions `stock.regroupement.consulter` (lecteur) et `stock.regroupement.gerer` (gestionnaire). Migration `stock/0011_regroupements`.
- Nouvelle dépendance `bacon/bacon-qr-code` (et `dasprid/enum`) ; extension PHP `iconv` ajoutée aux prérequis.

### Phase 14 — Champs personnalisés
- **Administration** (`/admin/champs`, administrateur seulement) : créer, modifier, réordonner, désactiver, réactiver et supprimer des champs sur les **objets** et les **articles**. Types : texte court, texte long, nombre, montant, date, date et heure, oui/non, liste déroulante, sélection multiple, tiers, lieu, adresse web. Libellé, aide, bornes et unité, valeurs proposées, obligatoire, filtrable, visible en public. Chaque opération est journalisée.
- **Portée** : un champ d'objet s'applique à tous les objets, à une famille ou à une catégorie (les champs « batterie » ne concernent que les VAE) ; dans le formulaire, les champs d'une catégorie n'apparaissent que pour celle-ci.
- **Règles** : le type est verrouillé dès qu'une fiche porte une valeur ; un champ utilisé ne se supprime pas (il se désactive, ses valeurs restent) ; un champ rendu obligatoire n'empêche pas de consulter une fiche incomplète, seulement de l'enregistrer.
- **Champs fournis** (§4.5) : taille de roues, nombre de vitesses, transmission, freins, kilométrage, poids (vélos) ; motorisation, capacité et état de la batterie, chargeur fourni (VAE) ; référence fabricant, compatibilité, dimensions (accessoires). Tous modifiables.
- **Champs fixes** de la fiche objet (désignation, marque, modèle, couleur, taille, état, prix envisagé) déclarés pour régler leur visibilité en consultation publique ; ni supprimables ni retypables.
- Fiches : saisie et consultation (« Caractéristiques »), validation par type, historique (ancienne → nouvelle valeur ; un tiers noté par son numéro). Le nom d'un tiers n'est montré qu'à qui peut consulter les tiers.
- Listes : **filtres** sur les champs filtrables (valeur, ou intervalle pour les nombres, montants et dates), conservés dans la pagination et l'export ; la **recherche** porte aussi sur les champs textuels ; l'**export CSV** des objets ajoute une colonne par champ actif.
- **Index** : chaque champ filtrable dispose d'une colonne virtuelle indexée `cp_<code>`, créée et retirée automatiquement ; commande `bin/console stock:indexer-champs` pour la reconstruire (ADR 0018).
- Permission `core.champ.gerer` (administrateur). Migrations `core/0007_champs_definitions` et `stock/0010_champs_personnalises` (ajoute `stock_articles.champs_perso`).

## [0.2.0] — Jalon 2 : le stock vit

L'association prête, répare, accueille les vélos de ses adhérents, gère ses pièces, vend et sort du stock : tiers, objets confiés, prêts, interventions et vue Atelier, pièces et consommables, sorties et archives. Le portail passe en 0.2.0, le module Stock en 0.3.0.

### Phase 13 — Sorties et ventes
- **Vendre / Sortir** un objet de l'association (gestionnaire) : vendu, donné, détruit, perdu ou volé, transféré ; date de sortie, acquéreur ou destinataire (obligatoire pour une vente, un don, un transfert), prix (obligatoire pour une vente ; le prix envisagé est proposé et conservé à côté du prix réel), commentaire.
- **Fiche archivée** : bandeau « Vendu le … », acquéreur, prix ; consultable par tous, corrigeable seulement par un gestionnaire (correction, déplacement, photos).
- **Archives** dans la liste Stock : vues « En stock », « Archives (sortis) », « Tous » ; filtres par type et période de sortie ; total des ventes ; l'export CSV gagne le type, la date et le prix de sortie.
- Sortie refusée tant qu'un prêt ou une réservation est en cours ; interventions ouvertes annulées (« Objet sorti ») ; objet confié refusé (il se rend ou devient un don).
- **Annuler la sortie** (gestionnaire, motif obligatoire) : l'objet revient en stock dans son lieu.
- Commande `bin/console stock:verifier-disponibilites [--corriger]`.
- Permission `stock.sortie.gerer` (gestionnaire). Migration `stock/0009_sorties`.

### Phase 12 — Articles
- **Pièces et consommables** (menu « Pièces ») : fiche (désignation, catégorie, unité, neuf ou récupération, marque, référence, seuil d'alerte, prix indicatif), code `ART-000001`, stock de départ à la création.
- **Quantités par lieu** et **mouvements** depuis la fiche : entrée (fournisseur, prix), sortie (vendu, donné, détruit…), ajustement d'inventaire (quantité comptée, motif obligatoire), transfert. Quantités décimales (1,5 m, 0,25 L). Une quantité ne devient jamais négative.
- **Pièces utilisées** sur une intervention ouverte (« Ajouter une pièce ») : stock diminué dans la même opération ; retrait d'une pièce saisie par erreur.
- **Récupérer des pièces** sur un vélo de l'association, en choisissant l'article ou en le créant sur place.
- **À recommander** : articles sous leur seuil, en filtre et sur le tableau de bord.
- Commande `bin/console stock:recalculer-quantites [--corriger]`.
- Permissions `stock.article.consulter` (lecteur) et `stock.article.gerer` (bénévole).
- Migration `stock/0008_articles`.
- Correctif : la fusion de valeurs de liste (type, priorité, état) met aussi à jour les interventions.

### Phase 11 — Interventions
- **Signaler un problème** depuis la fiche d'un objet : description, type, priorité, date prévue, « l'objet ne peut pas être utilisé en attendant » (cochée par défaut). Une intervention bloquante rend l'objet « En intervention » : il n'est plus prêtable.
- **Vue Atelier** (menu « Atelier ») pour tablette : cartes triées par priorité puis date, filtres statut / lieu / type, compteurs par priorité, bouton « Je m'en occupe ».
- **Fiche d'intervention** : correction, prise en charge, **clôture** (temps passé en minutes ou heures, ce qui a été fait, état de l'objet après, appliqué à l'objet), annulation avec motif, historique.
- **Objets confiés** : ouvrir une intervention les passe « en cours », clôturer la dernière les passe « à récupérer » ; les boutons manuels restent (décision du 20/11/2026).
- **Retour de prêt dégradé** : bouton « Créer l'intervention » sur la fiche du prêt, formulaire prérempli, intervention rattachée au prêt.
- Interventions sur la fiche objet, sur la fiche du tiers demandeur et dans un widget « Atelier » du tableau de bord.
- Permissions `stock.intervention.consulter` (lecteur) et `stock.intervention.gerer` (bénévole).
- Migration `stock/0007_interventions`.

### Phase 10 — Prêts
- **Prêter** depuis la fiche d'un objet ou le menu « Prêts » : un ou plusieurs objets en une opération (codes avec liste de choix), emprunteur existant ou **créé sur place** (case d'information obligatoire, doublons signalés), dates (14 jours proposés), caution (montant et forme), commentaire.
- **Réservation** quand le début est futur ; action **« Remettre à l'emprunteur »** le jour venu (décision du 20/11/2026) ; annulation d'une réservation.
- **Retours** partiels ou complets avec l'état constaté ; l'état de l'objet suit ; **retour dégradé signalé** (la proposition d'intervention arrive en phase 11) ; le prêt se clôt au dernier retour.
- **Prolongation** journalisée ; **caution rendue** datée.
- **Exclusivité** : un objet n'a qu'un prêt actif, garanti par la base (`UNIQUE(objet_actif_id)`), y compris en concurrence (test dédié).
- **Retards** : filtre, alerte sur la fiche du prêt et de l'objet, widget « Prêts » du tableau de bord (en cours, en retard, à remettre).
- Liste des prêts filtrable (statut, retard, à remettre, recherche emprunteur / objet / numéro) ; prêts sur la fiche du tiers.
- Permissions `stock.pret.consulter` et `stock.pret.creer` (bénévole) ; le lecteur voit seulement « Prêté ».
- Nouvelle liste administrable « Modes de caution ».
- Migration `stock/0006_prets`.
- Styles des alertes « information » et « attention » (utilisées depuis la phase 9 sans style).

### Phase 9 — Objets confiés
- **Dépôt** d'un objet par son propriétaire : mode d'entrée « Confié par son propriétaire » à la création, propriétaire (tiers) obligatoire, mouvement « Dépôt ».
- **Avancement manuel** sur la fiche (décision du 20/11/2026) : « Commencer la réparation », « Prêt à récupérer », « Rendre au propriétaire » ; frise des étapes (déposé, en cours, à récupérer, rendu). Les interventions (phase 11) prendront le relais.
- **Restitution** : mouvement « Rendu au propriétaire », l'objet sort du stock ; **nouveau dépôt** sur la même fiche quand il revient.
- **Don à l'association** : proposé par un bénévole, accepté ou refusé par un gestionnaire ; l'ancien propriétaire devient la provenance, entrée « Don » datée du jour, historique conservé.
- Permissions `stock.confie.gerer` (bénévole) et `stock.confie.don` (gestionnaire).
- Migration `stock/0005_objets_confies` (étape, proposition de don, contraintes de détention).
- Correctif : le champ caché du bouton « Prendre une photo » faisait déborder la fiche objet sur téléphone.
- Le composant de champ accepte un `identifiant` pour distinguer deux champs de même nom sur une page.

### Phase 8 — Tiers
- **Tiers** (noyau) : personnes et organisations, coordonnées minimales (nom, prénom, e-mail, téléphone, adresse, identifiant externe, notes), **qualités** multiples (liste administrable `core.qualite_tiers`). Menu « Tiers », liste avec recherche, filtres (type, qualité, anonymisés) et pagination.
- **Droits** : le bénévole consulte, crée et modifie ; le gestionnaire anonymise et exporte ; le lecteur n'y a pas accès (décision du 20/11/2026).
- **Information RGPD** : case obligatoire à la création d'une personne, date enregistrée (décision du 20/11/2026).
- **Doublons** signalés (même nom et prénom, ou même e-mail) avec confirmation.
- **Fiche** : coordonnées, qualités, compte lié, historique, et liens déclarés par les modules (Stock : objets apportés, lieux de stockage chez le tiers). Nouveau contrat de module `liensTiers()`.
- **Lien compte ↔ tiers** (administrateur), un compte au plus par tiers.
- **Anonymisation** (gestionnaire, mot de confirmation) : données identifiantes effacées, références et journal conservés.
- **Export CSV** des tiers filtrés (gestionnaire), journalisé sans le texte recherché.
- **Journal** : un tiers est noté `T-id` ; les changements de coordonnées sont notés sans valeur (ADR 0016).
- **Stock** : provenance (tiers) sur la fiche objet ; tiers « chez qui » sur la fiche lieu ; migration `stock/0004` (clés étrangères vers `tiers`).
- Migrations `core/0006_tiers`, `stock/0004_liens_tiers`.

## [0.1.0] — Jalon 1 : le portail et le stock existent

Première version installable : portail (connexion unique, rôles, journal, fichiers, paramètres, tâches, mise à jour) et module Stock (référentiels, objets, photos, déplacements, recherche, export, tableau de bord). Archive `portail-asso-0.1.0.zip` jointe à la release GitHub pour une installation sans Git.

### Phase 7 — Export et tableau de bord
- **Export CSV** de la liste d'objets courante (filtres et recherche appliqués) : UTF-8 avec BOM, en-têtes en français, toutes les colonnes du noyau, dates ISO, montants à la française ; séparateur réglable dans *Paramètres → Exports* (point-virgule par défaut) ; formules neutralisées (une cellule commençant par `=`, `+`, `-` ou `@` est préfixée d'une apostrophe). Permission `stock.objet.exporter` (bénévole).
- **Tableau de bord** : l'accueil affiche les widgets déclarés par les modules actifs (`WidgetInterface`), selon les droits ; un widget en erreur n'empêche pas les autres. Stock : « Le stock » (objets par famille et disponibilité, chaque famille active comprise), « Dernières entrées », « Derniers déplacements ».
- **À propos** (pied de page, comptes connectés) : versions du portail et des modules, association, auteur, licence, code source, journal des modifications.
- Commandes console déclarées par les modules (`CommandeInterface`) ; `bin/console stock:fixtures-objets 5000` génère un jeu de test (refusé en production sans `--forcer`) ; liste filtrée mesurée sous 500 ms avec 5 000 objets.
- Publication : `bin/construire-archive <version>` et workflow GitHub « Publication » déclenché par un tag `vX.Y.Z` (archive avec `vendor/`, sans `tests/`, `.git` ni données de `var/`).
- Version du portail : **0.1.0**.

### Phase 6 — Objets
- Fiche objet (champs du noyau fixe) : création en deux temps (famille, puis fiche), code `VELO-000001` attribué sous verrou, création = entrée (mouvement `entree` et journal dans la même transaction).
- Fiche en **consultation** par défaut, **Modifier** → édition, **Enregistrer** ou **Annuler** ; toutes les erreurs signalées en une fois ; verrouillage optimiste (409 et lien pour recharger) ; chaque champ modifié journalisé avec ses valeurs lisibles.
- Action **Déplacer** (nouveau lieu, commentaire) ; onglet **Historique** (mouvements et journal).
- Photos : appareil photo du téléphone ou fichier, photo principale, ordre, retrait avec confirmation ; service `PhotoService` du noyau.
- Liste **Stock** : recherche (code partiel, désignation, marque, modèle, numéros, commentaire ; sans casse ni accents), filtres combinables dans l'adresse, pagination par 50, miniatures, action Déplacer depuis la liste ; affichage mobile sans défilement horizontal.
- Disponibilité calculée par `DisponibiliteCalculator` (règle de priorité complète, testée) ; « Confié » non proposé avant la phase 9.
- Permissions `stock.objet.consulter` (lecteur), `stock.objet.creer`, `stock.objet.modifier`, `stock.objet.deplacer`, `stock.photo.gerer` (bénévole) ; fonction de gabarit `peut()`.
- Retours du test sur le VPS (20/11/2026) : photos prises avec l'appareil ou choisies dans les photos du téléphone **dès la création** de l'objet ; **premier lieu créé depuis la fiche** quand aucun n'existe (un gestionnaire peut toujours en créer un depuis la fiche) ; limites d'envoi de PHP relevées à 16 Mo (`public/.htaccess` pour mod_php, `public/.user.ini` pour PHP-FPM) ; un envoi trop lourd affiche « Envoi trop lourd » (413) au lieu d'un refus de jeton.
- Migration `stock/0003_objets`.

### Phase 5 — Module Stock : référentiels
- Module **Stock** (`src/Modules/Stock`), activable dans *Paramètres → Modules* ou par `bin/console modules:activer stock` ; l'activation mène à la mise à jour de la base, la désactivation masque menus et pages sans toucher aux données.
- Listes de valeurs du noyau (`listes`, `listes_valeurs`) et écran *Listes* pour les gestionnaires : ajouter, renommer, colorer, réordonner, désactiver, supprimer si inutilisée, **fusionner** (références remplacées, journalisé) ; valeurs système protégées.
- Valeurs par défaut : états, destinations, modes d'entrée, types de sortie, types d'intervention, priorités, types de lieu, catégories d'articles, unités, qualités des tiers.
- Familles Vélo (`VELO`) et Accessoire (`ACC`) et leurs catégories ; création d'une famille (préfixe modifiable tant qu'aucun code n'est attribué), catégories ajoutées, renommées, réordonnées, désactivées ou supprimées si inutilisées.
- Lieux de stockage (type, adresse, commentaire) ; adresse non conservée dans le journal.
- Les modules déclarent leurs références aux listes (`Module::referencesListes`, ADR 0017) ; gabarits des modules exposés sous `@<module>`.
- Migrations `core/0005_listes`, `stock/0001_initial`, `stock/0002_valeurs_par_defaut`.

### Phase 4 — Journal, fichiers, paramètres, tâches
- Journal des opérations en ajout seul : `JournalWriter` n'écrit que dans la transaction de l'opération qu'il décrit ; comptes, connexions, mots de passe et paramètres journalisés. Données personnelles (identifiant, nom, e-mail) notées sans leurs valeurs ; auteur référencé sans copie de son nom (ADR 0016).
- Historique d'une entité (`/journal/{type}/{id}`, aussi sur la fiche d'un compte) et journal d'administration filtrable (auteur, opération, entité, période) et paginé ; permission `core.journal.consulter`.
- `FichierService` : type vérifié par `finfo`, ré-encodage (suppression de l'EXIF et de la position GPS, orientation appliquée), 1600 px et miniature 320 px, nom UUID sous `var/uploads/AAAA/MM/`, compteur de références ; `/media/{uuid}` avec droits, ETag et cache long.
- Logo de l'association dans *Paramètres*, affiché dans l'en-tête et sur la page de connexion.
- Tâches planifiées : `bin/console taches` (cron du serveur), `/cron/{jeton}` (jeton affiché une fois, empreinte seule conservée), mode paresseux à la connexion d'un gestionnaire, bouton « Exécuter maintenant », trace et verrou ; premières tâches : purge des sessions fermées et des tentatives de connexion de plus de 30 jours. Les modules déclarent leurs tâches dans `Module::taches()`.
- Routeur : contraintes de paramètre contenant des quantificateurs (`{0,39}`).
- Migration `core/0004_journal_fichiers_taches`.

### Phase 3 — Authentification, rôles, comptes
- Connexion / déconnexion ; sessions persistantes stockées en base (jeton aléatoire, seule son empreinte est conservée), fermées côté serveur à la déconnexion.
- Durée de session réglable par l'administrateur : jamais (défaut), 12 h, 7 jours, 30 jours d'inactivité.
- Limitation à 10 échecs en 15 minutes par identifiant ou par IP ; même message et même temps de réponse que le compte existe ou non.
- Quatre rôles globaux hiérarchiques (Lecteur, Bénévole, Gestionnaire, Administrateur), `Policy` agrégeant les permissions du noyau et des modules ; contrôle d'accès côté serveur avant chaque contrôleur ; chaque route d'écriture déclare sa permission.
- Jeton anti-CSRF sur toute requête modifiante (champ `_csrf` ou en-tête `X-CSRF-Token`), y compris le formulaire de connexion.
- Administration des comptes : création avec mot de passe provisoire, modification avec verrouillage optimiste, désactivation / réactivation, mot de passe provisoire, déconnexion de tous les appareils, anonymisation confirmée ; le dernier administrateur actif est protégé.
- Changement de mot de passe personnel, imposé après un mot de passe provisoire.
- Mise en page du portail : navigation selon les droits et les modules actifs, menu du compte, messages.
- Paramètres : nom de l'association, durée de session.
- Écran `/mise-a-jour` accessible pendant la maintenance, avec réauthentification d'un administrateur.
- Migration `core/0003_sessions_connexions`.

### Phase 2 — Installation et mise à jour
- Assistant d'installation web (`/install`) : vérification du serveur (PHP, extensions, droits sur `var/`, réécriture d'URL, HTTPS, protection des fichiers internes vérifiée par le navigateur), test de connexion à la base avec messages compréhensibles, association et fuseau horaire, compte administrateur (12 caractères minimum, confirmation), choix des modules.
- Exécution en dix étapes affichées, **reprenable** après un échec sans rejouer les étapes réussies ; écriture de `var/config.php` (0640) et de `var/installed.lock` ; assistant inaccessible ensuite.
- Refus d'installer sur une base contenant déjà un administrateur (pas de prise de contrôle si le verrou disparaît).
- Toute page mène à l'assistant tant que le portail n'est pas installé ; `/api/*` répond 503.
- Protection anti-CSRF des formulaires de l'assistant (double soumission par cookie).
- `bin/console install --admin <identifiant>` : même installation en ligne de commande.
- Page « Mise à jour en cours » (503) tant que des migrations attendent ; `/sante` reste disponible.
- Migration `core/0002_utilisateurs` (comptes ; clé étrangère `parametres.modifie_par`).
- « Installé » signifie désormais : `var/installed.lock` présent (ou `PORTAIL_INSTALLEE=1` pour les tests).
- `deploy.sh` : détection de l'installation par le verrou, tolérance aux fichiers de `var/` appartenant au serveur web. Logs créés en 0660.

### Phase 1 — Socle technique
- Noyau HTTP : point d'entrée unique `public/index.php`, requête/réponse, routeur (paramètres nommés, contraintes, groupes, 404/405), pipeline de middlewares, conteneur de services.
- En-têtes de sécurité sur toutes les réponses, y compris les pages d'erreur : CSP avec nonce, `X-Frame-Options`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, HSTS en HTTPS.
- Pages d'erreur au gabarit du portail, sans trace en production, avec référence d'incident ; réponses JSON pour `/api/*` ; page « portail non installé ».
- Configuration `var/config.php` surchargée par les variables `PORTAIL_*`.
- Système de modules : découverte de `src/Modules/*/Module.php`, activation selon `parametres.modules.actifs`, résolution des dépendances et versions, agrégation des routes, permissions, matrice, menu et widgets.
- Persistance PDO (requêtes préparées, mode strict, UTC), migrations par composant (`migrations/core/`, `migrations/<module>/`) avec signalement des échecs partiels ; migration `core/0001_parametres`.
- Logs techniques quotidiens dans `var/logs/` avec masquage des secrets.
- Gabarits Twig (échappement automatique), traductions `translations/fr/core.php`, feuille de style mobile d'abord.
- `bin/console` (`migrate`, `migrations:etat`, `modules`, `version`), `deploy.sh` pour le VPS, `docker-compose.yml` (PHP 8.4 + Apache, MariaDB 10.11, Mailpit), exemple de VirtualHost Apache.
- Protection des dossiers hors `public/` par `.htaccess`, y compris quand la racine du projet est la racine web.
- Qualité : PHPUnit (71 tests), PHPStan niveau 6, PHP-CS-Fixer, GitHub Actions (PHP 8.2 et 8.4, MariaDB, `composer audit`).

### Phase 0 — Analyse et architecture (15 novembre 2026)
- Spécification fonctionnelle v2.1 : portail multi-modules à authentification unique, module Stock (objets unitaires, articles en quantité, vélos confiés, prêts, interventions, sorties).
- Architecture v1.1 : monolithe modulaire PHP 8.4 / MariaDB, rendu serveur + htmx, API publique, plugin WordPress d'affichage ; ADR 0001–0013.
- Modèle de données v1.1 : tables du noyau sans préfixe, tables du module Stock préfixées `stock_`.
- Documents de travail : `CLAUDE.md`, `SECURITY.md`, `INSTALLATION.md`, `ROADMAP.md`.
