<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Accueil;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Kernel\Module\RechercheInterface;
use Blobora\Core\Kernel\Module\ResultatRecherche;
use Blobora\Modules\Coffre_jouets\Domain\CodePublic;
use Blobora\Modules\Coffre_jouets\Infrastructure\FiltresJouets;
use Blobora\Modules\Coffre_jouets\Infrastructure\JouetDepot;
use Blobora\Modules\Coffre_jouets\Permissions;

/** Recherche globale : jouets (nom, marque, modèle, référence), jamais de montant. */
final class RechercheCoffre implements RechercheInterface
{
    public function __construct(private readonly JouetDepot $jouets)
    {
    }

    public function id(): string
    {
        return 'coffre_jouets.jouets';
    }

    public function titre(): string
    {
        return 'coffre_jouets.navigation.jouets';
    }

    public function permission(): string
    {
        return Permissions::CONSULTER;
    }

    public function rechercher(string $texte, Utilisateur $utilisateur, int $limite): array
    {
        $exact = CodePublic::valide($texte) ? $this->jouets->parCode($texte) : null;
        if (null !== $exact) {
            return [new ResultatRecherche((string) $exact['nom'], (string) $exact['coffre_nom'], '/coffre-jouets/jouets/'.$exact['code'], true)];
        }
        $resultats = [];
        foreach ($this->jouets->rechercher(FiltresJouets::conditions(['q' => $texte, 'vue' => 'tous']), 1, 'nom', true, max(1, $limite))['elements'] as $j) {
            $detail = implode(' · ', array_filter([(string) $j['coffre_nom'], $j['marque'], $j['modele']], static fn (mixed $x): bool => null !== $x && '' !== $x));
            $resultats[] = new ResultatRecherche((string) $j['nom'], $detail, '/coffre-jouets/jouets/'.$j['code']);
        }

        return $resultats;
    }
}
