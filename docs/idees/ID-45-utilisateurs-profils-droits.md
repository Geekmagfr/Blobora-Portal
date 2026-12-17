# ID-45 — Gestion des utilisateurs, profils et droits d'accès (RBAC)

> **Origine :** Eric (auteur par défaut du registre) ; date non consignée.  
> **Adaptation :** mise en fiche le 17/12/2026 au format commun des idées ; le texte d'origine est conservé.  
> **Nature :** `CORE` (proposition). **Maturité :** non qualifiée. **Priorité :** non arbitrée.  
> **Numéro en double :** ID-45 désigne aussi l'idée [Pilotage domotique et visualisation 3D](ID-45-domotique-visualisation-3d.md). Renumérotation à arbitrer par Eric.

---

## 1. Présentation et objectifs

Permettre à une même installation Blobora Portal de proposer une expérience adaptée à chaque membre, par exemple des espaces et applications différents pour les parents et les enfants, tout en appliquant des autorisations réelles et centralisées.

## 2. Objectifs

- Faire évoluer Blobora Portal d'un portail organisé autour des modules vers un portail multi-utilisateurs dans lequel chaque personne dispose d'un environnement cohérent avec son profil et ses droits.
- Permettre à un administrateur de choisir quelles applications sont visibles et accessibles pour chaque utilisateur, sans dupliquer les installations ni les configurations des modules.
- Distinguer strictement la présentation (ce qui apparaît dans le portail) de la sécurité (ce que l'utilisateur est autorisé à consulter ou à exécuter).
- Concevoir un mécanisme générique utilisable dans un cadre familial, associatif ou professionnel.

## 3. Comptes, profils et groupes

Prévoir trois niveaux complémentaires de configuration :

1. **Utilisateur individuel** : compte propre à une personne, avec ses préférences et d'éventuelles exceptions.
2. **Profil utilisateur** : modèle réutilisable de configuration et de permissions, par exemple Parent, Enfant, Invité ou un profil personnalisé.
3. **Groupe d'utilisateurs** : ensemble de comptes partageant des règles ou des accès, par exemple Famille, Parents, Enfants, Bureau ou Équipe.

Profils et groupes répondent à des besoins différents : un profil définit un modèle de comportement et de droits ; un groupe rassemble des personnes pour leur appliquer des règles communes. Un utilisateur peut être membre de plusieurs groupes selon les règles qui seront définies dans la future spécification.

Prévoir l'attribution d'un profil à chaque compte, la création de profils personnalisés et la possibilité de déroger individuellement à certaines valeurs héritées. Les règles de priorité et de résolution entre profil, groupes et exceptions individuelles devront être explicites, prévisibles et documentées.

## 4. Visibilité et organisation des applications

Fournir une interface d'administration permettant de définir les applications affichées dans le portail selon les profils, les groupes ou les utilisateurs.

Exemple indicatif pour une famille :

| Application | Parent | Enfant |
|---|---|---|
| Gestion familiale | Visible | Masquée |
| Jeux | Visible | Visible |
| Gestion scolaire | Visible | Visible |
| Administration serveur | Visible | Masquée |
| Gestion des finances | Visible | Masquée |
| Bibliothèque familiale | Visible | Visible |

Fonctionnalités à prévoir :

- activer ou masquer une application pour un profil, un groupe ou un utilisateur ;
- appliquer une configuration commune à un profil puis autoriser des exceptions individuelles ;
- définir une page d'accueil et une sélection d'applications différentes selon l'utilisateur ;
- personnaliser l'ordre, les favoris et éventuellement les catégories affichées ;
- désactiver temporairement l'accès à une application sans la désinstaller ;
- distinguer les applications installées, visibles, accessibles et réellement utilisables ;
- prendre en compte les applications compatibles avec le contexte et l'environnement d'exécution courant ;
- permettre à l'administrateur de prévisualiser l'accueil tel qu'il apparaît pour un profil ou un utilisateur.

Le masquage d'une application est une règle d'interface et ne doit jamais être considéré comme une mesure de sécurité.

## 5. Autorisations et contrôle d'accès (RBAC)

Mettre en place un contrôle d'accès centralisé fondé sur les rôles et permissions (Role-Based Access Control), extensible si nécessaire à des règles complémentaires.

Distinguer notamment :

- le droit de voir une application dans le portail ;
- le droit d'ouvrir ou de lancer cette application ;
- le droit de consulter certaines données ;
- le droit de créer, modifier ou supprimer des données ;
- le droit d'utiliser des fonctions sensibles ;
- le droit d'administrer l'application ou le portail.

Prévoir des permissions suffisamment fines pour qu'un module puisse protéger ses propres opérations et ressources, sans avoir à développer son propre système de comptes et de rôles. Les permissions devront être vérifiées côté serveur ou dans la couche d'exécution de confiance, et pas uniquement par masquage des éléments d'interface.

Les accès doivent être refusés par défaut lorsqu'aucune autorisation explicite ne permet l'opération. Les changements de rôle, de groupe ou de permission doivent être pris en compte sans laisser subsister des droits obsolètes dans une session ou un cache.

## 6. Responsabilités des modules et du noyau

La gestion des utilisateurs, profils, groupes et autorisations relève du noyau de Blobora Portal. Les modules ne doivent pas réinventer chacun leur propre annuaire, leurs propres profils ou leur propre moteur RBAC.

Les modules devront pouvoir déclarer, dans leur manifeste ou contrat normalisé, les permissions et capacités nécessaires à leurs fonctions. Ils pourront également proposer des permissions propres à leur domaine, avec des identifiants stables, une description compréhensible et une granularité adaptée.

Le noyau devra :

- gérer les comptes, profils, groupes et associations ;
- résoudre les droits effectifs d'un utilisateur ;
- centraliser la vérification des permissions ;
- fournir aux interfaces une liste d'applications filtrée selon la visibilité, les droits et la compatibilité ;
- exposer aux modules une API documentée pour connaître le contexte utilisateur et vérifier une permission ;
- appliquer les contrôles d'accès aux routes, API, actions et ressources, et pas seulement aux menus ;
- fournir des mécanismes cohérents de refus d'accès et de journalisation des événements sensibles.

Les modules restent responsables de leurs règles métier et de la protection de leurs opérations spécifiques, mais s'appuient sur les identités et mécanismes d'autorisation du noyau.

## 7. Exemple d'expérience attendue

Dans une installation familiale, un administrateur crée les comptes des parents et des enfants, puis attribue les profils correspondants.

- Les parents voient les outils d'administration, les finances et la gestion familiale.
- Les enfants voient les jeux, la bibliothèque et les outils scolaires.
- Certaines applications, comme le calendrier familial, sont communes.
- Un enfant peut disposer d'une exception individuelle sans modifier le profil des autres enfants.
- Une application masquée pour un enfant ne devient pas accessible en saisissant directement son URL : le noyau et le module vérifient également les autorisations.
- L'administrateur peut temporairement suspendre une application ou un droit sans désinstaller le module.

Le même mécanisme doit pouvoir être réutilisé pour une association (administrateurs, bénévoles, adhérents) ou une petite entreprise (direction, équipe, invités), sans intégrer de logique spécifique à la famille dans le noyau.

## 8. Articulation avec les autres idées et mécanismes existants

- **ID-27 — Gestion des groupes utilisateurs** : à rapprocher de cette idée et à intégrer dans une vision cohérente des comptes, groupes, profils et droits. Éviter deux systèmes concurrents.
- **ID-34 — Classification unifiée des applications, boutique et menu Desktop** : exploiter les métadonnées et l'API de découverte des applications, en ajoutant le filtrage selon l'utilisateur, ses droits et ses préférences. La classification d'une application ne vaut jamais autorisation.
- **Préférences du Desktop et des widgets** : distinguer les préférences personnelles (favoris, ordre, disposition, masquage visuel) des règles d'administration et des permissions de sécurité.
- **Authentification existante ou future (dont LDAP)** : séparer l'identité et l'authentification de la gestion des profils et autorisations ; un fournisseur d'identité ne doit pas imposer le modèle métier des droits de Portal.

## 9. Principes de sécurité et de confidentialité

- Ne jamais assimiler une application masquée à une application protégée.
- Vérifier les autorisations à chaque opération sensible, y compris via API et accès direct.
- Appliquer le principe du moindre privilège.
- Prévoir une séparation claire entre administration du portail, administration d'un module et utilisation courante.
- Éviter qu'un utilisateur puisse s'accorder des droits ou modifier son profil sans autorisation.
- Tracer les changements d'autorisations et les actions d'administration pertinentes, avec une journalisation proportionnée.
- Prévoir une gestion sûre des sessions et la prise en compte des révocations de droits.
- Ne pas exposer dans les interfaces les noms ou données d'autres utilisateurs lorsque cela n'est pas nécessaire.
- Documenter les comportements en cas de module ancien ne déclarant pas encore ses permissions.

## 10. Périmètre à préserver pour la future spécification

L'idée couvre l'ensemble des éléments suivants, même si leur réalisation est phasée :

1. comptes utilisateurs et gestion de leur cycle de vie ;
2. profils prédéfinis et profils personnalisés ;
3. groupes d'utilisateurs et appartenance à plusieurs groupes si retenu ;
4. héritage des règles et exceptions individuelles ;
5. visibilité des applications selon utilisateur, profil et groupe ;
6. préférences d'accueil et d'organisation propres à chaque utilisateur ;
7. permissions RBAC et droits fins par fonctionnalité ou ressource ;
8. API centrale d'identité, de contexte utilisateur et de vérification des permissions ;
9. déclaration des permissions requises par les modules ;
10. contrôle effectif côté serveur/API, indépendamment de l'interface ;
11. intégration avec la découverte des applications et le futur Desktop ;
12. sécurité des sessions, révocation, audit et compatibilité avec les modules existants.

Aucune implémentation ni aucun format de manifeste n'est imposé à ce stade. La première tâche, lorsque l'idée sera basculée en développement, devra être une spécification d'architecture étudiant l'existant (notamment ID-27, ID-34, l'authentification et les contrats de modules), les règles de résolution des droits, les migrations et la compatibilité ascendante.

**Décision d'Eric :** conserver l'ensemble de cette proposition dans la boîte à idées comme évolution transversale du noyau Blobora Portal. Ne pas réduire le besoin à un simple filtre d'affichage des applications.
