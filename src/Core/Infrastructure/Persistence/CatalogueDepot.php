<?php

declare(strict_types=1);

namespace Blobora\Core\Infrastructure\Persistence;

use Blobora\Core\Domain\Catalogue\CatalogueVersions;

/**
 * Résultat de la vérification des versions disponibles (tables `catalogue_sources` et
 * `catalogue_versions`, migration core/0017). Cache recalculé chaque jour : non journalisé.
 */
final class CatalogueDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    public function disponible(): bool
    {
        return $this->connexion->tableExiste('catalogue_sources');
    }

    /** @return array{source: string, statut: string, adresse: ?string, sequence: ?int, publie_le: ?string, verifie_le: string, reussi_le: ?string}|null */
    public function source(string $source): ?array
    {
        if (!$this->disponible()) {
            return null;
        }
        $requete = $this->connexion->pdo()->prepare('SELECT source, statut, adresse, sequence, publie_le, verifie_le, reussi_le FROM catalogue_sources WHERE source = ?');
        $requete->execute([$source]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);
        if (!\is_array($ligne)) {
            return null;
        }

        /** @var array{source: string, statut: string, adresse: ?string, sequence: int|string|null, publie_le: ?string, verifie_le: string, reussi_le: ?string} $ligne */
        return ['sequence' => null === $ligne['sequence'] ? null : (int) $ligne['sequence']] + $ligne;
    }

    public function noterEchec(string $source, string $statut, \DateTimeImmutable $le): void
    {
        $this->connexion->pdo()->prepare(
            'INSERT INTO catalogue_sources (source, statut, verifie_le) VALUES (?, ?, ?) '
            .'ON DUPLICATE KEY UPDATE statut = VALUES(statut), verifie_le = VALUES(verifie_le)',
        )->execute([$source, $statut, $le->format('Y-m-d H:i:s')]);
    }

    /**
     * Catalogue accepté : remplace les versions annoncées par cette source.
     *
     * @param list<string> $composants composants que la source peut annoncer (un module tiers : le sien seulement)
     */
    public function noterSucces(string $source, string $adresse, CatalogueVersions $catalogue, array $composants, \DateTimeImmutable $le): void
    {
        $quand = $le->format('Y-m-d H:i:s');
        $this->connexion->transaction(function () use ($source, $adresse, $catalogue, $composants, $quand): void {
            $pdo = $this->connexion->pdo();
            $pdo->prepare(
                'INSERT INTO catalogue_sources (source, statut, adresse, sequence, publie_le, verifie_le, reussi_le) VALUES (?, \'ok\', ?, ?, ?, ?, ?) '
                .'ON DUPLICATE KEY UPDATE statut = \'ok\', adresse = VALUES(adresse), sequence = VALUES(sequence), publie_le = VALUES(publie_le), verifie_le = VALUES(verifie_le), reussi_le = VALUES(reussi_le)',
            )->execute([$source, mb_substr($adresse, 0, 255), $catalogue->sequence, $catalogue->publieLe->format('Y-m-d H:i:s'), $quand, $quand]);
            $pdo->prepare('DELETE FROM catalogue_versions WHERE source = ?')->execute([$source]);
            $insertion = $pdo->prepare(
                'REPLACE INTO catalogue_versions (composant, source, version, noyau, date_version, nouveautes, archive, sha256, taille, php, officiel, nom, description, dependances, retirees, verifie_le) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            );
            $module = $pdo->prepare('UPDATE modules SET version_disponible = ?, verifie_le = ? WHERE id = ?');
            foreach ($catalogue->composants as $id => $c) {
                if (!\in_array($id, $composants, true)) {
                    continue;
                }
                $insertion->execute([$id, $source, $c['version'], $c['noyau'], $c['date'], $c['nouveautes'], $c['archive'], $c['sha256'], $c['taille'], $c['php'],
                    $c['officiel'] ? 1 : 0, null === $c['nom'] ? null : mb_substr($c['nom'], 0, 100), $c['description'],
                    [] === $c['dependances'] ? null : json_encode($c['dependances'], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                    [] === $c['retirees'] ? null : json_encode($c['retirees'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $quand]);
                $module->execute([$c['version'], $quand, $id]);
            }
        });
    }

    /** @return array<string, array{composant: string, source: string, version: string, noyau: ?string, date_version: ?string, nouveautes: string, archive: ?string, sha256: ?string, taille: ?int, php: ?string, officiel: bool, nom: ?string, description: ?string, dependances: array<string, string>, retirees: list<array{version: string, motif: string}>, verifie_le: string}> */
    public function versions(): array
    {
        if (!$this->disponible()) {
            return [];
        }
        $versions = [];
        // SELECT * : la colonne retirees (core/0022) peut manquer tant que la migration n'est pas passée.
        foreach ($this->connexion->pdo()->query('SELECT * FROM catalogue_versions')->fetchAll(\PDO::FETCH_ASSOC) as $ligne) {
            $ligne['taille'] = null === $ligne['taille'] ? null : (int) $ligne['taille'];
            $ligne['officiel'] = 1 === (int) $ligne['officiel'];
            $dependances = null === $ligne['dependances'] ? [] : json_decode((string) $ligne['dependances'], true);
            $ligne['dependances'] = \is_array($dependances) ? array_map('strval', $dependances) : [];
            $retirees = null === ($ligne['retirees'] ?? null) ? [] : json_decode((string) $ligne['retirees'], true);
            $ligne['retirees'] = [];
            foreach (\is_array($retirees) ? $retirees : [] as $r) {
                if (\is_array($r) && \is_string($r['version'] ?? null)) {
                    $ligne['retirees'][] = ['version' => $r['version'], 'motif' => \is_string($r['motif'] ?? null) ? $r['motif'] : ''];
                }
            }
            /** @var array{composant: string, source: string, version: string, noyau: ?string, date_version: ?string, nouveautes: string, archive: ?string, sha256: ?string, taille: ?int, php: ?string, officiel: bool, nom: ?string, description: ?string, dependances: array<string, string>, retirees: list<array{version: string, motif: string}>, verifie_le: string} $ligne */
            $versions[$ligne['composant']] = $ligne;
        }

        return $versions;
    }

    /** @return list<array{source: string, statut: string, adresse: ?string, sequence: ?int, publie_le: ?string, verifie_le: string, reussi_le: ?string}> */
    public function sources(): array
    {
        if (!$this->disponible()) {
            return [];
        }
        $sources = [];
        foreach ($this->connexion->pdo()->query('SELECT source FROM catalogue_sources ORDER BY source')->fetchAll(\PDO::FETCH_COLUMN) as $source) {
            $ligne = $this->source((string) $source);
            if (null !== $ligne) {
                $sources[] = $ligne;
            }
        }

        return $sources;
    }
}
