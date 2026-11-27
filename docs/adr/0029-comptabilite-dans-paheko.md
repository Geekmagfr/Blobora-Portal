# ADR 0029 — Comptabilité dans Paheko, adhérents et caisse dans le portail

- **Statut :** accepté (validé par Eric le 27/11/2026)
- **Date :** 27 novembre 2026

## Contexte

Léognan en transition va percevoir des aides et doit formaliser ses comptes. Aujourd'hui, l'argent liquide circule sans suivi. Une aide affectée à une action demande un compte rendu financier (Cerfa 15059) dans les six mois qui suivent la fin de l'exercice. Au-delà de 153 000 € d'aides par an, il faut des comptes annuels complets.

Le portail devait accueillir des modules Adhérents et Dons. La question était d'écrire la comptabilité dans le portail ou de s'appuyer sur un outil existant.

## Options

1. **Tout développer dans le portail** : une seule interface et des données reliées. Mais la comptabilité en partie double, les exercices, les rapprochements, les budgets, les comptes rendus et les reçus fiscaux demandent des mois de travail. Une erreur y a des conséquences légales et fiscales, et la réglementation change.
2. **Tout mettre dans Paheko** (membres compris) : un seul outil pour le trésorier. Mais les bénévoles devraient quitter le portail, et les prêts, le trombinoscope et les tiers seraient coupés des adhérents.
3. **Paheko pour la comptabilité, le portail pour les adhérents et la caisse, reliés par l'API de Paheko dans un seul sens.**

Alternatives regardées : Galette (membres sans comptabilité), Dolibarr (ERP lourd pour une petite association), CiviCRM (lourd). Il n'existe pas d'équivalent dans Nextcloud.

## Décision

Option 3 :
- **Paheko** (AGPLv3) est auto-hébergé sur le VPS, **séparé** du portail, sur son sous-domaine. Le trésorier y tient la comptabilité.
- Le **portail** tient :
  - les adhérents (des tiers du noyau) ;
  - les adhésions (12 mois glissants) ;
  - l'annuaire ;
  - la **caisse**, c'est-à-dire les encaissements saisis sur le terrain par les bénévoles et les remises en banque.
- La **passerelle** envoie à Paheko une écriture par encaissement, remise ou annulation. Elle passe par la boîte d'envoi du noyau (ADR 0024), avec la pièce du portail comme référence unique, et par un adaptateur `ComptabiliteExterne`.
- Une seule source de vérité par donnée. Rien ne remonte de Paheko vers le portail, à part les vérifications.

## Conséquences

- Les bénévoles restent dans le portail, et le trésorier a un vrai outil comptable reconnu.
- Il y a un logiciel de plus à installer, mettre à jour et sauvegarder (fichier SQLite de Paheko).
- La passerelle dépend de l'API de Paheko : on fait une recette automatisée contre un vrai Paheko, et le bouton « Vérifier la connexion » sert après chaque mise à jour.
- La caisse fonctionne seule, sans Paheko, avec un export CSV comptable.
- Le module Dons et les reçus fiscaux s'appuieront sur Paheko plutôt que sur un développement interne.
