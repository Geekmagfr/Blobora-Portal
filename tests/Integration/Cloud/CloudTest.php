<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Cloud;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Modules\Cloud\Domain\GalerieWidgets;
use Blobora\Modules\Cloud\Module as ModuleCloud;
use Blobora\Tests\Support\Navigateur;
use Blobora\Tests\Support\PortailInstalle;

/** CLD-02/03 — route privée, UI commune Launcher et parcours de plein écran. */
final class CloudTest extends PortailInstalle
{
    /** @return list<ModuleCloud> */
    protected function modulesInstalles(): array
    {
        return [new ModuleCloud()];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerCompte('contributeur', Role::Contributeur);
        $this->creerCompte('lecteur', Role::Lecteur);
    }

    private function connecte(string $identifiant): Navigateur
    {
        $navigateur = $this->navigateur();
        $navigateur->connecter($identifiant, self::MOT_DE_PASSE);

        return $navigateur;
    }

    /**
     * Envoie un appel JSON avec une session navigateur indépendante.
     *
     * @param array<string, mixed>|null $donnees
     */
    private function apiJson(Navigateur $navigateur, string $methode, string $uri, ?array $donnees = null, bool $avecCsrf = true, ?string $jetonCsrf = null): Response
    {
        $parties = parse_url($uri);
        $query = [];
        if (isset($parties['query'])) {
            parse_str($parties['query'], $query);
        }
        $entetes = ['host' => 'portail.test', 'accept' => 'application/json'];
        if (null !== $donnees) {
            $entetes['content-type'] = 'application/json';
        }
        if ($avecCsrf) {
            $jeton = $jetonCsrf ?? $navigateur->jeton();
            if (null === $jetonCsrf) {
                $page = $navigateur->get('/cloud')->corps();
                if (1 === preg_match('/data-csrf="([a-f0-9]{64})"/', $page, $correspondance)) {
                    $jeton = $correspondance[1];
                }
            }
            $entetes['x-csrf-token'] = $jeton;
        }
        $corps = null === $donnees ? '' : json_encode($donnees, JSON_THROW_ON_ERROR);
        $requete = new Request(
            $methode,
            Request::normaliserChemin((string) ($parties['path'] ?? '/')),
            $query,
            [],
            $entetes,
            $navigateur->cookies,
            [],
            ['REMOTE_ADDR' => $navigateur->ip],
            $corps,
        );
        $kernel = $navigateur->kernel();
        $reponse = $kernel->handle($requete);
        $kernel->terminer();

        return $reponse;
    }

    public function testLaMaquetteEstPriveeEtAccessibleAvecLaPermissionCloud(): void
    {
        self::assertSame(302, $this->navigateur()->get('/cloud')->statut(), 'une personne non connectée est redirigée vers la connexion');

        $lecteur = $this->connecte('lecteur');
        self::assertSame(403, $lecteur->get('/cloud')->statut(), 'le rôle Lecteur ne reçoit pas cloud.acceder');
        self::assertStringNotContainsString('href="/cloud"', $lecteur->get('/')->corps(), 'le menu est filtré selon la permission');

        $contributeur = $this->connecte('contributeur');
        $page = $contributeur->get('/cloud');
        self::assertSame(200, $page->statut());
        self::assertStringContainsString('Auto Cloud', $page->corps());
        self::assertStringContainsString('Poste de travail', $page->corps());
        self::assertStringContainsString('Interface de l’autoradio', $page->corps());
        self::assertStringContainsString('Simuler l’ordinateur de bord', $page->corps());
        self::assertStringContainsString('Paramètres Cloud', $page->corps());
        self::assertStringContainsString('href="/cloud/autoradio"', $page->corps());
        self::assertStringContainsString('href="/cloud/parametres"', $page->corps());
        self::assertStringContainsString('data-cloud-workbench', $page->corps());
        self::assertStringNotContainsString('data-cloud-creer-session', $page->corps());
        self::assertStringContainsString('/assets/js/cloud/workbench.js', $page->corps());
        self::assertStringContainsString('Console d’échanges', $page->corps());

        $mode = $contributeur->get('/cloud/autoradio');
        self::assertSame(200, $mode->statut());
        self::assertStringContainsString('/assets/cloud/launcher-prototype/index.html', $mode->corps());

        $parametres = $contributeur->get('/cloud/parametres');
        self::assertSame(200, $parametres->statut());
        self::assertStringContainsString('Launcher', $parametres->corps());
        self::assertStringContainsString('Companion', $parametres->corps());
        self::assertStringContainsString('À préciser', $parametres->corps());

        self::assertSame(403, $lecteur->get('/cloud/autoradio')->statut());
        self::assertSame(403, $lecteur->get('/cloud/parametres')->statut());

        $csp = (string) $page->entete('Content-Security-Policy');
        self::assertStringContainsString("'nonce-", $csp);
        self::assertStringContainsString('/assets/css/cloud/workbench.css', $page->corps());
    }

