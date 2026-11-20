<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Widget;

use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Kernel\Module\WidgetInterface;
use PortailAsso\Modules\Stock\Infrastructure\ArticleDepot;
use PortailAsso\Modules\Stock\Permissions;

/** Articles sous leur seuil d'alerte : « à recommander » (SPECIFICATION.md §5, §19). */
final class WidgetArticles implements WidgetInterface
{
    private const NOMBRE = 8;

    public function __construct(private readonly ArticleDepot $articles)
    {
    }

    public function id(): string
    {
        return 'stock.articles';
    }

    public function titre(): string
    {
        return 'stock.widgets.articles.titre';
    }

    public function gabarit(): string
    {
        return '@stock/widgets/articles.html.twig';
    }

    public function permission(): string
    {
        return Permissions::ARTICLE_CONSULTER;
    }

    public function ordre(): int
    {
        return 18;
    }

    public function donnees(Utilisateur $utilisateur): array
    {
        return ['lignes' => $this->articles->aRecommander(self::NOMBRE), 'nombre' => $this->articles->nombreARecommander()];
    }
}
