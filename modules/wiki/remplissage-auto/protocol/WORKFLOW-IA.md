# Workflow de travail multi-IA

## Rôles suggérés

- **IA rédactrice** : propose une extraction ou une page, sans valider les faits.
- **IA vérificatrice** : contrôle chaque phrase contre les sources, relève les extrapolations et les citations manquantes.
- **Bénévole référent** : confirme que les documents et observations correspondent au véhicule.
- **Référent technique compétent** : valide les procédures sensibles et les décisions d'intervention.
- **Mainteneur Git** : fusionne les contributions et déclenche la publication BookStack.

Les rôles peuvent tourner entre ChatGPT, Claude et Gemini. Aucun modèle n'est une autorité technique.

## Cycle obligatoire

1. Fournir à l'IA `AGENTS.md`, la page concernée et les sources exactes.
2. Demander une extraction fidèle avec citations précises.
3. Demander séparément une revue critique à une autre IA.
4. Comparer les propositions avec les sources primaires.
5. Faire relire par un bénévole humain.
6. Ouvrir une Pull Request.
7. Fusionner seulement après validation.
8. Publier vers BookStack.

## Prompt de contribution réutilisable

> Tu contribues au dépôt documentaire Goupil G3. Lis `AGENTS.md` et `protocol/REGLES-DOCUMENTATION-STRICTE.md`. Travaille exclusivement à partir des documents et photos fournis, sauf demande explicite de recherche externe. N'invente aucune information. Pour chaque affirmation, indique son statut, sa preuve et son applicabilité au VIN `VRWG3LB6C90000368`. Pour chaque PDF, donne le numéro de page PDF exact et le numéro imprimé si différent. Si tu ne peux pas vérifier une page, écris « page à relever ». Sépare faits, observations, hypothèses et questions. Termine par les sources, les informations à confirmer et l'historique des modifications. Propose les changements sous forme de fichiers Markdown, sans publier ni valider toi-même.

## Revue croisée

L'IA de revue doit répondre :
- Quelles affirmations ne sont pas sourcées ?
- Quelles sources ne prouvent pas l'affirmation associée ?
- Quelles pages PDF semblent erronées ou absentes ?
- Des données d'une autre variante sont-elles attribuées au véhicule ?
- Une hypothèse est-elle présentée comme un fait ?
- Une consigne pourrait-elle entraîner une manipulation dangereuse ?
- Quelles contradictions doivent rester visibles ?
