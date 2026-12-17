<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Service;

/** Fiche modifiée entre-temps par une autre personne : réponse 409. */
final class ConflitDeVersion extends \RuntimeException
{
    public const CLE = 'maison_patrimoine.erreurs.conflit';

    public function __construct()
    {
        parent::__construct(self::CLE);
    }
}
