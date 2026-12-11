-- core/0025 — Qualités des tiers fournies par les modules (CORE-62, ADR 0055).
--
-- Une valeur « fournie par un module » n'est proposée que si un module actif la déclare
-- (`qualites_tiers` de son module.json). Le noyau ne garde pour lui que des qualités
-- neutres (partenaire, fournisseur) ; les qualités associatives créées par core/0005
-- passent aux modules qui les déclarent (Stock : emprunteur, acquéreur, donateur ;
-- Adhérents : adhérent, bénévole). Rien n'est supprimé : un tiers garde ses qualités,
-- et elles comptent toujours pour la durée de conservation (SPECIFICATION.md §21).
-- Elles restent renommables, désactivables et fusionnables, mais ne se suppriment pas :
-- le module qui les déclare les recréerait.

ALTER TABLE `listes_valeurs`
    ADD COLUMN `fournie_par_module` TINYINT(1) NOT NULL DEFAULT 0 AFTER `systeme`;

UPDATE `listes_valeurs` v
JOIN `listes` l ON l.id = v.liste_id
SET v.fournie_par_module = 1
WHERE l.code = 'core.qualite_tiers'
  AND v.code IN ('adherent', 'benevole', 'donateur', 'emprunteur', 'acquereur');

UPDATE `listes`
SET `aide` = 'Rôles d''une personne ou d''une organisation (plusieurs possibles). Les modules actifs ajoutent les leurs.'
WHERE `code` = 'core.qualite_tiers';
