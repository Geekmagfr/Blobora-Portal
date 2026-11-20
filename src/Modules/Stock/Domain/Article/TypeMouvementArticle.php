<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain\Article;

/**
 * Mouvement d'article (SPECIFICATION.md §12.2). La quantité enregistrée est
 * signée (effet sur le lieu concerné), sauf pour un transfert où elle est la
 * quantité déplacée du lieu vers la destination.
 */
enum TypeMouvementArticle: string
{
    case Entree = 'entree';
    case Consommation = 'consommation';
    case Sortie = 'sortie';
    case Ajustement = 'ajustement';
    case Transfert = 'transfert';

    /**
     * Mouvements saisis depuis la fiche article (la consommation passe par une intervention).
     *
     * @return list<self>
     */
    public static function manuels(): array
    {
        return [self::Entree, self::Sortie, self::Ajustement, self::Transfert];
    }
}
