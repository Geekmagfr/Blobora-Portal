# MODULE.md — Vie scolaire (`sco`, préfixe SCO)

**Version :** 1.6.0 (SCO-10, noyau ≥ 1.48) · **Dépend de :** aucun module · **Code :** `src/Modules/Sco/` · **Tables :** `sco_*` (`DATABASE.md` §25)
Rôle : suivi de la scolarité des enfants de la famille — années, classes, emploi du temps, devoirs, fournitures, professeurs absents, rappel la veille ; puis liens scolaires, bulletins, photos de classe et sorties. Spéc. : `SPECIFICATION.md` (ce dossier). Origine : idée ID-49.

## Expose au noyau (SCO-02)
- **Espace** « Vie scolaire » (`/vie-scolaire`, puis `/aujourdhui`, `/demain`, `/semaine`, `/devoirs`, `/inscriptions/{code}`, `/fournitures`, `/signalements`, `/enfants/{id}/acces`, `/liens`, `/liens/{code}`, `/sorties`, `/sorties/{code}`, `/sorties/{code}/souvenir`, `/sorties/{code}/photos/{id}`, `/carnet`, `/photos-classe`, `/photos-classe/{code}`, `/photos-classe/{code}/reperes`, `/photos-classe/{code}/image`, `/exercices`, `/exercices/mathematiques/calcul-mental`) : Aujourd'hui, Demain, Semaine, Devoirs, Sorties (SCO-08) avec souvenirs et carnet de l'année (SCO-09), Photos de classe (SCO-07), Exercices (SCO-10 et SCO-11, calcul mental dans le navigateur, rien d'enregistré), Années et inscriptions, Liens (SCO-04) ; réglages dans *Administration → Vie scolaire* (`/admin/vie-scolaire`).
- **Permissions** `sco.*` : `consulter` (Lecteur) ; `creer`, `modifier`, `corbeille` ([[contributeur]]) ; `gerer` (Gestionnaire) ; `coffre` (Gestionnaire, SCO-06).
- **Accueil** : tuile du jour par enfant ; « À faire » (devoirs dus aujourd'hui ou demain, inscription manquante, sortie qui attend la réponse d'accompagnement du parent, photo de classe à identifier) ; actions rapides « Ajouter un devoir », « Ajouter une fourniture », « Signaler un professeur absent », « Ajouter une photo de classe » ; recherche globale limitée aux enfants visibles et, pour les liens, à la portée du compte (interrupteur « Liens scolaires » pour un Lecteur) ; les noms des photos de classe y sont cherchés tels qu'ils s'affichent.
- **Tâche planifiée** `sco.rappels` (15 minutes) : courriel de la veille aux parents, à l'heure réglée (18h00 par défaut) : sorties (SCO-08) et fournitures du lendemain.
- **Qualités des tiers** : Enseignant, Établissement. **Vocabulaire** : [[contributeur]] = « parent ».
- Corbeille des inscriptions (`sco.inscription`) des liens scolaires (`sco.lien`, SCO-04) et des sorties (`sco.sortie`, SCO-08) et des photos de classe (`sco.photo_classe`, SCO-07), démonstration, `LiensTiersInterface` (inscriptions d'un établissement ou d'un enseignant), `LiensEnfantsInterface` (inscriptions de l'enfant, qui empêchent sa suppression), listes de valeurs `sco.niveaux`, `sco.matieres`, `sco.fournitures` (`ReferencesListesInterface`). Les types de signalement sont fixes (énumération) ; les champs personnalisés sur l'inscription sont reportés.

- **Photos restreintes** (`photosRestreintes()`) : `sco.sortie` et `sco.photo_classe`, refusées par `/media/{uuid}`.

## Consomme du noyau
Policy et rôles, JournalWriter, TiersDepot, ListeDepot, ParametreDepot, `Courriels` (boîte d'envoi), planificateur, corbeille, démonstration, aide, **référentiel commun des enfants** (`EnfantsInterface`, fourni par Famille ; aucune dépendance déclarée : sans Famille, l'espace invite à l'activer). À venir : **hébergement de l'enfant** (`HebergementEnfantsInterface`, CORE-68, ADR 0061), documents PDF (CORE-65), coffre documentaire chiffré (CORE-67), photos (`PhotoService`, depuis SCO-09 : photos des souvenirs, `entite_type = 'sco.sortie'`, servies par le module). **Hébergement de l'enfant** (`HebergementEnfantsInterface`, CORE-68, ADR 0061, depuis SCO-03) : lecture seule, ligne omise sans fournisseur ou en cas d'erreur.

## Règles propres — arbitrées (Eric, 20/12/2026)
- Accès des Lecteurs réglable **par enfant** : liens, documents et notes privées fermés par défaut.
- Aucune carte intégrée : adresse en texte et lien externe.
- Hébergement par contrat du noyau seulement ; rien affiché sans fournisseur.
- Rappel la veille à heure réglable ; un courriel par jour et par parent au plus.
- **Aucun mot de passe dans le portail** : liens et renvois vers le fichier KeePass de la famille, qui peut être déposé dans le coffre du noyau sans être ouvert.
- Camarades sur les photos : nom complet par défaut, masquage partiel en réglage.

## Tenir ce fichier à jour
Dans la même PR que tout changement d'une déclaration de `Module.php` ou de `module.json` (route, permission, espace, tâche, service, dépendance, effet).
