<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Catalogue;

/** Catalogue des versions rejeté : la raison est un code stable, traduit à l'affichage (« core.catalogue.statuts.<code> »). */
final class CatalogueRefuse extends \RuntimeException
{
    public const FORMAT = 'format';
    public const SIGNATURE = 'signature';
    public const EXPIRE = 'expire';
    public const REJEU = 'rejeu';
    public const INJOIGNABLE = 'injoignable';
    public const CLE_ABSENTE = 'cle_absente';

    public function __construct(public readonly string $raison, string $detail = '')
    {
        parent::__construct('' === $detail ? $raison : $raison.' : '.$detail);
    }
}
