<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration\Noyau;

use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\JournalWriter;
use PortailAsso\Core\Infrastructure\Persistence\ParametreDepot;
use PortailAsso\Core\Infrastructure\Persistence\UtilisateurDepot;
use PortailAsso\Core\Kernel\Kernel;
use PortailAsso\Tests\Support\Navigateur;
use PortailAsso\Tests\Support\PortailInstalle;

/** ACCEPTANCE_TESTS 4.1 à 4.4 et 4.9 — journal et paramètres. */
final class JournalTest extends PortailInstalle
{
    private function kernel(): Kernel
    {
        $kernel = $this->navigateur()->kernel();
        $kernel->demarrer();

        return $kernel;
    }

    private function admin(): Navigateur
    {
        $nav = $this->navigateur();
        $nav->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $nav->get('/admin/utilisateurs');

        return $nav;
    }

    public function testEcritureCompleteDansLaTransaction(): void
    {
        $kernel = $this->kernel();
        $connexion = $kernel->conteneur()->get(Connexion::class);
        $writer = $kernel->conteneur()->get(JournalWriter::class);
        $auteur = $kernel->conteneur()->get(UtilisateurDepot::class)->parId($this->idDe(self::ADMIN));
        $avant = (int) $this->pdo->query('SELECT COUNT(*) FROM journal')->fetchColumn();

        $connexion->transaction(static fn () => $writer->ecrire($auteur, 'stock.objet', 'modification', [
            'entite_id' => 123, 'entite_code' => 'VELO-000123', 'champ' => 'etat',
            'ancienne' => 'bon', 'nouvelle' => 'a_reparer', 'commentaire' => 'Chaîne cassée', 'contexte' => ['ip' => 'test'],
        ]));

        $ligne = $this->pdo->query('SELECT * FROM journal ORDER BY id DESC LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
        self::assertIsArray($ligne);
        self::assertSame($avant + 1, (int) $this->pdo->query('SELECT COUNT(*) FROM journal')->fetchColumn());
        self::assertSame((string) $this->idDe(self::ADMIN), (string) $ligne['utilisateur_id']);
        self::assertSame(['stock.objet', '123', 'VELO-000123', 'modification', 'etat', 'bon', 'a_reparer', 'Chaîne cassée'], [
            $ligne['entite_type'], (string) $ligne['entite_id'], $ligne['entite_code'], $ligne['type_evenement'],
            $ligne['champ'], $ligne['ancienne_valeur'], $ligne['nouvelle_valeur'], $ligne['commentaire'],
        ]);
        self::assertSame(['ip' => 'test'], json_decode((string) $ligne['contexte'], true));
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\.\d{3}$/', (string) $ligne['le']);

        try {
            $connexion->transaction(static function () use ($writer, $auteur): void {
                $writer->ecrire($auteur, 'stock.objet', 'creation', ['entite_id' => 124]);
                throw new \RuntimeException('opération annulée');
            });
        } catch (\RuntimeException) {
        }
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM journal WHERE entite_id = 124')->fetchColumn(), 'annulée avec l\'opération');

        $this->expectException(\LogicException::class);
        $writer->ecrire($auteur, 'stock.objet', 'creation');
    }

