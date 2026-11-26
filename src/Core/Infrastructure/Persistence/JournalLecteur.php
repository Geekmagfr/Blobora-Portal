<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Persistence;

use PortailAsso\Core\Domain\Journal\Evenement;

/** Lecture du journal : historique d'une entité, recherche filtrée et paginée. */
final class JournalLecteur
{
    public const PAR_PAGE = 50;

    private const SELECT = 'SELECT j.*, u.nom_affiche AS auteur FROM journal j LEFT JOIN utilisateurs u ON u.id = j.utilisateur_id';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return list<Evenement> du plus récent au plus ancien */
    public function historique(string $entiteType, int $entiteId, int $limite = 200): array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE j.entite_type = :type AND j.entite_id = :id ORDER BY j.le DESC, j.id DESC LIMIT '.max(1, min(1000, $limite)));
        $requete->execute(['type' => $entiteType, 'id' => $entiteId]);

        return array_map(self::hydrater(...), array_filter($requete->fetchAll(), 'is_array'));
    }

    /**
     * @param array{utilisateur?: ?int, type?: ?string, entite?: ?string, du?: ?string, au?: ?string} $filtres
     *
     * @return array{0: list<Evenement>, 1: int} événements de la page, nombre total
     */
    public function rechercher(array $filtres, int $page): array
    {
        $conditions = [];
        $parametres = [];
        if (null !== ($filtres['utilisateur'] ?? null)) {
            $conditions[] = 'j.utilisateur_id = :utilisateur';
            $parametres['utilisateur'] = $filtres['utilisateur'];
        }
        if (null !== ($filtres['type'] ?? null) && '' !== $filtres['type']) {
            $conditions[] = 'j.type_evenement = :type';
            $parametres['type'] = $filtres['type'];
        }
        if (null !== ($filtres['entite'] ?? null) && '' !== $filtres['entite']) {
            $conditions[] = 'j.entite_type = :entite';
            $parametres['entite'] = $filtres['entite'];
        }
        if (null !== ($filtres['du'] ?? null) && '' !== $filtres['du']) {
            $conditions[] = 'j.le >= :du';
            $parametres['du'] = self::versUtc($filtres['du'].' 00:00:00.000');
        }
        if (null !== ($filtres['au'] ?? null) && '' !== $filtres['au']) {
            $conditions[] = 'j.le <= :au';
            $parametres['au'] = self::versUtc($filtres['au'].' 23:59:59.999');
        }
        $where = [] === $conditions ? '' : ' WHERE '.implode(' AND ', $conditions);

        $total = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM journal j'.$where);
        $total->execute($parametres);
        $page = max(1, $page);
        $requete = $this->connexion->pdo()->prepare(self::SELECT.$where.' ORDER BY j.le DESC, j.id DESC LIMIT '.self::PAR_PAGE.' OFFSET '.(($page - 1) * self::PAR_PAGE));
        $requete->execute($parametres);

        return [array_map(self::hydrater(...), array_filter($requete->fetchAll(), 'is_array')), (int) $total->fetchColumn()];
    }

    /**
     * Derniers événements de l'accueil (ADR 0026) : une ligne par action, sans
     * le détail champ par champ d'une modification ni les connexions.
     *
     * @return list<Evenement>
     */
    public function recents(int $limite): array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT." WHERE j.champ IS NULL AND j.type_evenement NOT IN ('connexion', 'deconnexion') ORDER BY j.le DESC, j.id DESC LIMIT ".max(1, min(50, $limite)));
        $requete->execute();

        return array_map(self::hydrater(...), array_filter($requete->fetchAll(), 'is_array'));
    }

    /** Les dates saisies sont dans le fuseau du portail ; le journal est en UTC. */
    private static function versUtc(string $local): string
    {
        return (new \DateTimeImmutable($local))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');
    }

    /** @return list<string> */
    public function typesEvenements(): array
    {
        return array_map('strval', $this->connexion->pdo()->query('SELECT DISTINCT type_evenement FROM journal ORDER BY type_evenement')->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** @return list<string> */
    public function typesEntites(): array
    {
        return array_map('strval', $this->connexion->pdo()->query('SELECT DISTINCT entite_type FROM journal ORDER BY entite_type')->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** @param array<string, mixed> $ligne */
    private static function hydrater(array $ligne): Evenement
    {
        $contexte = \is_string($ligne['contexte'] ?? null) ? json_decode($ligne['contexte'], true) : [];

        return new Evenement(
            (int) $ligne['id'],
            new \DateTimeImmutable((string) $ligne['le'], new \DateTimeZone('UTC')),
            null === $ligne['utilisateur_id'] ? null : (int) $ligne['utilisateur_id'],
            null === $ligne['auteur'] ? null : (string) $ligne['auteur'],
            (string) $ligne['entite_type'],
            null === $ligne['entite_id'] ? null : (int) $ligne['entite_id'],
            null === $ligne['entite_code'] ? null : (string) $ligne['entite_code'],
            (string) $ligne['type_evenement'],
            null === $ligne['champ'] ? null : (string) $ligne['champ'],
            null === $ligne['ancienne_valeur'] ? null : (string) $ligne['ancienne_valeur'],
            null === $ligne['nouvelle_valeur'] ? null : (string) $ligne['nouvelle_valeur'],
            null === $ligne['commentaire'] ? null : (string) $ligne['commentaire'],
            \is_array($contexte) ? $contexte : [],
        );
    }
}
