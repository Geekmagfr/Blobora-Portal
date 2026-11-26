# ADR 0026 — Navigation par espaces et accueil du portail déclarés par les modules

- **Statut :** accepté (maquettes validées par Eric le 26/11/2026), mis en œuvre en phase 27
- **Date :** 26 novembre 2026

## Contexte

Avec deux modules actifs (Stock, Messagerie), un seul menu de 17 entrées mélangeait le travail quotidien du Stock, la Messagerie et l'administration (Champs, Journal, Corbeille…). L'accueil du portail était le tableau de bord du Stock : le portail ressemblait à l'outil d'un seul module et un nouveau module n'y avait pas de place. Sur téléphone, le menu occupait tout le premier écran. Il n'y avait ni recherche globale ni fil d'Ariane, et le compte était noyé dans le menu.

Contrainte : le noyau ne nomme aucun module (ARCHITECTURE.md §2.1).

## Options

1. Réordonner et grouper le menu à plat par un champ « groupe » libre sur les entrées.
2. **Espaces déclarés par les modules** : chaque module déclare son espace (libellé, icône, ordre, page d'arrivée), ses entrées (dans l'espace ou en Administration) et ce qu'il apporte à l'accueil (« À faire », tuiles, actions rapides, sources de recherche). Le noyau assemble menu, accueil, Administration et recherche selon les droits.
3. Un accueil configurable par l'utilisateur (choix et ordre des blocs).

## Décision

Option 2. Contrat `ModuleInterface` étendu, avec des valeurs par défaut dans `ModuleAbstrait` (un module ancien continue de fonctionner) :

- `espace()` : libellé (et libellé court pour la barre du téléphone), icône, ordre, route d'arrivée, `externe` (l'espace ouvre une autre application : Talk). Sans route, la page d'arrivée est le **tableau de bord de l'espace** (`/espaces/{module}`, widgets du module) s'il en a, sinon la première entrée visible.
- `menu()` : une entrée peut porter `section = 'administration'` (avec `resume`, `icone`, `prefixe`) ; elle devient une carte de la page **Administration**, et toute page dont le chemin commence par `prefixe` s'y rattache (fil d'Ariane, menu).
- `tuiles()` : widgets courts de l'accueil (chiffres clés de l'espace).
- `aFaire()` : sources « À faire » (`AFaireInterface`, éléments `ElementAFaire` avec urgence, étiquette, texte, lien, action). Le noyau garde au plus 3 éléments par source et 8 au total, triés par urgence.
- `actionsRapides()` : boutons de l'accueil et page « Ajouter » du téléphone.
- `recherches()` : sources de la recherche globale (`RechercheInterface`) ; un code complet qui désigne une seule fiche y conduit directement.

Le noyau fournit l'espace **Tiers**, la source « À faire » RGPD (tiers à anonymiser), la recherche des tiers, l'activité récente (journal, administrateurs) et les cartes d'administration du noyau. Le service `Navigation` construit pour chaque page : espaces visibles, espace et entrée courants (chemin, puis composant de la route), lien Administration, fil d'Ariane. La page Administration exige la nouvelle permission `core.administration.acceder` (Gestionnaire et plus) ; chaque carte garde sa propre permission.

Mise en page : en-tête (nom, recherche, menu du compte en `<details>`, sans script), colonne de navigation à partir de 48rem ; en dessous, barre du bas (Accueil, deux premiers espaces, Ajouter, Plus) et page **Plus** (`/menu`) qui déplie tout. Aucun JavaScript ajouté.

## Conséquences

- Un futur module (Adhérents, Dons) apparaît comme un espace, avec ses tuiles et ses « À faire », sans modifier le noyau.
- Toute requête d'accueil interroge les sources de chaque module : elles doivent rester légères (compteurs, quelques lignes) ; une source en erreur est ignorée et signalée, sans casser l'accueil.
- Masquer n'est pas protéger : chaque route continue de vérifier sa permission ; la navigation ne montre que les entrées autorisées.
- Option 3 (accueil personnalisable) reste possible plus tard au-dessus de ces déclarations.
- Les URL existantes ne changent pas ; seul le tableau de bord du Stock déménage de `/` vers `/espaces/stock`.
