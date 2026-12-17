# ID-43 — Export et restauration autonomes des données d'un module

> **Origine :** Eric, 09/12/2026, à partir de la réflexion sur les sauvegardes et la portabilité des modules.  
> **Adaptation :** mise en fiche le 17/12/2026 au format commun des idées ; le texte d'origine est conservé.  
> **Nature :** à qualifier. **Maturité :** non qualifiée. **Priorité :** non arbitrée.

---

## 1. Présentation et objectifs

*Permettre à chaque module de sauvegarder, exporter, transporter et restaurer son propre périmètre fonctionnel, sans imposer un dump global de la base de données. Cette proposition reste en réflexion : elle ne constitue ni une spécification validée ni une autorisation de commencer son développement.*

Chaque module doit pouvoir produire une archive portable contenant l'ensemble des données qui lui appartiennent et les ressources nécessaires pour les réutiliser sur une autre installation Blobora Portal. L'export ne doit pas se limiter aux lignes de ses tables : il doit également inclure les fichiers associés (photos, pièces jointes, documents, médias et autres fichiers déposés par l'intermédiaire du module), avec leurs métadonnées et leurs liens vers les enregistrements concernés. Exemple : un module de gestion de stock doit pouvoir exporter les vélos et les pièces, mais aussi toutes leurs photos, afin qu'une restauration reconstruise un inventaire réellement exploitable.

## 2. Périmètre et principes à préserver

- Le module identifie explicitement les données dont il est propriétaire : tables, enregistrements, relations, paramètres métier et ressources fichiers. L'export ne doit pas aspirer les données sans rapport appartenant au noyau ou à d'autres modules.
- Les données doivent être exportées de manière cohérente : les relations internes, identifiants fonctionnels, métadonnées et associations entre enregistrements et fichiers doivent être conservés ou remappés proprement à l'import.
- Tous les fichiers gérés ou déposés via le module doivent être retrouvés, y compris lorsqu'ils sont stockés hors de son répertoire ou dans un service de stockage mutualisé. Le paquet doit préserver leur contenu, leur type, leurs métadonnées utiles et leur rattachement.
- Le module doit pouvoir déclarer les dépendances nécessaires à la compréhension et à la restauration de ses données. Lorsqu'une donnée ou une ressource appartient à un autre module ou au noyau, elle ne doit pas être copiée aveuglément : prévoir un mécanisme explicite de référence, de contribution à l'export ou de dépendance, avec contrôle des droits et de la disponibilité.
- À l'import, vérifier la présence et la compatibilité des dépendances, l'intégrité de l'archive, les versions de format et les éventuelles migrations. Rendre visibles les éléments manquants ou incompatibles avant de modifier les données de destination.
- Prévoir les cas de restauration sur une installation vierge, de transfert vers un autre portail, de duplication d'un environnement et de réimport dans un module déjà alimenté. Les collisions d'identifiants, doublons et conflits de données doivent être traités explicitement.
- L'export doit pouvoir être préparé et vérifié avant son téléchargement ; l'import doit présenter un bilan compréhensible et permettre, autant que possible, une simulation ou une validation préalable.
- Ne pas exporter automatiquement les secrets, jetons, mots de passe, clés privées ou données d'accès à des services externes. Leur réinitialisation ou leur reconfiguration doit suivre un parcours sécurisé distinct.
- Prévoir les volumes importants, les interruptions, la reprise, les contrôles d'intégrité et une progression fidèle aux étapes réellement effectuées.
- Documenter les limites : données externes non maîtrisées par le module, fichiers temporaires, caches, données calculées/reconstructibles et informations relevant d'autres modules.
- Le mécanisme doit être utilisable par les modules tiers et communautaires via un contrat public, sans accès direct aux tables internes d'autres composants.

## 3. Distinction avec la sauvegarde globale du portail

Cette idée complète **ID-32 — Gestion globale des sauvegardes**, mais ne la remplace pas :

- la sauvegarde globale protège une installation complète et son état cohérent ;
- l'export d'un module produit un paquet ciblé, portable et réimportable indépendamment des données des autres modules ;
- une restauration globale peut s'appuyer sur les mécanismes de sauvegarde des modules, tout en conservant la responsabilité de coordonner le noyau, la base, les fichiers partagés et les services transversaux.

Le contrat d'export/import devra donc être conçu comme une capacité standard de la plateforme, et non comme une succession de scripts spécifiques à chaque module.

**Origine :** proposition formulée par Eric le 09/12/2026, à partir de la réflexion sur les sauvegardes et la portabilité des modules. **Statut :** idée en réflexion, à arbitrer avant toute spécification ou mise en développement.

## 4. Contrat commun d'export/import et responsabilités du noyau

- Le noyau Portal fournit un contrat public et des services communs permettant à chaque module de participer à l'export et à la restauration de son périmètre. Un module qui implémente ce contrat bénéficie des mêmes capacités sans devoir réinventer toute la chaîne de sauvegarde.
- Le module décrit ses données propres et les opérations nécessaires pour les exporter et les réimporter. Il reste responsable de la connaissance de son modèle métier ; le noyau orchestre le processus, les contrôles communs et la constitution de l'archive.
- Pour les fichiers stockés dans un espace mutualisé ou un service de stockage géré par le noyau, le module doit pouvoir demander l'inclusion des ressources auxquelles ses données font référence sans connaître leur emplacement physique. Le noyau résout ces références, vérifie les droits et fournit le contenu nécessaire à l'archive.
- Les dépendances intermodules doivent être explicites. Si, par exemple, un module de stock référence les comptes utilisateurs du portail, il ne doit pas exporter clandestinement les comptes ni leurs informations privées. Il déclare cette dépendance et fournit les références nécessaires ; l'import vérifie la présence du module cible et prévoit une stratégie de réassociation, de correspondance ou de signalement des références impossibles à résoudre.
- Distinguer les éléments appartenant au module, les ressources partagées qu'il utilise et les données externes qu'il ne possède pas. Le contrat doit permettre de contribuer à un export coordonné sans créer de copies incohérentes ni contourner les permissions.
- Le noyau orchestre les dépendances, l'ordre de restauration, les contrôles d'intégrité et les rapports d'import. Les modules tiers et communautaires doivent pouvoir implémenter le même contrat public que les modules officiels.
- Étudier la possibilité de réutiliser ces contributions modulaires dans une sauvegarde globale, sans confondre les deux produits : l'export autonome reste ciblé et portable ; la sauvegarde globale doit en plus coordonner l'état complet du noyau, les données transversales et les services partagés.

## 5. Exemple de parcours

Pour un module de gestion de stock, l'archive contient les fiches des vélos et des pièces, leurs relations, les photos et documents associés, ainsi que les métadonnées nécessaires pour les rattacher correctement après restauration. Si les fiches mentionnent des utilisateurs gérés par le noyau, le paquet conserve les références utiles et déclare la dépendance ; il n'embarque pas les comptes eux-mêmes. Lors de l'import sur un autre portail, le système vérifie cette dépendance et permet de faire correspondre les références aux utilisateurs disponibles ou signale clairement ce qui ne peut pas être restauré automatiquement.

Ces précisions complètent l'idée sans figer le format d'archive, les API, le modèle de dépendances ni les choix d'implémentation. Ils seront étudiés seulement lors d'une éventuelle bascule en spécification.
