<?php

declare(strict_types=1);

namespace PortailAsso\Core\Kernel\Module;

use PortailAsso\Core\Domain\Securite\Utilisateur;

/**
 * Bloc du tableau de bord déclaré par un module. Le noyau l'affiche si
 * l'utilisateur a sa permission ; une erreur dans un widget n'empêche jamais
 * l'affichage des autres.
 */
interface WidgetInterface
{
    /** Identifiant préfixé par le module : « stock.disponibilites ». */
    public function id(): string;

    /** Clé de traduction du titre. */
    public function titre(): string;

    /** Gabarit Twig du contenu (« @stock/widgets/… »), qui reçoit les données sous `donnees`. */
    public function gabarit(): string;

    /** Permission requise pour voir le widget, ou null pour tout compte connecté. */
    public function permission(): ?string;

    /** Position sur le tableau de bord (petit = en haut). */
    public function ordre(): int;

    /** @return array<string, mixed> */
    public function donnees(Utilisateur $utilisateur): array;
}
