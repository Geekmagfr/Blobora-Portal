<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Domain;

/**
 * Portée d'un lien scolaire (SPECIFICATION §3.3, §6). Un lien sans enfant ni niveau
 * concerne tous les enfants ; sinon, un enfant est concerné s'il figure dans la liste
 * des enfants (quand elle existe) et si son niveau de l'année en cours figure dans
 * celle des niveaux (quand elle existe).
 */
final class PorteeLien
{
    /**
     * @param list<int> $enfants enfants visés (vide : tous)
     * @param list<int> $niveaux niveaux visés (vide : tous)
     */
    public static function concerne(array $enfants, array $niveaux, int $enfantId, ?int $niveauId): bool
    {
        return ([] === $enfants || \in_array($enfantId, $enfants, true))
            && ([] === $niveaux || (null !== $niveauId && \in_array($niveauId, $niveaux, true)));
    }

    /**
     * Le lien est-il montré à ce compte ?
     *
     * - gestionnaire : toujours ;
     * - [[contributeur]] : sauf s'il vise des enfants dont aucun ne lui est visible ;
     * - lecteur : seulement si un enfant visible concerné a l'interrupteur « Liens scolaires » ouvert.
     *
     * @param list<int> $enfants enfants visés par le lien (vide : tous)
     * @param list<int> $niveaux niveaux visés par le lien (vide : tous)
     * @param array<int, ?int> $visibles enfant visible => niveau de l'année en cours
     * @param array<int, bool> $ouverts enfant => interrupteur « Liens scolaires » ouvert
     */
    public static function visible(array $enfants, array $niveaux, array $visibles, array $ouverts, bool $gestionnaire, bool $redacteur): bool
    {
        if ($gestionnaire) {
            return true;
        }
        if ($redacteur) {
            return [] === $enfants || [] !== array_intersect($enfants, array_keys($visibles));
        }
        foreach ($visibles as $enfantId => $niveauId) {
            if (($ouverts[$enfantId] ?? false) && self::concerne($enfants, $niveaux, $enfantId, $niveauId)) {
                return true;
            }
        }

        return false;
    }
}
