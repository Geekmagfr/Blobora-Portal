<?php

declare(strict_types=1);

namespace Blobora\Modules\Wiki\Accueil;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Kernel\Module\WidgetInterface;
use Blobora\Modules\Wiki\Permissions;
use Blobora\Modules\Wiki\Service\ReglagesWiki;

/** Tuile du wiki sur l'accueil (ADR 0026) : lien vers BookStack dans le portail. */
final class TuileWiki implements WidgetInterface
{
    public function __construct(private readonly ReglagesWiki $reglages)
    {
    }

    public function id(): string
    {
        return 'wiki.resume';
    }

    public function titre(): string
    {
        return 'wiki.navigation.wiki';
    }

    public function gabarit(): string
    {
        return '@wiki/tuile.html.twig';
    }

    public function permission(): string
    {
        return Permissions::ACCEDER;
    }

    public function ordre(): int
    {
        return 15;
    }

    public function donnees(Utilisateur $utilisateur): array
    {
        return ['configure' => $this->reglages->configure()];
    }
}
