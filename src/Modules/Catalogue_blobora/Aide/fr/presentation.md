---
titre: Présentation du module Gestion du catalogue
resume: À quoi sert la Gestion du catalogue, et pourquoi elle n'existe que sur une copie d'essai.
ordre: 95
role_min: admin
routes: []
mots_cles: [module, catalogue, publication, renouvellement, signature, mainteneur, présentation]
---
La **Gestion du catalogue** est l'outil du mainteneur du projet Blobora. Elle publie le **catalogue des versions**, le fichier signé qui dit à tous les portails quelles versions existent, et le **renouvelle** chaque mois.

- Elle ne fonctionne **que hors production** (pré-production, recette, qualification, développement) : sur un portail réel, elle est indisponible et rien d'elle n'est chargé.
- Elle n'est **pas distribuée** : ni archive, ni place dans le catalogue. Elle n'existe que dans une installation par Git, sur le poste du mainteneur.
- Elle ne construit pas les versions : c'est le travail de GitHub. Elle signe ce que GitHub a construit, puis le publie.
