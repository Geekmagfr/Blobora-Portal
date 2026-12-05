<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Wiki;

use Blobora\Modules\Wiki\BookStack\CadreBookStack;
use Blobora\Modules\Wiki\BookStack\ResultatEssai;
use PHPUnit\Framework\TestCase;

/** WIK-02 — module Wiki : lecture de la réponse de l'API de BookStack, cadre (modules/wiki/SPECIFICATION.md §3). */
final class BookStackTest extends TestCase
{
    public function testResultatDeLEssai(): void
    {
        self::assertSame(ResultatEssai::Reussi, ResultatEssai::depuisStatut(200, '{"data":[],"total":0}'));
        self::assertSame(ResultatEssai::PasBookStack, ResultatEssai::depuisStatut(200, '<html>Apache</html>'), 'autre chose que BookStack');
        self::assertSame(ResultatEssai::PasBookStack, ResultatEssai::depuisStatut(404, ''));
        self::assertSame(ResultatEssai::JetonRefuse, ResultatEssai::depuisStatut(401, '{"error":{}}'));
        self::assertSame(ResultatEssai::DroitsInsuffisants, ResultatEssai::depuisStatut(403, '{"error":{}}'));
        self::assertSame(ResultatEssai::Injoignable, ResultatEssai::depuisStatut(0, ''));
        self::assertSame(ResultatEssai::Erreur, ResultatEssai::depuisStatut(500, ''));
        self::assertSame('wiki.essai.jeton_refuse', ResultatEssai::JetonRefuse->message());
    }

    public function testOrigineEtLigneDeConfiguration(): void
    {
        self::assertSame('https://wiki.lestransitionneurs.fr', CadreBookStack::origine('https://Wiki.lestransitionneurs.fr/bookstack/'));
        self::assertSame('http://127.0.0.1:6875', CadreBookStack::origine('http://127.0.0.1:6875'));
        self::assertNull(CadreBookStack::origine('javascript:alert(1)'));
        self::assertNull(CadreBookStack::origine(''));
        self::assertSame('ALLOWED_IFRAME_HOSTS="https://leognanentransition.lestransitionneurs.fr"', CadreBookStack::ligneEnv('https://leognanentransition.lestransitionneurs.fr/'));
    }
}
