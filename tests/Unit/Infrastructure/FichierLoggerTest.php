<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Infrastructure;

use PHPUnit\Framework\TestCase;
use PortailAsso\Core\Infrastructure\Logger\FichierLogger;
use PortailAsso\Tests\Support\RacineTemporaire;

/** ACCEPTANCE_TESTS 1.12 — logs techniques sans secret. */
final class FichierLoggerTest extends TestCase
{
    private RacineTemporaire $racine;

    protected function setUp(): void
    {
        $this->racine = new RacineTemporaire();
    }

    protected function tearDown(): void
    {
        $this->racine->supprimer();
    }

    public function testEcritUnFichierParJourAvecNiveauHorodatageEtIdentifiant(): void
    {
        $logger = new FichierLogger($this->racine->chemin.'/var/logs', [], 'debug', 'req42');
        $logger->info('Bonjour {nom}', ['nom' => 'Sophie']);

        $fichier = $this->racine->chemin.'/var/logs/app-'.date('Y-m-d').'.log';
        self::assertFileExists($fichier);
        self::assertMatchesRegularExpression('/^\[\d{4}-\d{2}-\d{2}T[^\]]+\] INFO req42 Bonjour Sophie/', (string) file_get_contents($fichier));
    }

    public function testMasqueLesSecretsPartout(): void
    {
        $logger = new FichierLogger($this->racine->chemin.'/var/logs', ['MotDePasseSQL!'], 'debug');
        $exception = new \PDOException('SQLSTATE[HY000] [1045] Access denied (using password: MotDePasseSQL!)');
        $logger->error('Échec avec MotDePasseSQL!', ['dsn' => 'pass=MotDePasseSQL!', 'exception' => $exception]);

        $contenu = implode('', $this->racine->logs());
        self::assertStringNotContainsString('MotDePasseSQL!', $contenu);
        self::assertStringContainsString('***', $contenu);
        self::assertStringContainsString('PDOException', $contenu, 'la trace de l\'exception est conservée');
    }

    public function testRespecteLeNiveauMinimal(): void
    {
        $logger = new FichierLogger($this->racine->chemin.'/var/logs', [], 'warning');
        $logger->info('ignoré');
        $logger->warning('gardé');

        $contenu = implode('', $this->racine->logs());
        self::assertStringNotContainsString('ignoré', $contenu);
        self::assertStringContainsString('gardé', $contenu);
    }

    public function testIgnoreLesSecretsTropCourts(): void
    {
        $logger = new FichierLogger($this->racine->chemin.'/var/logs', ['a', '']);
        self::assertSame('a b c', $logger->masquer('a b c'));
    }
}
