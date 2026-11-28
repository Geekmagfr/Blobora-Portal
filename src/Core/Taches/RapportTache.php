<?php

declare(strict_types=1);

namespace PortailAsso\Core\Taches;

/**
 * Compte rendu d'une tâche, rédigé pour un bénévole (« Aucune fiche à supprimer. »).
 * `aRegarder` signale qu'une personne doit agir (fichiers orphelins à supprimer…) :
 * la tâche a réussi, mais Maintenance l'affiche « À regarder ».
 */
final readonly class RapportTache
{
    public function __construct(public string $texte, public bool $aRegarder = false)
    {
    }

    /** « 0 → aucun », « 1 → un », « n → n … » : phrase au singulier ou au pluriel. */
    public static function nombre(int $n, string $aucun, string $un, string $plusieurs): string
    {
        return match (true) {
            $n <= 0 => $aucun,
            1 === $n => $un,
            default => sprintf($plusieurs, $n),
        };
    }
}
