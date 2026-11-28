-- core/0016 — Noyau neutre (phase 45, Blobora, SPECIFICATION.md §17 bis, ADR 0039).
-- 1. Le rôle « benevole » devient « contributeur » : comptes et rôle minimal des
--    applications connectées. Le libellé affiché suit le vocabulaire (« Bénévole »
--    revient quand un module associatif est actif). Le journal n'est pas modifié.
-- 2. Le nom et le logo du portail quittent les clés « association.* ».
-- Aucune donnée n'est perdue : l'ENUM est d'abord élargi, puis resserré.

ALTER TABLE `utilisateurs`
    MODIFY `role` ENUM('lecteur', 'benevole', 'contributeur', 'gestionnaire', 'admin') NOT NULL DEFAULT 'lecteur';
UPDATE `utilisateurs` SET `role` = 'contributeur' WHERE `role` = 'benevole';
ALTER TABLE `utilisateurs`
    MODIFY `role` ENUM('lecteur', 'contributeur', 'gestionnaire', 'admin') NOT NULL DEFAULT 'lecteur';

ALTER TABLE `applications_connectees`
    MODIFY `role_minimal` ENUM('lecteur', 'benevole', 'contributeur', 'gestionnaire', 'admin') NOT NULL DEFAULT 'contributeur';
UPDATE `applications_connectees` SET `role_minimal` = 'contributeur' WHERE `role_minimal` = 'benevole';
ALTER TABLE `applications_connectees`
    MODIFY `role_minimal` ENUM('lecteur', 'contributeur', 'gestionnaire', 'admin') NOT NULL DEFAULT 'contributeur';

UPDATE `parametres` SET `cle` = 'portail.nom' WHERE `cle` = 'association.nom';
UPDATE `parametres` SET `cle` = 'portail.logo' WHERE `cle` = 'association.logo';
