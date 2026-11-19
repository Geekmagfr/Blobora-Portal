<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Kernel;

use PHPUnit\Framework\TestCase;
use PortailAsso\Core\Kernel\Container;
use PortailAsso\Core\Kernel\Traducteur;

final class ContainerTraducteurTest extends TestCase
{
    public function testAutowiringEtInstanceUnique(): void
    {
        $c = new Container();
        $c->instance(\DateTimeZone::class, new \DateTimeZone('UTC'));
        $c->definir('horloge', static fn (Container $c): \DateTimeImmutable => new \DateTimeImmutable('2026-01-01', $c->get(\DateTimeZone::class)));

        $objet = $c->get(\ArrayObject::class);
        self::assertSame($objet, $c->get(\ArrayObject::class));
        self::assertSame('2026-01-01', $c->get('horloge')->format('Y-m-d'));
        self::assertTrue($c->a(\ArrayObject::class));
        self::assertFalse($c->a('inexistant'));
    }

    public function testServiceInconnu(): void
    {
        $this->expectException(\RuntimeException::class);
        (new Container())->get('inexistant');
    }

    public function testTraductionsDuNoyau(): void
    {
        $t = new Traducteur(\dirname(__DIR__, 3).'/translations');

        self::assertSame('Page introuvable', $t->t('core.erreur.404.titre'));
        self::assertSame('Référence de l\'incident : abc', $t->t('core.erreur.reference', ['reference' => 'abc']));
        self::assertSame('core.inexistant', $t->t('core.inexistant'), 'une clé absente est rendue telle quelle');
        self::assertFalse($t->existe('module_absent.cle'));
        self::assertFalse($t->existe('core.erreur'), 'un nœud intermédiaire n\'est pas une chaîne');
    }
}
