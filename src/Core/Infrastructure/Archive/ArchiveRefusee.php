<?php

declare(strict_types=1);

namespace Blobora\Core\Infrastructure\Archive;

/** Archive .zip refusée par les garde-fous (docs/specifications/mises-a-jour.md §12.3). */
final class ArchiveRefusee extends \RuntimeException
{
}
