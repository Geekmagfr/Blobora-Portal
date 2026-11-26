<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Accueil;

use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Kernel\Module\RechercheInterface;
use PortailAsso\Core\Kernel\Module\ResultatRecherche;
use PortailAsso\Modules\Stock\Infrastructure\ArticleDepot;
use PortailAsso\Modules\Stock\Infrastructure\ObjetDepot;
use PortailAsso\Modules\Stock\Permissions;

/**
 * Objets et pièces dans la recherche globale (ADR 0026). Les objets sortis sont
 * inclus (archives) ; un code complet saisi (« velo-000015 ») est signalé exact
 * pour ouvrir directement la fiche, comme un scan de QR code.
 */
final class RechercheStock implements RechercheInterface
{
    public const OBJETS = 'stock.objets';

    public const ARTICLES = 'stock.articles';

    private function __construct(
        private readonly string $id,
        private readonly ObjetDepot $objets,
        private readonly ArticleDepot $articles,
    ) {
    }

    /** @return list<self> */
    public static function toutes(ObjetDepot $objets, ArticleDepot $articles): array
    {
        return [new self(self::OBJETS, $objets, $articles), new self(self::ARTICLES, $objets, $articles)];
    }

    public function id(): string
    {
        return $this->id;
    }

    public function titre(): string
    {
        return self::OBJETS === $this->id ? 'stock.recherche.objets' : 'stock.recherche.articles';
    }

    public function permission(): string
    {
        return self::OBJETS === $this->id ? Permissions::OBJET_CONSULTER : Permissions::ARTICLE_CONSULTER;
    }

    public function rechercher(string $texte, Utilisateur $utilisateur, int $limite): array
    {
        $code = mb_strtoupper($texte);
        if (self::OBJETS === $this->id) {
            [$lignes] = $this->objets->rechercher(['q' => $texte, 'vue' => 'tous'], 1);

            return array_map(static fn (array $l): ResultatRecherche => new ResultatRecherche(
                $l['code'].' '.$l['designation'],
                implode(' · ', array_filter([(string) $l['famille'], (string) $l['lieu']])),
                '/objets/'.rawurlencode((string) $l['code']),
                $code === $l['code'],
            ), \array_slice($lignes, 0, $limite));
        }
        [$lignes] = $this->articles->rechercher(['q' => $texte], 1);

        return array_map(static fn (array $l): ResultatRecherche => new ResultatRecherche(
            $l['article']->designation,
            $l['categorie'],
            '/articles/'.rawurlencode($l['article']->code),
            $code === $l['article']->code,
        ), \array_slice($lignes, 0, $limite));
    }
}
