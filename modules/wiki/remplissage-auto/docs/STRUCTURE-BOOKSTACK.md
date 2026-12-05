# Structure cible BookStack

Livre : **Restauration du Goupil G3**

Chapitres créés automatiquement à partir des dossiers de `pages/` :

| Dossier | Chapitre BookStack |
|---|---|
| `00-pilotage` | 00 Pilotage |
| `01-identification` | 01 Identification |
| `02-documentation` | 02 Documentation |
| `03-etat-initial` | 03 Etat initial |
| `04-travaux` | 04 Travaux |

Le nom est dérivé du nom de dossier. Pour modifier l'intitulé final, adapter `slug_to_title()` dans le script ou ajouter ultérieurement un fichier de mapping explicite.

Le script utilise les endpoints BookStack `POST /api/chapters`, `POST /api/pages` et `PUT /api/pages/{id}`. Vérifier les schémas exacts exposés par **votre instance** à `/api/docs` avant le premier import réel : la documentation locale est la référence pour la version installée.

La synchronisation des pièces jointes et des images est volontairement non activée dans cette première version. Les pièces jointes BookStack sont liées à une page et soumises à ses permissions ; valider le mécanisme d'upload de votre version avant de l'automatiser.
