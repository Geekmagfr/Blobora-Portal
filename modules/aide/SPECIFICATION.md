# modules/aide/SPECIFICATION.md — Cahier des charges : module Aide en ligne

**Projet :** portail-asso · **Module :** Aide (`aide`) · **Version du document :** 1.1 — 27 novembre 2026
**Statut :** validé le 27/11/2026 ; lot 1 livré en phase 36 (version 1.9.0), lots 2 et 3 à placer

> Ce document décrit le module Aide : ce qu'il fait, comment chaque composant y déclare son aide, et comment l'aide d'un module décoché disparaît. Il complète `SPECIFICATION.md` (noyau + Stock) et `ARCHITECTURE.md`.

---

## 1. Contexte et objectifs

L'aide en ligne devient un **module Aide** de portail-asso : il fournit le centre d'aide et l'aide contextuelle, tandis que **chaque composant (noyau, Stock, futurs Adhérents et Dons) livre son propre contenu d'aide**. Seule l'aide des modules actifs est affichée.

Le portail vise des bénévoles non techniciens, sur smartphone, dans l'atelier (SPECIFICATION §1). Ils doivent trouver une réponse sans quitter l'écran où ils sont bloqués, et sans appeler l'administrateur.

Objectifs mesurables :

- répondre à « comment je fais… ? » en **2 gestes maximum** depuis n'importe quel écran (bouton Aide → article de l'écran) ;
- trouver un article par la recherche en **moins de 10 secondes** sur mobile ;
- **zéro article orphelin** : un module décoché ne laisse aucune rubrique, aucun lien, aucun résultat de recherche ;
- livrer l'aide **avec le code** : une fonctionnalité n'est pas terminée tant que son aide n'est pas écrite (critère de fin de phase).

---

## 2. Périmètre, publics et principes

L'aide s'adresse aux **utilisateurs connectés** du portail, filtrée selon leur rôle et les modules actifs ; une FAQ publique répond aussi aux visiteurs non connectés. L'installation et l'hébergement restent documentés dans `INSTALLATION.md` (hors aide en ligne).

| Public | Ce qu'il cherche | Contenu montré |
|---|---|---|
| Visiteur non connecté | Emprunter, acheter, déposer un vélo, adhérer | FAQ publique uniquement (§3.6) |
| Lecteur | Comprendre une fiche, un statut, un terme | Guides de consultation, glossaire, FAQ |
| Bénévole | Réaliser une action d'atelier (prêter, déplacer, signaler) | + guides des actions rapides |
| Gestionnaire | Tiers, sorties, corbeille, regroupements | + guides de gestion |
| Administrateur | Paramétrer, activer des modules, maintenir | + guides d'administration |

Principes :

1. **Le module Aide est un moteur, pas un contenu.** Il affiche ce que les composants lui déclarent ; il ne connaît aucun module par son nom (règle d'or d'ARCHITECTURE §4).
2. **Chaque composant possède son aide**, rangée dans son dossier, versionnée et livrée avec lui. Retirer un module retire son aide sans autre action.
3. **Filtrage à la lecture, jamais à la copie.** Le registre d'aide recalcule ce qui est visible à partir de `parametres.modules_actifs` et du rôle ; réactiver un module fait réapparaître son aide intacte.
4. **L'aide ne dévoile pas ce qu'on ne peut pas faire.** Un article d'administration n'est ni listé ni trouvé par un bénévole (c'est du confort, pas une protection : les permissions restent vérifiées côté serveur).
5. **Module Aide décoché = portail sans aide**, sans erreur : boutons Aide et liens contextuels disparaissent, les autres modules fonctionnent à l'identique. Le module est actif par défaut à l'installation et désactivable par l'administrateur.

Hors périmètre pour l'instant : les **visites guidées** (bulles désignant les boutons d'un écran), à reconsidérer après la version 1.0, et la documentation d'installation, qui reste dans `INSTALLATION.md`.

---

## 3. Exigences fonctionnelles

### 3.1. Centre d'aide (`/aide`)

