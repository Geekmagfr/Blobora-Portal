# ADR 0054 — Inventaire SBOM normalisé et crédits publics explicitement approuvés

- **Statut :** proposé, soumis à validation dans SEC-02
- **Date :** 8 décembre 2026
- **Spécification :** `modules/securite/SEC-02-SPECIFICATION.md`
- **Dépendance :** ADR 0053 — rapports de sécurité produits par la CI et ingérés par Portal

## Contexte

Portal doit connaître les composants réellement utilisés, leurs versions, licences, dépendances et provenance. La page publique « À propos » doit pouvoir créditer les projets open source sans exposer l'inventaire opérationnel, les versions exactes, les dépendances transitives ou les informations de sécurité.

Un même composant peut être présent dans plusieurs dépôts, versions ou artefacts. Fusionner ces observations sans conserver leur analyse source ferait perdre la traçabilité. Une SBOM peut également être partielle ou ne pas détecter un composant embarqué.

## Options

1. **Afficher directement la SBOM dans la page publique** : rejetée. Elle expose inutilement les détails internes et confond inventaire technique et obligations de crédits.
2. **Publier automatiquement chaque composant importé** : rejetée. Une SBOM peut contenir des outils de développement, des dépendances indirectes ou des informations incomplètes ; la publication ne peut pas être déduite automatiquement.
3. **Conserver uniquement un inventaire global fusionné** : rejetée. La provenance, le commit, l'artefact et les différences entre analyses seraient perdus.
4. **Conserver les observations par analyse et créer une projection publique approuvée séparément** : proposition retenue.

## Décision proposée

- Les SBOM sont produites en CI et transmises par l'ingestion sécurisée définie dans SEC-01 / ADR 0053.
- Les formats initiaux sont CycloneDX JSON 1.6 et SPDX JSON 2.3, validés avec des schémas versionnés dans le dépôt.
- Chaque observation reste liée à un projet, une analyse, un commit, un artefact éventuel et une source.
- Les composants et relations sont normalisés sans effacer les identifiants source, les licences inconnues ou les éléments non résolus.
- La détection d'un composant ne vaut pas autorisation de publication.
- La page publique consomme uniquement une liste de crédits explicitement approuvés, avec des champs limités : projet, auteur/organisation, licence, URL officielle et description de l'usage.
- Les versions exactes, chemins, dépendances transitives et résultats de sécurité ne sont jamais exposés par cette projection.
- Les obligations de notices et licences restent respectées indépendamment de la sélection éditoriale de la page « À propos ».

## Conséquences proposées

- Le module maintient un historique de SBOM et des observations par analyse plutôt qu'un inventaire destructif.
- Les dépôts Blobora fournissent des manifestes et adaptateurs adaptés à leurs écosystèmes.
- L'association des composants aux modules consommateurs est déclarative et traçable ; une déduction automatique reste une suggestion.
- Les crédits publics nécessitent une validation administrative.
- Les schémas SQL, index et tests de migration sont spécifiés et livrés avec SEC-02.
- L'extension à d'autres formats SBOM exige une mise à jour versionnée du contrat, des schémas et des fixtures.

Cette ADR est une proposition : elle ne devient acceptée qu'après revue explicite de SEC-02.
