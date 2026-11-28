<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Caisse\Service;

use PortailAsso\Core\Domain\Securite\Utilisateur;

/**
 * Fiche d'un autre module qui dépend d'un encaissement (adhésion…) : son
 * annulation suit celle de l'encaissement, dans la même transaction (§4.3).
 */
interface LiaisonEncaissementInterface
{
    /** Type polymorphe qualifié des fiches concernées : « adherents.adhesion ». */
    public function entiteType(): string;

    public function encaissementAnnule(int $entiteId, string $motif, Utilisateur $auteur): void;
}
