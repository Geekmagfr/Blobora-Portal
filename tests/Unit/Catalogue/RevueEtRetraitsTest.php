<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Catalogue;

use Blobora\Core\Domain\Catalogue\CatalogueRefuse;
use Blobora\Core\Domain\Catalogue\CatalogueVersions;
use Blobora\Core\Infrastructure\Catalogue\GenerateurCatalogue;
use Blobora\Core\Infrastructure\Catalogue\SignatureCatalogue;
use Blobora\Core\Infrastructure\Catalogue\SignatureModule;
use Blobora\Core\Kernel\Module\LecteurManifeste;
use Blobora\Core\Service\MiseAJour\MisesAJour;
use Blobora\Core\Service\RevueBlobora;
use Blobora\Core\Service\VerificationVersions;
use PHPUnit\Framework\TestCase;

/**
 * Phase 64 — contresignature par la clé de revue (docs/specifications/catalogue-blobora.md §6.2, ADR 0046),
 * versions retirées du catalogue (§6.4) et modules non distribués (ADR 0047).
 */
final class RevueEtRetraitsTest extends TestCase
{
    private const PHRASE = 'phrase secrète des tests de revue';

    private string $dossier;

    /** @var array{cle_publique: string, fichier: string} */
    private static array $auteur;

    /** @var array{cle_publique: string, fichier: string} */
    private static array $revue;

