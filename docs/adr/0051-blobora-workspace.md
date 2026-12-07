# ADR 0051 — Blobora Workspace : présentations classique et bureau

- **Statut :** accepté
- **Date de décision :** 7 décembre 2026
- **Tâche :** Workspace-01 (spécification et architecture)

## Contexte

L'accueil et les espaces sont assemblés à partir des déclarations des modules (ADR 0026). Les widgets sont des blocs ordonnés fournis par les modules ; leur disposition n'est pas personnalisable individuellement. La croissance du catalogue justifie deux présentations complémentaires : un tableau de bord personnalisable et un environnement de bureau à fenêtres.

Le portail doit conserver son architecture de monolithe modulaire, sa pile serveur rendue, ses règles de sécurité et sa compatibilité avec les modules existants.

## Options

1. **Faire évoluer uniquement l'accueil** : personnaliser les widgets, sans environnement à fenêtres. Simple, mais ne répond pas au besoin d'utiliser plusieurs applications simultanément.
2. **Remplacer le portail par une application bureau globale** : expérience unifiée, mais rupture importante avec le rendu serveur, la navigation et les modules.
3. **Ajouter une couche de présentation facultative (Workspace)** au-dessus des déclarations du noyau et des modules : mode classique personnalisable et mode bureau, sans changer les routes métier ni imposer le moteur aux modules.

## Décision

Option 3, validée par le mainteneur le 7 décembre 2026.

- Le mode classique reste le mode par défaut et conserve pages, espaces et routes existants.
- Le mode bureau est un shell facultatif, activé par préférence personnelle.
- Le noyau assemble les déclarations, filtre selon permissions et environnement, stocke les préférences et rend les deux présentations.
- Les modules déclarent leurs widgets et, facultativement, leurs applications et capacités de présentation. Ils ne dépendent pas du moteur Workspace.
- Les préférences (positions, tailles, widgets masqués, bureaux et fenêtres) sont séparées des déclarations des modules et des données métier.
- Le rendu natif intégré est privilégié ; la navigation classique est le repli universel. Les cadres sont réservés aux intégrations externes explicitement autorisées.
- Sur mobile, le mode bureau adopte une navigation plein écran entre applications plutôt que des fenêtres flottantes.
- Les dispositions sont indépendantes par accueil et par espace.
- Un widget n'existe qu'en une seule instance par espace par défaut ; le multi-instance doit être déclaré explicitement par le widget.
- Une application n'est ouverte qu'en une seule instance par défaut ; le multi-instance doit être déclaré explicitement par l'application.
- La restauration du bureau mémorise les bureaux et les fenêtres (dont leur disposition). L'utilisateur peut choisir la restauration automatique des applications ou retrouver son bureau sans les relancer.
- La première intégration native cible des écrans internes simples dont les routes peuvent adopter le contrat d'affichage intégré sans refonte générale des modules. Les autres applications conservent la navigation classique tant qu'elles ne sont pas compatibles.
- Le choix du moteur de grille et de fenêtres est reporté après un prototype et une évaluation comparative des solutions légères, de leurs performances, de leur accessibilité, de leur maintenance, de leur licence et de leurs dépendances.

La spécification fonctionnelle est dans `docs/specifications/blobora-workspace.md`. Les signatures PHP, le schéma SQL et le choix final du moteur restent à décider en conception détaillée/prototype.

## Conséquences

- Les modules anciens restent compatibles et fonctionnels en mode classique.
- Aucun changement des permissions, routes métier ou applications OpenID Connect n'est introduit par le seul choix d'affichage.
- Les évolutions seront livrées en lots séparés : préférences/widgets, contrat applicatif, shell bureau, bureaux virtuels, mobile et accessibilité.
- Une revue de sécurité et de performance est nécessaire avant d'intégrer des contenus applicatifs dans des fenêtres.
- L'acceptation de cette ADR valide l'architecture et les arbitrages fonctionnels ci-dessus ; elle ne vaut pas autorisation de commencer les lots de développement, qui devront être planifiés et validés séparément.
