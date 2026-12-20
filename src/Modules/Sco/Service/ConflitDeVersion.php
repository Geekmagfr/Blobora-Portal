<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Service;

/** Fiche modifiée entre-temps par une autre personne : réponse 409. */
final class ConflitDeVersion extends \RuntimeException
{
    public const CLE = 'sco.erreurs.conflit';

    public function __construct()
    {
        parent::__construct(self::CLE);
    }
}
