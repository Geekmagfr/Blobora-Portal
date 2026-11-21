<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Maintenance;

use PortailAsso\Core\Domain\Maintenance\ControleInterface;
use PortailAsso\Core\Domain\Maintenance\Ecarts;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\JournalWriter;
use PortailAsso\Modules\Stock\Domain\Disponibilite;
use PortailAsso\Modules\Stock\Infrastructure\ObjetDepot;
use PortailAsso\Modules\Stock\Service\Disponibilites;

/**
 * Disponibilité mémorisée (`disponibilite_cache`) comparée à celle calculée à
 * partir des faits (prêt, intervention, sortie, corbeille, objet confié). Un
 * cache : corrigé chaque jour sans intervention (décision du 21/11/2026).
 */
final class ControleDisponibilites implements ControleInterface
{
    public function __construct(
        private readonly ObjetDepot $objets,
        private readonly Disponibilites $disponibilites,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    public function code(): string
    {
        return 'stock.disponibilites';
    }

    public function libelle(): string
    {
        return 'stock.maintenance.disponibilites';
    }

    public function aide(): string
    {
        return 'stock.maintenance.disponibilites_aide';
    }

    public function automatique(): bool
    {
        return true;
    }

    public function verifier(): Ecarts
    {
        return Ecarts::depuis(array_map(
            static fn (array $e): string => sprintf('%s : mémorisée « %s », calculée « %s »', $e[0]->code, $e[0]->disponibilite->value, $e[1]->value),
            $this->ecarts(),
        ));
    }

    public function reparer(?Utilisateur $auteur): int
    {
        return $this->connexion->transaction(function () use ($auteur): int {
            $ecarts = $this->ecarts();
            foreach ($ecarts as [$objet, $calculee]) {
                $this->objets->enregistrerDisponibilite($objet->id, $calculee);
            }
            if ([] !== $ecarts) {
                $this->journal->ecrire($auteur, 'maintenance', 'reparation', ['contexte' => ['controle' => $this->code(), 'nombre' => \count($ecarts),
                    'objets' => array_map(static fn (array $e): string => $e[0]->code, \array_slice($ecarts, 0, 50))]]);
            }

            return \count($ecarts);
        });
    }

    /** @return list<array{0: \PortailAsso\Modules\Stock\Domain\Objet, 1: Disponibilite}> */
    private function ecarts(): array
    {
        $ecarts = [];
        foreach ($this->objets->tousLesIds() as $id) {
            $objet = $this->objets->parId($id);
            if (null === $objet) {
                continue;
            }
            $calculee = $this->disponibilites->calculer($objet);
            if ($calculee !== $objet->disponibilite) {
                $ecarts[] = [$objet, $calculee];
            }
        }

        return $ecarts;
    }
}
