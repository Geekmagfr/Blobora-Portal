<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Vestiaire_enfants;

use Blobora\Modules\Vestiaire_enfants\Domain\Age;
use Blobora\Modules\Vestiaire_enfants\Domain\CodePublic;
use Blobora\Modules\Vestiaire_enfants\Domain\Listes;
use Blobora\Modules\Vestiaire_enfants\Domain\Palette;
use Blobora\Modules\Vestiaire_enfants\Domain\ReglesPret;
use Blobora\Modules\Vestiaire_enfants\Domain\TypeRegroupement;
use PHPUnit\Framework\TestCase;

/** ACCEPTANCE_TESTS phase 55 — règles métier du module Vêtement (modules/vestiaire_enfants/SPECIFICATION.md §4). */
final class DomaineVestiaireTest extends TestCase
{
    public function testLaPaletteResteLisibleSurDuBlanc(): void
    {
        foreach (Palette::COULEURS as $couleur) {
            self::assertGreaterThanOrEqual(4.5, Palette::contrasteAvecBlanc($couleur), $couleur.' : texte blanc lisible (RGAA)');
        }
        self::assertTrue(Palette::valide('#2F6F5E'));
        self::assertFalse(Palette::valide('#ffffff'));
        self::assertSame(Palette::COULEURS[1], Palette::suggerer([Palette::COULEURS[0]]), 'la première couleur libre');
    }

    public function testCodesPublics(): void
    {
        $code = CodePublic::generer();
        self::assertTrue(CodePublic::valide($code));
        self::assertSame(10, \strlen($code));
        self::assertFalse(CodePublic::valide('abc'));
        self::assertFalse(CodePublic::valide('abcde/../x'));
        self::assertNotSame($code, CodePublic::generer());
    }

    public function testAge(): void
    {
        $jour = new \DateTimeImmutable('2026-12-04');
        self::assertSame(['vestiaire_enfants.age.ans', 3], Age::depuis(new \DateTimeImmutable('2023-06-01'), $jour));
        self::assertSame(['vestiaire_enfants.age.mois', 5], Age::depuis(new \DateTimeImmutable('2026-07-01'), $jour));
        self::assertSame('vestiaire_enfants.age.jours', Age::depuis(new \DateTimeImmutable('2026-11-30'), $jour)[0] ?? null);
        self::assertNull(Age::depuis(null, $jour));
        self::assertNull(Age::depuis(new \DateTimeImmutable('2027-01-01'), $jour), 'jamais d\'âge négatif');
    }

    public function testAjoutParLotDesListes(): void
    {
        $r = Listes::separer(' Bodies,  T-shirts ,, bodies , Pantalons');
        self::assertSame(['Bodies', 'T-shirts', 'Pantalons'], $r['valeurs']);
        self::assertSame(['bodies'], $r['doublons']);
        self::assertNull($r['trop_longue']);
        self::assertSame(str_repeat('a', 81), Listes::separer('ok, '.str_repeat('a', 81))['trop_longue']);
        self::assertSame('vetements', Listes::portee('taille', 'vetements'));
        self::assertSame('', Listes::portee('marque', null));
    }

    public function testRetourEnDeuxTemps(): void
    {
        self::assertTrue(ReglesPret::enRetard('actif', '2026-12-01', null, '2026-12-04'));
        self::assertFalse(ReglesPret::enRetard('actif', '2026-12-01', '2026-12-03 10:00:00', '2026-12-04'), 'un retour signalé n\'est plus en retard');
        self::assertFalse(ReglesPret::enRetard('rendu', '2026-12-01', null, '2026-12-04'));
        self::assertFalse(ReglesPret::enRetard('actif', null, null, '2026-12-04'));

        self::assertTrue(ReglesPret::peutValider(4, 4, false), 'le propriétaire valide');
        self::assertFalse(ReglesPret::peutValider(5, 4, false), 'l\'emprunteur ne valide pas');
        self::assertTrue(ReglesPret::peutValider(null, 4, true), 'un superviseur valide toujours');
        self::assertTrue(ReglesPret::peutSignaler(5, 5, null, false));
        self::assertFalse(ReglesPret::peutSignaler(5, 5, '2026-12-03 10:00:00', false), 'une seule fois');
        self::assertFalse(ReglesPret::peutSignaler(4, 5, null, true));
    }

    public function testRegroupements(): void
    {
        self::assertTrue(TypeRegroupement::Lot->exclusif());
        self::assertFalse(TypeRegroupement::Ensemble->exclusif());
        self::assertSame(TypeRegroupement::Lot, TypeRegroupement::depuisChemin('lots'));
        self::assertSame(['/ve/e', '/ve/l'], [TypeRegroupement::Ensemble->court(), TypeRegroupement::Lot->court()]);
        self::assertSame('lot_ajout', TypeRegroupement::Lot->operationAjout());
        self::assertSame('ensemble_retrait', TypeRegroupement::Ensemble->operationRetrait());
    }
}