    public function testHorlogeDuServeurPourLaMaquetteLauncher(): void
    {
        self::assertSame(403, $this->apiJson($this->connecte('lecteur'), 'GET', '/cloud/api/v1/clock', null, false)->statut(), 'le rôle Lecteur ne reçoit pas cloud.acceder');

        $reponse = $this->apiJson($this->connecte('contributeur'), 'GET', '/cloud/api/v1/clock', null, false);
        self::assertSame(200, $reponse->statut());
        self::assertSame('private, no-store', $reponse->entete('Cache-Control'));
        $horloge = json_decode($reponse->corps(), true, 4, JSON_THROW_ON_ERROR);
        self::assertMatchesRegularExpression('/^\d{2}:\d{2}$/', $horloge['time']);
        self::assertMatchesRegularExpression('/^\p{Lu}\p{Ll}+ · mode (jour|nuit)$/u', $horloge['date']);
        self::assertGreaterThanOrEqual(1000, $horloge['nextRefreshMs']);
        self::assertLessThanOrEqual(60000, $horloge['nextRefreshMs']);
    }

    public function testLaMaquetteDistribueeChargeSesWidgetsSansClipsPioneer(): void
    {
        $dossier = dirname(__DIR__, 3).'/public/assets/cloud/launcher-prototype/';
        $page = (string) file_get_contents($dossier.'index.html');
        foreach (['pioneer-oel-local.js', 'pioneer-oel.js', 'stereo-vu-meter.js', 'vendor/howler-2.2.4.min.js', 'pioneer-oel.css', 'stereo-vu-meter.css'] as $ressource) {
            self::assertStringContainsString($ressource, $page);
            self::assertFileExists($dossier.$ressource);
        }
        self::assertStringContainsString("fetch('/cloud/api/v1/clock'", $page, 'l’heure vient de la route Portal');
        self::assertLessThan(strpos($page, 'src="pioneer-oel.js"'), strpos($page, 'src="pioneer-oel-local.js"'), 'la source locale est déclarée avant le widget');
        self::assertSame([], glob($dossier.'*.lkd') ?: [], 'aucun clip Pioneer n’est distribué');
        self::assertFileDoesNotExist($dossier.'pioneer-oel-clips.json');
    }

    public function testLaGalerieDesWidgetsPresenteUneCarteParWidgetSurLePosteDeTravail(): void
    {
        $page = $this->connecte('contributeur')->get('/cloud');
        self::assertSame(200, $page->statut());
        $corps = $page->corps();
        self::assertStringContainsString('data-workbench-panel="widget-gallery"', $corps);
        self::assertStringContainsString('data-arranger-item="widget-gallery"', $corps, 'la galerie se range avec l’organiseur');
        self::assertStringContainsString('Galerie des widgets', $corps);
        self::assertStringContainsString('/assets/js/cloud/demo-widgets.js', $corps);
        self::assertStringContainsString('/assets/js/cloud/galerie-widgets.js', $corps);
        self::assertMatchesRegularExpression('#data-vitrine-src="/assets/cloud/launcher-prototype/index\.html[^"]*"#', $corps);
        foreach (GalerieWidgets::types() as $type) {
            self::assertStringContainsString('data-gallery-card="'.$type.'"', $corps);
            self::assertStringContainsString('/assets/cloud/vitrine/'.$type.'.webp', $corps);
            self::assertStringContainsString('/assets/cloud/vitrine/'.$type.'-fixe.webp', $corps);
        }
        self::assertSame(count(GalerieWidgets::types()), substr_count($corps, 'data-gallery-card='), 'une carte lançable par widget, sans bouton Essayer dédié');
        self::assertStringNotContainsString('data-gallery-try', $corps, 'le clic sur la vignette lance le widget');
        self::assertStringContainsString('media="(prefers-reduced-motion: reduce)"', $corps, 'image fixe en mouvement réduit');
        self::assertStringContainsString('data-gallery-thumbs', $corps, 'les vignettes peuvent être mises en pause');
        self::assertStringContainsString('Données véhicule (6)', $corps);
        self::assertStringNotContainsString('data-gallery-filter="misc"', $corps, 'catégorie vide masquée');
        self::assertStringContainsString('figer ou libérer l’orientation', $corps);
        self::assertStringContainsString('Maj + Entrée', $corps);
    }