    public function testAucuneModificationNiSuppressionDuJournalDansLeCode(): void
    {
        $fautifs = [];
        $fichiers = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(\dirname(__DIR__, 3).'/src', \FilesystemIterator::SKIP_DOTS));
        foreach ($fichiers as $fichier) {
            if ('php' !== $fichier->getExtension()) {
                continue;
            }
            $code = (string) file_get_contents($fichier->getPathname());
            if (1 === preg_match('/\b(UPDATE\s+`?journal`?\b|DELETE\s+FROM\s+`?journal`?\b|TRUNCATE\s+(TABLE\s+)?`?journal`?\b|DROP\s+TABLE\s+`?journal`?\b)/i', $code)) {
                $fautifs[] = $fichier->getPathname();
            }
        }
        self::assertSame([], $fautifs);
    }

    /**
     * Le portail fonctionne avec un compte SQL qui n'a sur le journal que SELECT et
     * INSERT : la preuve qu'aucune opération n'y modifie ni n'y efface de ligne.
     */
    public function testFonctionneAvecUnCompteSqlSansUpdateNiDeleteSurLeJournal(): void
    {
        $compte = 'portail_ajout_seul';
        $motDePasse = 'essai-'.bin2hex(random_bytes(6));
        try {
            $this->pdo->exec("DROP USER IF EXISTS '{$compte}'@'%'");
            $this->pdo->exec("CREATE USER '{$compte}'@'%' IDENTIFIED BY '{$motDePasse}'");
            $base = (string) $this->pdo->query('SELECT DATABASE()')->fetchColumn();
            foreach ($this->pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN) as $table) {
                $droits = 'journal' === $table ? 'SELECT, INSERT' : 'SELECT, INSERT, UPDATE, DELETE';
                $this->pdo->exec("GRANT {$droits} ON `{$base}`.`{$table}` TO '{$compte}'@'%'");
            }
        } catch (\PDOException $e) {
            self::markTestSkipped('Le compte SQL de test ne peut pas créer d\'utilisateur : '.$e->getMessage());
        }

        try {
            $env = ['PORTAIL_DB_UTILISATEUR' => $compte, 'PORTAIL_DB_MOT_DE_PASSE' => $motDePasse];
            $admin = new Navigateur($this->racine->chemin, [], '192.0.2.30', $env);
            self::assertSame(303, $admin->connecter(self::ADMIN, self::MOT_DE_PASSE)->statut());
            $admin->get('/admin/utilisateurs');
            self::assertSame(303, $admin->post('/admin/utilisateurs', [
                'identifiant' => 'sophie', 'nom_affiche' => 'Sophie', 'email' => '', 'role' => 'benevole',
                'mot_de_passe' => 'provisoire 2026 !', 'confirmation' => 'provisoire 2026 !',
            ])->statut());
            $id = $this->idDe('sophie');
            $admin->get('/admin/utilisateurs/'.$id);
            self::assertSame(303, $admin->post('/admin/utilisateurs/'.$id, ['nom_affiche' => 'Sophie M.', 'email' => '', 'role' => 'gestionnaire', 'version' => '1'], true, '/admin/utilisateurs/'.$id)->statut());
            self::assertSame(303, $admin->post('/admin/utilisateurs/'.$id.'/desactiver', [], true, '/admin/utilisateurs/'.$id)->statut());
            $admin->get('/admin/parametres');
            self::assertSame(303, $admin->post('/admin/parametres', ['association' => 'LeT', 'session_duree' => '7j'], true, '/admin/parametres')->statut());
            self::assertSame(303, $admin->post('/deconnexion', [], true, '/')->statut());

            $types = $this->pdo->query('SELECT DISTINCT type_evenement FROM journal')->fetchAll(\PDO::FETCH_COLUMN);
            foreach (['connexion', 'creation', 'modification', 'desactivation', 'deconnexion'] as $type) {
                self::assertContains($type, $types);
            }
        } finally {
            $this->pdo->exec("DROP USER IF EXISTS '{$compte}'@'%'");
        }
    }

    public function testHistoriqueLisibleDuPlusRecentAuPlusAncien(): void
    {
        $admin = $this->admin();
        $admin->post('/admin/utilisateurs', [
            'identifiant' => 'sophie', 'nom_affiche' => 'Sophie', 'email' => 'sophie@example.org', 'role' => 'benevole',
            'mot_de_passe' => 'provisoire 2026 !', 'confirmation' => 'provisoire 2026 !',
        ]);
        $id = $this->idDe('sophie');
        $admin->get('/admin/utilisateurs/'.$id);
        $admin->post('/admin/utilisateurs/'.$id, ['nom_affiche' => 'Sophie', 'email' => 'sophie.m@example.org', 'role' => 'gestionnaire', 'version' => '1'], true, '/admin/utilisateurs/'.$id);

        $page = $admin->get('/journal/utilisateur/'.$id);
        self::assertSame(200, $page->statut());
        $texte = (string) preg_replace('/\s+/', ' ', strip_tags($page->corps()));
        self::assertStringContainsString('Eric — Modification · rôle : benevole → gestionnaire', $texte);
        self::assertStringContainsString('Eric — Modification · e-mail (donnée personnelle, valeur non conservée)', $texte);
        self::assertLessThan(strpos($texte, 'Création'), strpos($texte, 'Modification'), 'le plus récent en premier');

        $contenu = implode(' ', $this->pdo->query("SELECT CONCAT_WS(' ', ancienne_valeur, nouvelle_valeur, commentaire, contexte) FROM journal")->fetchAll(\PDO::FETCH_COLUMN));
        self::assertStringNotContainsString('sophie@example.org', $contenu, 'données personnelles non recopiées dans le journal');
        self::assertStringNotContainsString('sophie.m@example.org', $contenu);

        self::assertStringContainsString('benevole → gestionnaire', $admin->get('/admin/utilisateurs/'.$id)->corps(), 'historique sur la fiche');
        self::assertSame(404, $admin->get('/journal/Utilisateur/'.$id)->statut());
    }

    public function testJournalDAdministrationFiltresPaginationEtDroits(): void
    {
        $this->creerCompte('gaelle', Role::Gestionnaire);
        $gestionnaire = $this->navigateur(ip: '192.0.2.40');
        $gestionnaire->connecter('gaelle', self::MOT_DE_PASSE);
        self::assertSame(403, $gestionnaire->get('/admin/journal')->statut());
        self::assertSame(403, $gestionnaire->get('/journal/utilisateur/1')->statut());

        $insertion = $this->pdo->prepare("INSERT INTO journal (le, utilisateur_id, entite_type, entite_id, type_evenement) VALUES (?, NULL, 'stock.objet', ?, 'creation')");
        for ($i = 1; $i <= 60; ++$i) {
            $insertion->execute(['2026-01-15 10:00:00.000', $i]);
        }

        $admin = $this->admin();
        $tout = $admin->get('/admin/journal');
        self::assertSame(200, $tout->statut());
        self::assertStringContainsString('Page 1 sur 2', $tout->corps());
        self::assertSame(50, substr_count($tout->corps(), 'class="journal__ligne"'));

        $periode = $admin->get('/admin/journal?du=2026-01-15&au=2026-01-15&page=2');
        self::assertStringContainsString('60 événement(s).', $periode->corps());
        self::assertSame(10, substr_count($periode->corps(), 'class="journal__ligne"'));
        self::assertStringContainsString('du=2026-01-15&amp;au=2026-01-15&amp;page=1', $periode->corps(), 'les filtres suivent la pagination');
        self::assertStringContainsString('0 événement(s).', $admin->get('/admin/journal?au=2026-01-14')->corps());

        $connexions = $admin->get('/admin/journal?type=connexion');
        self::assertStringContainsString('2 événement(s).', $connexions->corps(), 'gaelle et eric');
        $parAuteur = $admin->get('/admin/journal?type=connexion&utilisateur='.$this->idDe('gaelle'));
        self::assertStringContainsString('1 événement(s).', $parAuteur->corps());
        $parEntite = $admin->get('/admin/journal?entite=utilisateur');
        self::assertStringNotContainsString('60 événement(s).', $parEntite->corps());
        self::assertStringContainsString('Gaelle — Connexion', (string) preg_replace('/\s+/', ' ', strip_tags($parAuteur->corps())));
    }

    public function testParametresJournalisesEtReservesALAdministrateur(): void
    {
        $this->creerCompte('gaelle', Role::Gestionnaire);
        $gestionnaire = $this->navigateur(ip: '192.0.2.40');
        $gestionnaire->connecter('gaelle', self::MOT_DE_PASSE);
        self::assertSame(403, $gestionnaire->get('/admin/parametres')->statut());

        $admin = $this->admin();
        $admin->get('/admin/parametres');
        $admin->post('/admin/parametres', ['association' => 'Léognan en transition', 'session_duree' => '12h'], true, '/admin/parametres');
        $admin->post('/admin/parametres', ['association' => 'Léognan en transition', 'session_duree' => '12h'], true, '/admin/parametres');

        $lignes = $this->pdo->query("SELECT champ, ancienne_valeur, nouvelle_valeur, utilisateur_id FROM journal WHERE entite_type = 'parametre' AND champ = 'session.duree'")->fetchAll(\PDO::FETCH_ASSOC);
        self::assertCount(1, $lignes, 'une seule ligne : la seconde soumission ne change rien');
        self::assertSame(['session.duree', 'illimitee', '12h', (string) $this->idDe(self::ADMIN)], array_map('strval', array_values($lignes[0])));

        // Lecture mise en cache : une seule requête pour plusieurs lectures.
        $depot = $this->kernel()->conteneur()->get(ParametreDepot::class);
        self::assertSame('12h', $depot->lire('session.duree'));
        $this->pdo->exec("UPDATE parametres SET valeur = '\"30j\"' WHERE cle = 'session.duree'");
        self::assertSame('12h', $depot->lire('session.duree'), 'valeur servie par le cache');

        $cles = $this->pdo->query('SELECT cle FROM parametres')->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($cles as $cle) {
            self::assertDoesNotMatchRegularExpression('/mot_de_passe|password|secret|db\./', (string) $cle, 'aucun secret dans parametres');
        }
    }
}
