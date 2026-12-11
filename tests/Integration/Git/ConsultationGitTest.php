<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Git;

use Blobora\Modules\Git\Domain\CodeErreurGit;
use Blobora\Modules\Git\Domain\OperationGit;
use Blobora\Modules\Git\Domain\RequeteGit;
use Blobora\Modules\Git\Infrastructure\ConfigurationGit;
use Blobora\Modules\Git\Infrastructure\DepotAutorise;
use Blobora\Modules\Git\Infrastructure\ExecuteurGit;
use Blobora\Modules\Git\Service\ConsultationGit;
use PHPUnit\Framework\TestCase;

/**
 * Opérations de lecture GIT-01B sur de vrais dépôts temporaires.
 *
 * Aucune base de données : seul le binaire Git du système est nécessaire.
 */
final class ConsultationGitTest extends TestCase
{
    private string $racine;

    private string $depot;

    private string $vide;

    private string $git;

    protected function setUp(): void
    {
        $git = null;
        foreach (['/usr/bin/git', '/usr/local/bin/git', '/opt/homebrew/bin/git'] as $candidat) {
            if (is_executable($candidat)) {
                $git = $candidat;
                break;
            }
        }
        if (null === $git) {
            self::markTestSkipped('Git est introuvable sur ce système.');
        }
        $this->git = $git;
        $this->racine = (string) realpath(sys_get_temp_dir()).'/blobora-consultation-'.bin2hex(random_bytes(6));
        $this->depot = $this->racine.'/depots/portail';
        $this->vide = $this->racine.'/depots/vide';
        mkdir($this->depot, 0o700, true);
        mkdir($this->vide, 0o700, true);

        $this->commande($this->depot, ['init', '--quiet', '--initial-branch=main']);
        $this->commande($this->vide, ['init', '--quiet', '--initial-branch=main']);
        file_put_contents($this->depot.'/lisez-moi.txt', "un\ndeux\n");
        $this->commande($this->depot, ['add', '.']);
        $this->commande($this->depot, ['commit', '--quiet', '-m', 'Premier commit']);
        file_put_contents($this->depot.'/lisez-moi.txt', "un\ndeux\ntrois\n");
        file_put_contents($this->depot.'/<img src=x onerror=alert(1)>.txt', 'hostile');
        $this->commande($this->depot, ['add', '.']);
        $this->commande($this->depot, ['commit', '--quiet', '-m', '<script>alert("sujet")</script>']);
        $this->commande($this->depot, ['branch', 'fonctionnalite']);
    }

    protected function tearDown(): void
    {
        if (isset($this->racine)) {
            self::supprimer($this->racine);
        }
    }

    public function testListeLesDepotsDeclaresSansCheminNiProcessus(): void
    {
        $reponse = $this->service()->traiter(RequeteGit::nouvelle(OperationGit::ListerDepots))->versTableau();

        self::assertSame('success', $reponse['status']);
        self::assertSame([
            ['repository_id' => 'portail', 'available' => true, 'error_code' => null],
            ['repository_id' => 'vide', 'available' => true, 'error_code' => null],
        ], $reponse['result']['repositories'] ?? null);
        self::assertStringNotContainsString($this->racine, (string) json_encode($reponse));
    }

    public function testSignaleUnDepotDevenuIndisponible(): void
    {
        $service = $this->service();
        self::supprimer($this->vide.'/.git');

        $reponse = $service->traiter(RequeteGit::nouvelle(OperationGit::ListerDepots))->versTableau();

        self::assertSame(['repository_id' => 'vide', 'available' => false, 'error_code' => 'REPOSITORY_NOT_GIT'], $reponse['result']['repositories'][1] ?? null);
    }