- **Accueil** : barre de recherche en tête, puis une carte par composant actif (« Bien démarrer » pour le noyau, « Stock », plus tard « Adhérents »…), puis les questions fréquentes les plus consultées et « Quoi de neuf ».
- **Navigation** à trois niveaux : composant → rubrique → article. Arborescence latérale sur ordinateur, menu repliable sur mobile, fil d'Ariane partout.
- **Article** : titre, résumé d'une phrase, sommaire automatique (titres de niveau 2), étapes numérotées, captures, article précédent / suivant, « Voir aussi », bouton **Ouvrir l'écran concerné** quand l'article décrit un écran accessible.
- **URL stables et partageables** : `/aide/stock/prets/preter#retour-partiel`. Un bénévole peut envoyer le lien à un autre.

### 3.2. Aide contextuelle (dans chaque module)

- **Bouton Aide** (icône « ? » + libellé) dans l'en-tête de chaque page. Il ouvre un **panneau latéral** (plein écran sur mobile) chargé par htmx avec l'article lié à l'écran courant, sans quitter la page ni perdre une saisie en cours.
- Le lien écran → article passe par une **clé d'aide** déclarée par le module pour chaque route (ex. route `stock.prets.creer` → clé `stock.prets.preter`). Sans clé, le panneau propose les articles du composant et la recherche.
- **Aide de champ** : icône d'information à côté d'un champ, texte court (≤ 200 caractères) affiché sous le champ. Les champs personnalisés réutilisent leur propriété *aide* existante (SPECIFICATION §7.1).
- **Aide d'état vide** : une liste vide (aucun prêt, aucune intervention) affiche une phrase et un lien vers l'article adapté.
- Raccourci clavier `?` (hors saisie) pour ouvrir le panneau ; `Échap` pour le fermer.

### 3.3. FAQ

- Une page `/aide/faq` regroupe les questions de tous les composants actifs, **filtrable par composant** (puces) et par recherche.
- Chaque question est un bloc dépliable (`<details>`, accessible sans JavaScript) avec ancre partageable.
- Chaque module peut aussi afficher sa propre FAQ en bas de ses articles ou dans son panneau contextuel.

### 3.4. Recherche

- Recherche plein texte dans les titres, résumés, mots-clés, corps des articles et questions de FAQ **visibles pour l'utilisateur**.
- Insensible à la casse et aux accents (« velo » trouve « vélo »), synonymes déclarés par article (« emprunt » → prêt).
- Suggestions instantanées dès 2 caractères (htmx, délai 250 ms), résultats groupés par composant, extrait avec le terme surligné.
- Aucun résultat → message, suggestions de rubriques, et lien « Poser la question à un administrateur » (adresse paramétrable).

### 3.5. Glossaire et nouveautés

- **Glossaire** : chaque composant déclare ses termes (Objet, Article, Tiers, Prêt… à partir de SPECIFICATION §2). Un terme du glossaire peut être repéré dans un article et afficher sa définition au survol ou au toucher.
- **Quoi de neuf** : notes de version rédigées pour les bénévoles (pas le `CHANGELOG.md` technique), par composant et par version. Un badge signale les nouveautés non lues depuis la dernière connexion.

### 3.6. FAQ publique

- Les questions marquées `public: true` sont lisibles sans connexion sur `/public/aide/faq`, seulement si la consultation publique est activée (SPECIFICATION §18).
- API en lecture seule `GET /api/v1/public/aide/faq?module=stock`, avec le cache et le CORS de l'API publique ; shortcode `[pa_faq module="stock"]` et bloc Gutenberg dans le plugin `portail-asso-wp`.
- Une question publique ne parle que de ce qu'un visiteur peut faire et ne contient aucune donnée interne (lieux précis, noms de bénévoles, procédures d'atelier).
- Le filtrage par module s'applique aussi : la FAQ publique d'un module décoché disparaît de la page, de l'API et du site WordPress.

---

## 4. Architecture : contrat d'aide et filtrage

Le module Aide (`src/Modules/Aide/`, identifiant `aide`) agrège les déclarations d'aide des composants actifs, puis filtre par rôle avant tout affichage.

