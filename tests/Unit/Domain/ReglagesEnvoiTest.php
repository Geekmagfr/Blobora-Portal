<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Domain;

use Blobora\Core\Domain\Courriel\Courriel;
use Blobora\Core\Domain\Courriel\ReglagesEnvoi;
use Blobora\Core\Service\Courriels;
use PHPUnit\Framework\TestCase;

/** Phase 54 — règles des courriels et de leurs réglages (ADR 0042). */
final class ReglagesEnvoiTest extends TestCase
{
    public function testPort25ParDefautEtPortSaisiConserve(): void
    {
        [$vide] = ReglagesEnvoi::depuisSaisie(['actif' => '1', 'mode' => 'smtp', 'hote' => 'smtp.exemple.fr', 'securite' => 'ssl', 'expediteur' => 'a@exemple.fr']);
        [$saisi] = ReglagesEnvoi::depuisSaisie(['actif' => '1', 'mode' => 'smtp', 'hote' => 'smtp.exemple.fr', 'port' => '587', 'expediteur' => 'a@exemple.fr']);
        [, $erreurs] = ReglagesEnvoi::depuisSaisie(['actif' => '1', 'mode' => 'smtp', 'hote' => 'smtp.exemple.fr', 'port' => '70000', 'expediteur' => 'a@exemple.fr']);
        self::assertSame(25, $vide?->port);
        self::assertSame(25, ReglagesEnvoi::inactif()->port, 'prérempli dans le formulaire');
        self::assertSame(587, $saisi?->port);
        self::assertArrayHasKey('port', $erreurs);
    }

    public function testSmtpActifExigeUnServeurEtUnExpediteur(): void
    {
        [$reglages, $erreurs] = ReglagesEnvoi::depuisSaisie(['actif' => '1', 'mode' => 'smtp']);
        self::assertNull($reglages);
        self::assertSame(['hote', 'expediteur'], array_keys($erreurs));
        [$php] = ReglagesEnvoi::depuisSaisie(['actif' => '1', 'mode' => 'php', 'expediteur' => 'a@exemple.fr']);
        self::assertNotNull($php, 'la fonction de l\'hébergement n\'a pas besoin de serveur');
        [$inactif] = ReglagesEnvoi::depuisSaisie([]);
        self::assertFalse($inactif?->actif, 'désactivé : rien n\'est exigé');
    }

    public function testInjectionsRefusees(): void
    {
        [, $erreurs] = ReglagesEnvoi::depuisSaisie(['actif' => '1', 'mode' => 'smtp', 'hote' => "smtp.exemple.fr\r\nX: y", 'identifiant' => "a\nb", 'expediteur' => "a@exemple.fr\nBcc: b@exemple.fr"]);
        self::assertArrayHasKey('hote', $erreurs);
        self::assertArrayHasKey('identifiant', $erreurs);
        self::assertArrayHasKey('expediteur', $erreurs);
        [$reglages] = ReglagesEnvoi::depuisSaisie(['actif' => '1', 'mode' => 'php', 'expediteur' => 'a@exemple.fr', 'expediteur_nom' => "Portail\r\nBcc: x"]);
        self::assertSame('Portail Bcc: x', $reglages?->expediteurNom);
    }

    public function testCourriel(): void
    {
        $courriel = new Courriel('marie@exemple.fr', "Rappel\r\n  retour", 'Texte');
        self::assertSame('Rappel retour', $courriel->sujet);
        $this->expectException(\InvalidArgumentException::class);
        new Courriel("marie@exemple.fr\r\nBcc: x@exemple.fr", 'Sujet', 'Texte');
    }

    public function testAdresseMasquee(): void
    {
        self::assertSame('m***@exemple.fr', Courriels::masquer('marie@exemple.fr'));
        self::assertSame('***', Courriels::masquer('invalide'));
    }
}
