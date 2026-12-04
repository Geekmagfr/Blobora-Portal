# ADR 0042 — Courriels envoyés par le noyau, par une boîte d'envoi

- **Statut :** proposé (phase 54, décision d'Eric du 03/12/2026 : « Ajouter l'envoi d'e-mails au noyau »)
- **Date :** 3 décembre 2026

## Contexte

Le module Vestiaire des enfants (reprise de l'application Garde-Robe) prévient les parents par courriel : demande de vêtements, retour signalé à valider, prêts en retard. Jusqu'ici le portail n'envoyait aucun courriel (décision du 19/11/2026 pour les mots de passe : pas de dépendance à un serveur d'e-mail). Le besoin est transverse : la feuille de route prévoit aussi des rappels de retour et de cotisation pour les autres modules. Contraintes :

- un module ne doit pas embarquer sa propre bibliothèque (ADR 0041 : `vendor/` appartient au noyau) ;
- un serveur SMTP lent ou en panne ne doit ni ralentir ni faire échouer l'écriture métier ; rien ne doit partir pour une écriture annulée ;
- la cible est un hébergement mutualisé sans shell : l'administrateur doit pouvoir tout régler depuis l'interface, et le mot de passe SMTP ne doit pas être lisible dans une sauvegarde de la base ;
- les courriels contiennent des données personnelles (adresse, prénom d'un enfant, nom d'un vêtement).

## Options

1. **Chaque module envoie lui-même** (fonction `mail()` ou bibliothèque dans son dossier) : duplication, envoi pendant la transaction, réglages éparpillés.
2. **Client SMTP écrit pour le projet** : aucune dépendance, mais STARTTLS, authentification, encodages et cas limites des serveurs à maintenir nous-mêmes.
3. **Service du noyau avec boîte d'envoi**, sur le modèle des événements diffusés (ADR 0024), et **PHPMailer** pour le transport.

## Décision

Option 3.

- **Dépendance** : `phpmailer/phpmailer` ^6.12 (LGPL-2.1, sans dépendance, PHP pur ; déjà utilisée par Garde-Robe). Elle gère SMTP avec STARTTLS ou TLS implicite et certificat vérifié, l'authentification, l'encodage UTF-8 et la fonction `mail()` de l'hébergement.
- **Boîte d'envoi** `courriels_sortants` (`core/0020`) : `Courriels::programmer(origine, Courriel)` écrit le courriel **dans la transaction de l'écriture métier**. Rien n'est programmé quand l'envoi est désactivé, ni pour une donnée de démonstration. Envoi juste après la réponse (`Kernel::terminer()`), puis tâche `core.courriels` toutes les 5 minutes, réessais à intervalle croissant pendant 24 h, puis « abandonné » (visible, renvoyable). Purge après 30 jours.
- **Réglages** dans *Paramètres généraux → Courriels* (administrateur) : actif, expéditeur, méthode (SMTP ou fonction de l'hébergement), serveur, port, chiffrement, identifiant, mot de passe. Le mot de passe est chiffré par le `Chiffreur` (AES-256-GCM, clé dérivée de `app.cle`) sous la clé `courriel.smtp_secret`, jamais réaffiché ni journalisé. Un bouton envoie un courriel de test à l'adresse de l'administrateur, tout de suite.
- **Configuration du serveur prioritaire** : `courriel.*` dans `var/config.php` ou variables `PORTAIL_COURRIEL_*` (Mailpit en développement) ; l'écran passe alors en lecture seule.
- **Tests** : transport `TransportEnregistre` (fichier `var/courriels-sortants.jsonl`), jamais de réseau.
- Texte brut seulement ; sujet sans retour à la ligne ; un destinataire par courriel (jamais d'adresses des autres en copie).

## Conséquences

- Un module ne connaît ni SMTP ni PHPMailer : il construit un `Courriel` et le programme. `Courriels::actif()` lui permet d'adapter ses écrans (« les parents sont prévenus par courriel »).
- Envoi « au moins une fois » : un serveur qui accepte trop lentement peut produire un doublon, acceptable pour un message d'information.
- La table contient des données personnelles pendant 30 jours au plus (PRIVACY.md) ; l'écran ne montre l'adresse que masquée en partie, et les journaux techniques ne citent que l'identifiant et l'origine.
- Ouvre la voie, plus tard et après décision, à la réinitialisation du mot de passe par courriel (SPECIFICATION.md §17) et aux rappels des autres modules.
