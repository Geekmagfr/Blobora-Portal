<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Caisse\Service;

use PortailAsso\Core\Domain\Paiement\DemandeEncaissement;
use PortailAsso\Core\Domain\Paiement\EncaissementsInterface;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Modules\Caisse\Domain\Montant;
use PortailAsso\Modules\Caisse\Domain\Moyen;
use PortailAsso\Modules\Caisse\Infrastructure\EncaissementDepot;
use PortailAsso\Modules\Caisse\Infrastructure\ReferentielsCaisseDepot;

/** Encaisser depuis un autre module (vente d'un objet du Stock, §3.5). */
final class EncaissementsCaisse implements EncaissementsInterface
{
    public function __construct(
        private readonly GestionEncaissements $gestion,
        private readonly EncaissementDepot $encaissements,
        private readonly ReferentielsCaisseDepot $referentiels,
    ) {
    }

    public function disponible(): bool
    {
        return true;
    }

    public function options(): array
    {
        $caisses = $this->referentiels->caisses(true);
        $defaut = '';
        foreach ($caisses as $c) {
            if ($c->parDefaut) {
                $defaut = (string) $c->id;
            }
        }

        return [
            'moyens' => array_map(static fn (Moyen $m): array => ['valeur' => $m->value, 'libelle' => $m->libelle()], Moyen::cases()),
            'caisses' => array_map(static fn ($c): array => ['valeur' => (string) $c->id, 'libelle' => $c->libelle], $caisses),
            'moyen_defaut' => Moyen::Especes->value,
            'caisse_defaut' => '' === $defaut && [] !== $caisses ? (string) $caisses[0]->id : $defaut,
            'moyens_avec_caisse' => Moyen::avecCaisse(),
        ];
    }

    public function valider(array $saisie): array
    {
        return $this->gestion->paiement($saisie)[1];
    }

    public function encaisser(DemandeEncaissement $demande, Utilisateur $auteur): string
    {
        $nature = $this->referentiels->natureParCode($demande->nature);
        [$paiement, $erreurs] = $this->gestion->paiement($demande->paiement);
        if (null === $nature || !$nature->actif || null === $paiement || [] !== $erreurs || $demande->montantCentimes <= 0) {
            throw new OperationRefusee('caisse.erreurs.encaissement_impossible');
        }

        return $this->gestion->enregistrer($demande->montantCentimes, $nature, $paiement, $demande->date, $demande->tiersId, $demande->libelle,
            $demande->entiteType, $demande->entiteId, $auteur);
    }

    public function pourEntite(string $entiteType, int $entiteId): ?array
    {
        $e = $this->encaissements->actifPourEntite($entiteType, $entiteId);

        return null === $e ? null : ['numero' => $e->numero, 'montant_centimes' => $e->montantCentimes, 'date' => $e->date->format('Y-m-d'), 'url' => '/caisse/encaissements/'.$e->numero];
    }

    public function adresseEncaisser(DemandeEncaissement $demande): string
    {
        return '/caisse/encaisser?'.http_build_query(array_filter([
            'nature' => $demande->nature,
            'montant' => $demande->montantCentimes > 0 ? Montant::saisie($demande->montantCentimes) : null,
            'tiers' => $demande->tiersId,
            'entite_type' => $demande->entiteType,
            'entite_id' => $demande->entiteId,
            'commentaire' => $demande->libelle,
        ], static fn ($v): bool => null !== $v));
    }
}
