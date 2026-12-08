# CURRENT_SPRINT.md — Tâches actives

**Sprint ouvert le :** 05/12/2026 · **Objectif :** clore le jalon 13 (mot de passe oublié, invitations), puis ouvrir le module Gestion du catalogue (jalon 14), module Wiki 1.0.0 (WIK-02) et la spécification ID-34.

**Règles**
- 3 à 6 tâches. Une tâche n'entre ici qu'avec ses fichiers prévus et ses critères « fini quand ».
- Claude ne commence une tâche absente de ce fichier qu'avec l'accord d'Eric, et une seule à la fois.
- Au début d'une tâche : état ◐ ici et dans la roadmap du composant. À la fin (PR) : critères cochés avec le résultat réel des tests ; dans la PR, la tâche passe ☑ dans sa roadmap, les critères sont recopiés dans `ACCEPTANCE_TESTS.md` et la tâche sort d'ici.
- Une tâche bloquée prend `[!]` et « Bloquée par : … » ; elle reste ici tant qu'Eric ne l'a pas renvoyée dans sa roadmap.
- `AUTO` : test automatisé nommé dans la PR · `VPS` : vérification d'Eric sur le VPS · `DOC` : relecture.

---

## CORE-43 — Mot de passe oublié · ☐
Branche `core-43-mot-de-passe-oublie` · version mineure suivante du noyau · *Dépend de : CORE-37 ☑, CORE-42 ☑*  
Spéc. `docs/specifications/mot-de-passe-oublie.md` §3 à §10 · ADR 0044

