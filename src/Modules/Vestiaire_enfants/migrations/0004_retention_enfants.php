<?php

declare(strict_types=1);

/*
 * vestiaire_enfants/0004 — Migration de rétention des anciens enfants du Vestiaire (VDE-04,
 * docs/specifications/reprise-enfants-vestiaire.md §4, décisions d'Eric du 12/12/2026).
 *
 * Depuis VDE-03 (module 1.2.0), la reprise copie les enfants dans le module Famille puis
 * vide `vestiaire_enfants_enfants`, `vestiaire_enfants_enfants_foyers` et la colonne
 * `vestiaire_enfants_vetements.enfant_id`. Cette migration supprime leur structure vide.
 *
 * Contrôle d'abord que tout est vide. Sinon (portail passé directement d'une version
 * antérieure à la 1.2.0, ou reprise jamais terminée), elle échoue sans rien supprimer :
 * aucune donnée d'enfant n'est jamais perdue. Elle est rejouable (tests d’existence compatibles MySQL 8.0 et MariaDB).
 */

return static function (PDO $pdo): void {
    $existe = static function (string $table) use ($pdo): bool {
        $requete = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :t');
        $requete->execute(['t' => $table]);

        return (int) $requete->fetchColumn() > 0;
    };
    $colonneExiste = static function (string $table, string $colonne) use ($pdo): bool {
        $requete = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :t AND column_name = :c');
        $requete->execute(['t' => $table, 'c' => $colonne]);

        return (int) $requete->fetchColumn() > 0;
    };

    $restants = 0;
    foreach (['vestiaire_enfants_enfants', 'vestiaire_enfants_enfants_foyers'] as $table) {
        if ($existe($table)) {
            $restants += (int) $pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
        }
    }
    if ($colonneExiste('vestiaire_enfants_vetements', 'enfant_id')) {
        $restants += (int) $pdo->query('SELECT COUNT(*) FROM `vestiaire_enfants_vetements` WHERE `enfant_id` IS NOT NULL')->fetchColumn();
    }
    if ($restants > 0) {
        throw new RuntimeException(sprintf(
            'La reprise des enfants du Vestiaire dans le module Famille n\'est pas terminée (%d ligne(s) restante(s)) : rien n\'a été supprimé. '
            .'Restaurez la sauvegarde faite avant la mise à jour, installez d\'abord la version 1.2.x du Vestiaire des enfants, '
            .'laissez la reprise se terminer (Administration → Vestiaire des enfants), puis mettez à jour.',
            $restants,
        ));
    }

    // Instructions de structure : chacune valide implicitement la transaction ouverte par le migrateur.
    // DROP COLUMN IF EXISTS n'existe pas en MySQL 8.0 (pris en charge, INSTALLATION.md) : test préalable.
    if ($colonneExiste('vestiaire_enfants_vetements', 'enfant_id')) {
        $pdo->exec('ALTER TABLE `vestiaire_enfants_vetements` DROP COLUMN `enfant_id`');
    }
    $pdo->exec('DROP TABLE IF EXISTS `vestiaire_enfants_enfants_foyers`');
    $pdo->exec('DROP TABLE IF EXISTS `vestiaire_enfants_enfants`');

    // Le migrateur valide une transaction à la fin de la partie PHP : en rouvrir une (vide).
    if (!$pdo->inTransaction()) {
        $pdo->beginTransaction();
    }
};
