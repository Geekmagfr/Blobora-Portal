<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Aide;

use PortailAsso\Core\Domain\Securite\Utilisateur;

/**
 * Aide en ligne vue du noyau (modules/aide/SPECIFICATION.md §4.2, ADR 0035).
 * Le noyau et les gabarits des modules l'interrogent sans savoir si le module
 * Aide est actif : sans lui, AucuneAide répond « rien » et aucun bouton n'apparaît.
 */
interface FournisseurAideInterface
{
    /**
     * Aide de l'écran courant : l'article déclaré pour la route, à défaut
     * l'aide du composant, à défaut le centre d'aide. Null : pas d'aide à montrer.
     *
     * @return array{url: string, panneau: string, titre: ?string}|null
     */
    public function contexte(?Utilisateur $utilisateur, ?string $route, ?string $composant): ?array;

    /** Adresse du centre d'aide pour le menu, ou null si cet utilisateur n'y a pas accès. */
    public function centre(?Utilisateur $utilisateur): ?string;

    /** Adresse de l'article de clé donnée, ou null s'il n'est pas visible pour cet utilisateur. */
    public function url(?Utilisateur $utilisateur, string $cle): ?string;
}
