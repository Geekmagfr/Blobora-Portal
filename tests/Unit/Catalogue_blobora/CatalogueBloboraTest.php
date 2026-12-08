<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Catalogue_blobora;

use Blobora\Core\Infrastructure\Catalogue\SignatureCatalogue;
use Blobora\Core\Infrastructure\Securite\Chiffreur;
use Blobora\Core\Kernel\Config;
use Blobora\Modules\Catalogue_blobora\Domain\CleSsh;
use Blobora\Modules\Catalogue_blobora\Domain\ElementSecret;
use Blobora\Modules\Catalogue_blobora\Domain\EtatCatalogue;
use Blobora\Modules\Catalogue_blobora\Infrastructure\CoffreCles;
use Blobora\Modules\Catalogue_blobora\Service\Secrets;
use PHPUnit\Framework\TestCase;

/** Phase 65 — règles de la Gestion du catalogue (docs/specifications/catalogue-blobora.md §4). */
final class CatalogueBloboraTest extends TestCase
{
    private const PHRASE = 'phrase secrète des tests du catalogue';

    /** Clé privée SSH factice au format OpenSSH (en-tête, chiffrement « none » ou « aes256-ctr »). */
    public static function cleSsh(bool $protegee): string
    {
        $chiffrement = $protegee ? 'aes256-ctr' : 'none';
        $brut = "openssh-key-v1\0".pack('N', \strlen($chiffrement)).$chiffrement.pack('N', 4).'none'.str_repeat("\x01", 64);

        return "-----BEGIN OPENSSH PRIVATE KEY-----\n".chunk_split(base64_encode($brut), 70, "\n")."-----END OPENSSH PRIVATE KEY-----\n";
    }

    public function testEcheanceEtNiveaux(): void
    {
        $maintenant = new \DateTimeImmutable('2026-12-10T12:00:00Z');
        $etat = static fn (string $expire): EtatCatalogue => new EtatCatalogue('https://exemple.org/catalogue.json', 'ok', 1, new \DateTimeImmutable('2026-11-10T12:00:00Z'), new \DateTimeImmutable($expire));

        self::assertSame('ok', $etat('2026-12-25T12:00:00Z')->niveau($maintenant));
        self::assertSame(15, $etat('2026-12-25T12:00:00Z')->joursRestants($maintenant));
        self::assertFalse($etat('2026-12-20T12:00:01Z')->aRenouveler($maintenant), 'plus de 10 jours');
        self::assertSame('bientot', $etat('2026-12-19T12:00:00Z')->niveau($maintenant), 'J-9');
        self::assertTrue($etat('2026-12-19T12:00:00Z')->aRenouveler($maintenant));
        self::assertSame('urgent', $etat('2026-12-12T12:00:00Z')->niveau($maintenant), 'J-2');
        self::assertSame('expire', $etat('2026-12-10T11:00:00Z')->niveau($maintenant));
        self::assertTrue($etat('2026-12-01T00:00:00Z')->aRenouveler($maintenant));
        self::assertSame('inconnu', (new EtatCatalogue('x', 'injoignable'))->niveau($maintenant));
    }

    public function testLectureTolerante(): void
    {
        $contenu = (string) json_encode(['format' => 1, 'sequence' => 42, 'publie_le' => '2026-11-01T00:00:00Z', 'expire_le' => '2026-12-01T00:00:00Z',
            'composants' => ['core' => ['version' => '1.27.0'], 'stock' => ['version' => '1.12.0']]]);
        $etat = EtatCatalogue::depuisContenu('https://a.test/catalogue.json', $contenu);
        self::assertTrue($etat->lisible());
        self::assertSame(42, $etat->sequence);
        self::assertSame(['core' => '1.27.0', 'stock' => '1.12.0'], $etat->composants);
        self::assertSame(hash('sha256', $contenu), $etat->empreinte);
        self::assertSame('format', EtatCatalogue::depuisContenu('x', '{"format": 2}')->lecture);

        $autre = EtatCatalogue::depuisContenu('https://b.test/catalogue.json', $contenu);
        self::assertTrue(EtatCatalogue::coherents([$etat, $autre]));
        self::assertFalse(EtatCatalogue::coherents([$etat, EtatCatalogue::depuisContenu('c', str_replace('42', '43', $contenu))]));
        self::assertFalse(EtatCatalogue::coherents([$etat, new EtatCatalogue('d', 'injoignable')]));
    }

    public function testClesSsh(): void
    {
        self::assertTrue(CleSsh::clePriveeValide(self::cleSsh(false)));
        self::assertFalse(CleSsh::protegee(self::cleSsh(false)));
        self::assertTrue(CleSsh::protegee(self::cleSsh(true)));
        self::assertFalse(CleSsh::clePriveeValide('ssh-ed25519 AAAA… clé publique'));

        $ligne = 'blobora.geekmag.fr ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIOMqqnkVzrm0SdG6UOoqKLsabgH5C9okWi0dh2l9GKJl';
        self::assertSame('ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIOMqqnkVzrm0SdG6UOoqKLsabgH5C9okWi0dh2l9GKJl', CleSsh::cleHote("# commentaire\n".$ligne));
        self::assertNull(CleSsh::cleHote('pas une clé'));
        self::assertMatchesRegularExpression('/^SHA256:[A-Za-z0-9+\/]{43}$/', CleSsh::empreinte((string) CleSsh::cleHote($ligne)));
    }

