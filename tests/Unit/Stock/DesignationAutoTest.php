<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Stock;

use PHPUnit\Framework\TestCase;
use PortailAsso\Modules\Stock\Domain\ReglesObjet;

/** Désignation construite à l'ajout rapide (phase 29, ADR 0027). */
final class DesignationAutoTest extends TestCase
{
    public function testConstruitLaDesignationAvecCeQuiEstConnu(): void
    {
        $d = static fn (?string $categorie, ?string $marque = null, ?string $modele = null, ?string $couleur = null, string $famille = 'Vélo'): string => ReglesObjet::designationAuto($famille, $categorie, $marque, $modele, $couleur, $famille.' à décrire');

        self::assertSame('Vélo ville Peugeot bleu', $d('Ville', 'Peugeot', null, 'bleu'));
        self::assertSame('Vélo VTT Rockrider noir', $d('VTT', 'Rockrider', null, 'noir'), 'sigle gardé en capitales');
        self::assertSame('Vélo Gitane Organ\'e', $d('Vélo à assistance électrique (VAE)', 'Gitane', 'Organ\'e'), 'catégorie qui répète la famille omise');
        self::assertSame('Accessoire casque Abus', $d('Casque', '  Abus ', null, null, 'Accessoire'), 'espaces nettoyés');
        self::assertSame('Vélo enfant', $d('Enfant'));
        self::assertSame('Vélo à décrire', $d(null), 'rien de connu : à décrire, jamais le code');
        self::assertSame('Vélo à décrire', $d(null, '', ' ', ''));
        self::assertSame(200, mb_strlen($d('Ville', str_repeat('m', 300))), 'tronquée à la longueur de la colonne');
    }
}
