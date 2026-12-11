<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Famille;

use Blobora\Core\Domain\Enfant\AucunReferentielEnfants;
use Blobora\Core\Domain\Enfant\Enfant;
use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Modules\Famille\Domain\Palette;
use Blobora\Modules\Famille\Domain\Visibilite;
use PHPUnit\Framework\TestCase;

/** FAM-01 : règles du référentiel des enfants (visibilité, âge, palette, implémentation neutre). */
final class DomaineFamilleTest extends TestCase
{
    public function testVisibilite(): void
    {
        self::assertTrue(Visibilite::peutVoir([3, 4], null, 3, false), 'rattaché');
        self::assertFalse(Visibilite::peutVoir([3, 4], null, 5, false), 'autre foyer');
        self::assertTrue(Visibilite::peutVoir([3], 7, 7, false), 'le compte de l\'enfant');
        self::assertTrue(Visibilite::peutVoir([], null, 9, true), 'qui gère voit tout');
        self::assertFalse(Visibilite::peutVoir([3], null, 3, true, true), 'un compte anonymisé ne voit rien');
        self::assertTrue(Visibilite::peutModifier([3], 3, false));
        self::assertFalse(Visibilite::peutModifier([3], 7, false), 'l\'enfant ne modifie pas sa fiche');
        self::assertSame('E-12', Visibilite::code(12));
    }

    public function testAgeReprisDuVestiaire(): void
    {
        $le = new \DateTimeImmutable('2026-12-12');
        $enfant = static fn (?string $naissance): Enfant => new Enfant(1, 'Léa', null === $naissance ? null : new \DateTimeImmutable($naissance), '#be185d', true, false, null, [3], null);
        self::assertSame(['core.dates.age.ans', 6], $enfant('2020-10-01')->age($le));
        self::assertSame(['core.dates.age.mois', 8], $enfant('2026-04-01')->age($le));
        self::assertSame(['core.dates.age.jours', 11], $enfant('2026-12-01')->age($le));
        self::assertNull($enfant(null)->age($le));
        self::assertNull($enfant('2027-01-01')->age($le), 'date future');
        self::assertTrue($enfant(null)->estRattache(3));
        self::assertFalse($enfant(null)->estRattache(4));
    }

    public function testPaletteContrastee(): void
    {
        foreach (Palette::COULEURS as $c) {
            self::assertGreaterThanOrEqual(4.5, Palette::contrasteAvecBlanc($c), $c);
        }
        self::assertSame(Palette::COULEURS[1], Palette::suggerer([Palette::COULEURS[0]]));
        self::assertFalse(Palette::valide('#ffffff'));
    }

    public function testImplementationNeutreSansEnfant(): void
    {
        $neutre = new AucunReferentielEnfants();
        $compte = new Utilisateur(1, 'eric', 'Eric', null, Role::Admin, true, false, null, null, 1);
        self::assertFalse($neutre->disponible());
        self::assertSame([], $neutre->visibles($compte, true));
        self::assertNull($neutre->enfant($compte, 1));
        self::assertFalse($neutre->peutVoir($compte, 1));
        self::assertFalse($neutre->estRattache(1, 1));
        self::assertNull($neutre->enfantDuCompte(1));
        self::assertNull($neutre->adresseGestion());
    }
}
