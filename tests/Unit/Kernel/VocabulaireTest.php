<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Kernel;

use Blobora\Core\Kernel\Vocabulaire;
use PHPUnit\Framework\TestCase;

/** Phase 45 — vocabulaire adaptable du noyau (SPECIFICATION.md §17 bis, ADR 0039). */
final class VocabulaireTest extends TestCase
{
    private const BENEVOLE = ['singulier' => 'bénévole', 'pluriel' => 'bénévoles', 'un' => 'un bénévole'];

    public function testMotsNeutresParDefaut(): void
    {
        $v = Vocabulaire::parDefaut();
        self::assertSame('Le rôle Contributeur ; les contributeurs ; un contributeur ; une personne.', $v->appliquer('Le rôle [[Contributeur]] ; les [[contributeur:pluriel]] ; [[contributeur:un]] ; [[personne:un]].'));
        self::assertSame(Vocabulaire::SOURCE_NOYAU, $v->source('contributeur'));
        self::assertSame('[[inconnu]] et [[contributeur:autre]]', $v->appliquer('[[inconnu]] et [[contributeur:autre]]'), 'jeton inconnu laissé tel quel');
    }

    public function testModulesPuisChoixDeLAdministrateur(): void
    {
        $parent = ['singulier' => 'parent', 'pluriel' => 'parents', 'un' => 'un parent'];
        $autre = ['singulier' => 'équipier', 'pluriel' => 'équipiers', 'un' => 'un équipier'];
        $modules = Vocabulaire::resoudre(['adherents' => ['contributeur' => self::BENEVOLE], 'atelier' => ['contributeur' => $autre]], []);
        self::assertSame('Bénévoles et plus', $modules->appliquer('[[Contributeur:pluriel]] et plus'));
        self::assertSame('module:adherents', $modules->source('contributeur'), 'premier module actif qui propose le terme');
        self::assertSame(['adherents', 'atelier'], array_keys($modules->propositions('contributeur')));
        self::assertSame('personne', $modules->forme('personne'), 'terme non proposé : mot neutre');

        $choix = Vocabulaire::resoudre(['adherents' => ['contributeur' => self::BENEVOLE]], ['contributeur' => $parent]);
        self::assertSame('Parent', $choix->appliquer('[[Contributeur]]'));
        self::assertSame(Vocabulaire::SOURCE_PARAMETRE, $choix->source('contributeur'));
    }

    public function testValidationDesFormes(): void
    {
        [$formes, $erreurs] = Vocabulaire::validerFormes(['singulier' => '  aide-soignant ', 'pluriel' => 'aides  soignants', 'un' => 'l’aide']);
        self::assertSame([], $erreurs);
        self::assertSame(['singulier' => 'aide-soignant', 'pluriel' => 'aides soignants', 'un' => 'l’aide'], $formes);
        [, $erreurs] = Vocabulaire::validerFormes(['singulier' => '', 'pluriel' => '<b>x</b>', 'un' => str_repeat('a', 41)]);
        self::assertSame(['singulier' => 'core.vocabulaire.erreurs.vide', 'pluriel' => 'core.vocabulaire.erreurs.caracteres', 'un' => 'core.vocabulaire.erreurs.caracteres'], $erreurs);
        self::assertSame(['formes' => 'core.vocabulaire.erreurs.formes'], Vocabulaire::validerFormes(['singulier' => 'a', 'genre' => 'm'])[1]);
        self::assertNotSame([], Vocabulaire::validerFormes(null)[1]);
    }
}
