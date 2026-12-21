-- sco/0004 — Souvenirs de sorties (SCO-09, modules/sco/SPECIFICATION.md §10).
-- Une sortie passée devient une fiche souvenir : récit et mots d'enfants ici ; les photos
-- sont dans la table `photos` du noyau (entite_type = 'sco.sortie'), servies par le module
-- selon la visibilité de l'enfant, jamais par leur adresse publique /media/{uuid}.

ALTER TABLE `sco_sorties`
    ADD COLUMN `recit` TEXT NULL AFTER `commentaire`,
    ADD COLUMN `mots_enfants` TEXT NULL AFTER `recit`;
