<?php

declare(strict_types=1);

namespace PortailAsso\Core\Kernel\Module;

use PortailAsso\Core\Domain\Securite\Utilisateur;

/**
 * Source de la recherche globale de l'en-tête (ADR 0026) : chaque module
 * cherche dans ses propres fiches, le noyau dans les siennes (tiers), et la
 * page de résultats les présente par source.
 */
interface RechercheInterface
{
    /** Identifiant préfixé par le composant : « stock.objets ». */
    public function id(): string;

    /** Clé de traduction du titre du groupe de résultats. */
    public function titre(): string;

    /** Permission requise pour interroger cette source, ou null. */
    public function permission(): ?string;

    /**
     * @param string $texte saisie nettoyée, au moins deux caractères
     *
     * @return list<ResultatRecherche>
     */
    public function rechercher(string $texte, Utilisateur $utilisateur, int $limite): array;
}
