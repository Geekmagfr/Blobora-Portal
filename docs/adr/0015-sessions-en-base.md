# ADR 0015 — Sessions stockées en base de données

- **Statut :** proposé (phase 3), à valider avec la PR `phase-03-authentification`
- **Date :** 19 novembre 2026

## Contexte

Eric a choisi que les utilisateurs **restent connectés** par défaut, l'administrateur pouvant imposer une déconnexion après 12 heures, 7 jours ou 30 jours d'inactivité. Les sessions PHP natives (fichiers) sont effacées par le ramasse-miettes (`session.gc_maxlifetime`, 24 minutes par défaut ; nettoyage par une tâche cron sur Debian/Ubuntu) et ne permettent pas de fermer toutes les sessions d'un compte.

## Options

1. Sessions PHP natives + cookie « se souvenir de moi » séparé.
2. Sessions entièrement gérées par le portail, stockées dans une table `sessions`.

## Décision

Option 2. Le cookie `pa_session` porte un jeton aléatoire de 256 bits ; la base n'en conserve que l'empreinte SHA-256. La durée d'inactivité est lue dans le paramètre `session.duree` ; la date d'activité n'est réécrite qu'au plus toutes les 5 minutes.

## Conséquences

- « Rester connecté » fonctionne indépendamment de la configuration PHP de l'hébergeur.
- Déconnexion réelle côté serveur, « Déconnecter tous ses appareils », fermeture immédiate des sessions à la désactivation d'un compte ou à l'attribution d'un mot de passe provisoire.
- Une écriture en base au plus toutes les 5 minutes par utilisateur actif.
- Les sessions fermées s'accumulent : une purge sera ajoutée aux tâches planifiées (phase 4).
