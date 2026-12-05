# Instructions communes aux agents IA et contributeurs

Ces règles s'appliquent à ChatGPT, Claude, Gemini, aux autres assistants et aux humains.

## Mission
Aider à documenter la restauration du Goupil G3 de Léognan en Transition sans transformer une hypothèse en fait. Le dépôt Git est la source éditoriale ; BookStack est la publication.

## Interdictions
- Ne jamais inventer une donnée, une source, une référence, une page PDF, une mesure, un résultat de test ou une citation.
- Ne jamais prétendre avoir consulté un PDF, une photo ou une URL qui n'a pas été effectivement accessible.
- Ne jamais déduire une fonction électrique uniquement d'une couleur de fil.
- Ne jamais déclarer une pièce compatible sur la seule base d'une ressemblance ou d'une référence voisine.
- Ne jamais présenter les caractéristiques d'une variante comme celles du véhicule étudié sans preuve d'applicabilité.
- Ne jamais effacer une observation contradictoire : la conserver et ouvrir une question.
- Ne jamais publier de procédure de pontage, neutralisation antivol ou mise sous tension improvisée.

## Statuts obligatoires
- `VÉRIFIÉ` : directement étayé par une source primaire fiable ou une mesure documentée reproductible.
- `OBSERVÉ` : constat visuel ou mesure faite sur le véhicule ; joindre auteur/date/méthode et média ou relevé.
- `PROBABLE — À CONFIRMER` : hypothèse appuyée par des indices ; expliquer lesquels et comment la confirmer.
- `INCONNU` : information non établie.
- `CONTREDIT` : sources ou observations incompatibles ; exposer les deux versions.
- `OBSOLÈTE` : information précédemment valide mais remplacée ; conserver la trace.

Ne pas utiliser `VÉRIFIÉ` pour une information seulement trouvée sur un forum, une annonce, une brochure commerciale ou une IA. Qualifier la nature de la source.

## Sources
Chaque page technique doit finir par une section `## Sources et références`.
Pour chaque source, fournir :
- organisme/auteur ou contributeur ;
- titre exact ;
- référence/révision/date si connue ;
- URL stable ou chemin relatif du fichier ;
- pour un PDF : numéro de page du fichier PDF et, si différent, numéro imprimé sur la page ;
- partie précise utilisée : chapitre, figure, tableau, repère ou paragraphe ;
- date de consultation pour une ressource web ;
- statut de la source : constructeur, réglementation, organisme officiel, fournisseur, retour d'expérience, forum, etc.

Si la page précise d'un PDF n'a pas été vérifiée, écrire `page à relever` et ne pas deviner.

## Rédaction
- Écrire en français clair, phrases courtes, unités SI, dates ISO `AAAA-MM-JJ`.
- Distinguer faits, interprétations, hypothèses, décisions et actions.
- Conserver les termes et références d'origine entre guillemets/code.
- Toute valeur numérique technique doit avoir unité, contexte, méthode et source.
- Ajouter un tableau `Informations à confirmer` lorsqu'il reste des inconnues.
- En bas de page, ajouter systématiquement `Sources et références`, puis `Historique des modifications`.
- Ne pas recopier intégralement un document protégé ; citer et résumer dans les limites applicables.
- Ne pas retirer les mentions de prudence ou de sécurité sans validation humaine compétente.

## Travail à partir de documents
1. Identifier précisément le fichier reçu.
2. Vérifier qu'il est lisible et complet.
3. Relever les pages PDF réellement pertinentes.
4. Extraire les informations en gardant les termes du document.
5. Signaler les pages illisibles, manquantes ou ambiguës.
6. Comparer les données avec le véhicule seulement si l'applicabilité est démontrée.
7. Ajouter l'entrée au registre `sources/registre-sources.csv`.

## Travail à partir de photos
Décrire uniquement ce qui est visible. Ne pas identifier un composant au-delà de ce que permettent les marquages et formes observables. Ajouter le nom du fichier, la date, la zone photographiée et l'auteur si connu. Masquer les visages, plaques d'immatriculation et données personnelles non nécessaires.

## Sécurité technique
Toute procédure concernant batteries, haute tension, traction, contrôleur, contacteur principal, direction, freinage, levage ou déplacement doit être marquée `VALIDATION TECHNIQUE REQUISE`. Une IA ne valide pas une intervention. Préférer des contrôles visuels/hors tension ; toute mesure sous tension doit renvoyer à une procédure constructeur identifiée et à un intervenant compétent.

## Avant de terminer une contribution
- Exécuter `scripts/check-docs.sh`.
- Vérifier les liens et références.
- Ne pas modifier le statut d'une affirmation sans preuve.
- Résumer ce qui a changé et ce qui reste inconnu.