```
 Composants (Module.php)          Module Aide                     Ce que voit l'utilisateur
 ┌─────────────────────┐     ┌──────────────────────────┐
 │ Noyau (core)        │──┐  │ Compilation              │     ┌──────────────────────┐
 │ Aide/fr/ + routes   │  ├─▶│ index var/cache/aide/    │  ┌─▶│ Centre d'aide /aide  │
 └─────────────────────┘  │  └────────────┬─────────────┘  │  ├──────────────────────┤
 ┌─────────────────────┐  │               ▼                ├─▶│ Panneau contextuel   │
 │ Module Stock        │──┘  ┌──────────────────────────┐  │  ├──────────────────────┤
 │ Aide/fr/ + routes   │     │ Registre d'aide          │──┼─▶│ FAQ (+ FAQ publique) │
 └─────────────────────┘     │ · module actif ?         │  │  ├──────────────────────┤
 ┌ ─ ─ ─ ─ ─ ─ ─ ─ ─ ─ ┐     │ · modules requis actifs ?│  └─▶│ Recherche            │
   Adhérents (décoché)       │ · rôle ≥ role_min ?      │     └──────────────────────┘
 │ Aide/fr/ sur disque │     └──────────────────────────┘
  ─ ─ ─ ─ ─ ─ ─ ─ ─ ─ ─      ignorée par le registre
```

Le contenu d'un module décoché reste sur le disque mais ne franchit jamais le registre : aucun affichage ne le voit.

### 4.1. Contrat déclaré par chaque composant

Le contrat de module gagne `ModuleInterface::dossierAide()` ; `ModuleAbstrait` trouve seul le dossier `src/Modules/<Nom>/Aide/` (noyau : `src/Core/Aide/`, composant `core`). Tout le reste est dans les fichiers (ADR 0035) :

- **clé de l'article** : déduite de son chemin (`stock.prets.preter` pour `prets/preter.md`) ;
- **lien écran → article** : la propriété `routes` de l'article (nom de route, ou préfixe terminé par `.*`) ;
- **composant et rubriques** : `_composant.md` (titre, résumé, icône, ordre) et `_rubrique.md` dans chaque dossier de rubrique.

Un module sans déclaration fonctionne normalement ; il n'apparaît simplement pas dans le centre d'aide.

### 4.2. Point d'accroche dans le noyau

Le noyau expose le contrat `Core\Domain\Aide\FournisseurAideInterface` et trois fonctions Twig, `aide_contexte()` (aide de l'écran courant), `aide_centre()` (entrée du menu) et `aide_url(cle)`, dont l'implémentation par défaut (`AucuneAide`) **ne rend rien**. Le module Aide, quand il est actif, enregistre la vraie implémentation. Les gabarits des modules appellent donc l'aide sans savoir si le module Aide est installé.

### 4.3. Registre et règles de filtrage

Le `RegistreAide` construit, à chaque requête et à partir d'un cache compilé, la liste des contenus visibles. Un contenu est visible si **toutes** ces conditions sont vraies :

1. son composant est actif (`parametres.modules_actifs`) ;
2. chaque module listé dans son champ `requiert` est actif (ex. un article « Prêter un vélo à un adhérent » qui requiert `stock` et `adherents`) ;
3. le rôle de l'utilisateur est au moins son `role_min` (ou, pour la FAQ publique, l'entrée porte `public: true`) ;
4. il est publié (pas en brouillon).

Conséquences :

- un article ou une question invisible renvoie **404**, n'apparaît ni dans la navigation, ni dans la FAQ, ni dans la recherche ;
- un **lien interne** vers un contenu invisible est rendu comme simple texte, jamais comme lien mort ;
- un **paragraphe conditionnel** peut s'afficher seulement si un module est actif (`::: si-module adherents` … `:::`), pour éviter de dupliquer un article entier ;
- décocher un module dans *Paramètres* invalide le cache d'aide ; le réactiver restaure son aide telle quelle.

### 4.4. Compilation

Au chargement d'une version (installation, écran *Mettre à jour*, activation d'un module, `bin/console aide:compiler`), les fichiers sont lus, validés, convertis en HTML sûr et indexés dans `var/cache/aide/`. Aucune lecture de Markdown à la volée dans une requête utilisateur.

### 4.5. Convertisseur Markdown (ADR 0034)

**Décision : `league/commonmark` 2.x avec l'extension GitHub (tableaux, cases à cocher), ajouté au lot 1.** C'est une exception justifiée à ADR 0014, qui prévoit d'ajouter une bibliothèque quand une phase en a réellement besoin.

| Option | Pour | Contre |
|---|---|---|
| A — `league/commonmark` (retenue) | Norme CommonMark complète, très éprouvée, options de sécurité intégrées, extensible pour nos blocs | Environ 6 paquets supplémentaires dans `vendor/` à suivre |
| B — Sous-ensemble maison | Aucune dépendance, syntaxe sur mesure | Plusieurs centaines de lignes à maintenir, risque XSS porté par notre code, surtout avec les contenus locaux du lot 3 |

