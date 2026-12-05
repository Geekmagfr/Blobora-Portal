# CURRENT_SPRINT.md — Tâches actives

**Sprint ouvert le :** 05/12/2026 · **Objectif :** clore le jalon 13 (mot de passe oublié, invitations), puis ouvrir le module Gestion du catalogue (jalon 14) ; module Wiki 1.0.0 (WIK-02).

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

## CTL-01 — Module Gestion du catalogue 1.0.0 · ☐
Branche `ctl-01-module-catalogue` · module 1.0.0 · *Dépend de : CORE-46 ☑*  
Spéc. `docs/specifications/catalogue-blobora.md` §4.1 à §4.5, §4.9 · ADR 0045 à 0047 · cadre `modules/catalogue_blobora/MODULE.md`

**Fichiers prévus**
- `src/Modules/CatalogueBlobora/` : `module.json` (`environnements` hors production, `distribue: false`, effet `publication_catalogue`), `Module.php`, `Permissions.php`, migrations, écrans Paramètres, Tableau de bord, Publier une version, Renouveler, Clés ; tâche quotidienne ; « À faire » ; `Aide/fr/`
- `modules/catalogue_blobora/MODULE.md` (de « à créer » à l'état réel), `CHANGELOG.md`, tests

**Fini quand**
- [ ] En production, le module est Indisponible et rien n'en est chargé (AUTO)
- [ ] Publication d'une version (GitHub et SFTP) avec vérification et reprise après coupure (AUTO pour la logique, poste local pour le réel)
- [ ] Renouvellement automatique dès J-10, signalé dans « À faire » (AUTO)
- [ ] Publication réelle et renouvellement depuis le poste d'Eric ; les deux adresses du catalogue identiques et vérifiées (VPS / poste)

## WIK-02 — Module Wiki 1.0.0 : structure, réglages, BookStack dans le portail · ☐
Branche `wik-02-module-wiki` · module 1.0.0 · *Dépend de : WIK-01 ☑*  
Spéc. `modules/wiki/SPECIFICATION.md` §3 · ADR 0028 (cadre) · cadre `modules/wiki/MODULE.md`

**Fichiers prévus**
- `src/Modules/Wiki/` : `module.json`, `Module.php`, `Permissions.php`, `icone.svg`, migration `wiki/0001` (réglages), service des réglages (secret du jeton chiffré par `Chiffreur`), client de l'API BookStack, contrôleurs et gabarits `/wiki` et Réglages → Wiki, `Aide/fr/`
- `wiki` dans `Manifeste::IDENTIFIANTS_RESERVES` ; `translations/` ; `modules/wiki/MODULE.md` à l'état réel ; `DATABASE.md` ; `CHANGELOG.md` ; tests
- Page À propos si une bibliothèque ou un composant est ajouté

**Fini quand**
- [ ] Réglages enregistrés (adresse HTTPS en production, jeton, mode d'ouverture), journalisés, verrouillage optimiste ; secret chiffré, jamais réaffiché ni journalisé (AUTO)
- [ ] Essai de connexion : joignable, jeton refusé, injoignable, chacun avec son message (AUTO, client HTTP simulé)
- [ ] `/wiki` réservée à `wiki.acceder` ; cadre avec `frame-src` limité à l'adresse réglée ; lien de secours ; ouverture à la place de la page si réglée (AUTO)
- [ ] Aide présente ; `composer test`, `composer analyse`, `bin/console aide:verifier` verts (AUTO)
- [ ] VPS : BookStack affiché dans le portail, essai de connexion réussi avec un vrai jeton (VPS)

---

## Ensuite (hors sprint)
- **CTL-02** Revue de modules d'autres auteurs — dépend de CTL-01.
- **WIK-02** Module Wiki 1.0.0 — WIK-01 ☑ (spécification validée le 05/12/2026).
- **CORE-53** Profils d'application connectée (ADR 0049), puis **WIK-03** Connexion unique à BookStack.
