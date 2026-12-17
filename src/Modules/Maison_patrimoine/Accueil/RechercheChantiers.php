<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Accueil;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Kernel\Module\RechercheInterface;
use Blobora\Core\Kernel\Module\ResultatRecherche;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Modules\Maison_patrimoine\Infrastructure\ChantierDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\FiltresChantiers;
use Blobora\Modules\Maison_patrimoine\Permissions;

/** Recherche globale : titre et description des chantiers ; jamais un montant ni une référence de facture. */
final class RechercheChantiers implements RechercheInterface
{
    public function __construct(
        private readonly ChantierDepot $chantiers,
        private readonly Traducteur $traducteur,
    ) {
    }

    public function id(): string
    {
        return 'maison_patrimoine.chantiers';
    }

    public function titre(): string
    {
        return 'maison_patrimoine.navigation.chantiers';
    }

    public function permission(): string
    {
        return Permissions::CONSULTER;
    }

    public function rechercher(string $texte, Utilisateur $utilisateur, int $limite): array
    {
        return array_map(fn (array $c): ResultatRecherche => new ResultatRecherche((string) $c['titre'],
            implode(' · ', array_filter([$c['type'], $this->traducteur->t('maison_patrimoine.etats.'.$c['etat'])])), '/maison-patrimoine/chantiers/'.$c['code']),
            $this->chantiers->rechercher(FiltresChantiers::conditions(['q' => $texte]), 1, max(1, $limite))['elements']);
    }
}
