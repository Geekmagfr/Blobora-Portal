<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Noyau;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Kernel\Console\Console;
use Blobora\Core\Taches\Planificateur;
use Blobora\Tests\Support\Navigateur;
use Blobora\Tests\Support\PortailInstalle;

/** ACCEPTANCE_TESTS 4.10 et 4.11 — tâches planifiées, cron, jeton. */
final class TachesTest extends PortailInstalle
{
    private function admin(): Navigateur
    {
        $nav = $this->navigateur();
        $nav->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $nav->get('/admin/maintenance');
        // La connexion d'un administrateur a déclenché le mode paresseux : on repart de zéro.
        $this->pdo->exec('DELETE FROM taches_executions');

        return $nav;
    }

    private function genererJeton(Navigateur $admin): string
    {
        $page = $admin->post('/admin/maintenance/jeton-cron', [], true, '/admin/maintenance');
        self::assertSame(200, $page->statut());
        self::assertSame('no-store', $page->entete('Cache-Control'));
        self::assertSame(1, preg_match('#https?://portail\.test/cron/([a-f0-9]{64})#', $page->corps(), $m));

        return $m[1];
    }

    /** @return array<string, int> nom => nombre d'exécutions */
    private function executions(?string $declencheur = null): array
    {
        $sql = 'SELECT nom, COUNT(*) FROM taches_executions'.(null === $declencheur ? '' : ' WHERE declencheur = '.$this->pdo->quote($declencheur)).' GROUP BY nom ORDER BY nom';

        return array_map('intval', $this->pdo->query($sql)->fetchAll(\PDO::FETCH_KEY_PAIR));
    }

    public function testJetonAfficheUneFoisEtAdresseCron(): void
    {
        $anonyme = $this->navigateur(ip: '192.0.2.50');
        $faux = str_repeat('a', 64);
        self::assertSame(404, $anonyme->get('/cron/'.$faux)->statut(), 'aucun jeton configuré');

        $admin = $this->admin();
        $jeton = $this->genererJeton($admin);
        self::assertSame(hash('sha256', $jeton), json_decode((string) $this->pdo->query("SELECT valeur FROM parametres WHERE cle = 'cron.jeton_hash'")->fetchColumn()));
        self::assertStringNotContainsString($jeton, $admin->get('/admin/maintenance')->corps(), 'plus jamais affiché');

        self::assertSame(404, $anonyme->get('/cron/'.$faux)->statut());
        $reponse = $anonyme->get('/cron/'.$jeton);
        self::assertSame(200, $reponse->statut());
        self::assertStringContainsString('core.purge_sessions : faite', $reponse->corps());
        self::assertSame(['core.courriels' => 1, 'core.evenements' => 1, 'core.jetons.purger' => 1, 'core.maintenance' => 1,
            'core.mises_a_jour.historique' => 1, 'core.modules.versions' => 1, 'core.purge_corbeille' => 1, 'core.purge_sessions' => 1, 'core.purge_tentatives' => 1], $this->executions('web'));
        self::assertSame(['ok'], $this->pdo->query('SELECT DISTINCT resultat FROM taches_executions')->fetchAll(\PDO::FETCH_COLUMN));

        self::assertStringContainsString('pas_due', $anonyme->get('/cron/'.$jeton)->corps());
        self::assertSame(['core.courriels' => 1, 'core.evenements' => 1, 'core.jetons.purger' => 1, 'core.maintenance' => 1,
            'core.mises_a_jour.historique' => 1, 'core.modules.versions' => 1, 'core.purge_corbeille' => 1, 'core.purge_sessions' => 1, 'core.purge_tentatives' => 1], $this->executions(), 'tâches non dues : rien de relancé');

        // Le jeton n'apparaît ni dans le journal ni dans les journaux techniques.
        $journal = implode(' ', $this->pdo->query("SELECT CONCAT_WS(' ', entite_code, ancienne_valeur, nouvelle_valeur, commentaire, contexte) FROM journal")->fetchAll(\PDO::FETCH_COLUMN));
        self::assertStringNotContainsString($jeton, $journal);
        self::assertStringNotContainsString(hash('sha256', $jeton), $journal);
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM journal WHERE champ = 'cron.jeton_hash'")->fetchColumn(), 'le changement est tracé, sans valeur');
        foreach (glob($this->racine->chemin.'/var/logs/*') ?: [] as $log) {
            self::assertStringNotContainsString($jeton, (string) file_get_contents($log), basename($log));
        }

        $nouveau = $this->genererJeton($admin);
        self::assertNotSame($jeton, $nouveau);
        self::assertSame(404, $anonyme->get('/cron/'.$jeton)->statut(), 'l\'ancien jeton ne fonctionne plus');
    }

    public function testVerrouEmpecheDeuxExecutionsSimultanees(): void
    {
        $jeton = $this->genererJeton($this->admin());
        self::assertSame(1, (int) $this->pdo->query("SELECT GET_LOCK('".Planificateur::VERROU."', 0)")->fetchColumn());
        try {
            self::assertSame(409, $this->navigateur()->get('/cron/'.$jeton)->statut());
            self::assertSame([], $this->executions());
        } finally {
            $this->pdo->query("SELECT RELEASE_LOCK('".Planificateur::VERROU."')");
        }
        self::assertSame(200, $this->navigateur()->get('/cron/'.$jeton)->statut());
    }

