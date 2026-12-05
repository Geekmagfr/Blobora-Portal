# Protocole de documentation stricte

## 1. Modèle de preuve

Une affirmation technique = une ou plusieurs preuves identifiables. Utiliser une table lorsque plusieurs affirmations sont présentes.

| Affirmation | Statut | Preuve | Applicabilité au VIN | Action |
|---|---|---|---|---|
| Exemple d'affirmation | INCONNU | Aucune source | Non établie | Demander la donnée |

## 2. Hiérarchie indicative des sources

1. Plaque constructeur du véhicule, document constructeur applicable au VIN, schéma constructeur de la bonne variante, mesure documentée.
2. Documentation officielle constructeur de gamme/révision connue.
3. Réglementation et publications officielles.
4. Documentation fabricant d'un composant identifié.
5. Documentation fournisseur/distributeur.
6. Retour d'expérience identifié et contextualisé.
7. Forum, annonce, vidéo ou publication non officielle.
8. Réponse d'une IA : piste de recherche uniquement, jamais preuve.

Cette hiérarchie ne rend pas automatiquement une source applicable au véhicule. La date, la variante, la révision et le VIN restent à vérifier.

## 3. Citation d'un PDF

Format recommandé :

`[S-XXX] Organisme, Titre, référence/révision, date, PDF p. 12 (pagination imprimée p. 10), §/figure/tableau, URL ou chemin du fichier.`

Ne jamais inventer une page. Si la page n'a pas été contrôlée : `PDF : page à relever`.

## 4. Citation d'une page web

Format recommandé :

`[S-XXX] Auteur/organisme, « Titre », URL, consulté le AAAA-MM-JJ, section pertinente.`

Archiver une copie ou un export lorsque les conditions d'utilisation le permettent. Les pages web peuvent changer.

## 5. Données du véhicule

Les données du G3 de l'association doivent être distinguées des données générales de la gamme. Toute mesure doit mentionner :
- date et auteur ;
- instrument et plage/résolution si pertinent ;
- conditions de mesure ;
- points de mesure ;
- unité ;
- résultat brut ;
- interprétation séparée ;
- photos ou fichier associé.

## 6. Désaccords et corrections

Ne pas écraser silencieusement une information. Ajouter une note de correction, conserver la source précédente et expliquer pourquoi elle n'est plus retenue. Une information contradictoire prend le statut `CONTREDIT` jusqu'à résolution.

## 7. Modèle de fin de page

Toutes les pages techniques terminent par :

```markdown
## Sources et références
- [S-XXX] ...

## Informations à confirmer
- ...

## Historique des modifications
- AAAA-MM-JJ — Auteur — Modification — Motif
```
