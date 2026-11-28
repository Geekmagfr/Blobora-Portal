<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Persistence;

use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Kernel\Module\ModuleRegistry;

/**
 * Table `modules` (docs/specifications/modules.md §10) : version installée, dates
 * et auteur des changements de chaque module. La liste des modules actifs reste le
 * paramètre `modules.actifs`. Chaque changement est journalisé (entité « module »)
 * dans la même transaction. Sans la table (migration core/0014 en attente), rien
 * n'est écrit et rien n'échoue.
 */
final class EtatModulesDepot
{
    public const TYPE = 'module';

    public function __construct(
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /**
     * @param list<string> $actives modules qui viennent d'être activés
     * @param list<string> $desactives modules qui viennent d'être désactivés
     */
    public function enregistrerChangements(array $actives, array $desactives, ?Utilisateur $auteur): void
    {
        if (([] === $actives && [] === $desactives) || !$this->disponible()) {
            return;
        }
        $this->connexion->transaction(function () use ($actives, $desactives, $auteur): void {
            $activer = $this->connexion->pdo()->prepare(
                'INSERT INTO modules (id, active_le, desactive_le, modifie_par) VALUES (:id, NOW(), NULL, :par) '
                .'ON DUPLICATE KEY UPDATE active_le = NOW(), desactive_le = NULL, modifie_par = VALUES(modifie_par), version = version + 1',
            );
            foreach ($actives as $id) {
                $activer->execute(['id' => $id, 'par' => $auteur?->id]);
                $this->journal->ecrire($auteur, self::TYPE, 'module_active', ['entite_code' => $id]);
            }
            $desactiver = $this->connexion->pdo()->prepare(
                'INSERT INTO modules (id, desactive_le, modifie_par) VALUES (:id, NOW(), :par) '
                .'ON DUPLICATE KEY UPDATE desactive_le = NOW(), modifie_par = VALUES(modifie_par), version = version + 1',
            );
            foreach ($desactives as $id) {
                $desactiver->execute(['id' => $id, 'par' => $auteur?->id]);
                $this->journal->ecrire($auteur, self::TYPE, 'module_desactive', ['entite_code' => $id]);
            }
        });
    }

    /**
     * Acceptation d'un module tiers par un administrateur réauthentifié (ADR 0037) : sa version
     * est notée, une autre version devra être acceptée à nouveau.
     */
    public function accepterTiers(string $id, string $version, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($id, $version, $auteur): void {
            $this->connexion->pdo()->prepare(
                "INSERT INTO modules (id, origine, tiers_accepte_le, tiers_accepte_par, tiers_accepte_version) VALUES (:id, 'tiers', NOW(), :par, :v) "
                ."ON DUPLICATE KEY UPDATE origine = 'tiers', tiers_accepte_le = NOW(), tiers_accepte_par = VALUES(tiers_accepte_par), tiers_accepte_version = VALUES(tiers_accepte_version), version = version + 1",
            )->execute(['id' => $id, 'par' => $auteur->id, 'v' => $version]);
            $this->journal->ecrire($auteur, self::TYPE, 'module_tiers_accepte', ['entite_code' => $id, 'champ' => 'version', 'nouvelle' => $version]);
        });
    }

    /**
     * Après les migrations (installation, écran Mettre à jour, `bin/console migrate`) :
     * note la version de chaque module actif, et journalise un changement de version.
     *
     * @return array<string, array{0: ?string, 1: string}> modules dont la version a changé : id => [ancienne, nouvelle]
     */
    public function synchroniserVersions(ModuleRegistry $modules, ?Utilisateur $auteur): array
    {
        $versions = [];
        foreach ($modules->actifs() as $module) {
            $versions[$module->id()] = $module->version();
        }

        return $this->noterVersions($versions, $auteur);
    }

    /**
     * @param array<string, string> $versions id => version
     *
     * @return array<string, array{0: ?string, 1: string}>
     */
    public function noterVersions(array $versions, ?Utilisateur $auteur): array
    {
        if ([] === $versions || !$this->disponible()) {
            return [];
        }

        return $this->connexion->transaction(function () use ($versions, $auteur): array {
            $connues = $this->versionsInstallees();
            $changees = [];
            $ecrire = $this->connexion->pdo()->prepare(
                'INSERT INTO modules (id, version_installee, installe_le, active_le) VALUES (:id, :v, NOW(), NOW()) '
                .'ON DUPLICATE KEY UPDATE version_installee = VALUES(version_installee), installe_le = COALESCE(installe_le, NOW()), version = version + 1',
            );
            foreach ($versions as $id => $version) {
                $ancienne = $connues[$id] ?? null;
                if ($ancienne === $version) {
                    continue;
                }
                $ecrire->execute(['id' => $id, 'v' => $version]);
                $this->journal->ecrire($auteur, self::TYPE, 'module_mis_a_jour', [
                    'entite_code' => $id,
                    'champ' => 'version_installee',
                    'ancienne' => $ancienne,
                    'nouvelle' => $version,
                ]);
                $changees[$id] = [$ancienne, $version];
            }

            return $changees;
        });
    }

    /** @return array<string, ?string> id => version installée (null : inconnue) */
    public function versionsInstallees(): array
    {
        if (!$this->disponible()) {
            return [];
        }
        $versions = [];
        foreach ($this->connexion->pdo()->query('SELECT id, version_installee FROM modules')->fetchAll() as $ligne) {
            if (\is_array($ligne)) {
                $versions[(string) $ligne['id']] = null === $ligne['version_installee'] ? null : (string) $ligne['version_installee'];
            }
        }

        return $versions;
    }

    /**
     * État complet d'un module, ou null.
     *
     * @return array<string, mixed>|null
     */
    public function etat(string $id): ?array
    {
        if (!$this->disponible()) {
            return null;
        }
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM modules WHERE id = :id');
        $requete->execute(['id' => $id]);
        $ligne = $requete->fetch();

        return \is_array($ligne) ? $ligne : null;
    }

    private function disponible(): bool
    {
        return $this->connexion->tableExiste('modules');
    }
}
