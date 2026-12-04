# ADR 0044 — Liens à usage unique envoyés par courriel

- **Statut :** proposé (phase 60, décisions d'Eric du 04/12/2026)
- **Date :** 4 décembre 2026
- **Spécification :** `docs/specifications/mot-de-passe-oublie.md`

## Contexte

En cas d'oubli, seul un administrateur peut aujourd'hui attribuer un mot de passe provisoire (décision du 19/11/2026, faute de serveur de courriel). Depuis l'ADR 0042, le noyau envoie des courriels par une boîte d'envoi qui conserve le texte des messages 30 jours. Un lien de réinitialisation donne l'accès à un compte : sa création, son transport et sa conservation doivent être sûrs, sans révéler quels comptes existent.

## Options

1. **Lien signé sans stockage** (HMAC de l'identifiant, de l'expiration et de l'empreinte du mot de passe). Pas de table, mais pas d'annulation explicite, pas d'usage unique strict, et toute fuite de `app.cle` permet de fabriquer des liens.
2. **Jeton aléatoire stocké en empreinte**, usage unique réclamé atomiquement, un seul lien actif par compte. Une table de plus, mais annulation, usage unique et purge simples.
3. **Code à saisir** (6 chiffres) envoyé par courriel. Plus facile sur téléphone, mais devinable sans limites très strictes.

## Décision

Option 2, pour la réinitialisation et pour l'invitation des nouveaux comptes (même table, champ `nature`).

- Jeton de 256 bits, seule l'empreinte SHA-256 est stockée ; validité 1 heure (7 jours pour une invitation) ; usage unique par `UPDATE` conditionnel ; une nouvelle demande annule le lien précédent.
- Même réponse et même chemin d'exécution que le compte existe ou non ; l'envoi a lieu après la réponse, par la boîte d'envoi de l'ADR 0042.
- Limites séparées de celles de la connexion (3 liens par compte et par heure, 10 demandes par IP et par heure).
- Le lien est effacé du texte conservé dans `courriels_sortants` après l'envoi ou l'abandon.
- Pages du lien en `no-store` et `no-referrer`, sans ressource tierce ; fonction indisponible en production sans HTTPS.
- Un courriel d'alerte, sans lien, part à chaque changement de mot de passe.

## Conséquences

- Nouvelle table `jetons_reinitialisation` (déjà annoncée dans `DATABASE.md`) et colonne `nature` dans `tentatives_connexion`.
- Le service de courriel gagne la possibilité de réécrire le texte conservé d'un message après l'envoi, pour les origines qui le demandent.
- Le mot de passe provisoire reste le recours pour les comptes sans adresse et quand les courriels sont désactivés.
- La boîte de courriel d'une personne devient un moyen d'accès à son compte, administrateurs compris : l'alerte à chaque changement permet de le détecter.
