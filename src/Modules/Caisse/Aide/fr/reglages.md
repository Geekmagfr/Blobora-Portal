---
titre: Régler la caisse et la comptabilité (Paheko)
resume: Caisses, natures et comptes comptables, seuil de remise, et envoi des écritures vers Paheko.
ordre: 50
role_min: admin
routes: [caisse.reglages]
mots_cles: [paheko, compte, plan comptable, nature, caisse, api, trésorier]
---
## Caisse

**Administration › Caisse** : les **caisses** (« Caisse atelier », « Caisse fête du vélo »…) et celle proposée en premier, les **natures** d'encaissement et leur compte de produit, les comptes des moyens de paiement, et le **seuil** de remise en banque.

## Comptabilité dans Paheko

Le portail peut envoyer chaque encaissement, remise et annulation comme une **écriture** dans Paheko, où le trésorier tient les comptes.

1. Dans Paheko, créez un identifiant d'API (Configuration › Fonctions avancées › API).
2. Ici : adresse de Paheko (en https), identifiant et mot de passe d'API (conservé chiffré), date de début des envois.
3. **Vérifier la connexion** : exercice ouvert, comptes présents dans le plan comptable.
4. Quand la personne qui tient les comptes a vérifié la correspondance des comptes : **Valider et commencer les envois**.

Si Paheko ne répond pas, l'écriture attend et repart plus tard, sans doublon. La liste des envois montre leur état et propose **Renvoyer**.

::: attention
Sans Paheko, la caisse fonctionne seule : utilisez l'export comptable CSV.
:::
