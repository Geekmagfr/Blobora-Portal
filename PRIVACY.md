# PRIVACY.md — Données personnelles (RGPD)

Ce document aide l'association, l'organisation ou la famille qui utilise Blobora à respecter le Règlement général sur la protection des données (RGPD). Il contient :

1. ce que le portail conserve et comment il le protège ;
2. un **modèle de mention d'information** à remettre aux personnes ;
3. un **modèle de fiche du registre des traitements** (article 30 du RGPD).

Les modèles sont à adapter : ils ne remplacent pas l'avis d'un conseil juridique. L'association reste responsable du traitement ; les développeurs du logiciel ne reçoivent aucune donnée.

---

## 1. Ce que le portail conserve

### Les tiers (personnes et organisations en lien avec l'association)

| Donnée | Pourquoi | Obligatoire |
|---|---|---|
| Nom, prénom | Identifier l'emprunteur, le donateur, le propriétaire d'un vélo confié | Nom oui |
| Téléphone, e-mail | Prévenir d'un retour de prêt, d'un vélo réparé | Non |
| Adresse | Seulement si utile (convention de prêt, reçu) | Non |
| Qualités (adhérent, emprunteur, donateur…) | Savoir à quel titre la personne est connue ; régler la durée de conservation | Non |
| Notes | Informations pratiques ; **ne jamais y écrire de donnée sensible** (santé, opinions…) | Non |
| Date d'information de la personne | Preuve que la mention lui a été remise | Oui pour une personne |
| Prêts, dépôts, ventes, interventions | Suivi du matériel | — |

### Les comptes utilisateurs (bénévoles et responsables)

Identifiant, nom affiché, e-mail facultatif, mot de passe **haché** (jamais lisible), rôle, dates de connexion. Les adresses IP ne servent qu'à bloquer les essais de mot de passe et les demandes de lien « Mot de passe oublié » répétés, et sont effacées après 30 jours. Un lien « Mot de passe oublié » n'est conservé que sous forme d'empreinte, avec l'adresse IP de la demande, 30 jours au plus ; le lien est effacé de la boîte d'envoi dès que le courriel est parti. Chaque changement de mot de passe envoie une alerte (date et heure, sans lien ni mot de passe) à l'adresse du compte. Quand un administrateur crée un compte par **invitation**, la personne reçoit son identifiant et un lien valable 7 jours ; tant qu'elle ne l'a pas utilisé, le portail garde l'empreinte du lien et sa date (sans adresse IP), pour que l'administrateur voie que l'invitation attend.

### Applications connectées (Nextcloud…)

Quand un membre se connecte à une application connectée avec son compte du portail, le portail transmet à cette application : un identifiant opaque propre à l'application, son nom affiché, son e-mail s'il en a un, et ses groupes (rôle et groupes libres, phase 25). Rien d'autre. À la désactivation ou l'anonymisation du compte, le portail demande à l'application de fermer ses sessions ; la suppression du compte côté application reste à faire par son administrateur. Ce que l'application conserve ensuite (compte, messages) relève de son propre traitement et doit figurer au registre.

### Messagerie (Nextcloud Talk)

Les notifications publiées dans Talk (objets confiés) ne contiennent ni nom ni coordonnées : le code de l'objet, sa désignation et le lien vers sa fiche, consultable seulement avec un compte du portail. Évitez donc de mettre un nom de personne dans la désignation d'un objet. La boîte d'envoi du portail est purgée après 30 jours ; les messages publiés vivent ensuite dans Nextcloud, sous sa propre politique de conservation.

### Courriels

Quand l'administrateur active l'envoi des courriels (Paramètres généraux → Courriels), certains modules préviennent les personnes par courriel (demande de vêtements, retour à valider, prêt en retard). Le message part vers l'adresse du compte de la personne, par le serveur choisi par l'administrateur (son hébergeur ou sa messagerie, qui le traite sous sa propre politique). Le portail garde le destinataire, le sujet et le texte dans sa boîte d'envoi **30 jours au plus** ; l'écran d'administration ne montre l'adresse qu'en partie. Le mot de passe du serveur est conservé chiffré.

### Encaissements (module Caisse)

