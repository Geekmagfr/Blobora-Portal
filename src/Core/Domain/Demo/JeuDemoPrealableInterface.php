<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Demo;

/**
 * Jeu de démonstration chargé avant les autres : celui du module qui fournit un
 * contrat du noyau dont les démonstrations des autres modules ont besoin (le
 * référentiel des enfants, ADR 0056). Les autres jeux gardent leur ordre.
 */
interface JeuDemoPrealableInterface extends JeuDemoInterface
{
}
