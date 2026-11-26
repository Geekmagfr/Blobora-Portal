# ADR 0024 — Événements diffusés par une boîte d'envoi du noyau

- **Statut :** accepté (PR #25, 21/11/2026), mis en œuvre en phases 24 à 26
- **Date :** 21 novembre 2026

## Contexte

Le module Messagerie doit publier dans Talk les objets confiés enregistrés par le module Stock (SPECIFICATION.md §17.3). Un module ne lit pas les tables d'un autre composant (CLAUDE.md §3) et le noyau ne connaît aucun module par son nom. Un appel réseau vers Nextcloud ne doit jamais faire échouer ni ralentir l'enregistrement d'un objet, et une notification ne doit pas partir pour une écriture finalement annulée. Sur un mutualisé, le planificateur peut ne passer que rarement (mode « paresseux »).

## Options

1. Le module Stock appelle directement Talk : couplage, et échec réseau dans la transaction.
2. Le module Messagerie interroge périodiquement les objets du Stock : lecture des tables d'un autre module, et délai.
3. **Boîte d'envoi du noyau** : un module déclare ses types d'événements et en émet par un service du noyau, dans sa transaction ; un module déclare des **destinations** qui les reçoivent.

## Décision

Option 3.

- `ModuleInterface::evenements()` déclare les types (code préfixé, libellé) ; `EvenementsDiffuses::emettre(code, données sans donnée personnelle)` écrit une ligne par destination active dans `evenements_sortants`, dans la transaction appelante.
- `ModuleInterface::destinations()` déclare les destinations (`DestinationInterface::envoyer()`).
- Après l'envoi de la réponse (`Kernel::terminer()`, après `fastcgi_finish_request()` sous PHP-FPM ; sous mod_php la personne attend au plus le délai réseau), le noyau tente l'envoi (délai réseau court) ; la tâche planifiée réessaie avec un intervalle croissant pendant 24 h, puis marque l'envoi abandonné, visible dans Paramètres → Messagerie et Maintenance.
- Rien n'est émis pour une ligne `is_demo = 1`. Purge après 30 jours.

## Conséquences

- Stock ne sait rien de Talk ; Messagerie ne lit aucune table du Stock.
- Une notification peut arriver en double si Nextcloud répond trop tard (envoi « au moins une fois ») : acceptable pour un message d'information.
- Le même mécanisme servira aux rappels par e-mail et aux webhooks.
