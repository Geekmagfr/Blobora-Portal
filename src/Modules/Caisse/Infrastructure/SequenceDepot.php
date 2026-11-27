<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Caisse\Infrastructure;

use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Modules\Caisse\Domain\TypePiece;

/**
 * Numéros de pièce sans trou (ADR 0030) : le compteur de l'année est incrémenté
 * dans la transaction de l'encaissement ; la ligne reste verrouillée jusqu'à la
 * validation, et une annulation de transaction rend le numéro.
 */
final class SequenceDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    public function suivant(TypePiece $type, int $annee): string
    {
        $pdo = $this->connexion->pdo();
        if (!$pdo->inTransaction()) {
            throw new \LogicException('Un numéro de pièce s\'attribue dans une transaction.');
        }
        $pdo->prepare('INSERT INTO caisse_sequences (annee, type, dernier) VALUES (:annee, :type, LAST_INSERT_ID(1)) '
            .'ON DUPLICATE KEY UPDATE dernier = LAST_INSERT_ID(dernier + 1)')->execute(['annee' => $annee, 'type' => $type->value]);

        return $type->numero($annee, (int) $pdo->query('SELECT LAST_INSERT_ID()')->fetchColumn());
    }
}
