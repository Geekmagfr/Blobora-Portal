# SEC-02.1 — Contrats et schémas SBOM

Ce répertoire contient le contrat d'enveloppe Blobora Security Report v1 et les schémas amont figés des deux formats SBOM acceptés.

## Contrat d'enveloppe

- `blobora-security-report-1.0.schema.json` : JSON Schema Draft 2020-12.
- Le validateur doit appliquer le schéma d'enveloppe puis le schéma du payload correspondant, sans résoudre de référence réseau.
- La cohérence format/version est imposée : CycloneDX 1.6 ou SPDX 2.3.
- Les limites de taille, profondeur, cardinalité, autorisation projet/référence et fraîcheur restent des contrôles applicatifs distincts du JSON Schema.

## Schémas amont embarqués

| Format | Fichier | Source amont | Référence |
|---|---|---|---|
| CycloneDX JSON 1.6 | `upstream/cyclonedx-bom-1.6.schema.json` | [CycloneDX specification](https://github.com/CycloneDX/specification) | `schema/bom-1.6.schema.json` (commit `0bd48c88d1b1877c7a3536252e06893850763190`) |
| SPDX JSON 2.3 | `upstream/spdx-2.3.schema.json` | [SPDX specification](https://github.com/spdx/spdx-spec) | tag `v2.3`, `schemas/spdx-schema.json` |

Les fichiers amont sont conservés dans le dépôt afin que la validation soit reproductible et ne dépende jamais d'un service externe. Le schéma CycloneDX 1.6 référence également deux schémas locaux du même bundle : `spdx.schema.json` pour les identifiants de licence SPDX et `jsf-0.82.schema.json` pour les signatures. Ils sont donc embarqués eux aussi. Le schéma SPDX 2.3 autonome ne déclare pas de référence `$ref`. Les références relatives ne sont acceptées que si leur fichier cible est présent dans le bundle ; toute référence réseau est interdite. Toute mise à jour des schémas exige une revue dédiée, la mise à jour de la provenance et des fixtures.

## Fixtures

Les fichiers sous `tests/Fixtures/Securite/SEC-02/` sont des données synthétiques :
- `valid-cyclonedx-1.6.json` : enveloppe et payload CycloneDX de démonstration ;
- `valid-spdx-2.3.json` : enveloppe et payload SPDX de démonstration ;
- `invalid-mismatched-format-version.json` : cas négatif format/version incohérents.

Ces exemples ne représentent pas une SBOM de production et ne doivent jamais être ingérés comme inventaire réel.

## Règle de sécurité

Aucune validation ne doit télécharger un schéma, suivre une URL, charger un `$ref` distant ou interpréter les métadonnées des payloads comme des instructions. Les schémas sont des ressources locales versionnées.
