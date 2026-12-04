<?php

declare(strict_types=1);

namespace Blobora\Modules\Vetement\Accueil;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Kernel\Module\RechercheInterface;
use Blobora\Core\Kernel\Module\ResultatRecherche;
use Blobora\Modules\Vetement\Infrastructure\VetementDepot;
use Blobora\Modules\Vetement\Permissions;
use Blobora\Modules\Vetement\Service\GestionPrets;

/** Recherche globale : vêtements (nom, description, catégorie, marque, couleur, prénom). */
final class RechercheGardeRobe implements RechercheInterface
{
    public function __construct(private readonly VetementDepot $vetements)
    {
    }

    public function id(): string
    {
        return 'vetement.vetements';
    }

    public function titre(): string
    {
        return 'vetement.navigation.vetements';
    }

    public function permission(): string
    {
        return Permissions::CONSULTER;
    }

    public function rechercher(string $texte, Utilisateur $utilisateur, int $limite): array
    {
        $exact = 1 === preg_match('/^[A-Za-z0-9]{10}$/', $texte) ? $this->vetements->parCode($texte) : null;
        if (null !== $exact) {
            return [new ResultatRecherche(VetementDepot::titre($exact), (string) $exact['enfant_prenom'], '/garde-robe/vetements/'.$exact['code'], true)];
        }
        $resultats = [];
        foreach ($this->vetements->rechercher(['q' => $texte, 'statut' => 'tous'], 1, GestionPrets::aujourdhui(), $limite)['elements'] as $v) {
            $detail = implode(' · ', array_filter([(string) $v['enfant_prenom'], $v['taille'], $v['couleur']], static fn (mixed $x): bool => null !== $x && '' !== $x));
            $resultats[] = new ResultatRecherche(VetementDepot::titre($v), $detail, '/garde-robe/vetements/'.$v['code']);
        }

        return $resultats;
    }
}