    public function testCommandeConsoleEtBoutonAdministrateur(): void
    {
        $sortie = fopen('php://memory', 'w+');
        $erreur = fopen('php://memory', 'w+');
        self::assertIsResource($sortie);
        self::assertIsResource($erreur);
        $code = (new Console($this->navigateur()->kernel(), $sortie, $erreur))->executer(['taches']);
        rewind($sortie);
        self::assertSame(0, $code);
        self::assertStringContainsString('[faite] core.purge_sessions', (string) stream_get_contents($sortie));
        self::assertSame(['core.courriels' => 1, 'core.evenements' => 1, 'core.jetons.purger' => 1, 'core.maintenance' => 1,
            'core.mises_a_jour.historique' => 1, 'core.modules.versions' => 1, 'core.purge_corbeille' => 1, 'core.purge_sessions' => 1, 'core.purge_tentatives' => 1], $this->executions('cron'));

        $admin = $this->admin();
        $reponse = $admin->post('/admin/maintenance/taches', [], true, '/admin/maintenance');
        self::assertSame(303, $reponse->statut());
        self::assertSame(['core.courriels' => 1, 'core.evenements' => 1, 'core.jetons.purger' => 1, 'core.maintenance' => 1,
            'core.mises_a_jour.historique' => 1, 'core.modules.versions' => 1, 'core.purge_corbeille' => 1, 'core.purge_sessions' => 1, 'core.purge_tentatives' => 1], $this->executions('admin'), 'forcé même si non dû');
        $page = $admin->get('/admin/maintenance');
        self::assertStringContainsString('9 tâche(s) exécutée(s).', $page->corps());
        self::assertStringContainsString('lancé à la main', $page->corps());
        self::assertStringContainsString('Aucune session à supprimer.', $page->corps(), 'compte rendu rédigé');
        self::assertStringContainsString('<span aria-hidden="true">🔑</span> Sessions fermées', $page->corps(), 'icône et libellé de la tâche');
        // Résumé dans les Paramètres généraux, lien vers le détail.
        $sommaire = $admin->get('/admin/parametres')->corps();
        self::assertStringContainsString('href="/admin/maintenance#taches"', $sommaire);
        self::assertStringNotContainsString('bin/console taches', $sommaire, 'détail technique dans Maintenance seulement');
        self::assertStringContainsString('bin/console taches', $page->corps());
    }

    public function testPurgeDesSessionsEtTentativesAnciennes(): void
    {
        $id = $this->idDe(self::ADMIN);
        $session = $this->pdo->prepare('INSERT INTO sessions (utilisateur_id, jeton_hash, jeton_csrf, cree_le, derniere_activite_le, revoquee_le) VALUES (?, ?, REPEAT("0", 64), ?, ?, ?)');
        $session->execute([$id, hash('sha256', 'vieille'), '2025-01-01 00:00:00', '2025-01-01 00:00:00', '2025-01-02 00:00:00']);
        $session->execute([$id, hash('sha256', 'recente'), '2025-01-01 00:00:00', '2025-01-01 00:00:00', gmdate('Y-m-d H:i:s', time() - 86400)]);
        $this->pdo->exec("INSERT INTO tentatives_connexion (identifiant, ip, reussie, le) VALUES ('x', INET6_ATON('192.0.2.1'), 0, '2025-01-01 00:00:00')");

        $kernel = $this->navigateur()->kernel();
        $kernel->demarrer();
        $kernel->conteneur()->get(Planificateur::class)->executer('admin', true);

        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM sessions WHERE jeton_hash = '".hash('sha256', 'vieille')."'")->fetchColumn());
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM sessions WHERE jeton_hash = '".hash('sha256', 'recente')."'")->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM tentatives_connexion WHERE le < '2025-02-01'")->fetchColumn());
    }

    public function testModeParesseuxALaConnexionDUnGestionnaire(): void
    {
        $this->creerCompte('bernard', Role::Contributeur);
        $this->creerCompte('gaelle', Role::Gestionnaire);
        $this->pdo->exec('DELETE FROM taches_executions');

        $this->navigateur(ip: '192.0.2.60')->connecter('bernard', self::MOT_DE_PASSE);
        self::assertSame([], $this->executions(), 'un bénévole ne déclenche rien');

        $this->navigateur(ip: '192.0.2.61')->connecter('gaelle', self::MOT_DE_PASSE);
        self::assertSame(['core.evenements' => 1, 'core.jetons.purger' => 1, 'core.maintenance' => 1,
            'core.mises_a_jour.historique' => 1, 'core.purge_corbeille' => 1, 'core.purge_sessions' => 1, 'core.purge_tentatives' => 1], $this->executions('connexion'), 'pas de tâche réseau à la connexion (core.modules.versions)');

        $this->navigateur(ip: '192.0.2.62')->connecter('gaelle', self::MOT_DE_PASSE);
        self::assertSame(7, array_sum($this->executions()), 'pas de nouvelle exécution moins de 24 h après');

        $this->pdo->exec('UPDATE taches_executions SET debut_le = debut_le - INTERVAL 25 HOUR');
        $this->navigateur(ip: '192.0.2.63')->connecter('gaelle', self::MOT_DE_PASSE);
        self::assertSame(14, array_sum($this->executions()), 'plus de 24 h sans exécution : relancées');
    }
}