    public static function setUpBeforeClass(): void
    {
        self::$auteur = SignatureCatalogue::generer(self::PHRASE);
        self::$revue = SignatureCatalogue::generer(self::PHRASE);
    }

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir().'/portail-revue-'.bin2hex(random_bytes(4));
        mkdir($this->dossier.'/parrainage/src', 0o777, true);
        file_put_contents($this->dossier.'/parrainage/module.json', (string) json_encode([
            'id' => 'parrainage', 'version' => '0.3.0', 'nom' => 'Parrainage', 'description' => 'Exemple.', 'icone' => 'icone.svg',
            'auteur' => ['nom' => 'La Rustine'], 'licence' => 'MIT', 'noyau' => '>=1.13 <2', 'contrat' => 1,
            'espace_de_noms' => 'Rustine\\Parrainage\\', 'cle_publique' => self::$auteur['cle_publique'],
        ]));
        file_put_contents($this->dossier.'/parrainage/src/Module.php', '<?php');
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->dossier));
    }

    private function signerParLAuteur(): string
    {
        $module = $this->dossier.'/parrainage';
        file_put_contents($module.'/'.SignatureModule::FICHIER, SignatureModule::signer($module, 'parrainage', '0.3.0', self::$auteur['fichier'], self::PHRASE));

        return $module;
    }

    public function testContresignatureSansToucherALaSignatureDeLAuteur(): void
    {
        $module = $this->signerParLAuteur();
        $avant = json_decode((string) file_get_contents($module.'/signature.json'), true);

        file_put_contents($module.'/signature.json', SignatureModule::contresigner($module, 'parrainage', '0.3.0', self::$revue['fichier'], self::PHRASE, '2026-12-10'));
        $apres = json_decode((string) file_get_contents($module.'/signature.json'), true);

        self::assertIsArray($avant);
        self::assertIsArray($apres);
        self::assertSame(1, $apres['format'], 'format inchangé : lisible par les portails déjà installés');
        foreach (['id', 'version', 'cle_publique', 'fichiers', 'signature'] as $champ) {
            self::assertSame($avant[$champ], $apres[$champ], $champ.' de l\'auteur conservé');
        }
        self::assertSame('valide', SignatureModule::verifier($module, 'parrainage', '0.3.0')['etat'], 'le lecteur actuel accepte l\'archive revue');
        self::assertSame(['revu_le' => '2026-12-10', 'cle_auteur' => self::$auteur['cle_publique']], SignatureModule::revue($module, 'parrainage', '0.3.0', self::$revue['cle_publique']));
        self::assertNull(SignatureModule::revue($module, 'parrainage', '0.3.0', self::$auteur['cle_publique']), 'autre clé de revue');

        // Une nouvelle revue de la même clé remplace l'ancienne.
        file_put_contents($module.'/signature.json', SignatureModule::contresigner($module, 'parrainage', '0.3.0', self::$revue['fichier'], self::PHRASE, '2026-12-11'));
        $donnees = json_decode((string) file_get_contents($module.'/signature.json'), true);
        self::assertIsArray($donnees);
        self::assertCount(1, $donnees['revues']);
        self::assertSame('2026-12-11', SignatureModule::revue($module, 'parrainage', '0.3.0', self::$revue['cle_publique'])['revu_le'] ?? null);

        // Fichier modifié après la revue : ni l'auteur ni la revue ne valent plus.
        file_put_contents($module.'/src/Module.php', '<?php // modifié');
        self::assertNull(SignatureModule::revue($module, 'parrainage', '0.3.0', self::$revue['cle_publique']));
    }

    public function testRevueFalsifieeOuSansSignatureDAuteurRefusee(): void
    {
        $module = $this->dossier.'/parrainage';
        try {
            SignatureModule::contresigner($module, 'parrainage', '0.3.0', self::$revue['fichier'], self::PHRASE, '2026-12-10');
            self::fail('contresignature d\'un module non signé');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('absente', $e->getMessage());
        }
        $this->signerParLAuteur();
        try {
            SignatureModule::contresigner($module, 'parrainage', '0.3.0', self::$auteur['fichier'], self::PHRASE, '2026-12-10');
            self::fail('l\'auteur ne se contresigne pas lui-même');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('différente', $e->getMessage());
        }

        file_put_contents($module.'/signature.json', SignatureModule::contresigner($module, 'parrainage', '0.3.0', self::$revue['fichier'], self::PHRASE, '2026-12-10'));
        $donnees = (array) json_decode((string) file_get_contents($module.'/signature.json'), true);
        // Date de revue changée après coup : la signature de revue ne correspond plus.
        $donnees['revues'][0]['revu_le'] = '2027-01-01';
        file_put_contents($module.'/signature.json', (string) json_encode($donnees));
        self::assertNull(SignatureModule::revue($module, 'parrainage', '0.3.0', self::$revue['cle_publique']));
        self::assertSame('valide', SignatureModule::verifier($module, 'parrainage', '0.3.0')['etat'], 'la signature de l\'auteur reste valide');
    }

    public function testRevueBloboraReconnaitLaCleDeLAuteurPourCeModuleSeulement(): void
    {
        $module = $this->signerParLAuteur();
        $manifeste = LecteurManifeste::dansDossier($module);
        self::assertNotNull($manifeste);

        $revue = new RevueBlobora(self::$revue['cle_publique']);
        self::assertNull($revue->revue($manifeste), 'pas encore revu');
        self::assertNull($revue->cleAuteurReconnue($manifeste));

        file_put_contents($module.'/signature.json', SignatureModule::contresigner($module, 'parrainage', '0.3.0', self::$revue['fichier'], self::PHRASE, '2026-12-10'));
        $revue = new RevueBlobora(self::$revue['cle_publique']);
        self::assertSame('2026-12-10', $revue->revue($manifeste)['revu_le'] ?? null);
        self::assertSame(self::$auteur['cle_publique'], $revue->cleAuteurReconnue($manifeste));
        self::assertSame(SignatureCatalogue::empreinte(self::$revue['cle_publique']), $revue->empreinte());

        $coupee = new RevueBlobora(null);
        self::assertFalse($coupee->active());
        self::assertNull($coupee->revue($manifeste), 'revue désactivée (noyau.json sans clé ou modules.revue_blobora = false)');
    }

    public function testVersionsRetireesDuCatalogue(): void
    {
        $maintenant = new \DateTimeImmutable('2026-12-10T12:00:00Z');
        $json = static fn (array $stock): string => (string) json_encode(['format' => 1, 'sequence' => 1, 'publie_le' => '2026-12-05T10:30:00Z', 'expire_le' => '2027-01-04T10:30:00Z',
            'composants' => ['core' => ['version' => '1.26.0'], 'stock' => $stock]]);

        $catalogue = CatalogueVersions::lire($json(['version' => '1.10.0', 'versions_retirees' => [['version' => '1.11.0', 'motif' => "Faille   de sécurité\n"]]]), $maintenant, null);
        self::assertSame([['version' => '1.11.0', 'motif' => 'Faille de sécurité']], $catalogue->composants['stock']['retirees']);
        self::assertSame([], $catalogue->composants['core']['retirees']);
        self::assertSame('Faille de sécurité', CatalogueVersions::motifRetrait($catalogue->composants['stock']['retirees'], '1.11.0'));
        self::assertNull(CatalogueVersions::motifRetrait($catalogue->composants['stock']['retirees'], '1.10.0'));

        foreach ([['version' => '1.10.0', 'versions_retirees' => 'tout'], ['version' => '1.10.0', 'versions_retirees' => [['version' => 'v1']]]] as $faux) {
            try {
                CatalogueVersions::lire($json($faux), $maintenant, null);
                self::fail('versions retirées invalides acceptées');
            } catch (CatalogueRefuse $e) {
                self::assertSame(CatalogueRefuse::FORMAT, $e->raison);
            }
        }

        // Le portail qui a la version retirée la signale ; une version retirée n'est ni proposée ni installable.
        $versions = ['stock' => ['version' => '1.11.0', 'noyau' => null, 'nouveautes' => '', 'date_version' => null, 'retirees' => [['version' => '1.11.0', 'motif' => 'Faille']]]];
        self::assertSame(['stock' => ['version' => '1.11.0', 'motif' => 'Faille']], VerificationVersions::retirees($versions, ['stock' => '1.11.0', 'core' => '1.26.0']));
        self::assertSame([], VerificationVersions::retirees($versions, ['stock' => '1.10.0']));
        self::assertNull(VerificationVersions::miseAJour($versions, 'stock', '1.10.0'), 'la version annoncée est retirée : pas proposée');
        $annonces = MisesAJour::annonces(['stock' => $versions['stock'] + ['archive' => 'https://exemple.org/s.zip', 'sha256' => str_repeat('a', 64), 'taille' => 10]]);
        self::assertFalse($annonces['stock']['installable']);
    }

    public function testModuleNonDistribueAbsentDuCatalogueGenere(): void
    {
        $racine = $this->dossier.'/portail';
        mkdir($racine.'/src/Core', 0o777, true);
        file_put_contents($racine.'/src/Core/noyau.json', (string) json_encode(['id' => 'core', 'version' => '1.26.0']));
        foreach (['Stock' => ['id' => 'stock', 'version' => '1.12.0'], 'CatalogueBlobora' => ['id' => 'catalogue_blobora', 'version' => '1.0.0', 'distribue' => false]] as $nom => $manifeste) {
            mkdir($racine.'/src/Modules/'.$nom, 0o777, true);
            file_put_contents($racine.'/src/Modules/'.$nom.'/module.json', (string) json_encode($manifeste));
        }
        $catalogue = json_decode(GenerateurCatalogue::generer($racine, new \DateTimeImmutable('2026-12-10T12:00:00Z')), true);
        self::assertIsArray($catalogue);
        self::assertSame(['core', 'stock'], array_keys($catalogue['composants']));
    }
}
