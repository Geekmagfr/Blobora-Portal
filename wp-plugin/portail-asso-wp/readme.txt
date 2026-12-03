=== Blobora – catalogue ===
Contributors: geekmagfr
Tags: association, catalogue, vélo, stock, shortcode
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Affiche sur votre site les objets publiés par un portail Blobora (vélos à vendre ou à prêter…).

== Description ==

[Blobora](https://github.com/Geekmagfr/Blobora-Portal) est un portail libre (AGPLv3) et modulaire, par exemple pour une association : stock de vélos et de matériel, prêts, atelier participatif.

Cette extension interroge l'API publique du portail, en lecture seule, et affiche une grille des objets publiés. Un clic sur un objet ouvre sa fiche (photos, caractéristiques, prix) sur la même page du site.

* Shortcode `[pa_stock]` et bloc « Catalogue Blobora ».
* Filtres Catégorie et Taille pour les visiteurs (facultatifs), pages numérotées.
* Réponses gardées en cache (5 minutes par défaut) ; si le portail ne répond plus, la dernière liste connue reste affichée 24 heures.
* Aucune écriture vers le portail, aucun compte, aucune donnée personnelle : seuls les objets et les champs que l'administrateur du portail a rendus publics sont reçus.

== Installation ==

1. Sur le portail : Paramètres → Consultation publique → cocher « Activer », choisir les destinations publiées.
2. Sur WordPress : téléverser l'archive de l'extension (Extensions → Ajouter → Téléverser), l'activer.
3. Réglages → Blobora : indiquer l'adresse du portail (https://portail.mon-asso.fr), puis « Tester la connexion ».
4. Ajouter à une page le bloc « Catalogue Blobora » ou le shortcode `[pa_stock liste="vente" filtres="oui"]`.

== Frequently Asked Questions ==

= Quels attributs accepte le shortcode ? =

* `liste` : destination (`vente`, `pret`…) ; vide : toutes les destinations publiées.
* `famille`, `categorie`, `taille` : restreindre la liste (codes du portail).
* `colonnes` : 1 à 6 (3 par défaut) ; `par_page` : 1 à 100 (12 par défaut).
* `filtres="oui"` : listes Catégorie et Taille pour le visiteur.

= Un objet vendu apparaît encore =

La liste est gardée en cache quelques minutes (réglable). « Vider le cache » dans Réglages → Blobora force une mise à jour.

== Changelog ==

= 1.1.0 =
* Le portail s'appelle désormais Blobora : nouveaux libellés (menu Réglages → Blobora, bloc « Catalogue Blobora »). Le shortcode [pa_stock], le bloc et les réglages existants continuent de fonctionner sans rien refaire.

= 1.0.0 =
* Première version : shortcode, bloc, fiche sur le site, filtres, pagination, cache et copie de secours.
