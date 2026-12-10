<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Domain;

use Blobora\Core\Domain\Securite\JetonUnique;
use Blobora\Core\Domain\Securite\NatureJeton;
use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Service\Courriels;
use PHPUnit\Framework\TestCase;

/** CORE-43 — jeton des liens à usage unique, comptes qui peuvent recevoir un lien, lien effacé (ADR 0044). */
final class JetonUniqueTest extends TestCase
{
    public function testJetonDe256BitsEnBase64UrlDontSeuleLEmpreinteEstConservee(): void
    {
        $jeton = JetonUnique::generer();
        self::assertSame(JetonUnique::LONGUEUR, \strlen($jeton->valeur));
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $jeton->valeur, 'utilisable tel quel dans une adresse');
        self::assertSame(32, \strlen((string) base64_decode(strtr($jeton->valeur, '-_', '+/'), true)), '32 octets aléatoires');
        self::assertSame(hash('sha256', $jeton->valeur), $jeton->empreinte());
        self::assertSame($jeton->empreinte(), JetonUnique::empreinteSiValide($jeton->valeur));
        self::assertNotSame($jeton->valeur, JetonUnique::generer()->valeur);
    }

    public function testJetonMalFormeSansRechercheEnBase(): void
    {
        foreach (['', 'court', str_repeat('a', 42), str_repeat('a', 44), str_repeat('a', 42).'!', str_repeat('a', 43)."\n"] as $jeton) {
            self::assertNull(JetonUnique::empreinteSiValide($jeton), var_export($jeton, true));
        }
    }

    public function testDureesDeValidite(): void
    {
        self::assertSame(3600, NatureJeton::Reinitialisation->dureeSecondes(), '1 heure');
        self::assertSame(7 * 86400, NatureJeton::Invitation->dureeSecondes(), '7 jours');
    }

    public function testComptesQuiPeuventRecevoirUnLien(): void
    {
        $compte = static fn (?string $email, bool $actif = true, bool $anonymise = false, bool $demo = false, Role $role = Role::Contributeur): Utilisateur => new Utilisateur(1, 'x', 'X', $email, $role, $actif, false, null, $anonymise ? new \DateTimeImmutable() : null, 1, $demo);

        self::assertTrue($compte('x@exemple.fr')->peutRecevoirUnLien());
        self::assertTrue($compte('x@exemple.fr', role: Role::Admin)->peutRecevoirUnLien(), 'administrateurs compris');
        self::assertFalse($compte(null)->peutRecevoirUnLien(), 'sans adresse');
        self::assertFalse($compte('')->peutRecevoirUnLien());
        self::assertFalse($compte('x@exemple.fr', actif: false)->peutRecevoirUnLien(), 'désactivé');
        self::assertFalse($compte('x@exemple.fr', anonymise: true)->peutRecevoirUnLien(), 'anonymisé');
        self::assertFalse($compte('x@exemple.fr', demo: true)->peutRecevoirUnLien(), 'démonstration');
    }

    public function testLienEffaceDuTexteConserve(): void
    {
        $texte = "Bonjour,\n\nOuvrez ce lien :\nhttps://portail.exemple.fr/sous-dossier/mot-de-passe/nouveau/".str_repeat('x', 43)."\n\nMerci.";
        $efface = Courriels::sansLienUnique($texte);
        self::assertSame("Bonjour,\n\nOuvrez ce lien :\n[lien retiré après envoi]\n\nMerci.", $efface);
        self::assertSame('Rien à effacer.', Courriels::sansLienUnique('Rien à effacer.'));
    }
}
