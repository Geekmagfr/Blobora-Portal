---
titre: Envoyer des courriels depuis le portail
resume: Régler le serveur d'envoi des courriels, faire un essai et suivre les derniers envois.
ordre: 36
role_min: admin
routes: [core.parametres.courriels]
mots_cles: [courriel, e-mail, mail, smtp, envoi, rappel, notification, expéditeur]
voir_aussi: [core.administration.parametres-modules, core.administration.maintenance-demo]
---
Certains modules préviennent les personnes par courriel : un rappel de retour en retard, une demande à traiter, un retour à valider… Le portail les envoie avec le serveur que vous indiquez ici. **Tant que l'envoi n'est pas activé, aucun courriel n'est programmé**, et les modules continuent d'afficher ces informations dans les « À faire » de l'accueil.

## Régler l'envoi

**Administration → Paramètres généraux → Courriels**

1. Cochez **Activer l'envoi des courriels**.
2. Indiquez l'**adresse de l'expéditeur** et, si vous le souhaitez, son **nom** (par exemple le nom du portail). Le portail propose `noreply@` suivi de son domaine ; gardez une adresse de votre domaine : beaucoup de serveurs refusent d'envoyer au nom d'une autre adresse.
3. Choisissez la **méthode d'envoi** :
   - **Serveur SMTP** (recommandé) : indiquez l'adresse du serveur, le chiffrement, et l'identifiant et le mot de passe fournis par votre hébergeur ou votre messagerie. Le port **25** est proposé par défaut ; votre fournisseur indique souvent 587 (STARTTLS) ou 465 (TLS) ;
   - **Fonction d'envoi de l'hébergement** : certains hébergements mutualisés envoient eux-mêmes les courriels du site, sans autre réglage.
4. Touchez **Enregistrer** : vous restez sur la page, prêt à faire un essai.

Le mot de passe est **conservé chiffré** : il n'est jamais réaffiché ni noté dans le journal. Pour le garder, laissez le champ vide quand vous enregistrez une autre modification.

## Faire un essai

Une fois l'envoi activé, la rubrique **Envoyer un courriel de test** propose :

- un **destinataire** de votre choix (par exemple `prenom.nom@domaine.com`), prérempli avec l'adresse de votre compte quand elle existe ;
- un **message** libre, prérempli avec un texte d'essai qui reprend le nom du portail.

Touchez **Envoyer un courriel de test** : le message part tout de suite. Si l'envoi échoue, le message du serveur s'affiche : il indique souvent la cause (mot de passe refusé, port bloqué, expéditeur non autorisé…).

> **« Peer certificate CN=… did not match expected CN=… »** : le certificat de sécurité du serveur porte un autre nom que celui indiqué dans **Adresse du serveur**. Le portail affiche alors le bon nom : indiquez-le à la place, en gardant le chiffrement. Si le serveur d'envoi est sur la même machine que le portail, « localhost » avec le chiffrement **Aucun** fonctionne aussi.

## Suivre les envois

Le tableau **Derniers courriels** montre les messages récents, leur destinataire (en partie masqué) et leur état :

- **En attente** : le serveur n'a pas encore accepté le message ; le portail réessaie automatiquement, de plus en plus espacé, pendant 24 heures ;
- **Envoyé** : le serveur l'a accepté ;
- **Abandonné** : il n'est pas parti en 24 heures. Corrigez les réglages, puis touchez **Renvoyer**.

Les courriels sont envoyés juste après l'action qui les déclenche, puis par la tâche automatique **Courriels** (visible dans **Maintenance**). Ils sont effacés de la liste après 30 jours.

## Courriels du portail lui-même

Une fois l'envoi activé, le portail envoie aussi ses propres courriels :

- **Mot de passe oublié** : le lien pour choisir un nouveau mot de passe, demandé depuis la page de connexion. Il est valable 1 heure, ne sert qu'une fois, et il est **effacé** du message conservé dès l'envoi : le tableau ne garde jamais un lien utilisable. Ce lien n'est proposé que si l'adresse du portail est connue, et en HTTPS en production ; **Maintenance** indique pourquoi il est masqué sinon.
- **Votre compte sur …** : l'invitation d'un nouveau compte, avec son identifiant et un lien valable 7 jours pour choisir son mot de passe. Comme le lien « Mot de passe oublié », il ne sert qu'une fois et il est effacé du message conservé dès l'envoi.
- **Votre mot de passe a été changé** : une alerte, sans lien ni mot de passe, à chaque changement de mot de passe d'un compte qui a une adresse.

## Réglage par la configuration du serveur

Si la personne qui a installé le portail a défini l'envoi dans le fichier de configuration (`var/config.php`) ou par des variables d'environnement, l'écran l'indique et n'est plus modifiable : changez alors ce fichier.
