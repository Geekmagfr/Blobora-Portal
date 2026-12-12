<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\CoffreJouets;

use Blobora\Modules\Coffre_jouets\Domain\Statistiques;
use PHPUnit\Framework\TestCase;

/** JOU-04 — règles de calcul du tableau de bord (SPECIFICATION §4.6.2), sur un jeu d'essai connu. */
final class StatistiquesTest extends TestCase
{
    private const LEO = 1;

    private const LEA = 2;

    private const MAMAN = 10;

    private const TONTON = 11;

    /** @return list<array<string, mixed>> */
    private static function jeu(): array
    {
        $l = static fn (int $id, int $coffre, ?int $prix, ?int $indicatif, array $proches = [], bool $direct = false, ?string $occasion = null, ?string $date = null, ?string $mode = 'neuf', bool $possession = true): array => compact('id', 'coffre', 'prix', 'indicatif', 'mode', 'occasion', 'date', 'possession', 'direct', 'proches');

        return [
            $l(1, self::LEO, 24500, 30000, [['id' => self::MAMAN, 'part' => 24500]], false, 'noel', '2025-12-24'),
            $l(2, self::LEO, 34000, 34000, [['id' => self::TONTON, 'part' => 34000]], false, 'anniversaire', '2025-06-10'),
            $l(3, self::LEA, 6000, 9000, [['id' => self::MAMAN, 'part' => null], ['id' => self::TONTON, 'part' => null]], false, 'noel', '2024-12-25', 'occasion'),
            $l(4, self::LEA, 1000, null, [], true, 'sans_occasion', null, null),
            $l(5, self::LEA, null, 5000, [], false, 'paques', '2025-04-20'),
            $l(6, self::LEO, 9900, 9900, [['id' => self::MAMAN, 'part' => 9900]], false, 'noel', '2023-12-24', 'neuf', false),
        ];
    }

    public function testFiltresACocher(): void
    {
        $jeu = self::jeu();
        self::assertCount(5, Statistiques::filtrer($jeu, []), 'en possession seulement par défaut');
        self::assertCount(6, Statistiques::filtrer($jeu, ['tous' => true]));
        self::assertSame([1, 2], array_column(Statistiques::filtrer($jeu, ['coffres' => [self::LEO]]), 'id'));
        self::assertSame([4], array_column(Statistiques::filtrer($jeu, ['annees' => ['inconnue']]), 'id'));
        self::assertSame([1, 3], array_column(Statistiques::filtrer($jeu, ['occasions' => ['noel']]), 'id'));
        self::assertSame([4], array_column(Statistiques::filtrer($jeu, ['occasions' => ['hors']]), 'id'));
        self::assertSame([5], array_column(Statistiques::filtrer($jeu, ['occasions' => ['autres']]), 'id'));
        self::assertSame([4], array_column(Statistiques::filtrer($jeu, ['modes' => ['inconnu']]), 'id'));
        self::assertSame([1, 3], array_column(Statistiques::filtrer($jeu, ['annees' => ['2025', '2024'], 'occasions' => ['noel']]), 'id'));
    }

    public function testIndicateursExactsAuCentime(): void
    {
        $i = Statistiques::indicateurs(Statistiques::filtrer(self::jeu(), []));
        self::assertSame(5, $i['nombre']);
        self::assertSame(24500 + 34000 + 6000 + 1000, $i['depense']);
        self::assertSame(1, $i['sans_prix']);
        self::assertSame(30000 + 34000 + 9000 + 5000, $i['indicatif']);
        self::assertSame(1, $i['sans_indicatif']);
        // Écart sur les jouets qui ont les deux prix (1, 2, 3) : 73 000 − 64 500 = 8 500 ; remise 8 500 / 73 000 = 11,6 % → 12 %.
        self::assertSame(3, $i['comparables']);
        self::assertSame(8500, $i['ecart']);
        self::assertSame(12, $i['remise']);
        self::assertNull(Statistiques::indicateurs([])['ecart']);
    }

    public function testContributionsEtPodium(): void
    {
        $c = Statistiques::contributions(Statistiques::filtrer(self::jeu(), []));
        self::assertSame(24500 + 3000, $c[self::MAMAN]['montant'], 'part égale de 60 € à deux');
        self::assertSame(34000 + 3000, $c[self::TONTON]['montant']);
        self::assertSame(2, $c[self::MAMAN]['nombre'], 'un jouet à deux compte pour 1 chez chacun');
        self::assertSame(1000, $c[Statistiques::DIRECT]['montant']);
        self::assertSame(1, $c[Statistiques::INCONNUE]['nombre']);
        self::assertSame(24500, $c[self::MAMAN]['coffres'][self::LEO]['montant']);

        // Pour Léo : Tonton 340 € — soit +95 € (+39 %) par rapport à Maman (245 €).
        $leo = Statistiques::podium($c, 'montant', self::LEO);
        self::assertSame(self::TONTON, $leo[0]['cle']);
        self::assertSame(['cle' => self::MAMAN, 'valeur' => 24500, 'ecart' => 9500, 'pourcentage' => 39], $leo[1]);
        $tous = Statistiques::podium($c);
        self::assertSame([self::TONTON, self::MAMAN], array_column($tous, 'cle'), 'achat direct et origine inconnue exclus');

        $duel = Statistiques::duel($c, self::TONTON, self::MAMAN, [self::LEO, self::LEA]);
        self::assertSame(9500, $duel[0]['ecart']);
        self::assertSame(0, $duel[1]['ecart']);
        self::assertSame(['coffre' => null, 'a' => 37000, 'b' => 27500, 'ecart' => 9500, 'pourcentage' => 35], $duel[2]);
    }

    public function testGraphiques(): void
    {
        $jeu = Statistiques::filtrer(self::jeu(), []);
        self::assertSame(['depense' => 58500, 'indicatif' => 64000, 'nombre' => 2], Statistiques::parDimension($jeu, 'enfant')[self::LEO]);
        self::assertSame(['depense' => 1000, 'indicatif' => 0, 'nombre' => 1], Statistiques::parDimension($jeu, 'mode')['inconnu']);
        self::assertSame(['depense' => 30500, 'nombre' => 2], Statistiques::parOccasion($jeu)['noel']);
        $chrono = Statistiques::chronologie($jeu);
        self::assertArrayHasKey('2025', $chrono);
        self::assertSame(['2024', '2025'], array_map('strval', array_keys($chrono)));
        self::assertSame(['montant' => 58500, 'nombre' => 2], ($chrono['2025'] ?? [])[self::LEO] ?? null);
        self::assertArrayHasKey('2025-12', Statistiques::chronologie($jeu, 'mois'));
    }
}
