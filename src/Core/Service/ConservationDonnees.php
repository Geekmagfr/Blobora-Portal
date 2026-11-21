<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service;

use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Domain\Tiers\ConservationTiers;
use PortailAsso\Core\Domain\Tiers\LiensTiersInterface;
use PortailAsso\Core\Infrastructure\Persistence\ParametreDepot;
use PortailAsso\Core\Infrastructure\Persistence\TiersDepot;

/**
 * Tiers « à anonymiser » (SPECIFICATION.md §21) : ceux dont la durée de
 * conservation est écoulée. L'anonymisation reste une décision du gestionnaire
 * (pas d'automatisme) ; un tiers encore engagé (prêt en cours, objet confié,
 * intervention ouverte) ou lié à un compte actif est seulement signalé.
 */
final class ConservationDonnees
{
    /** @param list<LiensTiersInterface> $liens */
    public function __construct(
        private readonly TiersDepot $tiers,
        private readonly ParametreDepot $parametres,
        private readonly GestionTiers $gestion,
        private readonly array $liens,
    ) {
    }

    /** @return array<string, int> durées par code de qualité, en jours */
    public function durees(): array
    {
        return ConservationTiers::depuisParametre($this->parametres->lire(ConservationTiers::PARAMETRE, []));
    }

    /**
     * @return array{anonymisables: list<array<string, mixed>>, en_attente: list<array<string, mixed>>}
     */
    public function aAnonymiser(\DateTimeImmutable $maintenant): array
    {
        $durees = $this->durees();
        $resultat = ['anonymisables' => [], 'en_attente' => []];
        foreach ($this->tiers->pourConservation() as $t) {
            $echeance = ConservationTiers::echeance($t['reference'], ConservationTiers::dureePour($t['qualites'], $durees));
            if ($echeance > $maintenant) {
                continue;
            }
            $raisons = $t['compte_actif'] ? ['core.rgpd.engagements.compte'] : [];
            foreach ($this->liens as $lien) {
                array_push($raisons, ...$lien->engagementsEnCours($t['id']));
            }
            $resultat[[] === $raisons ? 'anonymisables' : 'en_attente'][] = $t + ['echeance' => $echeance, 'raisons' => $raisons];
        }

        return $resultat;
    }

    public function nombreAAnonymiser(\DateTimeImmutable $maintenant): int
    {
        return \count($this->aAnonymiser($maintenant)['anonymisables']);
    }

    /**
     * Anonymise les tiers choisis, s'ils sont toujours à anonymiser.
     *
     * @param list<int> $ids
     *
     * @return int nombre de tiers anonymisés
     *
     * @throws OperationRefusee confirmation absente
     */
    public function anonymiser(array $ids, bool $confirme, Utilisateur $auteur, \DateTimeImmutable $maintenant): int
    {
        if (!$confirme) {
            throw new OperationRefusee('core.rgpd.erreurs.confirmation');
        }
        $eligibles = array_column($this->aAnonymiser($maintenant)['anonymisables'], 'id');
        $nombre = 0;
        foreach (array_unique($ids) as $id) {
            $tiers = \in_array($id, $eligibles, true) ? $this->tiers->parId($id) : null;
            if (null !== $tiers) {
                $this->gestion->anonymiser($tiers, $auteur);
                ++$nombre;
            }
        }

        return $nombre;
    }
}
