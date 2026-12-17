<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Service;

use Blobora\Core\Domain\Tiers\LiensTiersInterface;
use Blobora\Core\Infrastructure\Persistence\Connexion;

/**
 * Ce que la fiche d'un tiers montre du module (SPECIFICATION §16) : les chantiers où il
 * figure, sans montant ; un chantier en cours retarde l'anonymisation.
 */
final class LiensTiersMaison implements LiensTiersInterface
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    public function liens(int $tiersId): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT DISTINCT c.code, c.titre FROM maison_patrimoine_lignes l JOIN maison_patrimoine_chantiers c ON c.id = l.chantier_id
            WHERE l.tiers_id = :id AND c.supprime_le IS NULL ORDER BY c.titre LIMIT 50');
        $requete->execute(['id' => $tiersId]);
        $elements = array_map(static fn (array $l): array => ['libelle' => (string) $l['titre'], 'url' => '/maison-patrimoine/chantiers/'.$l['code']], $requete->fetchAll(\PDO::FETCH_ASSOC));

        return [] === $elements ? [] : [['titre' => 'maison_patrimoine.tiers.chantiers', 'elements' => $elements]];
    }

    public function engagementsEnCours(int $tiersId): array
    {
        $requete = $this->connexion->pdo()->prepare("SELECT COUNT(*) FROM maison_patrimoine_lignes l JOIN maison_patrimoine_chantiers c ON c.id = l.chantier_id WHERE l.tiers_id = :id AND c.etat = 'en_cours' AND c.supprime_le IS NULL");
        $requete->execute(['id' => $tiersId]);

        return (int) $requete->fetchColumn() > 0 ? ['maison_patrimoine.tiers.engagement'] : [];
    }
}
