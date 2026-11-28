<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Infrastructure\Catalogue;

use PHPUnit\Framework\TestCase;
use PortailAsso\Core\Infrastructure\Catalogue\SignatureCatalogue;
use PortailAsso\Core\Infrastructure\Catalogue\SignatureModule;
use PortailAsso\Core\Kernel\Module\Extensions;
use PortailAsso\Core\Kernel\Module\ModuleRegistry;

/** Phase 43 — signature des fichiers d'un module tiers et découverte de extensions/ (ADR 0037). */
final class SignatureModuleTest extends TestCase
{
    private const PHRASE = 'phrase secrète des tests de signature';

    private string $dossier;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir().'/portail-extensions-'.bin2hex(random_bytes(4));
        mkdir($this->dossier.'/parrainage/src', 0o777, true);
        file_put_contents($this->dossier.'/parrainage/module.json', (string) json_encode([
            'id' => 'parrainage', 'version' => '0.3.0', 'nom' => 'Parrainage', 'description' => 'Exemple.', 'icone' => 'icone.svg',
            'auteur' => ['nom' => 'La Rustine'], 'licence' => 'MIT', 'noyau' => '>=1.13 <2', 'contrat' => 1, 'espace_de_noms' => 'Rustine\\Parrainage\\',
        ]));
        file_put_contents($this->dossier.'/parrainage/src/Module.php', '<?php');
    }

    public function testSignerVerifierEtDetecterUneModification(): void
    {
        $module = $this->dossier.'/parrainage';
        self::assertSame('absente', SignatureModule::verifier($module, 'parrainage', '0.3.0')['etat']);

        $paire = SignatureCatalogue::generer(self::PHRASE);
        file_put_contents($module.'/'.SignatureModule::FICHIER, SignatureModule::signer($module, 'parrainage', '0.3.0', $paire['fichier'], self::PHRASE));
        $resultat = SignatureModule::verifier($module, 'parrainage', '0.3.0');
        self::assertSame('valide', $resultat['etat']);
        self::assertSame($paire['cle_publique'], $resultat['cle_publique']);
        self::assertSame(['module.json', 'src/Module.php'], array_keys(SignatureModule::empreintes($module)), 'tous les fichiers, sauf signature.json');

        self::assertSame('invalide', SignatureModule::verifier($module, 'parrainage', '0.4.0')['etat'], 'autre version');
        file_put_contents($module.'/src/Ajout.php', '<?php');
        self::assertSame('invalide', SignatureModule::verifier($module, 'parrainage', '0.3.0')['etat'], 'fichier ajouté');
        unlink($module.'/src/Ajout.php');
        self::assertSame('valide', SignatureModule::verifier($module, 'parrainage', '0.3.0')['etat']);
        file_put_contents($module.'/src/Module.php', '<?php // modifié');
        self::assertSame('invalide', SignatureModule::verifier($module, 'parrainage', '0.3.0')['etat'], 'fichier modifié');
    }

    public function testDecouverteSansExecuterDeCode(): void
    {
        mkdir($this->dossier.'/stock/src', 0o777, true);
        file_put_contents($this->dossier.'/stock/module.json', str_replace('parrainage', 'stock', (string) file_get_contents($this->dossier.'/parrainage/module.json')));
        file_put_contents($this->dossier.'/stock/src/Module.php', '<?php');
        mkdir($this->dossier.'/sansnoms');
        file_put_contents($this->dossier.'/sansnoms/module.json', str_replace(['parrainage', ',"espace_de_noms":"Rustine\\\\Parrainage\\\\"'], ['sansnoms', ''], (string) file_get_contents($this->dossier.'/parrainage/module.json')));

        $extensions = new Extensions($this->dossier);
        self::assertSame(['parrainage'], array_keys($extensions->manifestes()));
        self::assertStringContainsString('réservé aux modules officiels', implode(' ', $extensions->erreurs()['stock']));
        self::assertStringContainsString('espace_de_noms obligatoire', implode(' ', $extensions->erreurs()['sansnoms']));

        $registre = new ModuleRegistry();
        $registre->ajouterExtensions($extensions, ['parrainage' => '0.3.0'], false);
        self::assertSame([], $registre->disponibles(), 'configuration modules.tiers = false : rien n\'est chargé');
        self::assertStringContainsString('modules.tiers', (string) $registre->tiersNonCharges()['parrainage']['raison']);
        self::assertTrue($registre->estTiers('parrainage'));
        self::assertArrayHasKey('stock', $registre->indisponibles());
    }
}
