<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Modules\Maison_patrimoine\Domain\Montant;

/**
 * Tables `maison_patrimoine_sinistres`, `_sinistres_pieces` et `_sinistres_montants`
 * (SPECIFICATION §7). Les colonnes du suivi d'assurance ne sont jamais dans la fiche lue par
 * `parCode()`, `parId()` ou `tous()` : elles s'écrivent par `assurance()` et se lisent par
 * `assuranceDe()`, appelée seulement avec `finances` (comme le budget d'un chantier).
 */
final class SinistreDepot
{
    private const COLONNES = 'id, code, type, survenu_le, circonstances, etat, cree_par, supprime_le, version, is_demo, cree_le, modifie_le';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @param array{type: string, survenu_le: string, circonstances: string, etat: string} $d */
    public function creer(string $code, array $d, ?int $auteur): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO maison_patrimoine_sinistres (code, type, survenu_le, circonstances, etat, cree_par)
            VALUES (:code, :type, :survenu_le, :circonstances, :etat, :auteur)')->execute(['code' => $code, 'auteur' => $auteur] + $d);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /** @param array{type: string, survenu_le: string, circonstances: string, etat: string} $d */
    public function modifier(int $id, int $version, array $d): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE maison_patrimoine_sinistres SET type = :type, survenu_le = :survenu_le, circonstances = :circonstances, etat = :etat,
            version = version + 1 WHERE id = :id AND version = :version AND supprime_le IS NULL');
        $requete->execute(['id' => $id, 'version' => $version] + $d);

