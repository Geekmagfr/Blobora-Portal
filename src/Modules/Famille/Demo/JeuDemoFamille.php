<?php

declare(strict_types=1);

namespace Blobora\Modules\Famille\Demo;

use Blobora\Core\Domain\Demo\ContexteDemo;
use Blobora\Core\Domain\Demo\JeuDemoPrealableInterface;
use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Famille\Service\GestionEnfants;

/**
 * Démonstration du module Famille (SPECIFICATION §8) : deux enfants rattachés aux
 * comptes de démonstration. Chargée avant celle des autres modules
 * (JeuDemoPrealableInterface), qui peuvent s'en servir par le contrat du noyau.
 */
final class JeuDemoFamille implements JeuDemoPrealableInterface
{
    /** @var list<int> comptes de démo, retenus par marquer() pour liens() */
    private array $comptes = [];

    public function __construct(
        private readonly GestionEnfants $gestion,
        private readonly Connexion $connexion,
        private readonly PhotoService $photos,
    ) {
    }

    public function charger(ContexteDemo $c): void
    {
        $parent = $c->compte(Role::Contributeur);
        $gestionnaire = $c->compte(Role::Gestionnaire);
        foreach ([['Léa', $c->jour('-6 years -2 months'), '#be185d', '10'], ['Tom', '', '#0e7490', '20']] as [$prenom, $naissance, $couleur, $ordre]) {
            [, $erreurs] = $this->gestion->enregistrer(null, ['prenom' => $prenom, 'date_naissance' => $naissance, 'couleur' => $couleur, 'ordre' => $ordre,
                'comptes' => [(string) $parent->id, (string) $gestionnaire->id]], $parent, false);
            if ([] !== $erreurs) {
                throw new \LogicException('Enfant de démo refusé : '.json_encode($erreurs));
            }
        }
    }

    public function donneesReelles(): array
    {
        return ['famille.demo.reelles.enfants' => (int) $this->connexion->pdo()->query('SELECT COUNT(*) FROM famille_enfants WHERE is_demo = 0')->fetchColumn()];
    }

    public function marquer(array $comptes): void
    {
        $this->comptes = array_values(array_map('intval', $comptes));
        $in = [] === $comptes ? '0' : implode(', ', $this->comptes);
        $pdo = $this->connexion->pdo();
        $pdo->exec("UPDATE famille_enfants SET is_demo = 1 WHERE is_demo = 0 AND cree_par IN ({$in})");
        $this->photos->marquerDemo(GestionEnfants::TYPE, array_map('intval', $pdo->query('SELECT id FROM famille_enfants WHERE is_demo = 1')->fetchAll(\PDO::FETCH_COLUMN)));
    }

    public function liens(array $tiersDemo): array
    {
        $in = [] === $this->comptes ? '0' : implode(', ', $this->comptes);
        $pdo = $this->connexion->pdo();

        return [
            // Un enfant réel rattaché à un compte de démo, ou dont c'est le compte : le supprimer modifierait une fiche réelle.
            ['cle' => 'famille.demo.liens.enfants', 'nombre' => (int) $pdo->query("SELECT COUNT(DISTINCT e.id) FROM famille_enfants e LEFT JOIN famille_rattachements r ON r.enfant_id = e.id
                WHERE e.is_demo = 0 AND (r.utilisateur_id IN ({$in}) OR e.compte_id IN ({$in}))")->fetchColumn()],
        ];
    }

    public function supprimer(): void
    {
        $pdo = $this->connexion->pdo();
        $pdo->exec('DELETE r FROM famille_rattachements r JOIN famille_enfants e ON e.id = r.enfant_id WHERE e.is_demo = 1');
        $pdo->exec('DELETE FROM famille_enfants WHERE is_demo = 1');
    }

    public function apresSuppression(): void
    {
    }
}
