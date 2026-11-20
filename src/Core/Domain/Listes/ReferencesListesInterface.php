<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Listes;

/**
 * Déclarée par un module pour chaque colonne de ses tables qui référence une
 * valeur de liste : le noyau ne lit jamais ces tables lui-même, il demande au
 * module (suppression impossible si la valeur est utilisée ; fusion).
 * Les deux méthodes sont appelées dans la transaction du noyau.
 */
interface ReferencesListesInterface
{
    /** Nombre de lignes du module qui utilisent cette valeur. */
    public function utilisations(int $valeurId): int;

    /** Remplace la valeur par une autre dans les données du module ; renvoie le nombre de lignes changées. */
    public function remplacer(int $ancienne, int $nouvelle): int;
}
