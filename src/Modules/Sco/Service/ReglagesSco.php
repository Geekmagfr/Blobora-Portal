<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Service;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\ParametreDepot;
use Blobora\Modules\Sco\Domain\Horaire;
use Blobora\Modules\Sco\Domain\RappelVeille;

/** Réglages du module (SPECIFICATION §4.5) : heure du rappel de la veille. */
final class ReglagesSco
{
    public const HEURE_RAPPEL = 'sco.rappel_heure';

    public function __construct(private readonly ParametreDepot $parametres)
    {
    }

    public function heureRappel(): string
    {
        try {
            return Horaire::lire((string) $this->parametres->lire(self::HEURE_RAPPEL, RappelVeille::HEURE_DEFAUT)) ?? RappelVeille::HEURE_DEFAUT;
        } catch (\InvalidArgumentException) {
            return RappelVeille::HEURE_DEFAUT;
        }
    }

    /**
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     */
    public function enregistrer(array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $heure = $s->heure('heure_rappel', true);
        if ([] !== $s->erreurs) {
            return $s->erreurs;
        }
        $this->parametres->ecrire(self::HEURE_RAPPEL, $heure, $auteur);

        return [];
    }
}
