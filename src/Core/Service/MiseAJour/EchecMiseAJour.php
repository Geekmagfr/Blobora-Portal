<?php

declare(strict_types=1);

namespace Blobora\Core\Service\MiseAJour;

/**
 * Étape de mise à jour qui échoue : le message est écrit pour l'administrateur (compréhensible,
 * sans secret) ; il est gardé dans etat.json, dans l'historique et dans le journal.
 */
final class EchecMiseAJour extends \RuntimeException
{
}
