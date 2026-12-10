<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Domain;

use Blobora\Core\Domain\Identite\FormatGroupes;
use Blobora\Core\Domain\Identite\ProfilApplication;
use Blobora\Core\Kernel\Module\ModuleRegistry;
use Blobora\Tests\Fixtures\ModuleTest\Module as ModuleEssai;
use PHPUnit\Framework\TestCase;

/** CORE-53 — profils d'application connectée fournis par les modules (ADR 0049). */
final class ProfilApplicationTest extends TestCase
{
    private const GROUPES = [['gid' => 'role-contributeur', 'displayName' => 'LET — Contributeur'], ['gid' => 'groupe-3', 'displayName' => 'LET — Atelier']];

    public function testFormatDesGroupes(): void
    {
        self::assertSame(self::GROUPES, FormatGroupes::Objets->transformer(self::GROUPES), 'comportement historique inchangé');
        self::assertSame(['LET — Contributeur', 'LET — Atelier'], FormatGroupes::Noms->transformer(self::GROUPES));
        self::assertSame([], FormatGroupes::Noms->transformer([]));
    }

    public function testDeclarationValideeEtAdresses(): void
    {
        $profil = new ProfilApplication('wiki.bookstack', 'l', 'd', '/oidc/callback', ['openid', 'profile', 'groups'], FormatGroupes::Noms);
        self::assertSame([], $profil->erreurs('wiki'));
        self::assertSame(['code'], $profil->erreurs('stock'), 'code préfixé par un autre module');
        self::assertSame(['portees'], (new ProfilApplication('wiki.x', 'l', 'd', '/cb', ['profile']))->erreurs('wiki'), 'openid obligatoire');
        self::assertSame(['portees'], (new ProfilApplication('wiki.x', 'l', 'd', '/cb', ['openid', 'offline_access']))->erreurs('wiki'), 'portée inconnue');
        self::assertSame(['chemin'], (new ProfilApplication('wiki.x', 'l', 'd', 'https://ailleurs/cb', ['openid']))->erreurs('wiki'), 'chemin, pas une adresse');
        self::assertSame(['chemin'], (new ProfilApplication('wiki.x', 'l', 'd', '/cb', ['openid'], cheminDeconnexion: '/a?b'))->erreurs('wiki'));

        self::assertSame('https://wiki.exemple.fr/oidc/callback', $profil->adresseRetour('https://wiki.exemple.fr/'));
        self::assertNull($profil->adresseDeconnexion('https://wiki.exemple.fr'));
        self::assertFalse($profil->deconnexionGeree());
        self::assertSame('https://n.fr/bc', (new ProfilApplication('wiki.x', 'l', 'd', '/cb', ['openid'], cheminDeconnexion: '/bc'))->adresseDeconnexion('https://n.fr'));
    }

    public function testConfigurationRemplieParLeNoyau(): void
    {
        $profil = new ProfilApplication('wiki.x', 'l', 'd', '/cb', ['openid', 'profile', 'groups'], configuration: "ISS={emetteur}\nID={client_id}\nS={secret}\nP={portail}\nA={application}\nSC={portees_sans_openid}\n{inconnu}");
        self::assertSame("ISS=https://p.fr\nID=abc\nS=xyz\nP=https://p.fr\nA=https://w.fr\nSC=profile,groups\n{inconnu}",
            $profil->configurationRemplie(['emetteur' => 'https://p.fr', 'client_id' => 'abc', 'secret' => 'xyz', 'portail' => 'https://p.fr', 'application' => 'https://w.fr/']));
    }

    public function testLeRegistreNeGardeQueLesProfilsValablesDesModulesActifs(): void
    {
        $registre = new ModuleRegistry([new ModuleEssai()]);
        self::assertCount(0, $registre->profilsApplications(), 'module inactif : aucun profil');
        $registre->activer(['essai'], '1.28.0');
        $profils = $registre->profilsApplications();
        self::assertSame(['essai.wiki'], array_keys($profils), 'code d\'un autre module et portées invalides ignorés');
        self::assertSame('essai', $profils['essai.wiki']['module']);
    }
}