**Fichiers prévus**
- `migrations/core/0023_jetons_reinitialisation.sql`, `DATABASE.md` (table `jetons_reinitialisation`, nature des tentatives)
- Domaine et service du noyau (création, empreinte, expiration et réclamation atomique d'un jeton) ; contrôleurs et gabarits publics `/mot-de-passe/oublie` et `/mot-de-passe/nouveau/{jeton}` ; lien sur la page de connexion
- Courriels : lien, alerte à chaque changement de mot de passe ; effacement du lien dans `courriels_sortants` après envoi
- Tâche de purge ; repère « sans adresse » dans Comptes
- `src/Core/Aide/fr/` (article), `translations/`, `SECURITY.md`, `CHANGELOG.md`, tests

**Fini quand**
- [ ] Compte existant, inexistant, sans adresse ou désactivé : même réponse ; un courriel programmé dans le premier cas seulement (AUTO)
- [ ] Lien valable : mot de passe changé, anciennes sessions fermées, jetons des applications révoqués, journal, alerte programmée, connexion directe (AUTO)
- [ ] Enregistrement en échec : aucune session ouverte (AUTO)
- [ ] Lien expiré, réutilisé, annulé ou inconnu : même message ; deux envois simultanés → un seul réussit (AUTO)
- [ ] Le jeton n'apparaît ni dans `courriels_sortants` après envoi, ni dans les logs, ni dans le journal (AUTO)
- [ ] Courriels désactivés, ou production sans HTTPS : lien masqué, `/mot-de-passe/oublie` répond 404 (AUTO)
- [ ] `composer test`, `composer analyse`, `bin/console aide:verifier` verts (AUTO)
- [ ] VPS : lien reçu, mot de passe changé, connecté directement, autre appareil déconnecté, alerte reçue (VPS)

## CORE-44 — Invitations des nouveaux comptes · ☐
Branche `core-44-invitations` · version mineure suivante du noyau · *Dépend de : CORE-43*  
Spéc. `docs/specifications/mot-de-passe-oublie.md` §5

**Fichiers prévus**
- Création d'un compte : choix « invitation » ou « mot de passe provisoire »
- Courriel d'invitation (lien valable 7 jours) ; Comptes : état de l'invitation et **Renvoyer l'invitation**
- Aide, traductions, `CHANGELOG.md`, tests

**Fini quand**
- [ ] Invitation envoyée ; le compte invité ne peut pas se connecter avant acceptation ; acceptation ; renvoi ; expiration (AUTO)
- [ ] Une personne invitée choisit son mot de passe sans que l'administrateur le connaisse (VPS)

## CTL-01 — Module Gestion du catalogue 1.0.0 · ◐
Branche `ctl-01-module-catalogue` · module 1.0.0 · *Dépend de : CORE-46 ☑*  
Spéc. `docs/specifications/catalogue-blobora.md` §4.1 à §4.5, §4.9 · ADR 0045 à 0047 · cadre `modules/catalogue_blobora/MODULE.md`

**Fichiers prévus**
- `src/Modules/Catalogue_blobora/` : `module.json` (`environnements` hors production, `distribue: false`, effet `publication_catalogue`), `Module.php`, `Permissions.php`, migrations, écrans Paramètres, Tableau de bord, Publier une version, Renouveler, Clés ; tâche quotidienne ; « À faire » ; `Aide/fr/`
- `modules/catalogue_blobora/MODULE.md` (de « à créer » à l'état réel), `CHANGELOG.md`, tests

**Fini quand**
- [ ] En production, le module est Indisponible et rien n'en est chargé (AUTO)
- [ ] Publication d'une version (GitHub et SFTP) avec vérification et reprise après coupure (AUTO pour la logique, poste local pour le réel)
- [ ] Renouvellement automatique dès J-10, signalé dans « À faire » (AUTO)
- [ ] Publication réelle et renouvellement depuis le poste d'Eric ; les deux adresses du catalogue identiques et vérifiées (VPS / poste)

## CORE-53 — Profils d'application connectée fournis par les modules · ☐
Branche `core-53-profils-applications` · version mineure suivante du noyau · ADR 0049 · requis par WIK-03 · **priorité** (wiki en production)  
Spéc. `docs/adr/0049-profils-d-application-connectee.md`, `modules/wiki/SPECIFICATION.md` §4

**Fichiers prévus**
- `ModuleInterface::profilsApplications()`, `ProfilApplicationInterface` et valeurs du profil ; `ModuleAbstrait` (vide par défaut)
- Migration `core/0023` ou suivante : `applications_connectees.profil`, `module_origine` ; `DATABASE.md`
- Revendication `groups` au format `objets` (défaut) ou `noms` selon le profil ; écran du noyau qui récapitule une application proposée par un module, validation, secret et configuration affichés une fois ; mention « créée par le module … » ; profil par défaut si le module est désactivé
- `docs/DEVELOPPER_UN_MODULE.md`, `API.md §2`, `SPECIFICATION.md §17.1`, aide « Applications connectées », `CHANGELOG.md`, tests

**Fini quand**
- [ ] Sans profil : jetons et `userinfo` identiques à avant (Nextcloud inchangé) (AUTO)
- [ ] Profil `noms` : `groups` en liste de noms dans le jeton d'identité et `userinfo` (AUTO)
- [ ] Application proposée par un module : récapitulatif, création seulement après validation de l'administrateur, secret affiché une fois, origine et profil enregistrés, journal (AUTO)
- [ ] Module d'origine désactivé : connexion maintenue, profil par défaut, signalé dans Applications connectées (AUTO)
- [ ] `composer test`, `composer analyse` verts (AUTO)

## WIK-03 — Connexion unique à BookStack · ☐
Branche `wik-03-connexion-unique` · module 1.1.0 · *Dépend de : WIK-02, CORE-53* · **priorité**  
Spéc. `modules/wiki/SPECIFICATION.md` §4

**Fichiers prévus**
- Profil `wiki.bookstack` dans `src/Modules/Wiki/` ; bouton **Créer la connexion unique** ; bloc `.env` BookStack (OIDC, `ALLOWED_IFRAME_HOSTS`, `AUTH_AUTO_INITIATE`, groupes) ; état de l'application dans les réglages ; aide ; `MODULE.md` ; `CHANGELOG.md` ; tests

**Fini quand**
- [ ] L'application créée porte le profil `wiki.bookstack` et l'origine « module Wiki » ; groupes en liste de noms (AUTO)
- [ ] VPS : un membre ouvre `/wiki` et se retrouve connecté à BookStack dans le cadre avec ses rôles ; un compte désactivé ne peut plus s'y connecter (VPS)

---

## Ensuite (hors sprint)
- **CTL-02** Revue de modules d'autres auteurs — dépend de CTL-01.


## ID-34-01 — Spécification d'architecture : classification et découverte · ◐
Branche `id-34-01-specification-classification` · documentation · *Dépend de : ID-34 archivée (PR #96 ☑)*  
Spécification `modules/id-34/SPECIFICATION.md` · ADR 0052 proposée · chantier transverse (noyau, catalogue, Workspace)

**Fichiers prévus**
- `modules/id-34/MODULE.md`, `ROADMAP.md`, `SPECIFICATION.md`
- `docs/adr/0052-classification-decouverte-applications.md`
- Mises à jour de `IDEES.md`, `ROADMAP.md`, `CURRENT_SPRINT.md`, `CHANGELOG.md` et `ARCHITECTURE.md`

**Fini quand**
- [ ] Les contrats actuels du manifeste, du catalogue signé, des environnements et de Workspace sont pris en compte (DOC)
- [ ] Les quatre dimensions, la taxonomie, le bloc de manifeste et les règles de validation/compatibilité sont spécifiés (DOC)
- [ ] Les responsabilités du noyau, de la boutique et du Desktop sont séparées ; les états calculés et les capacités sont définis (DOC)
- [ ] Sécurité, migration, tests, critères d'acceptation et découpage futur couvrent l'intégralité d'ID-34 (DOC)
- [ ] Eric valide explicitement la spécification avant toute implémentation (DOC)

## GIT-01 — Adaptateur Portal en lecture seule · ◐
Branche `git-01-adaptateur-lecture` · module `git` · noyau `>=1.26 <2` · *Dépend de : Blobora Git Core G0–G2 (Local Manager), G4 (contrat Portal), CORE-46 ☑*
Spécification `modules/git/SPECIFICATION.md` · ADR 0045 · contrat `docs/GIT-CORE-CONTRACT.md` du dépôt Local Manager

**Fichiers prévus**
- `src/Modules/Git/` : manifeste, module, permissions, service d'exécution Git, résolveur de configuration et chemins, contrôleur(s), gabarits et traductions
- Configuration serveur hors racine Web, exemples sans secrets et documentation d'exploitation
- Tests unitaires et d'intégration : dépôt temporaire, permissions, environnement, chemins, arguments, délais, sorties, audit, concurrence et fixtures contractuelles
- `modules/git/MODULE.md`, `ROADMAP.md`, `SPECIFICATION.md`, `CHANGELOG.md`, `ACCEPTANCE_TESTS.md`

**Fini quand**
- [ ] Le noyau ne charge pas le module en production et le charge en environnement autorisé (AUTO)
- [ ] Liste, inspection, branches, historique et résumé de différences sont fonctionnels et bornés (AUTO)
- [ ] Aucun chemin, binaire, argument ou remote fourni par le navigateur ; aucun shell (AUTO)
- [ ] Permissions, résolveur de chemins, liens symboliques, racines autorisées, audit et verrous testés (AUTO)
- [ ] Aucun secret, chemin absolu ni contenu de diff divulgué (AUTO)
- [ ] Fixtures conformes au contrat Git Core v1 (AUTO)
- [ ] `composer test`, `composer analyse`, `composer cs` verts (AUTO)
- [ ] Relecture de l'interface et du parcours dans un Portal local (VPS / environnement local)
