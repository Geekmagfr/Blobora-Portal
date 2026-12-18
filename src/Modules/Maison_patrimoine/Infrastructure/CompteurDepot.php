<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Modules\Maison_patrimoine\Domain\Quantite;
use Blobora\Modules\Maison_patrimoine\Domain\Releve;

/** Tables `maison_patrimoine_compteurs` et `maison_patrimoine_releves` (SPECIFICATION §10.1). */
final class CompteurDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @param array{nom: string, fluide: string, unite: string, mode: string, option_tarifaire: string, ordre: int, actif: int} $donnees */
    public function creer(string $code, array $donnees, ?int $auteur): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO maison_patrimoine_compteurs (code, nom, fluide, unite, mode, option_tarifaire, ordre, actif, cree_par)
            VALUES (:code, :nom, :fluide, :unite, :mode, :option_tarifaire, :ordre, :actif, :auteur)')->execute(['code' => $code, 'auteur' => $auteur] + $donnees);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /**
     * @param array{nom: string, fluide: string, unite: string, mode: string, option_tarifaire: string, ordre: int, actif: int} $donnees
     *
     * @return bool faux si la fiche a changé entre-temps
     */
    public function modifier(int $id, int $version, array $donnees): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE maison_patrimoine_compteurs SET nom = :nom, fluide = :fluide, unite = :unite, mode = :mode, option_tarifaire = :option_tarifaire,
            ordre = :ordre, actif = :actif, version = version + 1 WHERE id = :id AND version = :version');
        $requete->execute(['id' => $id, 'version' => $version] + $donnees);

        return 1 === $requete->rowCount();
    }

    public function supprimer(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM maison_patrimoine_compteurs WHERE id = :id')->execute(['id' => $id]);
    }

    /** @return array<string, mixed>|null */
    public function parCode(string $code): ?array
    {
        return $this->lire(' WHERE code = BINARY :code', ['code' => $code])[0] ?? null;
    }

    /** @return array<string, mixed>|null verrouillé si demandé */
    public function parId(int $id, bool $verrouiller = false): ?array
    {
        if ($verrouiller) {
            $this->connexion->pdo()->prepare('SELECT id FROM maison_patrimoine_compteurs WHERE id = :id FOR UPDATE')->execute(['id' => $id]);
        }

        return $this->lire(' WHERE id = :id', ['id' => $id])[0] ?? null;
    }

    /** @return list<array<string, mixed>> compteurs actifs d'abord, puis par ordre et nom */
    public function tous(bool $actifsSeulement = false): array
    {
        return $this->lire(($actifsSeulement ? ' WHERE actif = 1' : '').' ORDER BY actif DESC, ordre, nom, id', []);
    }

    public function ajouterReleve(int $compteurId, Releve $r, ?int $auteur): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO maison_patrimoine_releves (compteur_id, date_releve, valeur, changement, cree_par) VALUES (:compteur, :date, :valeur, :changement, :auteur)')
            ->execute(['compteur' => $compteurId, 'date' => $r->date, 'valeur' => Quantite::versBase($r->valeur), 'changement' => $r->changement ? 1 : 0, 'auteur' => $auteur]);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    public function supprimerReleve(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM maison_patrimoine_releves WHERE id = :id')->execute(['id' => $id]);
    }

    /** @return array{id: int, compteur_id: int, releve: Releve}|null */
    public function releve(int $id): ?array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM maison_patrimoine_releves WHERE id = :id');
        $requete->execute(['id' => $id]);
        $r = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($r) ? ['id' => (int) $r['id'], 'compteur_id' => (int) $r['compteur_id'], 'releve' => self::releveDe($r)] : null;
    }

    /**
     * Relevés d'un compteur par date croissante, éventuellement bornés.
     *
     * @return list<array{id: int, releve: Releve}>
     */
    public function releves(int $compteurId, ?string $du = null, ?string $au = null): array
    {
        $sql = 'SELECT * FROM maison_patrimoine_releves WHERE compteur_id = :compteur';
        $parametres = ['compteur' => $compteurId];
        if (null !== $du) {
            $sql .= ' AND date_releve >= :du';
            $parametres['du'] = $du;
        }
        if (null !== $au) {
            $sql .= ' AND date_releve <= :au';
            $parametres['au'] = $au;
        }
        $requete = $this->connexion->pdo()->prepare($sql.' ORDER BY date_releve');
        $requete->execute($parametres);

        return array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'releve' => self::releveDe($r)], $requete->fetchAll(\PDO::FETCH_ASSOC));
    }

    /**
     * Relevés utiles au calcul d'une plage : ceux de la plage, plus le dernier avant et le premier après.
     *
     * @return list<Releve>
     */
    public function relevesAutourDe(int $compteurId, string $du, string $au): array
    {
        $pdo = $this->connexion->pdo();
        $avant = $pdo->prepare('SELECT * FROM maison_patrimoine_releves WHERE compteur_id = :compteur AND date_releve < :du ORDER BY date_releve DESC LIMIT 1');
        $avant->execute(['compteur' => $compteurId, 'du' => $du]);
        $apres = $pdo->prepare('SELECT * FROM maison_patrimoine_releves WHERE compteur_id = :compteur AND date_releve > :au ORDER BY date_releve LIMIT 1');
        $apres->execute(['compteur' => $compteurId, 'au' => $au]);
        $lignes = [...$avant->fetchAll(\PDO::FETCH_ASSOC), ...array_map(static fn (array $r): array => ['date_releve' => $r['releve']->date, 'valeur' => Quantite::versBase($r['releve']->valeur),
            'changement' => $r['releve']->changement ? 1 : 0], $this->releves($compteurId, $du, $au)), ...$apres->fetchAll(\PDO::FETCH_ASSOC)];

        return array_map(self::releveDe(...), $lignes);
    }

    public function nombreDeReleves(int $compteurId): int
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM maison_patrimoine_releves WHERE compteur_id = :compteur');
        $requete->execute(['compteur' => $compteurId]);

        return (int) $requete->fetchColumn();
    }

    /** @param array<string, mixed> $r */
    private static function releveDe(array $r): Releve
    {
        return new Releve((string) $r['date_releve'], Quantite::depuisBase($r['valeur']), 1 === (int) $r['changement']);
    }

    /**
     * @param array<string, mixed> $parametres
     *
     * @return list<array<string, mixed>>
     */
    private function lire(string $where, array $parametres): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM maison_patrimoine_compteurs'.$where);
        $requete->execute($parametres);

        return array_values($requete->fetchAll(\PDO::FETCH_ASSOC));
    }
}
