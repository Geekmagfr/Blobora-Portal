<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Maintenance;

use PortailAsso\Core\Domain\Maintenance\ControleInterface;
use PortailAsso\Core\Domain\Maintenance\Ecarts;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\JournalWriter;
use PortailAsso\Core\Service\PhotoService;

/**
 * Photos rattachées à une fiche du Stock qui n'existe plus (suppression faite
 * hors du portail…). Réparation : les photos sont détachées ; leurs fichiers
 * deviennent des orphelins, supprimés après le délai de grâce.
 */
final class ControlePhotosSansFiche implements ControleInterface
{
    private const TABLES = [
        'stock.objet' => 'stock_objets', 'stock.article' => 'stock_articles',
        'stock.intervention' => 'stock_interventions', 'stock.regroupement' => 'stock_regroupements',
    ];

    public function __construct(
        private readonly Connexion $connexion,
        private readonly PhotoService $photos,
        private readonly JournalWriter $journal,
    ) {
    }

    public function code(): string
    {
        return 'stock.photos_sans_fiche';
    }

    public function libelle(): string
    {
        return 'stock.maintenance.photos_sans_fiche';
    }

    public function aide(): string
    {
        return 'stock.maintenance.photos_sans_fiche_aide';
    }

    public function automatique(): bool
    {
        return false;
    }

    public function verifier(): Ecarts
    {
        return Ecarts::depuis(array_map(static fn (array $e): string => $e[0].' n° '.$e[1], $this->sansFiche()));
    }

    public function reparer(?Utilisateur $auteur): int
    {
        return $this->connexion->transaction(function () use ($auteur): int {
            $sansFiche = $this->sansFiche();
            foreach ($sansFiche as [$type, $id]) {
                $this->photos->detacherTout($type, $id);
            }
            if ([] !== $sansFiche) {
                $this->journal->ecrire($auteur, 'maintenance', 'reparation', ['contexte' => ['controle' => $this->code(), 'nombre' => \count($sansFiche)]]);
            }

            return \count($sansFiche);
        });
    }

    /** @return list<array{0: string, 1: int}> type et identifiant de la fiche disparue */
    private function sansFiche(): array
    {
        $resultat = [];
        foreach (self::TABLES as $type => $table) {
            $requete = $this->connexion->pdo()->prepare("SELECT DISTINCT p.entite_id FROM photos p LEFT JOIN `{$table}` t ON t.id = p.entite_id WHERE p.entite_type = :type AND t.id IS NULL ORDER BY p.entite_id");
            $requete->execute(['type' => $type]);
            foreach ($requete->fetchAll(\PDO::FETCH_COLUMN) as $id) {
                $resultat[] = [$type, (int) $id];
            }
        }

        return $resultat;
    }
}