    public function testSessionPartageeEntreDeuxAppareilsEtCommandesIdempotentes(): void
    {
        $controle = $this->connecte('contributeur');
        $creation = $this->apiJson($controle, 'POST', '/cloud/api/v1/simulator/sessions', []);
        self::assertSame(201, $creation->statut());
        self::assertSame('private, no-store', $creation->entete('Cache-Control'));
        $initial = json_decode($creation->corps(), true, 16, JSON_THROW_ON_ERROR);
        self::assertSame(1, $initial['protocolVersion']);
        self::assertSame(0, $initial['revision']);
        self::assertSame('SIMULATED', $initial['state']['origin']);
        $id = $initial['sessionId'];

        $autoradio = $this->connecte('contributeur');
        $lecture = $this->apiJson($autoradio, 'GET', '/cloud/api/v1/simulator/sessions/'.$id.'/state');
        self::assertSame(200, $lecture->statut());
        self::assertSame('private, no-store', $lecture->entete('Cache-Control'));
        $pageAutoradio = $autoradio->get('/cloud/simulateur/'.$id.'/autoradio');
        self::assertSame(200, $pageAutoradio->statut());
        self::assertStringContainsString('Interface de l’autoradio', $pageAutoradio->corps());
        self::assertStringContainsString('data-sim-mode="autoradio"', $pageAutoradio->corps());

        $commande = [
            'protocolVersion' => 1,
            'sessionId' => $id,
            'commandId' => '00000000-0000-4000-8000-000000000001',
            'baseRevision' => 0,
            'type' => 'setSpeed',
            'value' => 42,
        ];
        $miseAJour = $this->apiJson($controle, 'POST', '/cloud/api/v1/simulator/sessions/'.$id.'/commands', $commande);
        self::assertSame(200, $miseAJour->statut());
        $instantane = json_decode($miseAJour->corps(), true, 16, JSON_THROW_ON_ERROR);
        self::assertSame(1, $instantane['revision']);
        self::assertSame(42, $instantane['state']['speedKph']);
        self::assertSame('SIMULATED', $instantane['state']['origin']);

        $snapshotSecondAppareil = $this->apiJson($autoradio, 'GET', '/cloud/api/v1/simulator/sessions/'.$id.'/state?afterRevision=0');
        self::assertSame(200, $snapshotSecondAppareil->statut());
        self::assertSame(1, json_decode($snapshotSecondAppareil->corps(), true, 16, JSON_THROW_ON_ERROR)['revision']);

        $rejeu = $this->apiJson($controle, 'POST', '/cloud/api/v1/simulator/sessions/'.$id.'/commands', $commande);
        self::assertSame(200, $rejeu->statut());
        self::assertSame($miseAJour->corps(), $rejeu->corps(), 'un commandId rejoué renvoie le résultat initial');

        $perimee = $commande;
        $perimee['commandId'] = '00000000-0000-4000-8000-000000000002';
        $perimee['value'] = 99;
        $conflit = $this->apiJson($controle, 'POST', '/cloud/api/v1/simulator/sessions/'.$id.'/commands', $perimee);
        self::assertSame(409, $conflit->statut());
        self::assertSame('CONFLICT', json_decode($conflit->corps(), true, 16, JSON_THROW_ON_ERROR)['code']);

        $sansJeton = $this->apiJson($controle, 'POST', '/cloud/api/v1/simulator/sessions/'.$id.'/commands', $commande, false);
        self::assertSame(404, $sansJeton->statut());
        self::assertSame('ACCESS_DENIED', json_decode($sansJeton->corps(), true, 16, JSON_THROW_ON_ERROR)['code']);

        $sansChangement = $this->apiJson($autoradio, 'GET', '/cloud/api/v1/simulator/sessions/'.$id.'/state?afterRevision=1');
        self::assertSame(204, $sansChangement->statut());
        self::assertSame('private, no-store', $sansChangement->entete('Cache-Control'));
    }

