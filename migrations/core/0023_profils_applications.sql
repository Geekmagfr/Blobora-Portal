-- core/0023 — Profils d'application connectée fournis par les modules (CORE-53, ADR 0049).
-- profil : code qualifié du profil déclaré par un module (« wiki.bookstack ») ; NULL = profil par
-- défaut (comportement d'avant, groupes en objets {gid, displayName}). module_origine : module qui a
-- proposé la création de l'application. Champs polymorphes : aucune clé étrangère vers un module.

ALTER TABLE `applications_connectees`
    ADD COLUMN `profil` VARCHAR(100) NULL AFTER `role_minimal`,
    ADD COLUMN `module_origine` VARCHAR(50) NULL AFTER `profil`;