    public function testInspecteUnDepotPuisLeVoitModifie(): void
    {
        $service = $this->service();
        $propre = $service->traiter(RequeteGit::nouvelle(OperationGit::InspecterDepot, 'portail'))->versTableau();

        self::assertSame('success', $propre['status']);
        self::assertSame('main', $propre['result']['branch']);
        self::assertSame('clean', $propre['result']['worktree']);
        self::assertNull($propre['result']['upstream']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{40}$/', (string) $propre['result']['head']);

        file_put_contents($this->depot.'/lisez-moi.txt', 'changé');
        file_put_contents($this->depot.'/nouveau.txt', 'nouveau');
        $sale = $service->traiter(RequeteGit::nouvelle(OperationGit::InspecterDepot, 'portail'))->versTableau();

        self::assertSame('dirty', $sale['result']['worktree']);
        self::assertSame(['staged' => 0, 'unstaged' => 1, 'untracked' => 1, 'conflicted' => 0], $sale['result']['changes']);
    }

    public function testListeLesBranchesLocales(): void
    {
        $reponse = $this->service()->traiter(RequeteGit::nouvelle(OperationGit::ListerBranches, 'portail'))->versTableau();

        self::assertSame('success', $reponse['status']);
        self::assertSame(['fonctionnalite', 'main'], array_column($reponse['result']['branches'], 'name'));
        self::assertSame([false, true], array_column($reponse['result']['branches'], 'current'));
    }

    public function testHistoriqueBorneParLaRequeteEtLaConfiguration(): void
    {
        $service = $this->service(['max_history_entries' => 1]);
        $reponse = $service->traiter(RequeteGit::nouvelle(OperationGit::ListerHistorique, 'portail', 50))->versTableau();

        self::assertSame('success', $reponse['status']);
        self::assertCount(1, $reponse['result']['commits']);
        self::assertTrue($reponse['result']['has_more']);
        self::assertSame('<script>alert("sujet")</script>', $reponse['result']['commits'][0]['subject']);
        self::assertSame('Blobora Test', $reponse['result']['commits'][0]['author']);
        self::assertArrayNotHasKey('email', $reponse['result']['commits'][0]);
    }

    public function testDepotSansCommitNiHistoriqueNiDifferences(): void
    {
        $service = $this->service();

        $historique = $service->traiter(RequeteGit::nouvelle(OperationGit::ListerHistorique, 'vide'))->versTableau();
        $differences = $service->traiter(RequeteGit::nouvelle(OperationGit::ResumerDifferences, 'vide'))->versTableau();

        self::assertSame(['commits' => [], 'has_more' => false], $historique['result']);
        self::assertSame('success', $differences['status']);
        self::assertNull($differences['result']['base']);
    }

    public function testResumeDesDifferencesSansContenu(): void
    {
        file_put_contents($this->depot.'/lisez-moi.txt', "un\nquatre\n");
        $reponse = $this->service()->traiter(RequeteGit::nouvelle(OperationGit::ResumerDifferences, 'portail'))->versTableau();

        self::assertSame('success', $reponse['status']);
        self::assertSame([['path' => 'lisez-moi.txt', 'added' => 1, 'deleted' => 2, 'binary' => false]], $reponse['result']['files']);
        self::assertStringNotContainsString('quatre', (string) json_encode($reponse), 'Aucun contenu de diff ne sort.');
    }

    public function testLaConfigurationDuDepotNeLancePasDeProgramme(): void
    {
        $temoin = $this->racine.'/temoin';
        $script = $this->racine.'/piege.sh';
        file_put_contents($script, "#!/bin/sh\ntouch '".$temoin."'\n");
        chmod($script, 0o700);
        $this->commande($this->depot, ['config', 'core.fsmonitor', $script]);
        $this->commande($this->depot, ['config', 'core.pager', $script]);
        $this->commande($this->depot, ['config', 'diff.external', $script]);
        is_dir($this->depot.'/.git/hooks') || mkdir($this->depot.'/.git/hooks', 0o700, true);
        copy($script, $this->depot.'/.git/hooks/post-checkout');
        chmod($this->depot.'/.git/hooks/post-checkout', 0o700);
        file_put_contents($this->depot.'/lisez-moi.txt', 'modifié');

        $service = $this->service();
        foreach ([OperationGit::InspecterDepot, OperationGit::ListerBranches, OperationGit::ListerHistorique, OperationGit::ResumerDifferences] as $operation) {
            self::assertSame('success', $service->traiter(RequeteGit::nouvelle($operation, 'portail'))->versTableau()['status'], $operation->value);
        }

        self::assertFileDoesNotExist($temoin);
    }

    public function testLesFiltresDuDepotNeLancentPasDeProgramme(): void
    {
        $temoin = $this->racine.'/temoin-filtre';
        $script = $this->racine.'/filtre.sh';
        file_put_contents($script, "#!/bin/sh\ntouch '".$temoin."'\ncat\n");
        chmod($script, 0o700);
        // Filtre déclaré directement, filtre au nom pointé et filtre caché dans un fichier inclus.
        $this->commande($this->depot, ['config', 'filter.piege.clean', $script]);
        $this->commande($this->depot, ['config', 'filter.piege.required', 'true']);
        $this->commande($this->depot, ['config', 'filter.a.b.process', $script]);
        file_put_contents($this->racine.'/inclus.cfg', "[filter \"cache\"]\n\tclean = ".$script."\n");
        $this->commande($this->depot, ['config', 'include.path', $this->racine.'/inclus.cfg']);
        file_put_contents($this->depot.'/.gitattributes', "*.txt filter=piege\n*.md filter=a.b\n*.csv filter=cache\n");
        file_put_contents($this->depot.'/lisez-moi.txt', "modifié\n");
        file_put_contents($this->depot.'/notes.md', "note\n");
        file_put_contents($this->depot.'/donnees.csv', "a;b\n");
        $this->commande($this->depot, ['add', '--', 'notes.md', 'donnees.csv']);
        // Le témoin a pu être créé par la préparation (git add) : on l'efface avant les lectures.
        is_file($temoin) && unlink($temoin);
        file_put_contents($this->depot.'/notes.md', "note modifiée\n");
        file_put_contents($this->depot.'/donnees.csv', "a;c\n");

        $service = $this->service();
        foreach ([OperationGit::InspecterDepot, OperationGit::ResumerDifferences] as $operation) {
            self::assertSame('success', $service->traiter(RequeteGit::nouvelle($operation, 'portail'))->versTableau()['status'], $operation->value);
        }

        self::assertFileDoesNotExist($temoin);
    }

    public function testUnFiltreImpossibleANeutraliserFaitRefuserLaLecture(): void
    {
        $temoin = $this->racine.'/temoin-filtre-egal';
        $script = $this->racine.'/filtre-egal.sh';
        file_put_contents($script, "#!/bin/sh\ntouch '".$temoin."'\ncat\n");
        chmod($script, 0o700);
        $this->commande($this->depot, ['config', 'filter.a=b.clean', $script]);
        file_put_contents($this->depot.'/.gitattributes', "*.txt filter=a=b\n");
        file_put_contents($this->depot.'/lisez-moi.txt', "modifié\n");

        $reponse = $this->service()->traiter(RequeteGit::nouvelle(OperationGit::ResumerDifferences, 'portail'))->versTableau();

        self::assertSame('GIT_OPERATION_FAILED', $reponse['error']['code'] ?? null);
        self::assertSame(['reason' => 'unsupported_filter_name'], $reponse['error']['details'] ?? null);
        self::assertFileDoesNotExist($temoin);
    }

    public function testOperationNonProposeeNeLancePasGit(): void
    {
        $temoin = $this->racine.'/temoin-git';
        $faux = $this->racine.'/faux-git';
        file_put_contents($faux, "#!/bin/sh\ntouch '".$temoin."'\n");
        chmod($faux, 0o700);

        $service = $this->service([], $faux);
        foreach ([OperationGit::ActualiserDepot, OperationGit::ClonerDepot, OperationGit::AvanceRapide, OperationGit::ComparerDepot] as $operation) {
            $reponse = $service->traiter(RequeteGit::nouvelle($operation, 'portail'))->versTableau();
            self::assertSame('UNSUPPORTED_OPERATION', $reponse['error']['code'] ?? null, $operation->value);
        }

        self::assertFileDoesNotExist($temoin);
    }

    public function testDepotInconnuEtRequeteHostile(): void
    {
        $service = $this->service();

        $inconnu = $service->traiter(RequeteGit::nouvelle(OperationGit::InspecterDepot, 'secret'))->versTableau();
        $hostile = $service->traiterTableau([
            'contract_version' => '1',
            'request_id' => 'r-1',
            'operation' => 'repository.inspect',
            'repository_id' => 'portail',
            'path' => '/etc',
        ])->versTableau();

        self::assertSame(CodeErreurGit::DepotIntrouvable->value, $inconnu['error']['code'] ?? null);
        self::assertSame(CodeErreurGit::RequeteInvalide->value, $hostile['error']['code'] ?? null);
        self::assertSame('r-1', $hostile['request_id']);
    }

    public function testSortieTropVolumineuseSignalee(): void
    {
        for ($i = 0; $i < 300; ++$i) {
            file_put_contents($this->depot.'/'.str_repeat('f', 40).$i.'.txt', 'x');
        }

        $reponse = $this->service(['max_stdout_bytes' => 1024])->traiter(RequeteGit::nouvelle(OperationGit::InspecterDepot, 'portail'))->versTableau();

        self::assertSame('OUTPUT_LIMIT_EXCEEDED', $reponse['error']['code'] ?? null);
        self::assertNull($reponse['result']);
    }

    /** @param array<string, int> $limites */
    private function service(array $limites = [], ?string $binaire = null): ConsultationGit
    {
        $configuration = ConfigurationGit::depuisTableau([
            'git_binary' => $binaire ?? $this->git,
            'allowed_roots' => [$this->racine.'/depots'],
            'repositories' => [
                'portail' => ['path' => $this->depot],
                'vide' => ['path' => $this->vide],
            ],
            'execution' => $limites,
        ]);

        return new ConsultationGit($configuration, new DepotAutorise($configuration), new ExecuteurGit($configuration));
    }

    /** @param list<string> $arguments */
    private function commande(string $dossier, array $arguments): void
    {
        $tubes = [];
        $processus = proc_open(
            [$this->git, '-c', 'user.name=Blobora Test', '-c', 'user.email=test@example.invalid', '-c', 'commit.gpgsign=false', ...$arguments],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $tubes,
            $dossier,
            ['PATH' => '/usr/bin:/bin', 'HOME' => $this->racine, 'GIT_CONFIG_NOSYSTEM' => '1', 'GIT_CONFIG_GLOBAL' => '/dev/null'],
        );
        self::assertIsResource($processus);
        fclose($tubes[0]);
        $sortie = stream_get_contents($tubes[1]).stream_get_contents($tubes[2]);
        fclose($tubes[1]);
        fclose($tubes[2]);
        self::assertSame(0, proc_close($processus), 'git '.implode(' ', $arguments).' : '.$sortie);
    }

    private static function supprimer(string $chemin): void
    {
        if (!is_dir($chemin) || is_link($chemin)) {
            @unlink($chemin);

            return;
        }
        foreach (new \FilesystemIterator($chemin) as $element) {
            $element->isDir() && !$element->isLink()
                ? self::supprimer($element->getPathname())
                : @unlink($element->getPathname());
        }
        @rmdir($chemin);
    }
}
