<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Caisse\Paheko;

use PortailAsso\Modules\Caisse\Domain\Ecriture;

/**
 * Comptabilité tenue hors du portail (§7.1) : Paheko au départ. Le reste du
 * module Caisse ne dépend que de ce contrat.
 */
interface ComptabiliteExterneInterface
{
    /**
     * Crée l'écriture si aucune ne porte déjà sa référence dans l'exercice.
     *
     * @return array{ok: bool, id: ?int, erreur: ?string} erreur courte, sans secret
     */
    public function envoyer(Ecriture $ecriture, string $notes): array;

    /**
     * Vérifie l'accès et les comptes utilisés.
     *
     * @param list<string> $comptes
     *
     * @return array{ok: bool, messages: list<array{cle: string, parametres: array<string, string>}>}
     */
    public function verifier(array $comptes): array;
}
