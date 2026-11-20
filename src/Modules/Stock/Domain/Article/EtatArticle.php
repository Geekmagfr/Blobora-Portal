<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain\Article;

enum EtatArticle: string
{
    case Neuf = 'neuf';
    case Recuperation = 'recuperation';
}
