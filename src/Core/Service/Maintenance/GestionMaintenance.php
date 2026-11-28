<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service\Maintenance;

use PortailAsso\Core\Domain\Maintenance\ControleInterface;
use PortailAsso\Core\Domain\Maintenance\Ecarts;
use PortailAsso\Core\Kernel\Traducteur;
use PortailAsso\Core\Taches\RapportTache;

/**
 * Écran Maintenance (SPECIFICATION.md §22.4, ADR 0022) : contrôles de cohérence
 * du noyau et des modules, réparation, et passage quotidien (orphelins détectés,
 * caches recalculables corrigés).
 */
final class GestionMaintenance
{
    public const TYPE = 'maintenance';

    /** @param list<ControleInterface> $controles */
    public function __construct(private readonly array $controles, private readonly GestionOrphelins $orphelins, private readonly ?Traducteur $traducteur = null)
    {
    }

    /** @return list<array{controle: ControleInterface, ecarts: Ecarts}> */
    public function etat(): array
    {
        return array_map(static fn (ControleInterface $c): array => ['controle' => $c, 'ecarts' => $c->verifier()], $this->controles);
    }

    public function controle(string $code): ?ControleInterface
    {
        foreach ($this->controles as $c) {
            if ($c->code() === $code) {
                return $c;
            }
        }

        return null;
    }

    /**
     * Tâche quotidienne : compte rendu rédigé, sans donnée personnelle. « À regarder »
     * quand des fichiers orphelins attendent qu'un administrateur les supprime (ADR 0022).
     */
    public function quotidien(\DateTimeImmutable $maintenant): RapportTache
    {
        $phrases = [];
        foreach ($this->controles as $c) {
            if ($c->automatique() && !$c->verifier()->estVide()) {
                $corrections = $c->reparer(null);
                $libelle = null !== $this->traducteur ? $this->traducteur->t($c->libelle()) : $c->code();
                $phrases[] = sprintf('%s : %s', $libelle, RapportTache::nombre($corrections, 'rien à corriger.', '1 correction faite.', '%d corrections faites.'));
            }
        }
        $orphelins = $this->orphelins->detecter($maintenant);
        if ($orphelins > 0) {
            $phrases[] = RapportTache::nombre($orphelins, '', '1 fichier qui ne sert plus à rien attend sa suppression.', '%d fichiers qui ne servent plus à rien attendent leur suppression.');
        }

        return new RapportTache([] === $phrases ? 'Tout est en ordre.' : implode(' ', $phrases), $orphelins > 0);
    }
}
