# Module Coparentalité (`coparentalite`, préfixe COP)

**Version en cours :** 0.4.0 · **Code :** `src/Modules/Coparentalite/` · **Tables :** `coparentalite_*`
Rôle : organiser les plannings de résidence et les échanges entre parents, exporter le calendrier ICS et fournir l'hébergement journalier au contrat neutre du noyau. La spécification est confirmée en COP-01 et les jalons COP-02 à COP-04 sont en revue. Licence : AGPL-3.0-or-later.

## Expose au noyau

- Espace **Coparentalité** : assistant de configuration, calendrier, répartition annuelle jours/nuits, jours fériés, vacances par zone scolaire française et demandes d'échange.
- Permissions `coparentalite.*` : consultation des enfants visibles, gestion du planning par leurs parents rattachés, administration des données de calendrier.
- Remplace `HebergementEnfantsInterface` par son service de résolution journalier. Le contrat du noyau reste indépendant du module et ne révèle que les jours et libellés demandés.
- Historique append-only des propositions et décisions, écrit dans la même transaction que le changement de calendrier. Le compte enfant reste exclu des négociations; sa consultation du planning est une option fermée par défaut.

## Consomme du noyau

`EnfantsInterface` pour les enfants visibles et les comptes parents rattachés ; `HebergementEnfantsInterface` remplacé ; `ServiceDocuments` pour le PDF, `JournalWriter`, `Policy`, `Connexion` et les services de traduction du noyau. Aucune dépendance directe à Vie scolaire ou Famille.

## Exports

- ICS, produit par le module car il décrit ses événements de garde et de passage.
- PDF produit par le service documentaire générique CORE-47 ; Portable Markdown (PMD) reste différé jusqu’à qualification dans CORE-47. Le module ne duplique pas les moteurs de rendu.
- L'ICS annuel est un instantané téléchargeable, avec plages de garde, passations, jours fériés, vacances scolaires, exceptions acceptées et identifiants stables. Le prénom de l'enfant est absent par défaut; un lien explicite permet de l'ajouter aux titres.
- Le PDF annuel est disponible par CORE-47. Le PMD reste en attente de qualification; aucun export PMD n’est présenté comme disponible.

## Règles propres

- Un planning actif au plus par enfant ; seuls les comptes rattachés à cet enfant participent aux décisions de coparentalité.
- Les dates de calendrier scolaire et les jours fériés sont des données de référence versionnées, distinctes des règles de garde.
- Toute modification d'une règle récurrente ou ponctuelle doit être une proposition explicite ; le calendrier ne change qu'après acceptation de l'autre parent.
- La spécification `SPECIFICATION.md` fixe le calcul des jours, nuits, exceptions, vacances et exports avant l'implémentation.