Un encaissement garde le nom de la personne qui paie, sauf pour un don anonyme. C'est une **pièce comptable** : elle ne se supprime pas, et elle se conserve 10 ans. L'**anonymisation** d'un tiers garde le montant et la date, mais remplace le nom. Seuls la personne qui a saisi l'encaissement et les gestionnaires voient les encaissements. Les exports CSV sont réservés aux gestionnaires.

### Comptabilité (Paheko)

Quand la passerelle est activée, chaque encaissement devient une écriture dans **Paheko**, hébergé par l'association. Le libellé de l'écriture contient la nature et le nom de la personne qui paie (« Cotisation — Marc Lemoine »), sauf pour un don anonyme. Ces écritures relèvent de la comptabilité et de ses durées de conservation. L'anonymisation d'une personne dans le portail ne modifie pas Paheko : il faut l'y faire à part. Le mot de passe d'API est conservé chiffré.

### Adhésions (module Adhérents)

Pour chaque adhérent, le portail garde ses adhésions : dates, tarif, montant et pièce de caisse. Les bénévoles voient la liste des adhérents et leur statut. L'export est réservé aux gestionnaires. Ce sont des données comptables : elles se conservent comme les encaissements. L'anonymisation remplace le nom et garde les dates et les montants.

### Annuaire des membres

Une personne n'y figure qu'avec **son accord**. Elle le donne elle-même depuis son compte, ou un gestionnaire le recueille, en notant la date et la manière (formulaire papier…). Cet accord couvre aussi sa photo. La personne choisit ce qu'elle montre : nom réduit à l'initiale, groupes, e-mail et téléphone, rien par défaut pour ces deux derniers. L'annuaire n'est visible que des comptes Bénévole et plus, **jamais en public**. **Retirer son accord** efface aussitôt la fiche et la photo. Une personne anonymisée disparaît de l'annuaire, et sa fiche est effacée dans l'heure. La photo d'annuaire est ré-encodée, sans EXIF ni GPS.

### Vestiaire des enfants (module Blobora: Vestiaire des enfants)

Depuis la version 1.2.0, les **enfants** (prénom, date de naissance, comptes rattachés) sont ceux du module **Famille** (voir « Enfants » ci-dessous) : la reprise copie dans Famille les enfants enregistrés auparavant dans le vestiaire, puis vide ses anciennes fiches ; le journal ne garde que des identifiants. Un compte ne voit que les vêtements des enfants qu'il voit dans Famille. Ces informations ne sont visibles que des comptes connectés du portail, **jamais en public** ; la consultation publique, désactivée par défaut, ne montre qu'une fiche minimale du vêtement (photo, nom ou catégorie, taille, couleur), sans enfant, foyer ni historique. Les photos sont ré-encodées sans métadonnées ; photographiez le vêtement seul, sans l'enfant. Archiver un enfant (dans Famille) le retire des choix ; ses vêtements et leur historique restent tant qu'ils ne sont pas supprimés de la corbeille, et un enfant qui a des vêtements ne peut pas être supprimé.

### Enfants (module Blobora: Famille)

