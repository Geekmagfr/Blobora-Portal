<?php

declare(strict_types=1);

namespace Blobora\Core\Service;

use Blobora\Core\Domain\Listes\ValeurListe;
use Blobora\Core\Infrastructure\Persistence\ListeDepot;
use Blobora\Core\Kernel\Module\ModuleRegistry;

/**
 * Qualités des tiers apportées par les modules (ADR 0055, SPECIFICATION.md §8).
 *
 * Le noyau ne garde que des qualités neutres ; un module déclare les siennes dans
 * `qualites_tiers` de son module.json. Une valeur « fournie par un module » n'est
 * proposée à la saisie que si un module actif la déclare ; elle reste sur les fiches
 * qui la portent et compte toujours pour la durée de conservation. Une qualité
 * déclarée par deux modules (donateur : Stock et Dons) n'existe qu'une fois.
 */
final class QualitesTiers
{
    public const LISTE = 'core.qualite_tiers';

    public function __construct(
        private readonly ModuleRegistry $modules,
        private readonly ListeDepot $listes,
    ) {
    }

    /**
     * Qualités déclarées par ces modules (par défaut : les modules actifs).
     *
     * @param list<string>|null $ids
     *
     * @return array<string, string> code => libellé proposé (le premier module déclarant l'emporte)
     */
    public function declarees(?array $ids = null): array
    {
        $qualites = [];
        foreach ($ids ?? $this->modules->idsActifs() as $id) {
            foreach ($this->modules->manifesteDe($id)->qualitesTiers ?? [] as $code => $libelle) {
                $qualites[$code] ??= $libelle;
            }
        }

        return $qualites;
    }

    /**
     * Crée les qualités déclarées qui n'existent pas encore. Sans effet sur une valeur
     * existante : un libellé renommé, une valeur désactivée ou fusionnée le restent.
     *
     * @param list<string>|null $ids modules dont les déclarations comptent (par défaut : les actifs)
     */
    public function synchroniser(?array $ids = null): void
    {
        $liste = $this->listes->liste(self::LISTE);
        $manquantes = $this->declarees($ids);
        if (null === $liste || [] === $manquantes) {
            return;
        }
        foreach ($this->listes->valeurs($liste->id) as $valeur) {
            unset($manquantes[$valeur->code]);
        }
        foreach ($manquantes as $code => $libelle) {
            $this->listes->ajouterFournieParModule($liste->id, $code, $libelle);
        }
    }

    /**
     * Vrai si la valeur peut être choisie : active, et neutre (noyau ou créée par
     * l'administrateur) ou déclarée par un module actif.
     *
     * @param array<string, string> $declarees résultat de {@see declarees()}
     */
    public static function proposable(ValeurListe $valeur, array $declarees): bool
    {
        return $valeur->actif && (!$valeur->fournieParModule || isset($declarees[$valeur->code]));
    }
}
