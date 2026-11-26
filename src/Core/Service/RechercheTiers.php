<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service;

use PortailAsso\Core\Domain\Securite\PermissionsNoyau;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\TiersDepot;
use PortailAsso\Core\Kernel\Module\RechercheInterface;
use PortailAsso\Core\Kernel\Module\ResultatRecherche;

/** Tiers dans la recherche globale (ADR 0026) : nom, prénom, courriel, téléphone ; jamais les anonymisés. */
final class RechercheTiers implements RechercheInterface
{
    public function __construct(private readonly TiersDepot $tiers)
    {
    }

    public function id(): string
    {
        return 'core.tiers';
    }

    public function titre(): string
    {
        return 'core.recherche.sources.tiers';
    }

    public function permission(): string
    {
        return PermissionsNoyau::TIERS_CONSULTER;
    }

    public function rechercher(string $texte, Utilisateur $utilisateur, int $limite): array
    {
        [$lignes] = $this->tiers->rechercher(['q' => $texte], 1);
        $resultats = [];
        foreach (\array_slice($lignes, 0, $limite) as $ligne) {
            $nom = trim(((string) ($ligne['prenom'] ?? '')).' '.((string) $ligne['nom']));
            $resultats[] = new ResultatRecherche($nom, (string) ($ligne['qualites'] ?? ''), '/tiers/'.(int) $ligne['id']);
        }

        return $resultats;
    }
}
