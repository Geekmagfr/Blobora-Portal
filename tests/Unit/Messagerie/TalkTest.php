<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Messagerie;

use PHPUnit\Framework\TestCase;
use PortailAsso\Modules\Messagerie\Talk\ConversationTalk;
use PortailAsso\Modules\Messagerie\Talk\DestinationTalk;

final class TalkTest extends TestCase
{
    public function testJetonDeConversationSaisiOuExtraitDeLAdresse(): void
    {
        self::assertSame('abc123de', ConversationTalk::jeton('abc123de'));
        self::assertSame('abc123de', ConversationTalk::jeton(' https://cloud.exemple.fr/call/abc123de '));
        self::assertSame('abc123de', ConversationTalk::jeton('https://cloud.exemple.fr/index.php/call/abc123de#message_12'));
        self::assertSame('abc123de', ConversationTalk::jeton('https://cloud.exemple.fr/call/abc123de?x=1'));
        foreach (['', 'ABC123DE', 'abc', 'abc 123', 'https://cloud.exemple.fr/apps/spreed', '../../etc', str_repeat('a', 31)] as $refuse) {
            self::assertNull(ConversationTalk::jeton($refuse), $refuse);
        }
    }

    public function testRaisonsLisiblesDesReponsesDeTalk(): void
    {
        self::assertNull(DestinationTalk::raison(201));
        self::assertNull(DestinationTalk::raison(200));
        self::assertSame('Nextcloud injoignable', DestinationTalk::raison(0));
        self::assertStringContainsString('robot non activé', (string) DestinationTalk::raison(401));
        self::assertStringContainsString('introuvable', (string) DestinationTalk::raison(404));
        self::assertSame('HTTP 500', DestinationTalk::raison(500));
    }
}
