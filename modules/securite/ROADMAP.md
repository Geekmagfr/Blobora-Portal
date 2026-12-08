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

## SEC-05 — Tableau de bord et exploitation
- [ ] Tableau de bord administrateur, fraîcheur et état des analyses.
- [ ] Filtrage par composant, sévérité, version et statut.
- [ ] Historique des analyses et décisions.
- [ ] Tests de permissions, confidentialité, absence d'exécution arbitraire et non-régression.
