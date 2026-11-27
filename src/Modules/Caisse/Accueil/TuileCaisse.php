<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Caisse\Accueil;

use PortailAsso\Core\Domain\Securite\Policy;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Kernel\Module\WidgetInterface;
use PortailAsso\Modules\Caisse\Domain\Montant;
use PortailAsso\Modules\Caisse\Infrastructure\EncaissementDepot;
use PortailAsso\Modules\Caisse\Infrastructure\ReferentielsCaisseDepot;
use PortailAsso\Modules\Caisse\Permissions;

/**
 * Tuile de la caisse sur l'accueil (§3.3) : le bénévole voit ses encaissements
 * du mois ; le gestionnaire, le total du mois par nature et le solde des caisses.
 */
final class TuileCaisse implements WidgetInterface
{
    public function __construct(
        private readonly EncaissementDepot $encaissements,
        private readonly ReferentielsCaisseDepot $referentiels,
        private readonly Policy $policy,
    ) {
    }

    public function id(): string
    {
        return 'caisse.resume';
    }

    public function titre(): string
    {
        return 'caisse.espace.libelle';
    }

    public function gabarit(): string
    {
        return '@caisse/tuile.html.twig';
    }

    public function permission(): string
    {
        return Permissions::ENCAISSER;
    }

    public function ordre(): int
    {
        return 10;
    }

    public function donnees(Utilisateur $utilisateur): array
    {
        $du = new \DateTimeImmutable('first day of this month');
        $au = new \DateTimeImmutable('today');
        $toutVoir = $this->policy->autorise($utilisateur, Permissions::VOIR_TOUT);
        $mois = $this->encaissements->totaux(['du' => $du->format('Y-m-d'), 'au' => $au->format('Y-m-d')] + ($toutVoir ? [] : ['auteur' => $utilisateur->id]));
        $donnees = ['tout_voir' => $toutVoir, 'nombre' => $mois['nombre'], 'total' => Montant::afficher($mois['total'])];
        if (!$toutVoir) {
            return $donnees;
        }
        $natures = [];
        foreach ($this->referentiels->natures() as $n) {
            $natures[$n->code] = $n->libelle;
        }
        $soldes = $this->encaissements->soldes();
        $parNature = [];
        foreach ($this->encaissements->totauxParNature($du, $au) as $code => $total) {
            $parNature[] = ['libelle' => $natures[$code] ?? $code, 'total' => Montant::afficher($total)];
        }

        return $donnees + [
            'natures' => $parNature,
            'caisses' => array_map(static fn ($c): array => ['libelle' => $c->libelle, 'solde' => Montant::afficher(($soldes[$c->id]['especes'] ?? 0) + ($soldes[$c->id]['cheques'] ?? 0))],
                $this->referentiels->caisses(true)),
        ];
    }
}
