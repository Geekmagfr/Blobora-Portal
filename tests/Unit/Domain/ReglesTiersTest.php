<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;
use PortailAsso\Core\Domain\Tiers\ReglesTiers;
use PortailAsso\Core\Domain\Tiers\TypeTiers;

/** ACCEPTANCE_TESTS 8.1 — validation d'un tiers (minimisation, information RGPD). */
final class ReglesTiersTest extends TestCase
{
    public function testPersonneValideEtNormalisee(): void
    {
        [$saisie, $erreurs] = ReglesTiers::valider([
            'type' => 'personne', 'nom' => '  Martin   Dupont ', 'prenom' => 'Léa', 'email' => 'Lea.Martin@Exemple.FR',
            'telephone' => '06 12 34 56 78', 'adresse' => "1 rue des Lilas\r\n33850 Léognan", 'qualites' => ['3', '3', 'x', '0', '5'], 'informee' => '1',
        ]);
        self::assertSame([], $erreurs);
        self::assertNotNull($saisie);
        self::assertSame(TypeTiers::Personne, $saisie->type);
        self::assertSame('Martin Dupont', $saisie->nom);
        self::assertSame('lea.martin@exemple.fr', $saisie->email);
        self::assertSame("1 rue des Lilas\n33850 Léognan", $saisie->adresse);
        self::assertSame([3, 5], $saisie->qualites);
        self::assertTrue($saisie->informee);
        self::assertNull($saisie->notes);
    }

    public function testInformationObligatoirePourUnePersonneSeulement(): void
    {
        self::assertSame(['informee' => 'core.tiers.erreurs.informee'], ReglesTiers::valider(['type' => 'personne', 'nom' => 'Durand'])[1]);
        self::assertSame([], ReglesTiers::valider(['type' => 'personne', 'nom' => 'Durand'], dejaInformee: true)[1], 'déjà informée : la case n\'est plus exigée');
        [$organisation, $erreurs] = ReglesTiers::valider(['type' => 'organisation', 'nom' => 'Mairie de Léognan', 'prenom' => 'ignoré']);
        self::assertSame([], $erreurs);
        self::assertNull($organisation?->prenom, 'pas de prénom pour une organisation');
        self::assertFalse($organisation?->informee);
    }

    public function testErreurs(): void
    {
        [$saisie, $erreurs] = ReglesTiers::valider([
            'type' => 'robot', 'nom' => '', 'email' => 'pas-une-adresse', 'telephone' => 'appeler le soir', 'notes' => str_repeat('a', 5001),
        ]);
        self::assertNull($saisie);
        self::assertSame([
            'type' => 'core.tiers.erreurs.type', 'nom' => 'core.tiers.erreurs.nom', 'email' => 'core.tiers.erreurs.email',
            'telephone' => 'core.tiers.erreurs.telephone', 'notes' => 'core.tiers.erreurs.trop_long',
        ], $erreurs);
        self::assertArrayHasKey('nom', ReglesTiers::valider(['type' => 'organisation', 'nom' => str_repeat('n', 151)])[1]);
        self::assertSame([], ReglesTiers::valider(['type' => 'organisation', 'nom' => str_repeat('n', 150), 'telephone' => '+33 (0)5.56.00.00.00'])[1]);
    }
}