    public function testGenerationDUneCleSshOpenSsh(): void
    {
        $paire = CleSsh::generer('blobora-catalogue 2026-12-05 <script>');
        self::assertTrue(CleSsh::clePriveeValide($paire['privee']));
        self::assertFalse(CleSsh::protegee($paire['privee']), 'sans phrase');
        self::assertMatchesRegularExpression('#^ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAI[A-Za-z0-9+/]{43} blobora-catalogue 2026-12-05 script$#', $paire['publique'], 'commentaire nettoyé');
        self::assertSame(implode(' ', \array_slice(explode(' ', $paire['publique']), 0, 2)), CleSsh::clePublique($paire['privee']));

        // La clé privée contient bien la paire : la clé secrète libsodium signe, la clé publique vérifie.
        $brut = (string) base64_decode((string) preg_replace('/-----[A-Z ]+-----|\s+/', '', $paire['privee']), true);
        $publique = substr((string) base64_decode(explode(' ', $paire['publique'])[1], true), -32);
        $secrete = substr($brut, (int) strpos($brut, $publique, (int) strpos($brut, $publique) + 32) + 32 + 4, 64);
        self::assertTrue(sodium_crypto_sign_verify_detached(sodium_crypto_sign_detached('essai', $secrete), 'essai', $publique));
        self::assertNotSame($paire['privee'], CleSsh::generer('x')['privee'], 'une clé neuve à chaque fois');
        self::assertNull(CleSsh::clePublique('pas une clé'));
    }

    public function testCoffreGardeLesFichiersChiffresEtNeMemoriseQueSurDemande(): void
    {
        $dossier = sys_get_temp_dir().'/portail-coffre-'.bin2hex(random_bytes(4));
        $projet = SignatureCatalogue::generer(self::PHRASE);
        $autre = SignatureCatalogue::generer(self::PHRASE);
        $chiffreur = new Chiffreur(Config::depuisTableau(['app' => ['cle' => str_repeat('k', 48)]]));
        $coffre = new CoffreCles($dossier, $chiffreur, $projet['cle_publique'], null);
        try {
            try {
                $coffre->importerCleDeSignature(ElementSecret::CleProjet, $autre['fichier']);
                self::fail('autre clé que celle du noyau acceptée');
            } catch (\InvalidArgumentException $e) {
                self::assertSame('catalogue_blobora.erreurs.cle_autre', $e->getMessage());
            }
            try {
                $coffre->importerCleDeSignature(ElementSecret::CleRevue, $autre['fichier']);
                self::fail('clé de revue sans clé publique livrée acceptée');
            } catch (\InvalidArgumentException $e) {
                self::assertSame('catalogue_blobora.erreurs.cle_autre', $e->getMessage());
            }
            $coffre->importerCleDeSignature(ElementSecret::CleProjet, $projet['fichier']);
            self::assertSame($projet['fichier'], $coffre->cleDeSignature(ElementSecret::CleProjet));
            self::assertSame('600', substr(sprintf('%o', fileperms($dossier.'/cle_projet.json')), -3));

            self::assertFalse($coffre->importerCleSsh(self::cleSsh(false), false), 'clé sans phrase : pas gardée sans le demander');
            self::assertNull($coffre->cleSsh());
            self::assertTrue($coffre->importerCleSsh(self::cleSsh(true), false), 'clé protégée : gardée');
            self::assertTrue($coffre->cleSshProtegee());

            self::assertNull($coffre->secret(ElementSecret::Github));
            $coffre->memoriser(ElementSecret::Github, 'github_pat_secret');
            self::assertSame('github_pat_secret', $coffre->secret(ElementSecret::Github));
            self::assertStringNotContainsString('github_pat_secret', (string) file_get_contents($dossier.'/github.secret'), 'chiffré sur le disque');
            self::assertSame(['cle' => false, 'memorise' => true, 'empreinte' => null], $coffre->etat()['github']);
            self::assertSame(SignatureCatalogue::empreinte($projet['cle_publique']), $coffre->etat()['cle_projet']['empreinte']);

            $publique = $coffre->genererCleSsh('blobora-catalogue 2026-12-05');
            self::assertSame(implode(' ', \array_slice(explode(' ', $publique), 0, 2)), $coffre->clePubliqueSsh());
            self::assertFalse($coffre->cleSshProtegee(), 'générée sans phrase et gardée');
            self::assertTrue($coffre->telechargementSshPossible());
            self::assertSame($coffre->cleSsh(), $coffre->telechargerCleSshUneFois());
            self::assertNull($coffre->telechargerCleSshUneFois(), 'une seule fois');
            self::assertFalse($coffre->telechargementSshPossible());

            $coffre->oublier(ElementSecret::Github, false);
            self::assertNull($coffre->secret(ElementSecret::Github));
            $coffre->oublier(ElementSecret::Sftp, true);
            self::assertNull($coffre->cleSsh());
        } finally {
            exec('rm -rf '.escapeshellarg($dossier));
        }
    }

    public function testSecretsSaisisAvantMemorises(): void
    {
        $saisis = new Secrets('saisie', null, '', null);
        $complets = $saisis->completer(new Secrets('gardee', 'cle', 'phrase', 'jeton'));
        self::assertSame('saisie', $complets->phraseProjet);
        self::assertSame('cle', $complets->cleSsh);
        self::assertSame('phrase', $complets->phraseSsh, 'un champ vide prend la valeur mémorisée');
        self::assertSame('jeton', $complets->jetonGithub);
        self::assertStringNotContainsString('saisie', print_r($complets, true), 'jamais affichés dans une trace');
    }
}
