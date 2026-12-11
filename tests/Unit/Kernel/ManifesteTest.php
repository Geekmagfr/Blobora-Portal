<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Kernel;

use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Module\LecteurManifeste;
use Blobora\Core\Kernel\Module\ManifesteInvalide;
use Blobora\Core\Kernel\Module\ModuleRegistry;
use Blobora\Core\Kernel\Module\VerificateurModules;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Modules\Adherents\Module as ModuleAdherents;
use Blobora\Modules\Stock\Module as ModuleStock;
use PHPUnit\Framework\TestCase;

/** Phase 41 — manifeste `module.json` (docs/specifications/modules.md §3, ADR 0036). */
final class ManifesteTest extends TestCase
{
    private const VALIDE = [
        'id' => 'parrainage',
        'version' => '0.3.0',
        'nom' => 'Parrainage',
        'description' => 'Associer un nouvel adhérent à un parrain.',
        'icone' => 'icone.svg',
        'auteur' => ['nom' => 'La Rustine', 'url' => 'https://larustine.example'],
        'licence' => 'AGPL-3.0-or-later',
        'noyau' => '>=1.11 <2',
        'contrat' => 1,
        'dependances' => ['adherents' => '>=1.2'],
        'liens' => ['depot' => 'https://example.org/depot'],
        'services_externes' => [],
    ];

    public function testManifesteValide(): void
    {
        $m = LecteurManifeste::lire((string) json_encode(self::VALIDE), 'essai', '/tmp/parrainage');
        self::assertSame('parrainage', $m->id);
        self::assertSame(['core' => '>=1.11 <2', 'adherents' => '>=1.2'], $m->contraintes());
        self::assertSame('/tmp/parrainage/icone.svg', $m->cheminIcone());
        self::assertSame('parrainage', $m->composantAide());
        self::assertSame(['nom' => 'La Rustine', 'url' => 'https://larustine.example'], $m->auteur);
    }

    /** CORE-62 — qualités des tiers apportées par un module (ADR 0055). */
    public function testQualitesTiers(): void
    {
        $donnees = self::VALIDE + ['qualites_tiers' => ['parrain' => ['libelle' => ' Parrain ou marraine ']]];
        self::assertSame(['parrain' => 'Parrain ou marraine'], LecteurManifeste::lire((string) json_encode($donnees), 'essai')->qualitesTiers);
        self::assertSame([], LecteurManifeste::lire((string) json_encode(self::VALIDE), 'essai')->qualitesTiers, 'facultatif');

        foreach ([
            [['Parrain'], 'objet { code: { libelle } } attendu'],
            [['Parrain' => ['libelle' => 'Parrain']], 'code « Parrain » invalide'],
            [['parrain' => ['libelle' => '']], 'qualites_tiers.parrain : libellé'],
            [['parrain' => ['libelle' => str_repeat('x', 101)]], 'qualites_tiers.parrain : libellé'],
            [['parrain' => ['libelle' => 'Parrain', 'duree' => 3]], 'et rien d\'autre'],
            [['parrain' => 'Parrain'], 'qualites_tiers.parrain : libellé'],
        ] as [$qualites, $attendu]) {
            try {
                LecteurManifeste::lire((string) json_encode(self::VALIDE + ['qualites_tiers' => $qualites]), 'essai');
                self::fail('qualités invalides acceptées : '.json_encode($qualites));
            } catch (ManifesteInvalide $e) {
                self::assertStringContainsString($attendu, implode("\n", $e->erreurs));
            }
        }
    }

    public function testLesModulesOfficielsDeclarentLeursQualitesTiers(): void
    {
        self::assertSame(['emprunteur', 'acquereur', 'donateur'], array_keys((new ModuleStock())->manifeste()?->qualitesTiers ?? []));
        self::assertSame(['adherent', 'benevole'], array_keys((new ModuleAdherents())->manifeste()?->qualitesTiers ?? []));
    }

    public function testToutesLesErreursSontReunies(): void
    {
        $donnees = self::VALIDE;
        $donnees['version'] = 'v1';
        $donnees['dependances'] = ['core' => '>=1.0'];
        $donnees['liens'] = ['depot' => 'http://non-securise.example'];
        $donnees['champ_imprevu'] = true;
        unset($donnees['licence']);
        try {
            LecteurManifeste::lire((string) json_encode($donnees), 'essai');
            self::fail('manifeste invalide accepté');
        } catch (ManifesteInvalide $e) {
            $texte = implode("\n", $e->erreurs);
            foreach (['champ inconnu « champ_imprevu »', 'version : numéro SemVer', 'le noyau se déclare dans « noyau »', 'liens.depot : adresse https://', 'licence : texte obligatoire'] as $attendu) {
                self::assertStringContainsString($attendu, $texte);
            }
        }
    }

    public function testEffetsDeclares(): void
    {
        $m = LecteurManifeste::lire((string) json_encode(self::VALIDE + ['effets' => ['service_externe', 'document_officiel', 'service_externe']]), 'essai');
        self::assertSame(['service_externe', 'document_officiel'], $m->effets);

        try {
            LecteurManifeste::lire((string) json_encode(self::VALIDE + ['effets' => ['sms']]), 'essai');
            self::fail('effet inconnu accepté');
        } catch (ManifesteInvalide $e) {
            self::assertStringContainsString('effets : « sms » inconnu', implode(' ', $e->erreurs));
        }
    }

    public function testJsonIllisible(): void
    {
        $this->expectException(ManifesteInvalide::class);
        LecteurManifeste::lire('{"id": ', 'essai');
    }

