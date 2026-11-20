<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Console;

use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Kernel\Console\CommandeInterface;
use PortailAsso\Modules\Stock\Infrastructure\ObjetDepot;
use PortailAsso\Modules\Stock\Service\Disponibilites;

/**
 * `bin/console stock:verifier-disponibilites [--corriger]` : recalcule la
 * disponibilité de chaque objet à partir des faits (fiche, prêt, intervention,
 * sortie, corbeille) et la compare à `disponibilite_cache` (ACCEPTANCE_TESTS 13.x).
 * Avec `--corriger`, réécrit le cache. Code de sortie 1 s'il reste des écarts.
 */
final class VerifierDisponibilites implements CommandeInterface
{
    public function __construct(
        private readonly ObjetDepot $objets,
        private readonly Disponibilites $disponibilites,
        private readonly Connexion $connexion,
    ) {
    }

    public function nom(): string
    {
        return 'stock:verifier-disponibilites';
    }

    public function description(): string
    {
        return '[--corriger]  Vérifie la disponibilité mémorisée de chaque objet (la corrige avec --corriger)';
    }

    public function executer(array $arguments, \Closure $ecrire): int
    {
        $corriger = \in_array('--corriger', $arguments, true);
        $ecarts = 0;
        $verifies = 0;
        foreach ($this->objets->tousLesIds() as $id) {
            $objet = $this->objets->parId($id);
            if (null === $objet) {
                continue;
            }
            ++$verifies;
            $calculee = $this->disponibilites->calculer($objet);
            if ($calculee !== $objet->disponibilite) {
                ++$ecarts;
                $ecrire(\sprintf('%s : mémorisée « %s », calculée « %s »', $objet->code, $objet->disponibilite->value, $calculee->value));
                if ($corriger) {
                    $this->connexion->transaction(fn () => $this->objets->enregistrerDisponibilite($objet->id, $calculee));
                }
            }
        }
        $ecrire(\sprintf('%d objet(s) vérifié(s), %d écart(s)%s.', $verifies, $ecarts, $corriger && $ecarts > 0 ? ' corrigé(s)' : ''));

        return 0 === $ecarts || $corriger ? 0 : 1;
    }
}