Conditions de mise en œuvre :

- **Mode sûr imposé** : `html_input = escape`, `allow_unsafe_links = false`, profondeur d'imbrication bornée ; même réglage pour l'aide officielle et les contenus locaux.
- **Extensions propres au portail** : encadrés (*Astuce*, *Attention*, *Réservé aux gestionnaires*), blocs `::: si-module`, liens internes par clé d'aide, sommaire et ancres de titres.
- **En-tête lu par le noyau** : un lecteur maison du format restreint `cle: valeur` et listes `[a, b]`, sans `symfony/yaml` ; un en-tête invalide fait échouer `aide:verifier`.
- **Isolation** : la bibliothèque n'est appelée que derrière l'interface `ConvertisseurMarkdown` du module Aide ; en changer ne touche qu'une classe.
- **Suivi** : `composer audit` dans la CI ; test de non-régression qui vérifie qu'aucun `<script>`, lien `javascript:` ou attribut `onerror` ne traverse la conversion.

---

## 5. Modèle de contenu et données

Le contenu officiel vit dans des **fichiers Markdown versionnés avec le code**, pas en base : il suit les mises à jour par remplacement de fichiers (ADR 0009), se relit en pull request et se traduit par dossier de langue.

### 5.1. Types de contenu

| Type | Usage | Exemple |
|---|---|---|
| Guide | Une tâche pas à pas | Prêter un ensemble en une opération |
| Référence | Un écran, ses champs, ses statuts | La fiche objet en détail |
| FAQ | Une question, une réponse courte | Pourquoi ne puis-je pas prêter ce vélo ? |
| Glossaire | Un terme et sa définition | Objet confié |
| Nouveauté | Ce qui change pour l'utilisateur dans une version | Stock 1.2 : retours partiels |

### 5.2. En-tête d'un fichier

```markdown
---
cle: stock.prets.preter
type: guide
titre: Prêter un objet
resume: Enregistrer un prêt ou une réservation en moins d'une minute.
rubrique: prets
ordre: 10
role_min: benevole
routes: [stock.prets.creer, stock.objets.preter]
requiert: []
mots_cles: [emprunt, emprunter, réserver]
voir_aussi: [stock.prets.retour, stock.regroupements.ensembles]
version: 1.0
maj_le: 2026-11-27
---
```

Une entrée de FAQ peut ajouter `public: true` (défaut `false`) pour paraître dans la FAQ publique ; un guide, une référence ou un terme du glossaire ne sont jamais publics.

La FAQ et le glossaire d'un composant tiennent chacun dans un seul fichier (`faq.md`, `glossaire.md`) découpé par titres, chaque entrée pouvant porter ses propres `role_min`, `requiert` et `public`.

### 5.3. Arborescence

```
src/Modules/Stock/Aide/fr/
├── _composant.md           # titre, résumé, icône, ordre
├── tableau-de-bord.md      # clé stock.tableau-de-bord
├── objets/_rubrique.md     # titre, résumé, ordre de la rubrique
├── objets/ajouter.md       # clé stock.objets.ajouter
├── prets/preter.md
├── faq.md
├── glossaire.md
├── nouveautes.md
└── images/pret-etape-2.webp
```

### 5.4. Tables du module Aide (préfixe `aide_`)

| Table | Lot | Contenu |
|---|---|---|
| `aide_lectures` | 2 | Dernière version des nouveautés vue par utilisateur (badge « Quoi de neuf ») |
| `aide_contenus_locaux` | 3 | Articles et questions propres à l'association (ex. « Où sont les clés du local ? »), rattachés à un composant, avec `role_min`, `version`, `is_demo` |
| `aide_retours` | 3 | Vote « Cet article vous a aidé ? » : clé, oui/non, date, **sans identifiant d'utilisateur** |
| `aide_recherches_vides` | 3 | Termes cherchés sans résultat, avec compteur, pour savoir quoi écrire |

Un contenu local rattaché à un module décoché est masqué, jamais supprimé. Les tables suivent les règles de `DATABASE.md` (journal, verrouillage optimiste, `is_demo`).

---

## 6. Interface et ergonomie

L'aide reprend le thème du portail (variables CSS, icône + libellé) et se lit d'abord sur un téléphone tenu d'une main, dans l'atelier.

