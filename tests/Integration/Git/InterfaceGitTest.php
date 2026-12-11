<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Git;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;
use Blobora\Modules\Git\Domain\CodeErreurGit;
use Blobora\Modules\Git\Domain\OperationGit;
use Blobora\Modules\Git\Domain\RequeteGit;
use Blobora\Modules\Git\Infrastructure\VerrouDepot;
use Blobora\Modules\Git\Module as ModuleGit;
use Blobora\Modules\Git\Service\AccesGit;
use Blobora\Tests\Support\Navigateur;
use Blobora\Tests\Support\PortailInstalle;

/**
 * GIT-01C — pages de consultation, permissions, journal et verrou, sur un vrai dépôt.
 *
 * Le binaire Git déclaré est un script témoin qui note chaque lancement avant de
 * passer la main au vrai Git : un refus doit laisser ce témoin vide.
 */
final class InterfaceGitTest extends PortailInstalle
{
    private string $dossier;

    private string $depot;

    private string $temoin;

    private string $git;

    /** @return list<ModuleGit> */
    protected function modulesInstalles(): array
    {
        return [new ModuleGit()];
    }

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
        parent::setUp();
        $this->creerCompte('contributeur', Role::Contributeur);
        $this->creerCompte('gestionnaire', Role::Gestionnaire);

        $this->dossier = (string) realpath(sys_get_temp_dir()).'/blobora-interface-git-'.bin2hex(random_bytes(6));
        $this->depot = $this->dossier.'/depots/portail';
        $this->temoin = $this->dossier.'/lancements.txt';
        mkdir($this->depot, 0o700, true);
        $this->commande(['init', '--quiet', '--initial-branch=main']);
        file_put_contents($this->depot.'/<img src=x onerror=alert(1)>.txt', "un\n");
        $this->commande(['add', '.']);
        $this->commande(['-c', 'user.name=Eve <b>', '-c', 'user.email=eve@exemple.test', 'commit', '--quiet', '-m', '<script>alert("sujet")</script>']);
        $this->commande(['branch', '<svg/onload=alert(2)>']);
        file_put_contents($this->depot.'/<img src=x onerror=alert(1)>.txt', "un\ndeux\n");

