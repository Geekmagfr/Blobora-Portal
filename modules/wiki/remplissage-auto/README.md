# Restauration du Goupil G3 — dépôt documentaire

Dépôt Git de référence pour préparer, vérifier, relire et publier la documentation de restauration du Goupil G3 de l'association **Léognan en Transition**.

Le dépôt est la source de vérité éditoriale. BookStack est la publication consultable par les bénévoles. Les modifications se font d'abord dans Git, puis sont publiées vers BookStack après validation.

## Principes non négociables

1. **Ne jamais inventer.** Ne pas compléter un numéro, une tension, une année, une référence de pièce, une fonction de fil ou une procédure par intuition.
2. **Tracer chaque affirmation technique.** Toute affirmation factuelle importante doit avoir une source précise.
3. **Séparer les niveaux de certitude.** Utiliser les statuts `VÉRIFIÉ`, `OBSERVÉ`, `PROBABLE — À CONFIRMER`, `INCONNU`, `CONTREDIT` ou `OBSOLÈTE`.
4. **Citer les PDF avec leurs pages.** Indiquer le nom exact du document, sa révision si connue, et les pages PDF (et pages imprimées si différentes).
5. **Ne pas confondre les variantes.** Une information de gamme ou d'un autre G3 n'est pas automatiquement applicable au véhicule de l'association.
6. **Pas de manipulation dangereuse par déduction.** Pas de pontage de Neiman, neutralisation antivol, alimentation directe d'un contrôleur, essai de déplacement ou intervention sur batteries sans procédure constructeur validée et personne compétente.
7. **Relecture humaine obligatoire.** Une IA peut proposer, extraire et contrôler ; elle ne valide pas seule une donnée technique ou une procédure.

## Démarrage rapide

```bash
cp config/bookstack.env.example config/bookstack.env
chmod 600 config/bookstack.env
# Renseigner l'URL, le jeton API et l'identifiant du livre BookStack.
./scripts/bookstack-import.sh --dry-run
./scripts/bookstack-import.sh
```

Dépendances du script : `bash`, `curl`, `jq`, `sha256sum`. Le mode réel modifie BookStack : effectuer une sauvegarde et valider le `--dry-run` avant le premier import.

## Arborescence

- `pages/` : pages Markdown destinées à BookStack, rangées par chapitre.
- `sources/` : inventaire et fichiers de référence. Les documents tiers ne sont pas inclus par défaut ; voir `sources/README.md`.
- `media/` : photographies et schémas produits par l'association, avec légendes et identifiants.
- `templates/` : modèles de pages, observations, essais et demandes externes.
- `protocol/` : règles de documentation et consignes pour les IA.
- `scripts/` : import et contrôles automatiques.
- `.github/` : modèles de contribution et vérifications.
- `config/` : exemples de configuration ; aucun secret ne doit être commité.

## Workflow de contribution

1. Créer une branche `docs/<sujet>` ou `fix/<sujet>`.
2. Ajouter ou modifier une page et mettre à jour le registre des sources.
3. Exécuter `./scripts/check-docs.sh`.
4. Ouvrir une Pull Request avec le modèle fourni.
5. Faire relire par un bénévole référent. Les sujets sécurité/électricité/freinage/direction exigent une validation humaine compétente.
6. Après fusion dans `main`, lancer l'import BookStack en mode simulation, puis en mode réel.

## Synchronisation BookStack / Git

La synchronisation bidirectionnelle contrôlée est prioritaire. Git conserve l'historique et la validation ; BookStack est l'interface de lecture et de contribution.

```bash
scripts/bookstack-sync.sh status
scripts/bookstack-sync.sh pull
# Relire les exports dans sync-inbox/, reporter manuellement les changements acceptés dans pages/ et créer un commit.
scripts/bookstack-sync.sh push --dry-run
scripts/bookstack-sync.sh push
```

- `pull` exporte les changements BookStack dans `sync-inbox/` sans écraser les pages Git.
- `push` bloque si le contenu distant a changé depuis la dernière empreinte enregistrée.
- Les suppressions, renommages et créations automatiques ne sont pas activés.
- Le format de réponse API (champ `markdown`) doit être vérifié sur l'instance BookStack réelle avant production.
- `.bookstack-state.json` est local, ignoré par Git et doit être sauvegardé de manière sécurisée.

L'ancien `bookstack-import.sh` est conservé pour l'initialisation du livre et la création des chapitres/pages. Ne pas l'utiliser pour mettre à jour des pages déjà éditées directement dans BookStack sans sauvegarde et comparaison préalable.

## Médias et tableau de bord

Les tâches de téléversement des PDF/images et de liaison aux pages sont détaillées dans `docs/PLAN-EVOLUTIONS-SYNCHRO.md`. À ce stade, le dépôt inventorie les médias mais ne téléverse pas encore automatiquement les pièces jointes.

Le suivi opérationnel est structuré dans `project/actions.csv`, `project/pieces.csv` et `project/contacts.csv`. Générer le tableau de bord Markdown avec :

```bash
scripts/build-dashboard.sh
```

La page générée est `pages/00-pilotage/00-tableau-de-bord.md`.

## État de départ

La page `pages/01-identification/01.4-neiman-diagnostic.md` reprend les éléments discutés à ce jour. Les fonctions des fils rouge, orange, jaune et jaune/vert restent **non confirmées**. Les références et hypothèses non établies sont explicitement marquées.

## Licence et confidentialité

Définir une licence après décision de l'association. Avant publication publique, vérifier les droits de diffusion des catalogues, schémas, photos et documents récupérés. Ne pas commiter de données personnelles, coordonnées privées, clés, secrets API ou documents confidentiels du constructeur.