    public function testSessionPriveeEntreComptesEtCommandesStrictementBornees(): void
    {
        $this->creerCompte('autre_contributeur', Role::Contributeur);
        $controle = $this->connecte('contributeur');
        $creation = $this->apiJson($controle, 'POST', '/cloud/api/v1/simulator/sessions', []);
        $id = json_decode($creation->corps(), true, 16, JSON_THROW_ON_ERROR)['sessionId'];

        $autreCompte = $this->connecte('autre_contributeur');
        $lecture = $this->apiJson($autreCompte, 'GET', '/cloud/api/v1/simulator/sessions/'.$id.'/state');
        self::assertSame(404, $lecture->statut(), 'une session privée reste indétectable pour un autre compte');

        $lecteur = $this->connecte('lecteur');
        $sansPermission = $this->apiJson($lecteur, 'GET', '/cloud/api/v1/simulator/sessions/'.$id.'/state');
        self::assertSame(404, $sansPermission->statut());
        self::assertSame('ACCESS_DENIED', json_decode($sansPermission->corps(), true, 16, JSON_THROW_ON_ERROR)['code']);

        $commande = [
            'protocolVersion' => 1,
            'sessionId' => $id,
            'commandId' => '00000000-0000-4000-8000-000000000003',
            'baseRevision' => 0,
            'type' => 'setSpeed',
            'value' => 251,
        ];
        $invalide = $this->apiJson($controle, 'POST', '/cloud/api/v1/simulator/sessions/'.$id.'/commands', $commande);
        self::assertSame(400, $invalide->statut());
        self::assertSame('INVALID_INPUT', json_decode($invalide->corps(), true, 16, JSON_THROW_ON_ERROR)['code']);

        $extra = $commande;
        $extra['commandId'] = '00000000-0000-4000-8000-000000000004';
        $extra['value'] = 1;
        $extra['unexpected'] = true;
        $schemaStrict = $this->apiJson($controle, 'POST', '/cloud/api/v1/simulator/sessions/'.$id.'/commands', $extra);
        self::assertSame(400, $schemaStrict->statut());

        $tropGrand = $this->apiJson($controle, 'POST', '/cloud/api/v1/simulator/sessions/'.$id.'/commands', ['padding' => str_repeat('x', 5000)]);
        self::assertSame(413, $tropGrand->statut());
    }

