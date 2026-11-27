<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Caisse\Service;

use PortailAsso\Modules\Caisse\Domain\Caisse;
use PortailAsso\Modules\Caisse\Domain\Ecriture;
use PortailAsso\Modules\Caisse\Domain\GenerateurEcritures;
use PortailAsso\Modules\Caisse\Domain\Nature;
use PortailAsso\Modules\Caisse\Infrastructure\EncaissementDepot;
use PortailAsso\Modules\Caisse\Infrastructure\ReferentielsCaisseDepot;
use PortailAsso\Modules\Caisse\Infrastructure\RemiseDepot;

/**
 * Écritures de la période, pour l'export comptable CSV (§7.6) : encaissements,
 * remises et leurs annulations, chacune à sa date.
 */
final class ExportComptable
{
    public function __construct(
        private readonly EncaissementDepot $encaissements,
        private readonly RemiseDepot $remises,
        private readonly ReferentielsCaisseDepot $referentiels,
        private readonly ReglagesCaisse $reglages,
    ) {
    }

    /** @return list<Ecriture> par date puis pièce */
    public function ecritures(?string $du, ?string $au): array
    {
        $comptes = $this->reglages->comptes();
        $generateur = new GenerateurEcritures(['cheque' => $comptes['cheque'], 'virement' => $comptes['virement'], 'helloasso' => $comptes['helloasso']], $comptes['banque']);
        $natures = [];
        foreach ($this->referentiels->natures() as $n) {
            $natures[$n->id] = $n;
        }
        $caisses = [];
        foreach ($this->referentiels->caisses() as $c) {
            $caisses[$c->id] = $c;
        }
        $compteCaisse = static fn (?int $id): ?string => null === $id ? null : ($caisses[$id] ?? null)?->compte;
        $ecritures = [];
        // Encaissements datés de la période ou annulés pendant la période (annulation d'un encaissement plus ancien).
        foreach ($this->encaissements->pourExport(['du' => null, 'au' => $au]) as $e) {
            $nature = $natures[$e->natureId] ?? null;
            \assert($nature instanceof Nature);
            foreach ($generateur->pourEncaissement($e, $nature->compte, $compteCaisse($e->caisseId), $e->tiersNom) as $ecriture) {
                $ecritures[] = $ecriture;
            }
        }
        foreach ($this->remises->pourExport($du, $au) as $r) {
            $caisse = $caisses[$r->caisseId] ?? null;
            \assert($caisse instanceof Caisse);
            foreach ($generateur->pourRemise($r, ['especes' => $r->especesCentimes, 'cheque' => $r->chequesCentimes], $caisse->compte) as $ecriture) {
                $ecritures[] = $ecriture;
            }
        }
        $ecritures = array_values(array_filter($ecritures, static fn (Ecriture $e): bool => (null === $du || $e->date->format('Y-m-d') >= $du) && (null === $au || $e->date->format('Y-m-d') <= $au)));
        usort($ecritures, static fn (Ecriture $a, Ecriture $b): int => [$a->date, $a->piece] <=> [$b->date, $b->piece]);

        return $ecritures;
    }
}
