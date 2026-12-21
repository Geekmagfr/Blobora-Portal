# ADR 0062 — Modèle documentaire commun pour PDF et Portable Markdown

**Statut :** proposition pour COP-01, à valider · **Date :** 21/12/2026

## Contexte

Plusieurs modules ont besoin de produire des documents PDF : CORE-47 (service PDF du noyau), Vie scolaire, Dons, Stock et Coparentalité. Coparentalité souhaite aussi exporter un document éditable Portable Markdown (`.pmd`) contenant son calendrier, les statistiques annuelles et les éléments de provenance. Portable Markdown 0.1 est présenté comme un brouillon; sa spécification et l'implémentation de référence Rust sont sous MIT.

## Options

1. Chaque module met en forme et exporte PDF/PMD séparément.
2. Le noyau fournit un modèle documentaire neutre et des adaptateurs versionnés PDF/PMD; les modules ne fournissent que du contenu typé. ICS demeure spécifique à chaque module métier.
3. Le noyau ne gère que le PDF; Coparentalité fabrique son propre PMD.

## Décision proposée

Retenir l'option 2. Étendre CORE-47 pour définir le modèle de document, ses règles de sécurité, accessibilité et traduction, l'adaptateur PDF, puis qualifier et ajouter PMD dans cette même tâche ou une sous-tâche dédiée. Le noyau n'importe pas directement les types métier des modules. Les calendriers ICS restent dans le module qui porte les règles de calendrier.

Avant activation de PMD en production, CORE-47 évalue le brouillon de spécification, le parseur et le comportement de la version retenue, l'intégration sans dépendance système non déclarée, les limites de fichiers, l'assainissement des images/styles, la génération PDF balisée et la compatibilité avec les règles CSP du portail. Tant que ce contrôle n'est pas terminé, PMD n'est pas présenté comme un format stable ni comme une preuve d'accord.

## Conséquences

- Les formats imprimables ne dupliquent pas une pile de rendu dans chaque module.
- Le module fournit des données strictement autorisées et localisées; le noyau applique la même politique de téléchargement, d'accessibilité et d'environnements.
- L'export ICS reste indépendant de CORE-47 et produit un instantané du planning.
- CORE-47 prend une portée plus large; elle devra annoncer les formats et leurs niveaux de maturité séparément.