    public function testCommandeSetDriveLieeVitesseRegimeRapport(): void
    {
        $controle = $this->connecte('contributeur');
        $creation = $this->apiJson($controle, 'POST', '/cloud/api/v1/simulator/sessions', []);
        $id = json_decode($creation->corps(), true, 16, JSON_THROW_ON_ERROR)['sessionId'];
        $url = '/cloud/api/v1/simulator/sessions/'.$id.'/commands';
        $commande = [
            'protocolVersion' => 1,
            'sessionId' => $id,
            'commandId' => '00000000-0000-4000-8000-000000000101',
            'baseRevision' => 0,
            'type' => 'setDrive',
            'value' => ['speedKph' => 130, 'rpm' => 2806, 'gear' => 5, 'gearMode' => 'auto', 'driveStatus' => 'coupled'],
        ];
        $reponse = $this->apiJson($controle, 'POST', $url, $commande);
        self::assertSame(200, $reponse->statut());
        $etat = json_decode($reponse->corps(), true, 16, JSON_THROW_ON_ERROR)['state'];
        self::assertSame(130, $etat['speedKph']);
        self::assertSame(2806, $etat['rpm']);
        self::assertSame(5, $etat['gear']);
        self::assertSame('auto', $etat['gearMode']);
        self::assertSame('coupled', $etat['driveStatus']);
        self::assertSame('SIMULATED', $etat['origin']);

        $rejeu = $this->apiJson($controle, 'POST', $url, $commande);
        self::assertSame($reponse->corps(), $rejeu->corps(), 'un setDrive rejoué renvoie le résultat initial');

        $marcheArriere = $commande;
        $marcheArriere['commandId'] = '00000000-0000-4000-8000-000000000102';
        $marcheArriere['baseRevision'] = 1;
        $marcheArriere['value'] = ['speedKph' => 12, 'rpm' => null, 'gear' => 'R', 'gearMode' => 'manual'];
        $reponse = $this->apiJson($controle, 'POST', $url, $marcheArriere);
        self::assertSame(200, $reponse->statut());
        $etat = json_decode($reponse->corps(), true, 16, JSON_THROW_ON_ERROR)['state'];
        self::assertNull($etat['rpm'], 'un régime inconnu reste inconnu, jamais 0');
        self::assertSame('R', $etat['gear']);
        self::assertArrayNotHasKey('driveStatus', $etat);

        $perimee = $commande;
        $perimee['commandId'] = '00000000-0000-4000-8000-000000000103';
        self::assertSame(409, $this->apiJson($controle, 'POST', $url, $perimee)->statut());

        $invalides = [
            'rapport hors énumération' => ['speedKph' => 10, 'rpm' => 900, 'gear' => 9, 'gearMode' => 'auto'],
            'rapport texte' => ['speedKph' => 10, 'rpm' => 900, 'gear' => '3', 'gearMode' => 'auto'],
            'vitesse hors bornes' => ['speedKph' => 401, 'rpm' => 900, 'gear' => 5, 'gearMode' => 'auto'],
            'régime hors bornes' => ['speedKph' => 10, 'rpm' => 12001, 'gear' => 1, 'gearMode' => 'auto'],
            'mode inconnu' => ['speedKph' => 10, 'rpm' => 900, 'gear' => 1, 'gearMode' => 'sport'],
            'état inconnu' => ['speedKph' => 10, 'rpm' => 900, 'gear' => 1, 'gearMode' => 'auto', 'driveStatus' => 'drift'],
            'clé inattendue' => ['speedKph' => 10, 'rpm' => 900, 'gear' => 1, 'gearMode' => 'auto', 'throttle' => 100],
            'champ manquant' => ['speedKph' => 10, 'gear' => 1, 'gearMode' => 'auto'],
            'valeur non objet' => 42,
        ];
        $numero = 110;
        foreach ($invalides as $cas => $valeur) {
            $invalide = $commande;
            $invalide['commandId'] = sprintf('00000000-0000-4000-8000-%012d', ++$numero);
            $invalide['baseRevision'] = 2;
            $invalide['value'] = $valeur;
            $reponse = $this->apiJson($controle, 'POST', $url, $invalide);
            self::assertSame(400, $reponse->statut(), $cas);
            self::assertSame('INVALID_INPUT', json_decode($reponse->corps(), true, 16, JSON_THROW_ON_ERROR)['code'], $cas);
        }

        $reset = ['protocolVersion' => 1, 'sessionId' => $id, 'commandId' => '00000000-0000-4000-8000-000000000199', 'baseRevision' => 2, 'type' => 'reset'];
        $etat = json_decode($this->apiJson($controle, 'POST', $url, $reset)->corps(), true, 16, JSON_THROW_ON_ERROR)['state'];
        self::assertArrayNotHasKey('gear', $etat, 'la réinitialisation efface l’état de conduite');
    }

