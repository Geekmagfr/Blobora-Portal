<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Accueil;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Kernel\Module\RechercheInterface;
use Blobora\Core\Kernel\Module\ResultatRecherche;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\VetementDepot;
use Blobora\Modules\Vestiaire_enfants\Permissions;
use Blobora\Modules\Vestiaire_enfants\Service\GestionPrets;
use Blobora\Modules\Vestiaire_enfants\Service\PorteeEnfants;

/** Recherche globale : vêtements (nom, description, catégorie, marque, couleur, prénom). */
final class RechercheVestiaire implements RechercheInterface
{
    public function __construct(private readonly PorteeEnfants $portee, private readonly VetementDepot $vetements)
    {
    }

    public function id(): string
    {
        return 'vestiaire_enfants.vetements';
    }

    public function titre(): string
    {
        return 'vestiaire_enfants.navigation.vetements';
    }

    public function permission(): string
    {
        return Permissions::CONSULTER;
    }

    public function rechercher(string $texte, Utilisateur $utilisateur, int $limite): array
    {
        // Portée des enfants (VDE-03) : seulement les vêtements des enfants que ce compte voit.
        $this->portee->fixer($utilisateur);
        $exact = 1 === preg_match('/^[A-Za-z0-9]{10}$/', $texte) ? $this->vetements->parCode($texte) : null;
        if (null !== $exact) {
            return [new ResultatRecherche(VetementDepot::titre($exact), (string) $exact['enfant_prenom'], '/vestiaire-enfants/vetements/'.$exact['code'], true)];
        }
        $resultats = [];
        foreach ($this->vetements->rechercher(['q' => $texte, 'statut' => 'tous'], 1, GestionPrets::aujourdhui(), $limite)['elements'] as $v) {
            $detail = implode(' · ', array_filter([(string) $v['enfant_prenom'], $v['taille'], $v['couleur']], static fn (mixed $x): bool => null !== $x && '' !== $x));
            $resultats[] = new ResultatRecherche(VetementDepot::titre($v), $detail, '/vestiaire-enfants/vetements/'.$v['code']);
        }

        return $resultats;
    }
}
