<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Paiement;

use PortailAsso\Core\Domain\Securite\Utilisateur;

/** Sans module de caisse : rien n'est proposé, rien n'est encaissé. */
final class AucunEncaissement implements EncaissementsInterface
{
    public function disponible(): bool
    {
        return false;
    }

    public function options(): array
    {
        return ['moyens' => [], 'caisses' => [], 'moyen_defaut' => '', 'caisse_defaut' => '', 'moyens_avec_caisse' => []];
    }

    public function valider(array $saisie): array
    {
        return [];
    }

    public function encaisser(DemandeEncaissement $demande, Utilisateur $auteur): string
    {
        throw new \LogicException('Aucun module de caisse n\'est actif.');
    }

    public function pourEntite(string $entiteType, int $entiteId): ?array
    {
        return null;
    }

    public function adresseEncaisser(DemandeEncaissement $demande): ?string
    {
        return null;
    }
}