        $espion = $this->dossier.'/git-espion';
        file_put_contents($espion, "#!/bin/sh\necho lancement >> ".escapeshellarg($this->temoin)."\nexec ".escapeshellarg($git).' "$@"'."\n");
        chmod($espion, 0o700);
        $this->configurer([
            'git_binary' => $espion,
            'allowed_roots' => [$this->dossier.'/depots'],
            'repositories' => ['portail' => ['path' => $this->depot]],
        ]);
    }

    protected function tearDown(): void
    {
        putenv('BLOBORA_GIT_CONFIG');
        if (isset($this->dossier) && is_dir($this->dossier)) {
            exec('rm -rf '.escapeshellarg($this->dossier));
        }
        parent::tearDown();
    }

    /** @param array<string, mixed> $valeurs */
    private function configurer(array $valeurs): void
    {
        $fichier = $this->dossier.'/git-config.php';
        file_put_contents($fichier, '<?php return '.var_export($valeurs, true).';');
        chmod($fichier, 0o600);
        putenv('BLOBORA_GIT_CONFIG='.$fichier);
    }

    /** @param list<string> $arguments */
    private function commande(array $arguments): void
    {
        exec(escapeshellarg($this->git).' -C '.escapeshellarg($this->depot).' -c user.name=Test -c user.email=test@exemple.test '.implode(' ', array_map('escapeshellarg', $arguments)).' 2>&1', $sortie, $code);
        self::assertSame(0, $code, implode("\n", $sortie));
    }

    private function connecte(string $identifiant, string $environnement = 'recette'): Navigateur
    {
        $navigateur = new Navigateur($this->racine->chemin, $this->modulesInstalles(), '192.0.2.40', ['PORTAIL_ENVIRONNEMENT' => $environnement]);
        $navigateur->connecter($identifiant, self::MOT_DE_PASSE);

        return $navigateur;
    }

    private function lancements(): int
    {
        return is_file($this->temoin) ? \count(file($this->temoin) ?: []) : 0;
    }

    /** @return list<array{type_evenement: string, entite_code: ?string, contexte: array<string, mixed>, utilisateur_id: ?int}> */
    private function journal(): array
    {
        $lignes = $this->pdo->query("SELECT type_evenement, entite_code, contexte, utilisateur_id FROM journal WHERE entite_type = 'git.depot' ORDER BY id")->fetchAll(\PDO::FETCH_ASSOC);

        return array_map(static fn (array $l): array => [
            'type_evenement' => (string) $l['type_evenement'],
            'entite_code' => null === $l['entite_code'] ? null : (string) $l['entite_code'],
            'contexte' => json_decode((string) $l['contexte'], true, 8, JSON_THROW_ON_ERROR),
            'utilisateur_id' => null === $l['utilisateur_id'] ? null : (int) $l['utilisateur_id'],
        ], $lignes);
    }

    public function testLAdministrateurConsulteChaqueVueDuDepot(): void
    {
        $admin = $this->connecte(self::ADMIN);

        $liste = $admin->get('/git');
        self::assertSame(200, $liste->statut());
        self::assertStringContainsString('href="/git/depots/portail"', $liste->corps());
        self::assertStringContainsString('Disponible', $liste->corps());

        $etat = $admin->get('/git/depots/portail');
        self::assertSame(200, $etat->statut());
        self::assertStringContainsString('<code>main</code>', $etat->corps());
        self::assertStringContainsString('Modifiée', $etat->corps());

        $branches = $admin->get('/git/depots/portail?vue=branches')->corps();
        self::assertStringContainsString('&lt;svg/onload=alert(2)&gt;', $branches);
        self::assertStringNotContainsString('<svg/onload', $branches);

        $historique = $admin->get('/git/depots/portail?vue=historique')->corps();
        self::assertStringContainsString('&lt;script&gt;alert(&quot;sujet&quot;)&lt;/script&gt;', $historique);
        self::assertStringNotContainsString('<script>alert', $historique);
        self::assertStringNotContainsString('eve@exemple.test', $historique, 'pas d’adresse électronique');

        $modifications = $admin->get('/git/depots/portail?vue=modifications')->corps();
        self::assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;.txt', $modifications);
        self::assertStringNotContainsString('<img src=x', $modifications);
        self::assertStringContainsString('+1', $modifications);

        $inconnue = $admin->get('/git/depots/portail?vue=../../etc');
        self::assertSame(200, $inconnue->statut(), 'onglet inconnu : retour à l’état');
        self::assertStringContainsString('<code>main</code>', $inconnue->corps());

        foreach ([$liste, $etat] as $page) {
            self::assertStringNotContainsString($this->dossier, $page->corps(), 'aucun chemin absolu dans la page');
        }
    }

    public function testChaqueConsultationEstJournaliseeSansChemin(): void
    {
        $admin = $this->connecte(self::ADMIN);
        $admin->get('/git');
        $admin->get('/git/depots/portail?vue=historique');
        $admin->get('/git/depots/inconnu');

        $journal = $this->journal();
        self::assertCount(3, $journal);
        self::assertSame(['git.consultation', 'git.consultation', 'git.consultation'], array_column($journal, 'type_evenement'));
        self::assertSame($this->idDe(self::ADMIN), $journal[0]['utilisateur_id']);
        self::assertSame('repository.list', $journal[0]['contexte']['operation']);
        self::assertNull($journal[0]['entite_code']);

        $historique = $journal[1]['contexte'];
        self::assertSame('portail', $journal[1]['entite_code']);
        self::assertSame('history.list', $historique['operation']);
        self::assertSame('portail', $historique['repository_id']);
        self::assertSame('recette', $historique['environment']);
        self::assertSame('success', $historique['status']);
        self::assertIsInt($historique['duration_ms']);
        self::assertMatchesRegularExpression('/^portal-[0-9a-f]{16}$/', $historique['request_id']);

        self::assertSame('REPOSITORY_NOT_FOUND', $journal[2]['contexte']['error_code']);
        self::assertSame('error', $journal[2]['contexte']['status']);

        $brut = (string) $this->pdo->query("SELECT GROUP_CONCAT(CONCAT_WS('|', entite_code, commentaire, contexte)) FROM journal WHERE entite_type = 'git.depot'")->fetchColumn();
        self::assertStringNotContainsString($this->dossier, $brut, 'aucun chemin absolu dans le journal');
        self::assertStringNotContainsString('script', $brut, 'aucun contenu du dépôt dans le journal');
    }

    public function testSansPermissionAucunProcessusGitNeDemarre(): void
    {
        foreach (['contributeur', 'gestionnaire'] as $identifiant) {
            $navigateur = $this->connecte($identifiant);
            foreach (['/git', '/git/depots/portail', '/git/depots/portail?vue=historique', '/git/diagnostic'] as $uri) {
                self::assertSame(403, $navigateur->get($uri)->statut(), $identifiant.' '.$uri);
            }
            self::assertStringNotContainsString('href="/git"', $navigateur->get('/')->corps(), 'menu filtré');
        }
        $anonyme = new Navigateur($this->racine->chemin, $this->modulesInstalles(), '192.0.2.42', ['PORTAIL_ENVIRONNEMENT' => 'recette']);
        self::assertSame(302, $anonyme->get('/git')->statut(), 'non connecté : redirection vers la connexion');

        // Le service revérifie la permission, même appelé hors d'une route.
        $kernel = (new Navigateur($this->racine->chemin, $this->modulesInstalles(), '192.0.2.41', ['PORTAIL_ENVIRONNEMENT' => 'recette']))->kernel();
        $kernel->demarrer();
        $acces = $kernel->conteneur()->get(AccesGit::class);
        $contributeur = $kernel->conteneur()->get(UtilisateurDepot::class)->parId($this->idDe('contributeur'));
        self::assertInstanceOf(Utilisateur::class, $contributeur);
        $reponse = $acces->consulter($contributeur, RequeteGit::nouvelle(OperationGit::InspecterDepot, 'portail'));
        self::assertSame(CodeErreurGit::OperationInterdite, $reponse->codeErreur());
        self::assertSame(CodeErreurGit::OperationInterdite, $acces->consulter(null, RequeteGit::nouvelle(OperationGit::ListerDepots))->codeErreur());

        self::assertSame(0, $this->lancements(), 'aucun lancement de Git sans permission');
        $refus = array_values(array_filter($this->journal(), static fn (array $l): bool => 'OPERATION_FORBIDDEN' === ($l['contexte']['error_code'] ?? null)));
        self::assertCount(2, $refus, 'les refus sont journalisés');
    }

    public function testUnDepotInconnuOuMalFormeNeLancePasGit(): void
    {
        $admin = $this->connecte(self::ADMIN);
        $inconnu = $admin->get('/git/depots/inconnu');
        self::assertSame(404, $inconnu->statut());
        self::assertStringContainsString('Ce dépôt n’est pas déclaré sur ce serveur.', $inconnu->corps());
        self::assertSame(404, $admin->get('/git/depots/..%2F..%2Fetc')->statut());
        self::assertSame(404, $admin->get('/git/depots/Portail')->statut());
        self::assertSame(0, $this->lancements());
    }

    public function testUnDepotVerrouilleEnEcritureFaitAttendrePuisRenoncer(): void
    {
        $admin = $this->connecte(self::ADMIN);
        $verrou = new VerrouDepot($this->racine->chemin.'/var/git/verrous');
        $page = $verrou->enEcriture('portail', static fn () => $admin->get('/git/depots/portail'));

        self::assertSame(200, $page->statut());
        self::assertStringContainsString('L’opération a dépassé le délai autorisé.', $page->corps());
        self::assertStringContainsString('Vous pouvez réessayer dans un instant.', $page->corps());
        self::assertStringContainsString('repository_locked', $page->corps(), 'raison visible de l’administrateur (git.diagnostiquer)');
        self::assertSame(0, $this->lancements(), 'Git n’est pas lancé tant que le dépôt est verrouillé');
        $contexte = $this->journal()[0]['contexte'];
        self::assertSame('OPERATION_TIMEOUT', $contexte['error_code']);
        self::assertSame('repository_locked', $contexte['reason']);

        self::assertStringContainsString('<code>main</code>', $admin->get('/git/depots/portail')->corps(), 'verrou relâché : la lecture passe');
    }

    public function testUneConfigurationAbsenteEstSignaleeSansErreurServeur(): void
    {
        putenv('BLOBORA_GIT_CONFIG');
        $admin = $this->connecte(self::ADMIN);

        $liste = $admin->get('/git');
        self::assertSame(200, $liste->statut());
        self::assertStringContainsString('Git est indisponible sur ce serveur.', $liste->corps());

        $diagnostic = $admin->get('/git/diagnostic');
        self::assertSame(200, $diagnostic->statut());
        self::assertStringContainsString('Configuration du module Git absente ou chemin non absolu.', $diagnostic->corps());
        self::assertSame('configuration_invalid', $this->journal()[0]['contexte']['reason']);
    }

    public function testLeDiagnosticListeLaDisponibiliteDesDepots(): void
    {
        $admin = $this->connecte(self::ADMIN);
        $page = $admin->get('/git/diagnostic');
        self::assertSame(200, $page->statut());
        self::assertStringContainsString('La configuration du serveur est valide.', $page->corps());
        self::assertStringContainsString('portail', $page->corps());
        self::assertStringNotContainsString($this->dossier, $page->corps());
        self::assertSame('git.diagnostic', $this->journal()[0]['type_evenement']);
    }

    public function testLeModuleNEstPasChargeEnProduction(): void
    {
        $admin = $this->connecte(self::ADMIN, 'production');
        self::assertSame(404, $admin->get('/git')->statut());
        self::assertSame(0, $this->lancements());
    }
}
