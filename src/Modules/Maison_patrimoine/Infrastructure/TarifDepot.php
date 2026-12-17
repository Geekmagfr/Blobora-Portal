<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Modules\Maison_patrimoine\Domain\Montant;
use Blobora\Modules\Maison_patrimoine\Domain\PrixUnitaire;

/**
 * Tables `maison_patrimoine_tarifs` et `maison_patrimoine_tarifs_taxes` (SPECIFICATION §8).
 * Prix et parts de taxe sont rendus en cent-millièmes, l'abonnement en centimes.
 */
final class TarifDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @param array{energie: string, option_tarifaire: string, date_effet: string, prix: int, abonnement: ?int, tiers_id: ?int} $d */
    public function creer(array $d, ?int $auteur): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO maison_patrimoine_tarifs (energie, option_tarifaire, date_effet, prix_unitaire, abonnement_mensuel, tiers_id, cree_par)
            VALUES (:energie, :option, :date, :prix, :abonnement, :tiers, :auteur)')->execute(self::colonnes($d) + ['auteur' => $auteur]);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /**
     * @param array{energie: string, option_tarifaire: string, date_effet: string, prix: int, abonnement: ?int, tiers_id: ?int} $d
     *
     * @return bool faux si le tarif a changé entre-temps
     */
    public function modifier(int $id, int $version, array $d): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE maison_patrimoine_tarifs SET energie = :energie, option_tarifaire = :option, date_effet = :date, prix_unitaire = :prix,
            abonnement_mensuel = :abonnement, tiers_id = :tiers, version = version + 1 WHERE id = :id AND version = :version');
        $requete->execute(self::colonnes($d) + ['id' => $id, 'version' => $version]);

        return 1 === $requete->rowCount();
    }

    /** Taxes et tarif ; les taxes suivent (ON DELETE CASCADE). */
    public function supprimer(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM maison_patrimoine_tarifs WHERE id = :id')->execute(['id' => $id]);
    }

    /** Un autre tarif a-t-il déjà cette énergie, cette option et cette date d'effet ? */
    public function dateOccupee(string $energie, string $option, string $date, int $saufId): bool
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM maison_patrimoine_tarifs WHERE energie = :energie AND option_tarifaire = :option AND date_effet = :date AND id <> :sauf');
        $requete->execute(['energie' => $energie, 'option' => $option, 'date' => $date, 'sauf' => $saufId]);

        return (int) $requete->fetchColumn() > 0;
    }

    /** @param array<string, array<string, int>> $taxes nature => porte_sur => montant en cent-millièmes */
    public function remplacerTaxes(int $tarifId, array $taxes): void
    {
        $pdo = $this->connexion->pdo();
        $pdo->prepare('DELETE FROM maison_patrimoine_tarifs_taxes WHERE tarif_id = :tarif')->execute(['tarif' => $tarifId]);
        $ajout = $pdo->prepare('INSERT INTO maison_patrimoine_tarifs_taxes (tarif_id, nature, porte_sur, montant) VALUES (:tarif, :nature, :porte_sur, :montant)');
        foreach ($taxes as $nature => $parts) {
            foreach ($parts as $porteSur => $montant) {
                $ajout->execute(['tarif' => $tarifId, 'nature' => $nature, 'porte_sur' => $porteSur, 'montant' => PrixUnitaire::versBase($montant)]);
            }
        }
    }

    /** @return array<string, mixed>|null */
    public function parId(int $id): ?array
    {
        return $this->lire(' WHERE t.id = :id', ['id' => $id])[0] ?? null;
    }

    /** @return list<array<string, mixed>> */
    public function tous(): array
    {
        return $this->lire('', []);
    }

    /**
     * Tarifs avec prix (cent-millièmes), abonnement (centimes) et taxes : nature => porte_sur => montant.
     *
     * @param array<string, int|string> $parametres
     *
     * @return list<array<string, mixed>>
     */
    private function lire(string $where, array $parametres): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT t.* FROM maison_patrimoine_tarifs t'.$where.' ORDER BY t.energie, t.option_tarifaire, t.date_effet DESC');
        $requete->execute($parametres);
        $tarifs = $requete->fetchAll(\PDO::FETCH_ASSOC);
        if ([] === $tarifs) {
            return [];
        }
        $ids = array_map(static fn (array $t): int => (int) $t['id'], $tarifs);
        $taxes = [];
        $requete = $this->connexion->pdo()->prepare('SELECT tarif_id, nature, porte_sur, montant FROM maison_patrimoine_tarifs_taxes WHERE tarif_id IN ('.implode(',', array_fill(0, \count($ids), '?')).')');
        $requete->execute($ids);
        foreach ($requete->fetchAll(\PDO::FETCH_ASSOC) as $x) {
            $taxes[(int) $x['tarif_id']][(string) $x['nature']][(string) $x['porte_sur']] = (int) PrixUnitaire::depuisBase($x['montant']);
        }

        return array_map(static fn (array $t): array => $t + [
            'prix' => (int) PrixUnitaire::depuisBase($t['prix_unitaire']),
            'abonnement' => Montant::depuisBase($t['abonnement_mensuel']),
            'taxes' => $taxes[(int) $t['id']] ?? [],
        ], $tarifs);
    }

    /**
     * @param array{energie: string, option_tarifaire: string, date_effet: string, prix: int, abonnement: ?int, tiers_id: ?int} $d
     *
     * @return array<string, int|string|null>
     */
    private static function colonnes(array $d): array
    {
        return ['energie' => $d['energie'], 'option' => $d['option_tarifaire'], 'date' => $d['date_effet'], 'prix' => PrixUnitaire::versBase($d['prix']),
            'abonnement' => Montant::versBase($d['abonnement']), 'tiers' => $d['tiers_id']];
    }
}
