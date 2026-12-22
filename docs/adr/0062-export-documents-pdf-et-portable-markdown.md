# ADR 0062 — Modèle documentaire commun, PDF et PMD dans CORE

**Statut :** accepté le 21/12/2026 · **Date :** 21/12/2026

## Contexte

Plusieurs modules ont besoin de produire des documents PDF : CORE-47 (service PDF du noyau), Vie scolaire, Dons, Stock et Coparentalité. Coparentalité souhaite aussi exporter un document éditable Portable Markdown (`.pmd`) contenant son calendrier, les statistiques annuelles et les éléments de provenance. Portable Markdown 0.1 est présenté comme un brouillon; sa spécification et l'implémentation de référence Rust sont sous MIT.

## Options

1. Chaque module met en forme et exporte PDF/PMD séparément.
2. Le noyau fournit un modèle documentaire neutre et des adaptateurs versionnés PDF/PMD; les modules ne fournissent que du contenu typé. ICS demeure spécifique à chaque module métier.
3. Le noyau ne gère que le PDF; Coparentalité fabrique son propre PMD.

## Décision

CORE-47 fournit le modèle documentaire neutre et structuré (titre, langue, sections, paragraphes, titres, listes et tableaux), puis des adaptateurs de sortie. Le premier adaptateur est PDF. Un module ne transmet ni HTML, ni URL, ni chemin de fichier au moteur. Le modèle impose des limites de taille; le moteur échappe lui-même tout texte.

Le moteur PDF est `tecnickcom/tc-lib-pdf`, sous LGPL-3.0-or-later et installé par Composer. Il ne demande aucun binaire ni service système. Les polices nécessaires sont préparées par le script PHP documenté par le paquet durant les commandes Composer install/update/autoload. Le rendu active le mode PDF/UA du moteur et déclare la langue; ces options ne valent pas certification de conformité. La validation formelle du résultat par outils spécialisés reste à établir.

Le noyau renvoie les octets PDF ou la source PMD sans choisir dossier de stockage, cache ou rétention. Chaque consommateur définit sa réponse HTTP, son nom de téléchargement et toute durée de vie. Le pilote Coparentalité fournit un rapport annuel accessible selon les mêmes droits que la fiche de planning; le prénom de l'enfant reste absent par défaut. Les prochains consommateurs adaptent contrats, fiches et étiquettes sans recopier le moteur.

PMD est qualifié pour générer un fichier source depuis le modèle documentaire du CORE. L’adaptateur PHP produit le conteneur `.pmd` 0.1 et le corps Markdown depuis les blocs typés; il n’écrit ni style, ni police, ni disposition de page. Le lecteur PMD calcule donc le rendu et Blobora ne promet pas une pagination identique. Aucun binaire Rust ni service système n’est requis à l’exécution. Le format reste un brouillon susceptible d’évoluer; PDF demeure l’export à rendu fixe. ICS reste dans chaque module métier.

## Conséquences

- Un module dépend seulement du modèle documentaire et du service du noyau.
- Le rendu PDF travaille en mémoire; la politique de stockage appartient au consommateur.
- Les sorties contiennent uniquement des éléments structurés pris en charge par le noyau; le HTML arbitraire est refusé par construction.
- Composer prépare des fichiers de polices dans `vendor/`; installation et distribution exécutent les scripts Composer autorisés.
- Le balisage PDF/UA structure la sortie, mais l'accessibilité de chaque document devra être vérifiée par le consommateur et qualifiée par des outils dédiés.
- PMD 0.1 est un brouillon; l’adaptateur produit une source éditable sans disposition enregistrée et n’assure pas une pagination stable. Une mise à jour future du format peut demander une nouvelle version de l’adaptateur.
