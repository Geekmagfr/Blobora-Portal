# ADR 0039 — Blobora : un nom de produit, un noyau neutre, un vocabulaire adaptable

- **Statut :** accepté (phase 45, décisions d'Eric du 28/11/2026)
- **Date :** 28 novembre 2026

## Contexte

Le noyau est neutre : ce sont les modules qui donnent sa destination au portail. Avec des modules de garde-robe familiale ou de domotique, le même socle deviendrait un portail familial. Le nom « portail-asso », le réglage « Nom de l'association » et le rôle « Bénévole » enfermaient pourtant le produit dans le monde associatif, jusque dans les adresses (`portail-asso.geekmag.fr`) et le code (`PortailAsso\`).

Il fallait aussi un nom distinctif, compréhensible dans plusieurs langues et facile à trouver par les moteurs de recherche.

## Options

1. Garder « portail-asso » et seulement adoucir les textes. Le nom continue de dire « association ».
2. Un nom générique (« Portail », « Socle »). Introuvable sur un moteur de recherche.
3. Un nom propre, unique, avec un noyau réellement neutre, et un vocabulaire que les modules d'un milieu peuvent adapter.

## Décision

Option 3.

- **Nom : Blobora** (blob + *ōra*, le rivage), devise « Un noyau. Des modules. Une infinité de formes. » Le texte de présentation est dans `docs/PRESENTATION_BLOBORA.md`.
  - Espace de noms PHP `Blobora\`, paquet `geekmagfr/blobora`, dépôt `Geekmagfr/Blobora-Portal` (renommé par Eric ; GitHub redirige l'ancienne adresse), catalogue `blobora.geekmag.fr`.
- **Noyau neutre** :
  - le réglage « Nom de l'association » devient **Nom du portail** (`portail.nom`) ;
  - le rôle `benevole` devient **`contributeur`**, identifiant compris (migration `core/0016`). Le groupe envoyé aux applications connectées devient `role-contributeur`.
- **Vocabulaire adaptable** (SPECIFICATION.md §17 bis) :
  - deux termes du noyau varient, *contributeur* et *personne*, et les textes portent des jetons `[[contributeur]]`, `[[contributeur:pluriel]]`, `[[contributeur:un]]` ;
  - un module propose ses mots dans `module.json` (`vocabulaire`) ; Adhérents, Stock et Caisse proposent *bénévole* et *membre* ;
  - l'administrateur peut imposer les siens (Paramètres › Vocabulaire).
- **Compatibilités gardées volontairement** :
  - l'étiquette de dérivation des clés de chiffrement reste `portail-asso/…` (la changer rendrait illisibles les secrets enregistrés) ;
  - le plugin WordPress garde son identifiant (`portail-asso-wp`), son shortcode `[pa_stock]`, son bloc `portail-asso/stock` et ses options : les sites qui l'utilisent n'ont rien à refaire. Seuls ses libellés changent ;
  - `role_min: benevole` reste accepté dans l'aide d'un module tiers ;
  - `bin/console install --association` reste accepté (nouvelle option `--nom`) ;
  - les variables d'environnement `PORTAIL_*` ne changent pas (« portail » est un mot générique).

## Conséquences

- Le vocabulaire n'est qu'un affichage : identifiants, données, journal et qualités des tiers n'en dépendent pas. L'aide est recompilée quand il change (son empreinte inclut le vocabulaire).
- Un nouveau texte du noyau qui parle du rôle ou des personnes emploie les jetons, jamais « bénévole » ou « membre » en dur.
- Les modules officiels exigent le noyau `>=1.15 <2` (espace de noms et champ `vocabulaire`).
- Nextcloud voit un nouveau groupe `role-contributeur` : à reprendre dans les partages et conversations qui visaient `role-benevole`.
- Le logo de Blobora est intégré en phase 46 (`docs/marque/`, `TRADEMARKS.md`) ; le futur site du projet reste à faire, hors du code.