Le module Famille tient la liste commune des **enfants** du portail, utilisée par les modules familiaux. Pour chaque enfant : son **prénom**, et si on les indique sa **date de naissance** (pour afficher l'âge), une couleur de repère et une **photo** ; les comptes des adultes qui lui sont rattachés ; éventuellement le compte qu'il utilise lui-même. Finalité : proposer l'enfant dans les modules familiaux sans le ressaisir.

- **Visibilité** : seulement les comptes rattachés à l'enfant, son propre compte et les gestionnaires. Jamais de consultation publique ni d'API publique ; la photo n'est servie qu'à ces comptes et elle est ré-encodée sans métadonnées (dont la position GPS).
- **Journal** : l'enfant y est désigné par un identifiant (`E-12`), jamais par son prénom ni sa date de naissance.
- **Suppression** : archiver un enfant le retire des choix des modules. La mise à la corbeille, puis la suppression définitive par un gestionnaire, effacent sa fiche, sa photo, ses rattachements et le lien avec son compte ; elle est refusée tant qu'un module l'utilise encore. Un compte anonymisé perd ses rattachements.

### Jouets (module Blobora: Coffre à jouets)

Le Coffre à jouets tient l'inventaire des jouets de la famille, rangés dans le coffre de chaque enfant. Pour chaque jouet : son nom, ses caractéristiques, ses photos, son prix et sa valeur si on les indique, et les **proches qui l'ont offert** (nom et prénom, enregistrés comme personnes du portail avec la case « personne informée ») avec leur part du prix. Finalité : suivre les jouets, ce qu'ils ont coûté et qui les a offerts.

- **Visibilité** : comptes connectés seulement. Les **montants** (prix, valeurs, parts des proches, prix de vente) sont réservés aux rôles [[contributeur]] et au-dessus : un compte Lecteur (par exemple celui d'un enfant) ne les voit nulle part, ni dans la recherche. Depuis la version 1.3.0, un jouet peut être « proposé au public » : si un administrateur ouvre la consultation publique et la publication des jouets proposés, n'en sont montrés que la photo principale, le nom, la catégorie et l'état — jamais de montant, de coffre, d'enfant, de proche, de note ni de prêt.
- **Photos** : ré-encodées sans métadonnées (dont la position GPS). Photographiez le jouet seul, pas l'enfant.
- **Prêts** : l'emprunteur est une personne du portail ; seuls les rôles qui prêtent voient à qui un jouet est prêté. Le rappel des retards est envoyé au compte qui a enregistré le prêt, jamais à l'emprunteur.
- **Journal** : les proches et les emprunteurs y sont désignés par un identifiant (`T-12`), jamais par leur nom.
- **Suppression** : la corbeille puis la suppression définitive par un gestionnaire effacent la fiche, ses médias, son historique et ses proches. Un proche reste une personne du portail : son anonymisation suit les règles des tiers (retardée tant qu'un jouet lui est prêté).

### Maison & Patrimoine (module Blobora: Maison & Patrimoine)

Le module garde la mémoire des travaux de la maison : chantiers, jalons, photos, coûts, équipements, garanties, entretiens et interventions, frais fixes, tarifs de l'énergie, crédit immobilier, compteurs et relevés, sinistres et journal de la maison. Il contient peu de données personnelles : les **artisans, fournisseurs et organismes** (personnes ou organisations du portail) rattachés à un devis, une facture, un paiement, une aide, une intervention, un frais fixe, un tarif ou un crédit, et le compte qui a saisi chaque fiche. Finalité : suivre les travaux et leurs coûts.

- **Visibilité** : comptes connectés seulement, aucune page publique. Les **montants** (coût d'une intervention compris), les tiers rattachés aux lignes de coût et les références sont réservés aux gestionnaires et aux administrateurs ; ils ne sont envoyés à aucun autre compte, ni dans la recherche, ni dans l'historique. L'**intervenant** d'une intervention n'est montré qu'aux comptes qui peuvent consulter les tiers. Les **frais fixes**, les **tarifs** et les **crédits** (échéanciers compris), libellés compris, ne sont montrés qu'aux gestionnaires et aux administrateurs. Titres, descriptions, commentaires, motifs, légendes, numéros de série et **cahiers des charges** sont visibles de tous les membres, comme les **relevés de compteurs** et les consommations en volume, qui renseignent sur la présence au domicile ; leur valeur en euros est réservée aux gestionnaires et aux administrateurs. Les **sinistres** (circonstances, pièces, photos, état) et le **journal de la maison** (avec le nom de l'auteur de chaque entrée) sont visibles de tous les membres ; le **suivi d'assurance** d'un sinistre (numéro de dossier, expertise, dépenses, indemnisations) est réservé aux gestionnaires et aux administrateurs.
- **Photos** : ré-encodées sans métadonnées (dont la position GPS) et servies aux seuls comptes connectés. Elles sont visibles de tous les membres : ne photographiez ni devis, ni facture, ni document personnel.
- **Journal** : les tiers y sont désignés par un identifiant (`T-12`), jamais par leur nom.
- **Suppression** : la corbeille puis la suppression définitive par un gestionnaire effacent le chantier, ses jalons, ses photos, ses comparaisons, ses interventions et ses lignes de coût ; celle d'un équipement efface ses garanties, ses entretiens, ses interventions et leurs photos ; celle d'un frais fixe efface ses montants, celle d'un crédit ses échéanciers ; celle d'un sinistre efface ses photos et son suivi d'assurance, celle d'une entrée du journal de la maison ses photos. Une entrée du journal de la maison est modifiée par son seul auteur ; elle reste après la désactivation de son compte, et l'anonymisation du compte en retire le nom. Le cahier des charges et ses rubriques partent avec leur chantier. Le fichier d'un échéancier ou de relevés importés n'est jamais conservé : seules les lignes lues sont enregistrées. Un relevé se retire un par un ; un compteur sans relevé se supprime. L'anonymisation d'un tiers est retardée tant qu'un chantier non terminé compte une ligne à son nom ou qu'un frais fixe non résilié ou un crédit non remboursé est à son nom.

### Vie scolaire (module Blobora: Vie scolaire)

Le module Vie scolaire suit la scolarité des enfants de la famille : année, niveau, classe, établissement et enseignant ; emploi du temps de la semaine ; devoirs, fournitures à prévoir et signalements (professeur absent, cours annulé…). Ces données concernent des **mineurs** : l'emploi du temps et l'établissement disent où se trouve un enfant à une heure donnée. Finalité : organiser la semaine de la famille.

- **Visibilité** : comptes connectés seulement, **aucune page publique**, aucun export. Chacun ne voit que les enfants que le module Famille lui rend visibles (parents rattachés, compte de l'enfant, gestionnaires) ; ailleurs, l'enfant n'apparaît nulle part, ni dans la recherche, ni dans l'accueil.
- **Compte de l'enfant** : il voit son planning et ses devoirs et peut seulement cocher « Fait ». L'accès des comptes en lecture aux liens scolaires (depuis la version 1.2.0), bulletins et notes des parents (versions suivantes) se règle enfant par enfant et reste fermé par défaut.
- **Liens scolaires** : titre, adresse `https` et renvoi vers une entrée du fichier KeePass de la famille. Le portail **ne stocke aucun identifiant ni mot de passe** ; le formulaire et l'aide rappellent de n'en écrire aucun, mais le portail ne peut pas détecter une erreur de saisie. Le lien s'ouvre dans un nouvel onglet sans transmettre l'adresse du portail (`noreferrer`).
- **Sorties scolaires** (depuis la version 1.3.0) : date, horaires, lieu, matériel et coût indicatif, rattachés à l'inscription de l'enfant et supprimés avec elle. La **réponse d'accompagnement** de chaque parent (Disponible, Confirmé, Indisponible) n'est montrée qu'aux parents rattachés à l'enfant ; le journal note qu'une réponse a été donnée, sans la valeur. Le rappel de la veille cite le titre, les horaires et le matériel de la sortie, sans le lieu.
- **Photos de classe** (depuis la version 1.5.0) : image, titre, date et enfants de la famille présents. Les **camarades** et les **adultes de l'école** qui ne sont pas des personnes du portail (ATSEM, AESH…) sont identifiés par leur prénom et, au choix, leur nom, **sans aucune coordonnée** ; ils ne sont pas des tiers. Un réglage n'affiche que « Prénom N. », partout, recherche comprise. L'image n'est **jamais publique** : le module vérifie à chaque affichage que le compte voit un des enfants de la photo et la sert sans cache partagé ; ses métadonnées (dont la position GPS) sont retirées à l'envoi. Le journal ne garde aucun nom de camarade. Image, repères et noms sont effacés avec la photo supprimée définitivement, ou quand plus aucune inscription ne la porte. L'aide et la fiche rappellent de ne pas diffuser les photos de classe hors de la famille.
- **Souvenirs de sorties** (depuis la version 1.4.0) : photos, récit et mots d'enfants d'une sortie passée. Les photos peuvent montrer d'autres enfants : elles ne sont **jamais publiques** ; le module vérifie à chaque affichage que le compte voit l'enfant et les sert sans cache partagé. Les métadonnées des images (dont la position GPS) sont retirées à l'envoi. Photos et fichiers sont effacés avec la sortie ou l'inscription supprimées définitivement. L'aide rappelle de ne pas diffuser hors de la famille des photos où figurent d'autres enfants.
- **Établissements et enseignants** : personnes ou organisations du portail (information, conservation, export et anonymisation suivent les règles des tiers) ; leur fiche indique les inscriptions liées, sans le prénom des enfants.
- **Rappel de la veille** : un courriel par jour au plus, aux parents rattachés qui ne l'ont pas coupé ; il ne contient que les prénoms, la date et les fournitures — ni classe, ni établissement, ni enseignant. Une copie d'essai du portail n'envoie rien.
- **Mots de passe** : le portail n'enregistre aucun identifiant d'espace numérique de travail ni aucun mot de passe.
- **Journal** : les inscriptions y sont désignées par leur code, l'accès de l'enfant par son identifiant.
- **Suppression** : la corbeille puis la suppression définitive par un gestionnaire effacent l'inscription, son emploi du temps, ses devoirs, ses fournitures et ses signalements ; le journal garde la trace des opérations. Un enfant qui a une inscription ne peut pas être supprimé du module Famille.


Depuis la version 1.1.0, quand un module fournit l'**hébergement de l'enfant** (contrat du noyau, ADR 0061), les vues du jour indiquent où dort l'enfant (« chez Papa »). Vie scolaire **n'enregistre** pas cette information : elle est lue à chaque affichage, avec la même visibilité que les enfants, et n'apparaît dans aucun courriel.

### Coparentalité (module Blobora: Coparentalité)

Le module enregistre les règles de résidence d'un enfant, les heures et lieux de passage, les zones et périodes de vacances, les compteurs annuels ainsi que les propositions ponctuelles d'échange et leurs décisions. Ces informations décrivent les habitudes de présence d'un mineur et les arrangements de ses parents.

- **Visibilité** : seuls les comptes parents rattachés à l'enfant et les gestionnaires autorisés consultent les négociations. L'accès du compte propre de l'enfant au planning peut être ouvert par les parents; il est fermé par défaut et n'inclut jamais les propositions ni leurs notes.
- **Décisions** : proposer, contre-proposer, accepter et refuser est réservé aux parents rattachés. Le calendrier ne reçoit une exception qu'après acceptation. Les notes de proposition sont privées à ces parents et ne sont pas copiées au journal; le journal ne conserve que l'action, l'identifiant de proposition, l'enfant par identifiant et la version du planning.
- **Exports et services externes** : les documents sont générés uniquement après action du parent. Aucun calendrier n'est publié et aucun service externe ne reçoit les informations.
- **Données** : le nom affiché des parents, les plages de garde, les motifs facultatifs et les décisions sont des données personnelles. Ne saisissez pas de détail médical, juridique ou autre donnée sensible dans les notes.
### Vérification des versions disponibles

Une fois par jour, le portail télécharge le catalogue des versions du projet (`blobora.geekmag.fr`, puis GitHub en secours). Aucune donnée du portail n'est envoyée ; ces serveurs voient seulement l'adresse IP du serveur, comme pour toute page web. La vérification se coupe dans la configuration (`'mises_a_jour' => ['verifier' => false]`).

### Les photos

Les photos d'objets sont réduites et débarrassées de **toutes leurs métadonnées** (dont la position GPS) dès leur envoi. Évitez de photographier des personnes.

### Le journal

Le journal garde l'historique des opérations (qui a fait quoi, quand). Il **ne recopie pas** les coordonnées des personnes : un tiers y est désigné par son numéro (« T-12 ») et l'on y note qu'une coordonnée a changé sans en garder la valeur. L'anonymisation d'un tiers ne laisse donc aucune donnée personnelle dans le journal.

### Protection

Mots de passe hachés, connexion chiffrée (HTTPS) recommandée, droits par rôle vérifiés par le serveur (un lecteur ne voit pas les tiers), fichiers et configuration hors de la partie publique du site, sauvegardes à protéger comme la base elle-même (voir `INSTALLATION.md`).

---

## 2. Les droits des personnes, dans le portail

| Droit | Où | Qui |
|---|---|---|
| **Information** | Case « La personne a été informée de l'usage de ses données », obligatoire à la création d'une personne | Bénévole |
| **Accès et portabilité** | Fiche du tiers → **Exporter ses données** : un fichier JSON avec la fiche, ses qualités, ses prêts, dépôts, interventions et l'historique | Gestionnaire |
| **Rectification** | Fiche du tiers → Modifier | Bénévole |
| **Effacement** | Fiche du tiers → **Anonymiser** (irréversible) : nom remplacé par « Tiers anonymisé #n », coordonnées effacées ; prêts et historique restent cohérents | Gestionnaire |
| **Limitation de la durée** | **Tiers à anonymiser** (menu Tiers) : ceux qui ont dépassé leur durée de conservation | Gestionnaire |

Chaque export et chaque anonymisation est noté au journal.

### Durées de conservation

Réglées dans **Paramètres → Données personnelles**, par qualité (1, 2, 3, 5 ou 10 ans), **3 ans par défaut** après la dernière interaction (prêt, dépôt, achat…). Un tiers qui a plusieurs qualités suit la plus longue. Exemple : 10 ans pour un donateur qui a reçu un reçu fiscal (obligation comptable), 3 ans pour un emprunteur.

Le portail **propose** l'anonymisation ; il ne la fait pas seul. Un tiers dont la durée est écoulée mais qui a encore un prêt en cours, un vélo confié pas rendu, une intervention ouverte ou un compte actif est mis de côté jusqu'à la fin de cet engagement. Un rappel s'affiche sur l'accueil des gestionnaires.

---

## 3. Modèle de mention d'information

> À remettre (papier, affichage à l'atelier ou message) à chaque personne enregistrée.

**Vos données personnelles à [NOM DE L'ASSOCIATION]**

[NOM DE L'ASSOCIATION], association loi 1901, [ADRESSE], enregistre vos nom, prénom et, si vous les donnez, vos téléphone, e-mail et adresse, ainsi que les prêts, dépôts, dons, achats et réparations qui vous concernent.

- **Pourquoi ?** Pour gérer le prêt et la réparation de vélos et de matériel, les dépôts, les dons et les ventes, et vous contacter à leur sujet.
- **Sur quelle base ?** L'exécution de l'engagement que vous prenez avec nous (prêt, dépôt, réparation) et l'intérêt légitime de l'association à suivre son matériel.
- **Qui les voit ?** Seuls les bénévoles et responsables de l'association habilités. Elles ne sont ni vendues, ni transmises, ni utilisées pour de la publicité.
- **Combien de temps ?** [3 ans] après votre dernier échange avec nous ([10 ans] pour les donateurs ayant reçu un reçu fiscal), puis elles sont anonymisées.
- **Vos droits :** accès, rectification, effacement, limitation et opposition. Écrivez à [ADRESSE E-MAIL OU POSTALE]. Vous pouvez aussi saisir la CNIL (www.cnil.fr).

---

## 4. Modèle de fiche du registre des traitements

| Rubrique | Contenu (à compléter) |
|---|---|
| Responsable du traitement | [NOM DE L'ASSOCIATION], représentée par [PRÉSIDENT·E], [ADRESSE], [CONTACT] |
| Nom du traitement | Gestion du matériel de l'association (prêts, dépôts, réparations, dons, ventes) — logiciel Blobora |
| Finalités | Suivi des objets et pièces ; prêts et réservations ; vélos confiés en réparation ; dons et ventes ; contact des personnes concernées |
| Base légale | Exécution d'un contrat (prêt, dépôt, réparation) ; intérêt légitime (traçabilité du matériel) |
| Personnes concernées | Adhérents, emprunteurs, donateurs, acheteurs, propriétaires de vélos confiés, partenaires et fournisseurs (personnes physiques) ; bénévoles utilisateurs du portail |
| Données | Identité (nom, prénom) ; coordonnées (téléphone, e-mail, adresse, facultatifs) ; qualités ; historique des prêts, dépôts, interventions, dons et ventes ; pour les utilisateurs : identifiant, rôle, dates de connexion |
| Données sensibles | Aucune (consigne : ne rien en noter dans les champs libres) |
| Destinataires | Bénévoles et responsables habilités de l'association ; hébergeur [NOM] (sous-traitant technique) |
| Transferts hors UE | Aucun [à vérifier selon l'hébergeur] |
| Durées de conservation | [3 ans] après la dernière interaction par défaut, réglables par qualité ; anonymisation proposée ensuite ; tentatives de connexion : 30 jours ; corbeille : [30 jours] |
| Sécurité | Accès par compte personnel et rôle ; mots de passe hachés ; HTTPS ; photos sans métadonnées ; journal sans coordonnées ; sauvegardes protégées |

---

Pour toute question technique sur le logiciel : https://github.com/Geekmagfr/Blobora-Portal.