        return 1 === $requete->rowCount();
    }

    /** @param array{numero_dossier: ?string, expertise_le: ?string, expertise: ?string} $d */
    public function assurance(int $id, int $version, array $d): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE maison_patrimoine_sinistres SET numero_dossier = :numero_dossier, expertise_le = :expertise_le, expertise = :expertise,
            version = version + 1 WHERE id = :id AND version = :version AND supprime_le IS NULL');
        $requete->execute(['id' => $id, 'version' => $version] + $d);

        return 1 === $requete->rowCount();
    }

    /** @return array{numero_dossier: ?string, expertise_le: ?string, expertise: ?string} suivi d'assurance, `finances` seulement */
    public function assuranceDe(int $id): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT numero_dossier, expertise_le, expertise FROM maison_patrimoine_sinistres WHERE id = :id');
        $requete->execute(['id' => $id]);
        $l = $requete->fetch(\PDO::FETCH_ASSOC) ?: [];
        $texte = static fn (mixed $v): ?string => null === $v ? null : (string) $v;

        return ['numero_dossier' => $texte($l['numero_dossier'] ?? null), 'expertise_le' => $texte($l['expertise_le'] ?? null), 'expertise' => $texte($l['expertise'] ?? null)];
    }

    public function definirCorbeille(int $id, bool $corbeille): void
    {
        $this->connexion->pdo()->prepare('UPDATE maison_patrimoine_sinistres SET supprime_le = '.($corbeille ? 'UTC_TIMESTAMP()' : 'NULL').', version = version + 1 WHERE id = :id')->execute(['id' => $id]);
    }

    /** Suppression définitive ; pièces liées et montants suivent (ON DELETE CASCADE). */
    public function supprimer(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM maison_patrimoine_sinistres WHERE id = :id AND supprime_le IS NOT NULL')->execute(['id' => $id]);
    }

    /** @return array<string, mixed>|null */
    public function parCode(string $code): ?array
    {
        return $this->lire(' WHERE code = BINARY :code AND supprime_le IS NULL', ['code' => $code])[0] ?? null;
    }

    /** @return array<string, mixed>|null verrouillé si demandé */
    public function parId(int $id, bool $corbeille = false, bool $verrouiller = false): ?array
    {
        if ($verrouiller) {
            $this->connexion->pdo()->prepare('SELECT id FROM maison_patrimoine_sinistres WHERE id = :id FOR UPDATE')->execute(['id' => $id]);
        }

        return $this->lire(' WHERE id = :id'.($corbeille ? '' : ' AND supprime_le IS NULL'), ['id' => $id])[0] ?? null;
    }

    /** @return list<array<string, mixed>> les plus récents d'abord */
    public function tous(): array
    {
        return $this->lire(' WHERE supprime_le IS NULL ORDER BY survenu_le DESC, id DESC', []);
    }

    /** @return list<array<string, mixed>> */
    public function dansLaCorbeille(): array
    {
        return $this->lire(' WHERE supprime_le IS NOT NULL ORDER BY supprime_le DESC', []);
    }

    /** @param list<int> $pieces */
    public function definirPieces(int $id, array $pieces): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM maison_patrimoine_sinistres_pieces WHERE sinistre_id = :id')->execute(['id' => $id]);
        $requete = $this->connexion->pdo()->prepare('INSERT INTO maison_patrimoine_sinistres_pieces (sinistre_id, piece_id) VALUES (:id, :piece)');
        foreach ($pieces as $piece) {
            $requete->execute(['id' => $id, 'piece' => $piece]);
        }
    }

    /** @return list<array{id: int, nom: string, actif: bool}> */
    public function pieces(int $id): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT p.id, p.nom, p.actif FROM maison_patrimoine_sinistres_pieces sp JOIN maison_patrimoine_pieces p ON p.id = sp.piece_id
            WHERE sp.sinistre_id = :id ORDER BY p.ordre, p.nom');
        $requete->execute(['id' => $id]);

        return array_map(static fn (array $l): array => ['id' => (int) $l['id'], 'nom' => (string) $l['nom'], 'actif' => 1 === (int) $l['actif']], $requete->fetchAll(\PDO::FETCH_ASSOC));
    }

    /** @param array{nature: string, libelle: string, montant: int, date_montant: string, percue: bool} $d */
    public function ajouterMontant(int $sinistreId, array $d, ?int $auteur): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO maison_patrimoine_sinistres_montants (sinistre_id, nature, libelle, montant, date_montant, percue, cree_par)
            VALUES (:sinistre, :nature, :libelle, :montant, :date_montant, :percue, :auteur)')
            ->execute(['sinistre' => $sinistreId, 'nature' => $d['nature'], 'libelle' => $d['libelle'], 'montant' => Montant::versBase($d['montant']), 'date_montant' => $d['date_montant'],
                'percue' => $d['percue'] ? 1 : 0, 'auteur' => $auteur]);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    public function supprimerMontant(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM maison_patrimoine_sinistres_montants WHERE id = :id')->execute(['id' => $id]);
    }

    /** @return list<array{id: int, sinistre_id: int, nature: string, libelle: string, montant: int, date_montant: string, percue: bool}> par date */
    public function montants(int $sinistreId): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM maison_patrimoine_sinistres_montants WHERE sinistre_id = :id ORDER BY date_montant, id');
        $requete->execute(['id' => $sinistreId]);

        return array_map(static fn (array $m): array => ['id' => (int) $m['id'], 'sinistre_id' => (int) $m['sinistre_id'], 'nature' => (string) $m['nature'], 'libelle' => (string) $m['libelle'],
            'montant' => (int) Montant::depuisBase($m['montant']), 'date_montant' => (string) $m['date_montant'], 'percue' => 1 === (int) $m['percue']], $requete->fetchAll(\PDO::FETCH_ASSOC));
    }

    public function aDesMontants(int $sinistreId): bool
    {
        $requete = $this->connexion->pdo()->prepare('SELECT 1 FROM maison_patrimoine_sinistres_montants WHERE sinistre_id = :id LIMIT 1');
        $requete->execute(['id' => $sinistreId]);

        return false !== $requete->fetchColumn();
    }

    /**
     * @param array<string, mixed> $parametres
     *
     * @return list<array<string, mixed>>
     */
    private function lire(string $where, array $parametres): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT '.self::COLONNES.' FROM maison_patrimoine_sinistres'.$where);
        $requete->execute($parametres);

        return array_values($requete->fetchAll(\PDO::FETCH_ASSOC));
    }
}
