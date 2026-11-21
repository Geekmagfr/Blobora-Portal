# ADR 0025 — Messagerie : intégrer un outil libre par adaptateur, ne pas la développer

- **Statut :** proposé (phase 23), à valider avec la PR `phase-23-specification-messagerie`
- **Date :** 21 novembre 2026

## Contexte

Eric souhaite une discussion libre entre membres, en canaux, avec authentification unique par le portail (`modules/messagerie/SPECIFICATION.md`). Le portail vise l'hébergement mutualisé : pas de connexion permanente (WebSocket), pas de processus d'envoi de notifications vers les téléphones.

## Options

1. Développer une messagerie dans le portail (interrogation périodique, pas de notifications sur téléphone).
2. Intégrer Zulip auto-hébergé (OpenID Connect gratuit, serveur dédié à installer).
3. Intégrer Matrix (Synapse + Element) : fédéré, chiffré, plus lourd à administrer.
4. Intégrer **Nextcloud Talk**, déjà installé et entretenu sur le VPS (Nextcloud 35, Talk 25), avec applications mobiles, robots signés et `user_oidc`.

Écartés d'emblée : Mattermost (OpenID Connect réservé aux offres payantes), Rocket.Chat (limites de licence changeantes), Zulip Cloud (OpenID Connect réservé à l'offre Plus).

## Décision

Option 4, derrière une interface `AdaptateurMessagerie` (lien d'ouverture, envoi de message signé, test de connexion), pour pouvoir passer à 2 ou 3 sans toucher aux écrans ni au noyau.

## Conséquences

- Aucun serveur supplémentaire ; les messages vivent dans Nextcloud (sauvegarde et conservation à sa charge, `PRIVACY.md`).
- Instance partagée avec d'autres communautés : bouton de connexion supplémentaire, groupes préfixés, cloisonnement par un réglage global de Nextcloud à convenir avec elles.
- Appels vidéo de groupe limités sans le serveur dédié de Talk (hors périmètre).
