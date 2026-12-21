<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Service;

/** Courriel de rappel non programmé (envoi désactivé, adresse invalide) : la réservation du jour est annulée. */
final class RappelNonProgramme extends \RuntimeException
{
}
