<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Accueil;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Kernel\Module\RechercheInterface;
use Blobora\Core\Kernel\Module\ResultatRecherche;
use Blobora\Modules\Maison_patrimoine\Infrastructure\EquipementDepot;
use Blobora\Modules\Maison_patrimoine\Permissions;

/** Recherche globale : nom, marque, modèle et numéro de série des équipements ; jamais un coût. */
final class RechercheEquipements implements RechercheInterface
{
    public function __construct(private readonly EquipementDepot $equipements)
    {
    }

    public function id(): string
    {
        return 'maison_patrimoine.equipements';
    }

    public function titre(): string
    {
        return 'maison_patrimoine.navigation.equipements';
    }

    public function permission(): string
    {
        return Permissions::CONSULTER;
    }

    public function rechercher(string $texte, Utilisateur $utilisateur, int $limite): array
    {
        return array_map(static fn (array $e): ResultatRecherche => new ResultatRecherche((string) $e['nom'],
            implode(' · ', array_filter([$e['marque'], $e['modele'], $e['piece']])), '/maison-patrimoine/equipements/'.$e['code']), $this->equipements->rechercher($texte, null, $limite));
    }
}
