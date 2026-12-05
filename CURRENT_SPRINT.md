# CURRENT_SPRINT.md — Tâches actives

**Sprint ouvert le :** 05/12/2026 · **Objectif :** clore le jalon 13 (mot de passe oublié, invitations), puis ouvrir le module Gestion du catalogue (jalon 14) ; spécifier le module Wiki (WIK-01).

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

## WIK-01 — Spécification du module Wiki (BookStack) · ◐
Branche `wik-01-specification` · documentation · ex-ID-20 à ID-23 (`IDEES.md`, jalon d'idées 7)  
Cadre `modules/wiki/MODULE.md` · spéc. `modules/wiki/SPECIFICATION.md`

**Fichiers prévus**
- `modules/wiki/MODULE.md`, `modules/wiki/ROADMAP.md`, `modules/wiki/SPECIFICATION.md`
- `ROADMAP.md` (composant Wiki), `IDEES.md` (ID-20 à ID-23 → WIK), `.gitattributes` (`remplissage-auto/` hors archive), `noyau/ROADMAP.md` (CORE-53), `docs/adr/0049-…`, `ARCHITECTURE.md §1`, `CHANGELOG.md`

**Fini quand**
- [ ] Questions §8 de la spécification tranchées par Eric et reportées dans le texte (DOC)
- [ ] WIK-02 et WIK-03 précisées (WIK-04 reportée) dans `modules/wiki/ROADMAP.md` (fichiers prévus, critères) ; CORE-53 ouverte (profils d'application connectée, ADR 0049) ☑ ; groupes tranchés (DOC)
- [x] `bin/construire-archive` : aucun fichier de `modules/wiki/remplissage-auto/` dans `blobora-<version>.zip` (AUTO : `git archive HEAD | tar -t | grep -c remplissage-auto` → 0, le 05/12/2026)

---

## Ensuite (hors sprint)
- **CTL-02** Revue de modules d'autres auteurs — dépend de CTL-01.
- **WIK-02** Module Wiki 1.0.0 — dépend de WIK-01.