    public function testContraintesABornesMultiples(): void
    {
        self::assertTrue(ModuleRegistry::satisfait('1.11.0', '>=1.11 <2'));
        self::assertTrue(ModuleRegistry::satisfait('1.99.3', '>=1.11 <2'));
        self::assertFalse(ModuleRegistry::satisfait('2.0.0', '>=1.11 <2'));
        self::assertFalse(ModuleRegistry::satisfait('1.10.4', '>=1.11 <2'));
        self::assertTrue(ModuleRegistry::satisfait('1.2.0', '=1.2'), '« 1.2 » et « 1.2.0 » sont la même version');
        self::assertTrue(ModuleRegistry::satisfait('2', '<=2.0.0'));
        $this->expectException(\InvalidArgumentException::class);
        ModuleRegistry::satisfait('1.0', '>=1.0 ^2');
    }

    public function testLesModulesLisentLeurIdentiteDansLeManifeste(): void
    {
        $stock = new ModuleStock();
        self::assertSame('stock', $stock->id());
        self::assertSame('stock.module.nom', $stock->libelle());
        self::assertSame($stock->manifeste()?->version, $stock->version());
        self::assertSame('>=1.33 <2', $stock->dependances()['core'], 'qualites_tiers exige le noyau 1.33 (CORE-62)');
        self::assertSame('bénévole', $stock->manifeste()?->vocabulaire['contributeur']['singulier'], 'vocabulaire proposé par le module (§17 bis)');
        self::assertArrayHasKey('caisse', (new ModuleAdherents())->dependances(), 'la dépendance à la Caisse vient du manifeste');
    }

    public function testNoyauEtModulesDuDepotSontConformes(): void
    {
        $racine = \dirname(__DIR__, 3);
        $noyau = LecteurManifeste::lireFichier($racine.'/src/Core/noyau.json');
        self::assertSame(Kernel::VERSION, $noyau->version, 'noyau.json suit Kernel::VERSION');
        self::assertSame('https://blobora.geekmag.fr/catalogue.json', $noyau->catalogue[0], 'catalogue : serveur du projet d\'abord (décision du 28/11)');
        self::assertStringStartsWith('https://github.com/Geekmagfr/Blobora-Portal/releases/latest/download/', $noyau->catalogue[1], 'GitHub en secours, jamais l\'API');

        $resultat = (new VerificateurModules($racine, new Traducteur($racine.'/translations', 'fr', Traducteur::dossiersModules($racine.'/src/Modules'))))->verifier();
        self::assertSame([], $resultat['erreurs']);
        self::assertSame(11, $resultat['controles'], 'noyau + 10 modules');
    }

    public function testLeVerificateurSignaleLesErreurs(): void
    {
        $racine = sys_get_temp_dir().'/portail-verif-'.bin2hex(random_bytes(4));
        mkdir($racine.'/src/Core', 0o777, true);
        mkdir($racine.'/src/Modules/Piege', 0o777, true);
        mkdir($racine.'/src/Modules/Sansmanifeste', 0o777, true);
        mkdir($racine.'/translations/fr', 0o777, true);
        file_put_contents($racine.'/src/Core/noyau.json', (string) json_encode(['id' => 'core', 'version' => '0.0.1', 'nom' => 'Portail', 'description' => 'x', 'icone' => 'icone.svg',
            'auteur' => ['nom' => 'X'], 'licence' => 'MIT', 'noyau' => '*', 'contrat' => 1]));
        file_put_contents($racine.'/src/Core/icone.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48"><circle cx="24" cy="24" r="20" fill="#1f6b45"/></svg>');
        file_put_contents($racine.'/src/Modules/Piege/Module.php', '<?php');
        file_put_contents($racine.'/src/Modules/Piege/module.json', (string) json_encode(['contrat' => 9, 'noyau' => '>=99'] + self::VALIDE));
        file_put_contents($racine.'/src/Modules/Piege/icone.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48" onload="alert(1)"><script>alert(1)</script><rect width="4" height="4"/></svg>');
        file_put_contents($racine.'/src/Modules/Sansmanifeste/Module.php', '<?php');

        $erreurs = implode("\n", (new VerificateurModules($racine, new Traducteur($racine.'/translations')))->verifier()['erreurs']);
        foreach (['Kernel::VERSION', 'doit correspondre au dossier', 'contrat 9 non pris en charge', 'demande le noyau >=99', 'classe Blobora\\Modules\\Piege\\Module introuvable',
            'attribut onload', 'balise <script>', 'dépendance « adherents » inconnue', 'Sansmanifeste : module.json absent', 'parrainage : versions.json absent'] as $attendu) {
            self::assertStringContainsString($attendu, $erreurs);
        }
    }

    /** Un manifeste invalide rend le module indisponible, jamais le portail (spécification §3.2). */
    public function testUnManifesteInvalideNEmpechePasLaDecouverte(): void
    {
        $dossier = sys_get_temp_dir().'/portail-modules-'.bin2hex(random_bytes(4));
        mkdir($dossier.'/Casse', 0o777, true);
        file_put_contents($dossier.'/Casse/Module.php', "<?php\nnamespace Blobora\\Modules\\Casse;\nfinal class Module extends \\Blobora\\Core\\Kernel\\Module\\ModuleAbstrait {}\n");
        file_put_contents($dossier.'/Casse/module.json', '{"id": "casse", "version": "un"}');

        $registre = ModuleRegistry::decouvrir($dossier);
        self::assertSame([], $registre->disponibles());
        self::assertArrayHasKey('casse', $registre->indisponibles());
        self::assertContains('version : numéro SemVer attendu (ex. 1.4.0)', $registre->indisponibles()['casse']);
    }
}
