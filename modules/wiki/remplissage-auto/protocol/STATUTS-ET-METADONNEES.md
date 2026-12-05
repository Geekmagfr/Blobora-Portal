# Statuts, métadonnées et conventions

## Statuts d'information

- `VÉRIFIÉ`
- `OBSERVÉ`
- `PROBABLE — À CONFIRMER`
- `INCONNU`
- `CONTREDIT`
- `OBSOLÈTE`

## Identifiants

- Sources : `S-001`, `S-002`, ...
- Observations : `OBS-AAAA-MM-JJ-001`
- Actions : `ACT-001`, ...
- Décisions : `DEC-001`, ...
- Essais : `TEST-001`, ...

Ne jamais réutiliser un identifiant supprimé.

## Nommage des fichiers

- Pages : `NN-sujet-en-kebab-case.md`
- Photos : `AAAA-MM-JJ-zone-description-001.jpg`
- Documents : conserver le nom original ; ajouter une fiche de source.
- Dates : `AAAA-MM-JJ`.
- Unités : SI, avec unités explicites.

## Métadonnées de page

En tête de page, utiliser si utile :

```yaml
---
title: "Titre de la page"
status: "brouillon"
review_status: "à relire"
vehicle_vin: "VRWG3LB6C90000368"
last_reviewed: "AAAA-MM-JJ"
---
```

Ne pas renseigner une date fictive. Les métadonnées YAML sont éditoriales et ne constituent pas une preuve.