    public function testSessionExpireEtLimiteLesCommandes(): void
    {
        $navigateur = $this->connecte('contributeur');
        $page = $navigateur->get('/cloud')->corps();
        self::assertSame(1, preg_match('/data-csrf="([a-f0-9]{64})"/', $page, $correspondance));
        self::assertArrayHasKey(1, $correspondance);
        $jeton = $correspondance[1];

        $creation = $this->apiJson($navigateur, 'POST', '/cloud/api/v1/simulator/sessions', [], true, $jeton);
        self::assertSame(201, $creation->statut());
        $etatInitial = json_decode($creation->corps(), true, 16, JSON_THROW_ON_ERROR);
        $idExpire = $etatInitial['sessionId'];
        $expirationInitiale = new \DateTimeImmutable($etatInitial['expiresAt'], new \DateTimeZone('UTC'));
        $secondesAvantExpiration = $expirationInitiale->getTimestamp() - time();
        self::assertGreaterThan(13 * 60, $secondesAvantExpiration);
        self::assertLessThan(16 * 60, $secondesAvantExpiration);
        $this->pdo->prepare('UPDATE cloud_simulator_sessions SET expires_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 SECOND) WHERE session_id = :id')
            ->execute(['id' => $idExpire]);
        $expiree = $this->apiJson($navigateur, 'GET', '/cloud/api/v1/simulator/sessions/'.$idExpire.'/state', null, true, $jeton);
        self::assertSame(404, $expiree->statut());

        $creationBorne = $this->apiJson($navigateur, 'POST', '/cloud/api/v1/simulator/sessions', [], true, $jeton);
        $etatBorne = json_decode($creationBorne->corps(), true, 16, JSON_THROW_ON_ERROR);
        $idBorne = $etatBorne['sessionId'];
        $this->pdo->prepare('UPDATE cloud_simulator_sessions SET created_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 239 MINUTE) WHERE session_id = :id')
            ->execute(['id' => $idBorne]);
        $commandeBorne = [
            'protocolVersion' => 1,
            'sessionId' => $idBorne,
            'commandId' => '00000000-0000-4000-8000-000000000099',
            'baseRevision' => 0,
            'type' => 'setSpeed',
            'value' => 1,
        ];
        $reponseBorne = $this->apiJson($navigateur, 'POST', '/cloud/api/v1/simulator/sessions/'.$idBorne.'/commands', $commandeBorne, true, $jeton);
        self::assertSame(200, $reponseBorne->statut());
        $instantaneBorne = json_decode($reponseBorne->corps(), true, 16, JSON_THROW_ON_ERROR);
        $secondesAvantPlafond = (new \DateTimeImmutable($instantaneBorne['expiresAt'], new \DateTimeZone('UTC')))->getTimestamp() - time();
        self::assertGreaterThan(0, $secondesAvantPlafond);
        self::assertLessThan(120, $secondesAvantPlafond);

        $creation = $this->apiJson($navigateur, 'POST', '/cloud/api/v1/simulator/sessions', [], true, $jeton);
        self::assertSame(201, $creation->statut());
        $id = json_decode($creation->corps(), true, 16, JSON_THROW_ON_ERROR)['sessionId'];
        for ($index = 0; $index < 10; ++$index) {
            $commande = [
                'protocolVersion' => 1,
                'sessionId' => $id,
                'commandId' => sprintf('00000000-0000-4000-8000-%012d', 100 + $index),
                'baseRevision' => $index,
                'type' => 'setSpeed',
                'value' => $index,
            ];
            $reponse = $this->apiJson($navigateur, 'POST', '/cloud/api/v1/simulator/sessions/'.$id.'/commands', $commande, true, $jeton);
            self::assertSame(200, $reponse->statut());
            // Fige les événements dans la fenêtre glissante sans attendre l'horloge réelle du test.
            $this->pdo->prepare('UPDATE cloud_simulator_commands SET created_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL 1 SECOND) WHERE session_id = :id')
                ->execute(['id' => $id]);
        }

        $commande['commandId'] = '00000000-0000-4000-8000-000000000111';
        $commande['baseRevision'] = 10;
        $limitee = $this->apiJson($navigateur, 'POST', '/cloud/api/v1/simulator/sessions/'.$id.'/commands', $commande, true, $jeton);
        self::assertSame(429, $limitee->statut());
        self::assertSame('UNAVAILABLE', json_decode($limitee->corps(), true, 16, JSON_THROW_ON_ERROR)['code']);
    }
}