| Écran | Mobile (< 768 px) | Ordinateur |
|---|---|---|
| Accueil `/aide` | Recherche collée en haut, cartes composants en une colonne | Recherche centrée, cartes en grille 3 colonnes |
| Article | Sommaire replié en tête, bouton « Haut de page » | Arborescence à gauche, article, sommaire collant à droite |
| FAQ | Puces de filtre défilables, questions dépliables | Idem, deux colonnes de puces |
| Panneau contextuel | Plein écran, bouton Fermer en bas à portée de pouce | Volet de 420 px à droite, la page reste visible |

Règles d'écriture et de présentation :

- phrases courtes, **vouvoiement** dans tout le portail et l'aide, verbes d'action en tête d'étape (« Touchez **Prêter** ») ;
- noms de boutons et de champs identiques à l'interface, repris des fichiers `translations/` pour éviter les écarts ;
- encadrés typés : *Astuce*, *Attention* (action irréversible), *Réservé aux gestionnaires* ;
- captures au format WebP, ≤ 150 Ko, avec texte alternatif ; données fictives du jeu de démo uniquement (aucune donnée personnelle réelle) ;
- impression propre d'un article (feuille de style `print`), utile pour afficher une fiche au mur de l'atelier ;
- thème sombre si le portail le propose, contraste conforme RGAA.

---

## 7. Administration, rédaction et maintenance

L'aide officielle s'écrit dans le dépôt et se relit en pull request ; l'administrateur de l'association ne peut que la compléter (lot 3), jamais la modifier.

### 7.1. Permissions déclarées par le module Aide

| Permission | Lecteur | Bénévole | Gestionnaire | Administrateur |
|---|---|---|---|---|
| `aide.consulter` | oui | oui | oui | oui |
| `aide.local.gerer` (contenus locaux) | non | non | oui | oui |
| `aide.statistiques.voir` (retours, recherches vides) | non | non | non | oui |

La FAQ publique ne demande aucune permission ; elle dépend du paramètre de consultation publique.

### 7.2. Paramètres

- adresse ou personne à contacter quand l'aide ne suffit pas ;
- affichage ou non du badge « Quoi de neuf » ;
- activation du vote « Cet article vous a aidé ? ».

### 7.3. Règles de travail pour les développeurs (à ajouter dans `CLAUDE.md`)

Le contenu est rédigé par Claude Code dans la phase qui livre la fonctionnalité, puis relu par Eric dans la pull request, comme le code.

- toute nouvelle route d'écran déclare une clé d'aide, ou figure dans une liste d'exemptions justifiées ;
- toute phase qui ajoute ou change un comportement visible met à jour l'article concerné et `nouveautes.md` ;
- la commande `bin/console aide:verifier` est lancée par la CI (§8).

### 7.4. Jeu de démonstration

Le jeu de démo du module Aide fournit 3 contenus locaux marqués `is_demo = 1`, supprimés avec la démo.

---

## 8. Exigences non fonctionnelles

| Thème | Exigence |
|---|---|
| Performance | Panneau contextuel affiché en < 300 ms sur hébergement mutualisé ; suggestions de recherche en < 200 ms pour 500 articles ; aucune compilation dans une requête utilisateur |
| Pile technique | PHP 8.4, Twig, htmx, JS vanilla, aucune étape de build (ADR 0002, 0003) ; recherche côté serveur sur l'index compilé |
| Dépendances | `league/commonmark` seul ajouté (ADR 0034, §4.5), en mode sûr ; en-tête des fichiers lu par le module, sans `symfony/yaml` |
| Sécurité | HTML produit nettoyé et compatible avec la CSP stricte (aucun script ni style en ligne) ; contenus locaux saisis par un gestionnaire traités comme non fiables ; images servies depuis `public/assets/modules/<nom>/aide/` |
| Accessibilité | RGAA 4 : panneau en `dialog` avec piège de focus et retour du focus au bouton, `<details>` natifs, titres hiérarchisés, textes alternatifs, cible tactile ≥ 44 px |
| Sans JavaScript | Centre d'aide, articles et FAQ entièrement lisibles ; le bouton Aide devient un lien vers l'article |
| Internationalisation | Un dossier par langue (`fr/`, plus tard `en/`) ; repli sur `fr` si un article manque |
| RGPD | Aucun suivi nominatif de lecture hors badge des nouveautés ; votes et recherches anonymes |
| PWA | Pages d'aide mises en cache par le service worker après une première visite, pour une lecture dans un local sans réseau (lecture seule, cohérent avec la politique « réseau d'abord ») |

