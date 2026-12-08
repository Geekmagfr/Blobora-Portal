# Module Sécurité et maintenance des composants — Roadmap

## SEC-01 — Spécification et architecture
- [x] Définir le périmètre, les exclusions et les frontières entre dépôts, CI, ingestion et module.
- [x] Définir l'enveloppe versionnée, les types de rapports, les formats acceptés et les métadonnées de provenance.
- [x] Définir l'authentification machine, les permissions, la confidentialité et la journalisation.
- [x] Définir fraîcheur, couverture, états inconnus, sévérité, déduplication et cycle de traitement.
- [x] Définir les matrices de compatibilité, le suivi des dépréciations et la gouvernance collective.
- [x] Faire relire et valider la spécification et l'ADR 0053 avant toute implémentation.

## SEC-02 — Inventaire et SBOM

### SEC-02.1 — Contrats et fixtures
- [x] Définir le schéma JSON de l'enveloppe Blobora Security Report 1.0.
- [x] Embarquer les schémas amont CycloneDX JSON 1.6 et SPDX JSON 2.3.
- [x] Ajouter des fixtures synthétiques valides pour les deux formats et un cas négatif.
- [x] Ajouter des tests de validation locale sans résolution de références réseau.
- [x] Faire relire les contrats et valider les fixtures avant la persistance.

### Étapes suivantes
- [◐] SEC-02.2 — Persistance, migrations et dépôts PDO.\n  - [x] Définir les sept tables et leurs contraintes d'intégrité.\n  - [x] Ajouter la migration SQL et les dépôts PDO initiaux.\n  - [x] Documenter le modèle dans `DATABASE.md`.\n  - [x] Ajouter les tests d'intégration de migration et de persistance.\n  - [ ] Vérifier la CI complète et traiter les retours de revue.
- [ ] SEC-02.3 — Projets suivis et identités machine.
- [ ] SEC-02.4 — Endpoint d'ingestion sécurisé.
- [ ] SEC-02.5 — Normalisation et provenance.
- [ ] SEC-02.6 — Intégration CI du dépôt Portal.
- [ ] SEC-02.7 — Crédits publics approuvés.
- [◐] Définir l'enregistrement des projets, références autorisées et identités d'ingestion limitées.
- [◐] Définir le contrat d'enveloppe v1 et les formats CycloneDX JSON 1.6 / SPDX JSON 2.3.
- [◐] Définir les limites, la validation, l'idempotence et les réponses HTTP.
- [◐] Définir le modèle de persistance des analyses, composants, relations et licences.
- [◐] Définir l'association traçable des composants aux modules consommateurs.
- [◐] Définir la sélection humaine des crédits publics et la séparation avec l'inventaire interne.
- [ ] Faire relire SEC-02 et l'ADR 0054 avant implémentation.

## SEC-03 — Vulnérabilités
- [ ] Importer les rapports d'audit et avis de vulnérabilité.
- [ ] Présenter sévérité, exposition, correctif et état de traitement.
- [ ] Ajouter qualification humaine, historique et alertes administrateur.

## SEC-04 — Compatibilité et dépréciations
- [ ] Définir la matrice des versions PHP supportées et cible future.
- [ ] Importer les résultats des analyses de compatibilité et dépréciations.
- [ ] Suivre les usages dépréciés jusqu'à correction ou exception.
- [ ] Étendre le contrat aux autres runtimes utiles.

## SEC-05 — Tableau de bord et exploitation
- [ ] Tableau de bord administrateur, fraîcheur et état des analyses.
- [ ] Filtrage par composant, sévérité, version et statut.
- [ ] Historique des analyses et décisions.
- [ ] Tests de permissions, confidentialité, absence d'exécution arbitraire et non-régression.


## SEC-06 — Veille technologique et optimisation continue
- [ ] Définir un radar technologique et ses statuts.
- [ ] Collecter les évolutions pertinentes des runtimes, frameworks, standards et plateformes.
- [ ] Détecter les opportunités de performance, sécurité, accessibilité, sobriété et maintenabilité.
- [ ] Permettre de documenter prototypes, benchmarks, compatibilité, solution de repli et décision d'adoption.
- [ ] Prévoir des cas d'évaluation de technologies web récentes (ex. WebGPU) sans imposer leur adoption.

## SEC-07 — Automatisation et continuité
- [ ] Définir des niveaux d'automatisation configurables par catégorie de changement.
- [ ] Préparer automatiquement des PR de mise à jour et correctifs avec résultats CI.
- [ ] Définir les conditions d'éligibilité à la fusion automatique des changements à faible risque.
- [ ] Imposer approbation explicite pour changements majeurs, migrations de données et production.
- [ ] Empêcher l'auto-approbation d'un agent et la désactivation des contrôles par le changement évalué.
- [ ] Journaliser les actions et permettre la reprise par plusieurs mainteneurs autorisés.
