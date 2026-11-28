<?php

declare(strict_types=1);

namespace Blobora\Core\Taches;

/**
 * Tâche qui contacte un serveur extérieur (catalogue des versions…) : jamais lancée par le
 * secours « à la connexion » (la personne qui se connecte attendrait), seulement par le cron,
 * l'adresse secrète des tâches ou une demande explicite dans Maintenance (modules.md §8).
 */
interface TacheReseauInterface extends TacheInterface
{
}
