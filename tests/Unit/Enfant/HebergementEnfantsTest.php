<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Enfant;

use Blobora\Core\Domain\Enfant\AucunHebergementEnfants;
use Blobora\Core\Domain\Enfant\HebergementJour;
use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Domain\Securite\Utilisateur;
use PHPUnit\Framework\TestCase;

/** CORE-68 : contrat d'hébergement de l'enfant (ADR 0061). */
final class HebergementEnfantsTest extends TestCase
{
    public function testImplementationNeutre(): void
    {
        $neutre = new AucunHebergementEnfants();
        $compte = new Utilisateur(1, 'eric', 'Eric', null, Role::Admin, true, false, null, null, 1);

        self::assertFalse($neutre->disponible());
        self::assertSame([], $neutre->hebergements($compte, 1, new \DateTimeImmutable('2026-12-21'), new \DateTimeImmutable('2026-12-27')));
    }

    public function testJourConnu(): void
    {
        $jour = new HebergementJour(new \DateTimeImmutable('2026-12-21 18:30'), '  chez Papa ', 12);

        self::assertSame('chez Papa', $jour->libelle);
        self::assertSame('2026-12-21', $jour->cle());
        self::assertSame(12, $jour->tiersId);
        self::assertNull($jour->compteId);
    }

    public function testLibelleVideRefuse(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new HebergementJour(new \DateTimeImmutable('2026-12-21'), '   ');
    }

    public function testLibelleTropLongRefuse(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new HebergementJour(new \DateTimeImmutable('2026-12-21'), str_repeat('é', HebergementJour::LONGUEUR_MAX + 1));
    }
}