### 8.1. Contrôles automatiques (`bin/console aide:verifier`, lancé par la CI)

- en-têtes valides et clés uniques sur l'ensemble des composants ;
- chaque route citée dans un article existe (pour les composants actifs) ;
- chaque écran (route GET non publique, hors exports, images et fichiers) a un article : sinon **avertissement**, bloquant avec `--strict` ; le test `ContenuAideTest` exige zéro avertissement pour l'aide livrée ;
- chaque lien interne et `voir_aussi` pointe vers une clé existante ;
- chaque image référencée existe et a un texte alternatif ;
- un module désactivé ne produit ni entrée de navigation, ni résultat de recherche, ni question de FAQ (test fonctionnel par composant).

Un test fonctionnel vérifie en plus que la FAQ publique, sans connexion, ne renvoie que des entrées `public: true` de modules actifs.

---

## 9. Découpage en lots et critères d'acceptation

Trois lots, chacun utilisable seul. Le **lot 1 est la phase 36** (jalon 8, version 1.9.0). Le portail ayant déjà ses modules Stock, Caisse, Adhérents et Messagerie, elle livre leur aide en même temps que le socle ; à partir de la phase suivante, chaque phase livre l'aide de ses écrans. Les lots 2 et 3 restent à placer (la FAQ publique du lot 2 suppose les phases 18 et 19).

| Lot | Contenu | Critères d'acceptation |
|---|---|---|
| 1 — Socle | Module Aide, contrat dans `Module.php`, point d'accroche Twig, compilation avec `league/commonmark`, centre d'aide (accueil, navigation, articles), panneau contextuel, filtrage module + rôle, `aide:verifier`, articles du noyau et de tous les modules existants | Décocher Stock retire sa carte, ses articles (404) et ses liens ; le réactiver les restaure ; un bénévole ne voit aucun article d'administration ; décocher Aide fait disparaître tous les boutons Aide sans erreur ; chaque écran existant ouvre son article en 2 gestes sur smartphone ; aucun `<script>` ne traverse la conversion |
| 2 — Trouver | Recherche avec suggestions, FAQ filtrable, FAQ publique (page, API, shortcode WordPress), glossaire, « Quoi de neuf » et badge, aide d'état vide, aide de champ | « velo » trouve « vélo » ; aucun résultat d'un module décoché ni d'un rôle supérieur (test) ; la FAQ se lit sans JavaScript ; le shortcode affiche sur WordPress les seules questions publiques de Stock ; le badge disparaît après lecture |
| 3 — Adapter | Contenus locaux de l'association, vote d'utilité, recherches sans résultat, écran de statistiques, mise en cache PWA | Un gestionnaire ajoute une question locale visible sous Stock ; elle disparaît si Stock est décoché ; un contenu local contenant `<script>` est neutralisé ; aucune donnée nominative dans les votes |

Livrables documentaires : ce fichier (`modules/aide/SPECIFICATION.md`), ADR 0035 « Aide déclarée par composant, rendue par le module Aide », ADR 0034 « Convertisseur Markdown », lignes dans `ROADMAP.md`, règle de fin de phase dans `CLAUDE.md`, ajout de `/api/v1/public/aide/faq` dans `API.md` et du shortcode `[pa_faq]` dans la documentation du plugin.

---

## 10. Décisions et questions ouvertes

Décisions d'Eric du 27/11/2026 :

| Sujet | Décision |
|---|---|
| Module Aide désactivable | Actif par défaut à l'installation, désactivable par l'administrateur |
| Aide publique | Oui : FAQ publique sans connexion, page, API et shortcode WordPress (§3.6) |
| Ton | Vouvoiement dans tout le portail et l'aide |
| Rédaction | Claude Code à chaque phase, relu par Eric en pull request |
| Visites guidées | Reportées, non réalisées pour le moment |
| Convertisseur Markdown | `league/commonmark` en mode sûr, en-tête lu par le module (§4.5, ADR 0034) |
| Place dans la feuille de route | Lot 1 en fin de jalon 1, décidé sur une feuille de route périmée ; le dépôt étant en 1.8.0, le lot 1 devient la phase 36 (jalon 8) |

Aucune question ouverte à ce jour.
