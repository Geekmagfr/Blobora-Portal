# Module Sécurité et maintenance des composants — Roadmap

## SEC-01 — Spécification et architecture
- [ ] Valider le périmètre, les sources et les frontières avec la CI.
- [ ] Définir les formats d'import des rapports et SBOM.
- [ ] Définir permissions, confidentialité et journalisation.
- [ ] Définir fraîcheur, sévérité et traitement des alertes.
- [ ] Définir le cycle de validation humaine des mises à niveau et migrations.

## SEC-02 — Inventaire et SBOM
- [ ] Consolider manifestes, lockfile et composants embarqués identifiables.
- [ ] Importer et historiser les SBOM CycloneDX/SPDX.
- [ ] Relier les composants à leurs modules consommateurs et licences.
- [ ] Alimenter les crédits publics sans exposer les détails internes.

## SEC-03 — Vulnérabilités
- [ ] Importer les rapports d'audit et avis de vulnérabilité.
- [ ] Présenter sévérité, exposition, correctif et état de traitement.
- [ ] Ajouter qualification humaine, historique et alertes administrateur.

## SEC-04 — Compatibilité et dépréciations
- [ ] Définir la matrice des versions PHP supportées et cible future.
- [ ] Importer les résultats des analyses de compatibilité et dépréciations.
- [ ] Suivre les usages dépréciés jusqu'à correction ou exception.
- [ ] Étendre le contrat aux autres runtimes utiles.

## SEC-05 — Tableau de bord, veille et exploitation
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
