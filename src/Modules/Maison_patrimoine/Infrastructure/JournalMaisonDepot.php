<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Table `maison_patrimoine_journal` : le journal de la maison (SPECIFICATION §7). */
final class JournalMaisonDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @param array{date_entree: string, titre: string, texte: string} $d */
    public function creer(string $code, array $d, int $auteur): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO maison_patrimoine_journal (code, date_entree, titre, texte, cree_par) VALUES (:code, :date_entree, :titre, :texte, :auteur)')
            ->execute(['code' => $code, 'auteur' => $auteur] + $d);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /** @param array{date_entree: string, titre: string, texte: string} $d */
    public function modifier(int $id, int $version, array $d): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE maison_patrimoine_journal SET date_entree = :date_entree, titre = :titre, texte = :texte, version = version + 1
            WHERE id = :id AND version = :version AND supprime_le IS NULL');
        $requete->execute(['id' => $id, 'version' => $version] + $d);

        return 1 === $requete->rowCount();
    }

    public function definirCorbeille(int $id, bool $corbeille): void
    {
        $this->connexion->pdo()->prepare('UPDATE maison_patrimoine_journal SET supprime_le = '.($corbeille ? 'UTC_TIMESTAMP()' : 'NULL').', version = version + 1 WHERE id = :id')->execute(['id' => $id]);
    }

    public function supprimer(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM maison_patrimoine_journal WHERE id = :id AND supprime_le IS NOT NULL')->execute(['id' => $id]);
    }

    /** @return array<string, mixed>|null */
    public function parCode(string $code): ?array
    {
        return $this->lire(' WHERE j.code = BINARY :code AND j.supprime_le IS NULL', ['code' => $code])[0] ?? null;
    }

    /** @return array<string, mixed>|null */
    public function parId(int $id, bool $corbeille = false, bool $verrouiller = false): ?array
    {
        if ($verrouiller) {
            $this->connexion->pdo()->prepare('SELECT id FROM maison_patrimoine_journal WHERE id = :id FOR UPDATE')->execute(['id' => $id]);
        }

        return $this->lire(' WHERE j.id = :id'.($corbeille ? '' : ' AND j.supprime_le IS NULL'), ['id' => $id])[0] ?? null;
    }

    /** @return list<array<string, mixed>> les plus récentes d'abord */
    public function page(int $limite, int $decalage): array
    {
        return $this->lire(' WHERE j.supprime_le IS NULL ORDER BY j.date_entree DESC, j.id DESC LIMIT '.max(1, $limite).' OFFSET '.max(0, $decalage), []);
    }

    public function nombre(): int
    {
        return (int) $this->connexion->pdo()->query('SELECT COUNT(*) FROM maison_patrimoine_journal WHERE supprime_le IS NULL')->fetchColumn();
    }

    /** @return list<array<string, mixed>> */
    public function dansLaCorbeille(): array
    {
        return $this->lire(' WHERE j.supprime_le IS NOT NULL ORDER BY j.supprime_le DESC', []);
    }

    /**
     * @param array<string, mixed> $parametres
     *
     * @return list<array<string, mixed>>
     */
    private function lire(string $where, array $parametres): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT j.* FROM maison_patrimoine_journal j'.$where);
        $requete->execute($parametres);

        return array_values($requete->fetchAll(\PDO::FETCH_ASSOC));
    }
}
