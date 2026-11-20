<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain;

/**
 * Règles d'une sortie définitive (SPECIFICATION.md §11.2) : le destinataire est
 * obligatoire pour une vente, un don ou un transfert ; le prix pour une vente ;
 * la date ne peut pas être future.
 */
final class ReglesSortie
{
    /** Codes de `stock.type_sortie` qui exigent un tiers destinataire. */
    public const AVEC_TIERS = ['vendu', 'donne', 'transfere'];

    /** Types réservés à d'autres opérations (objet confié rendu par son propre bouton). */
    public const EXCLUS = ['rendu_proprietaire'];

    public static function tiersObligatoire(string $codeType): bool
    {
        return \in_array($codeType, self::AVEC_TIERS, true);
    }

    public static function prixObligatoire(string $codeType): bool
    {
        return 'vendu' === $codeType;
    }

    /**
     * @return array{0: ?\DateTimeImmutable, 1: ?string} date, ou clé d'erreur
     */
    public static function date(mixed $saisie, \DateTimeImmutable $aujourdhui): array
    {
        if (!\is_string($saisie) || 1 !== preg_match('/^\d{4}-\d{2}-\d{2}$/', $saisie)) {
            return [null, 'stock.sorties.erreurs.date'];
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $saisie);
        if (false === $date || $date->format('Y-m-d') !== $saisie) {
            return [null, 'stock.sorties.erreurs.date'];
        }

        return $date->format('Y-m-d') > $aujourdhui->format('Y-m-d') ? [null, 'stock.sorties.erreurs.date_future'] : [$date, null];
    }
}
