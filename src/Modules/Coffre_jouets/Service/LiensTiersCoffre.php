<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Service;

use Blobora\Core\Domain\Tiers\LiensTiersInterface;
use Blobora\Core\Infrastructure\Persistence\Connexion;

/**
 * Ce que la fiche d'un tiers montre du Coffre à jouets (SPECIFICATION §11) : jouets
 * offerts et prêts ; un prêt en cours retarde l'anonymisation.
 */
final class LiensTiersCoffre implements LiensTiersInterface
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    public function liens(int $tiersId): array
    {
        $pdo = $this->connexion->pdo();
        $offerts = $pdo->prepare('SELECT j.code, j.nom FROM coffre_jouets_proches x JOIN coffre_jouets_jouets j ON j.id = x.jouet_id WHERE x.tiers_id = :id AND j.supprime_le IS NULL ORDER BY j.nom LIMIT 50');
        $offerts->execute(['id' => $tiersId]);
        $prets = $pdo->prepare('SELECT j.code, j.nom, p.date_debut, p.retour_le FROM coffre_jouets_prets p JOIN coffre_jouets_jouets j ON j.id = p.jouet_id WHERE p.tiers_id = :id AND j.supprime_le IS NULL ORDER BY p.date_debut DESC LIMIT 50');
        $prets->execute(['id' => $tiersId]);
        $liens = [];
        $elements = array_map(static fn (array $l): array => ['libelle' => (string) $l['nom'], 'url' => '/coffre-jouets/jouets/'.$l['code']], $offerts->fetchAll(\PDO::FETCH_ASSOC));
        if ([] !== $elements) {
            $liens[] = ['titre' => 'coffre_jouets.tiers.offerts', 'elements' => $elements];
        }
        $elements = array_map(static fn (array $l): array => ['libelle' => (string) $l['nom'], 'url' => '/coffre-jouets/jouets/'.$l['code'],
            'detail' => (string) $l['date_debut'].(null === $l['retour_le'] ? '' : ' → '.$l['retour_le'])], $prets->fetchAll(\PDO::FETCH_ASSOC));
        if ([] !== $elements) {
            $liens[] = ['titre' => 'coffre_jouets.tiers.prets', 'elements' => $elements];
        }

        return $liens;
    }

    public function engagementsEnCours(int $tiersId): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM coffre_jouets_prets WHERE tiers_id = :id AND en_cours = 1');
        $requete->execute(['id' => $tiersId]);

        return (int) $requete->fetchColumn() > 0 ? ['coffre_jouets.tiers.engagement_pret'] : [];
    }
}
