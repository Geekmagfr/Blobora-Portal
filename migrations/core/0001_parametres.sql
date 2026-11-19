-- core/0001 — Paramètres applicatifs non secrets (DATABASE.md §14).
-- La clé étrangère modifie_par → utilisateurs(id) sera ajoutée par la migration
-- du noyau qui crée la table utilisateurs (phase 3).

CREATE TABLE `parametres` (
    `cle` VARCHAR(100) NOT NULL,
    `valeur` JSON NOT NULL,
    `modifie_par` BIGINT UNSIGNED NULL,
    `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`cle`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
