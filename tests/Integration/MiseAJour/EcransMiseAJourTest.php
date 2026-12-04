<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\MiseAJour;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Infrastructure\Catalogue\PublicationArchives;
use Blobora\Core\Infrastructure\Catalogue\SignatureCatalogue;
use Blobora\Core\Infrastructure\Catalogue\SignatureModule;
use Blobora\Core\Infrastructure\Persistence\AuteursConfianceDepot;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;
use Blobora\Core\MiseAJour\Secours;
use Blobora\Tests\Support\BaseDeTest;
use Blobora\Tests\Support\PortailInstalle;

/** Écrans, droits et page de secours de la mise à jour (docs/specifications/mises-a-jour.md §8, §9, §14, §15). */
final class EcransMiseAJourTest extends PortailInstalle
{
    public function testConfirmationReserveeALAdministrateur(): void
    {
        $this->creerCompte('gestion', Role::Gestionnaire);
        $gestion = $this->navigateur();
        $gestion->connecter('gestion', self::MOT_DE_PASSE);
        self::assertSame(403, $gestion->get('/admin/parametres/modules/mise-a-jour')->statut());

        $admin = $this->navigateur();
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $page = $admin->get('/admin/parametres/modules/mise-a-jour');
        self::assertSame(200, $page->statut());
        self::assertStringContainsString('Avant de commencer', $page->corps());
        self::assertStringContainsString('Aucune nouvelle version du portail', $page->corps());
        self::assertStringNotContainsString('Lancer la mise à jour', $page->corps(), 'rien à installer : pas de bouton');

        // Lancer sans version installable : refusé, même avec le bon mot de passe.
        $refus = $admin->post('/admin/parametres/modules/mise-a-jour', ['mot_de_passe' => self::MOT_DE_PASSE], true, '/admin/parametres/modules/mise-a-jour');
        self::assertSame(422, $refus->statut());
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM mises_a_jour')->fetchColumn());
    }

    public function testOngletDisponiblesEtPlanDInstallation(): void
    {
        $annonce = $this->pdo->prepare('INSERT INTO catalogue_versions (composant, source, version, noyau, nouveautes, archive, sha256, taille, officiel, nom, description, dependances, verifie_le) VALUES (?, \'officiel\', ?, ?, \'\', ?, ?, ?, 1, ?, ?, ?, UTC_TIMESTAMP())');
        $annonce->execute(['dons', '1.0.0', '>=1.0 <99', 'https://exemple.org/blobora-dons-1.0.0.zip', str_repeat('a', 64), 1000, 'Dons', 'Dons et reçus fiscaux.', '{"caisse": ">=1.0"}']);
        $annonce->execute(['caisse', '9.9.9', '>=1.0 <99', 'https://exemple.org/blobora-caisse-9.9.9.zip', str_repeat('b', 64), 1000, 'Caisse', 'Encaissements.', null]);
        $admin = $this->navigateur();
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);

        $onglet = $admin->get('/admin/parametres/modules?filtre=disponibles');
        self::assertSame(200, $onglet->statut());
        self::assertStringContainsString('Dons et reçus fiscaux.', $onglet->corps());
        self::assertStringContainsString('/admin/parametres/modules/mise-a-jour?composants=dons', $onglet->corps());

        $plan = $admin->get('/admin/parametres/modules/mise-a-jour?composants=dons');
        self::assertSame(200, $plan->statut());
        self::assertStringContainsString('Installer un module', $plan->corps());
        self::assertStringContainsString('nouveau, version 1.0.0', $plan->corps());
        self::assertStringContainsString('nécessaire au module demandé', $plan->corps(), 'Caisse ajoutée comme dépendance');
        self::assertStringContainsString('name="composants" value="dons"', $plan->corps());
    }

    public function testLAvancementExigeLeJetonDeLOperation(): void
    {
        $navigateur = $this->navigateur();
        self::assertSame(400, $navigateur->postScript('/mise-a-jour/operation', ['operation' => '00000000-0000-4000-8000-000000000000'], [])->statut(), 'en-tête de la page exigé');
        $sansJeton = $navigateur->postScript('/mise-a-jour/operation', ['operation' => '00000000-0000-4000-8000-000000000000'], ['X-Blobora-Mise-A-Jour' => '1']);
        self::assertSame(403, $sansJeton->statut());
        self::assertSame('echec', json_decode($sansJeton->corps(), true)['statut']);
    }

    public function testMaintenancePendantUneOperation(): void
    {
        $uuid = '11111111-2222-4333-8444-555555555555';
        Secours::ecrireJson($this->racine->chemin.'/var/maintenance.json', ['uuid' => $uuid]);
        $page = $this->navigateur()->get('/connexion');
        self::assertSame(503, $page->statut());
        self::assertStringContainsString('/mise-a-jour/secours', $page->corps());
        self::assertStringContainsString($uuid, $page->corps());
        self::assertSame(200, $this->navigateur()->get('/sante')->statut(), 'supervision toujours servie');
        unlink($this->racine->chemin.'/var/maintenance.json');
        self::assertSame(200, $this->navigateur()->get('/connexion')->statut());
    }

    public function testPageDeSecours(): void
    {
        $racine = $this->racine->chemin;
        $uuid = '11111111-2222-4333-8444-555555555555';
        $dossier = $racine.'/var/mises-a-jour/'.$uuid;
        $jeton = 'jeton-de-test';
        Secours::ecrireJson($racine.'/var/mises-a-jour/en-cours.json', ['uuid' => $uuid]);
        Secours::ecrireJson($dossier.'/etat.json', ['format' => 1, 'uuid' => $uuid, 'statut' => 'en_cours', 'etape' => 'sauvegarder', 'jeton' => hash('sha256', $jeton),
            'formulaire' => 'f', 'plan' => ['core' => ['avant' => '1.19.0', 'apres' => '9.0.0']], 'entrees' => [], 'base_modifiee' => false, 'erreur' => null]);
        Secours::ecrireJson($racine.'/var/maintenance.json', ['uuid' => $uuid]);
        file_put_contents($racine.'/var/config.php', '<?php return '.var_export(['db' => BaseDeTest::configDb()], true).';');
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_COOKIE = [];
        $_POST = [];

        // Sans être reconnu : formulaire d'identification d'un administrateur.
        self::assertStringContainsString('identifiez-vous', $this->secours($racine));
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['identifiant' => self::ADMIN, 'mot_de_passe' => 'faux'];
        self::assertStringContainsString('incorrect', $this->secours($racine));

        // Navigateur qui a lancé l'opération : il peut l'annuler.
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_POST = [];
        $_COOKIE = [Secours::COOKIE_OPERATION => $jeton];
        self::assertStringContainsString('Annuler la mise à jour', $this->secours($racine));
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['action' => 'annuler', 'formulaire' => 'f'];
        self::assertStringContainsString('revenu à l&#039;état d&#039;avant', $this->secours($racine));
        self::assertFileDoesNotExist($racine.'/var/maintenance.json', 'le portail sort de maintenance');
        self::assertFileDoesNotExist($racine.'/var/mises-a-jour/en-cours.json');
        self::assertSame('annulee', Secours::lireJson($dossier.'/etat.json')['statut'] ?? null);
        $_COOKIE = [];
        $_POST = [];
        $_SERVER['REQUEST_METHOD'] = 'GET';
    }

    private function secours(string $racine): string
    {
        ob_start();
        Secours::executer($racine);

        return (string) ob_get_clean();
    }

    /** Une mise à jour réussie, encore réversible, telle que la laisse le moteur (etat.json, sauvegarde, historique). */
    private function operationReversible(): string
    {
        $racine = $this->racine->chemin;
        $uuid = '22222222-3333-4444-8555-666666666666';
        $max = fn (string $table): int => (int) $this->pdo->query('SELECT COALESCE(MAX(id), 0) FROM '.$table)->fetchColumn();
        Secours::ecrireJson($racine.'/var/mises-a-jour/'.$uuid.'/etat.json', [
            'format' => 1, 'uuid' => $uuid, 'type' => 'mise_a_jour', 'statut' => 'terminee', 'etape' => 'terminer', 'lancee_le' => gmdate('Y-m-d\TH:i:s\Z'),
            'plan' => ['core' => ['avant' => '1.21.0', 'apres' => '1.22.0']], 'remplacees' => [['chemin' => 'LICENSE-ESSAI', 'remplace' => true, 'installe' => true]],
            'reperes' => ['journal' => $max('journal'), 'mises_a_jour' => $max('mises_a_jour')],
        ]);
        @mkdir($racine.'/var/sauvegardes/'.$uuid.'/code', 0o777, true);
        file_put_contents($racine.'/var/sauvegardes/'.$uuid.'/code/LICENSE-ESSAI', 'ancienne licence');
        file_put_contents($racine.'/var/sauvegardes/'.$uuid.'/base.sql.gz', (string) gzencode("-- tables: \n"));
        $this->pdo->prepare("INSERT INTO mises_a_jour (uuid, type, statut, plan, lancee_le, terminee_le, sauvegarde, retour_possible_jusqu_au) VALUES (?, 'mise_a_jour', 'terminee', ?, UTC_TIMESTAMP(), UTC_TIMESTAMP(), ?, UTC_TIMESTAMP() + INTERVAL 7 DAY)")
            ->execute([$uuid, '{"core":{"avant":"1.21.0","apres":"1.22.0"}}', 'var/sauvegardes/'.$uuid]);

        return $uuid;
    }

    public function testRevenirALaVersionPrecedenteConfirmation(): void
    {
        $admin = $this->navigateur();
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $sansOperation = $admin->get('/admin/parametres/modules/mise-a-jour/retour');
        self::assertContains($sansOperation->statut(), [302, 303], 'rien à défaire : retour aux modules');

        $uuid = $this->operationReversible();
        $this->creerCompte('gestion', Role::Gestionnaire);
        $gestion = $this->navigateur();
        $gestion->connecter('gestion', self::MOT_DE_PASSE);
        self::assertSame(403, $gestion->get('/admin/parametres/modules/mise-a-jour/retour')->statut());

        $onglet = $admin->get('/admin/parametres/modules?filtre=mises_a_jour');
        self::assertStringContainsString('/admin/parametres/modules/mise-a-jour/retour', $onglet->corps());
        self::assertStringContainsString('Mise à jour vers Portail 1.22.0 terminée', $onglet->corps());

        $page = $admin->get('/admin/parametres/modules/mise-a-jour/retour');
        self::assertSame(200, $page->statut());
        self::assertStringContainsString('1.22.0 → <strong>1.21.0</strong>', $page->corps());
        self::assertStringContainsString('sera perdu', $page->corps());
        self::assertStringContainsString('name="operation" value="'.$uuid.'"', $page->corps());

        // Case à cocher, puis mot de passe : rien n'est lancé sans les deux.
        $sansCase = $admin->post('/admin/parametres/modules/mise-a-jour/retour', ['operation' => $uuid, 'mot_de_passe' => self::MOT_DE_PASSE], true, '/admin/parametres/modules/mise-a-jour/retour');
        self::assertSame(422, $sansCase->statut());
        self::assertStringContainsString('Cochez la case', $sansCase->corps());
        $mauvais = $admin->post('/admin/parametres/modules/mise-a-jour/retour', ['operation' => $uuid, 'confirmer' => '1', 'mot_de_passe' => 'faux'], true, '/admin/parametres/modules/mise-a-jour/retour');
        self::assertSame(422, $mauvais->statut());
        self::assertFileDoesNotExist($this->racine->chemin.'/var/mises-a-jour/en-cours.json');

        $lance = $admin->post('/admin/parametres/modules/mise-a-jour/retour', ['operation' => $uuid, 'confirmer' => '1', 'mot_de_passe' => self::MOT_DE_PASSE], true, '/admin/parametres/modules/mise-a-jour/retour');
        self::assertSame(303, $lance->statut());
        self::assertStringStartsWith('/admin/parametres/modules/mise-a-jour/', (string) $lance->entete('Location'));
        $operation = Secours::lireJson($this->racine->chemin.'/var/mises-a-jour/en-cours.json')['uuid'] ?? '';
        self::assertSame(['retour', $uuid], [Secours::lireJson($this->racine->chemin.'/var/mises-a-jour/'.$operation.'/etat.json')['type'] ?? null,
            Secours::lireJson($this->racine->chemin.'/var/mises-a-jour/'.$operation.'/etat.json')['origine'] ?? null]);
        Secours::liberer($this->racine->chemin);
    }

    public function testSauvegardesDansMaintenance(): void
    {
        $uuid = $this->operationReversible();
        $admin = $this->navigateur();
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $page = $admin->get('/admin/maintenance');
        self::assertStringContainsString('Sauvegardes de mise à jour', $page->corps());
        self::assertStringContainsString('/admin/maintenance/sauvegardes/'.$uuid.'/telecharger', $page->corps());

        $refus = $admin->post('/admin/maintenance/sauvegardes/'.$uuid.'/telecharger', ['mot_de_passe' => 'faux'], true, '/admin/maintenance');
        self::assertSame(422, $refus->statut());
        $base = $admin->post('/admin/maintenance/sauvegardes/'.$uuid.'/telecharger', ['mot_de_passe' => self::MOT_DE_PASSE], true, '/admin/maintenance');
        self::assertSame(200, $base->statut());
        self::assertSame('application/gzip', $base->entete('Content-Type'));
        self::assertStringContainsString('attachment', (string) $base->entete('Content-Disposition'));
        self::assertSame($this->racine->chemin.'/var/sauvegardes/'.$uuid.'/base.sql.gz', $base->cheminFichier());
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM journal WHERE type_evenement = 'sauvegarde_telechargee' AND entite_code = '{$uuid}'")->fetchColumn());

        $sansCase = $admin->post('/admin/maintenance/sauvegardes/'.$uuid.'/supprimer', [], true, '/admin/maintenance');
        self::assertContains($sansCase->statut(), [302, 303]);
        self::assertDirectoryExists($this->racine->chemin.'/var/sauvegardes/'.$uuid);
        $admin->post('/admin/maintenance/sauvegardes/'.$uuid.'/supprimer', ['confirmer' => '1'], true, '/admin/maintenance');
        self::assertDirectoryDoesNotExist($this->racine->chemin.'/var/sauvegardes/'.$uuid);
        self::assertNull($this->pdo->query("SELECT retour_possible_jusqu_au FROM mises_a_jour WHERE uuid = '{$uuid}'")->fetchColumn() ?: null);
        self::assertSame(404, $admin->post('/admin/maintenance/sauvegardes/'.$uuid.'/telecharger', ['mot_de_passe' => self::MOT_DE_PASSE], true, '/admin/maintenance')->statut());
    }

    public function testAjouterUnModuleParTeleversement(): void
    {
        $this->creerCompte('gestion', Role::Gestionnaire);
        $gestion = $this->navigateur();
        $gestion->connecter('gestion', self::MOT_DE_PASSE);
        self::assertSame(403, $gestion->get('/admin/parametres/modules/ajouter')->statut());

        $admin = $this->navigateur();
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        self::assertStringContainsString('/admin/parametres/modules/ajouter', $admin->get('/admin/parametres/modules?filtre=mises_a_jour')->corps());
        $formulaire = $admin->get('/admin/parametres/modules/ajouter');
        self::assertSame(200, $formulaire->statut());
        self::assertStringContainsString('enctype="multipart/form-data"', $formulaire->corps());

        $dossier = $this->racine->chemin.'/essai-televersement';
        @mkdir($dossier, 0o777, true);
        file_put_contents($dossier.'/texte.zip', 'pas une archive');
        $refus = $admin->televerser('/admin/parametres/modules/ajouter', [], ['archive' => $dossier.'/texte.zip'], '/admin/parametres/modules/ajouter');
        self::assertSame(422, $refus->statut());
        self::assertStringContainsString('n&#039;est pas une archive .zip', $refus->corps());

        // Archive d'un module d'un autre auteur, signée par une clé approuvée.
        $cle = SignatureCatalogue::generer('phrase de test assez longue');
        $connexion = new Connexion(BaseDeTest::dsn(), BaseDeTest::utilisateur(), BaseDeTest::motDePasse());
        $eric = (new UtilisateurDepot($connexion))->parId($this->idDe(self::ADMIN));
        self::assertNotNull($eric);
        (new AuteursConfianceDepot($connexion, new JournalWriter($connexion)))->ajouter('La Rustine', $cle['cle_publique'], $eric);
        $source = $dossier.'/construction/relais';
        foreach ([
            'module.json' => json_encode(['id' => 'relais', 'version' => '0.1.0', 'nom' => 'Relais', 'description' => 'Module d\'essai d\'un autre auteur.', 'icone' => 'icone.svg',
                'auteur' => ['nom' => 'La Rustine'], 'licence' => 'AGPL-3.0-or-later', 'noyau' => '>=1.0 <99', 'contrat' => 1, 'espace_de_noms' => 'Rustine\\Relais\\']),
            'src/Module.php' => '<?php namespace Rustine\Relais; final class Module extends \Blobora\Core\Kernel\Module\ModuleAbstrait {}',
            'icone.svg' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48"><circle cx="24" cy="24" r="20"/></svg>',
        ] as $chemin => $contenu) {
            @mkdir(\dirname($source.'/'.$chemin), 0o777, true);
            file_put_contents($source.'/'.$chemin, (string) $contenu);
        }
        file_put_contents($source.'/'.SignatureModule::FICHIER, SignatureModule::signer($source, 'relais', '0.1.0', $cle['fichier'], 'phrase de test assez longue'));
        PublicationArchives::compresser($source, $dossier.'/relais.zip');

        $analyse = $admin->televerser('/admin/parametres/modules/ajouter', [], ['archive' => $dossier.'/relais.zip'], '/admin/parametres/modules/ajouter');
        self::assertSame(200, $analyse->statut());
        self::assertStringContainsString('Module de La Rustine, auteur de confiance', $analyse->corps());
        self::assertStringContainsString(SignatureCatalogue::empreinte($cle['cle_publique']), $analyse->corps());
        self::assertStringContainsString('name="comprends"', $analyse->corps());
        self::assertSame(1, preg_match('/name="archive" value="([0-9a-f]{32})"/', $analyse->corps(), $m));

        $sansCase = $admin->post('/admin/parametres/modules/ajouter/confirmer', ['archive' => $m[1], 'mot_de_passe' => self::MOT_DE_PASSE], true, '/admin/parametres/modules/ajouter');
        self::assertSame(422, $sansCase->statut());
        $mauvais = $admin->post('/admin/parametres/modules/ajouter/confirmer', ['archive' => $m[1], 'comprends' => '1', 'mot_de_passe' => 'faux'], true, '/admin/parametres/modules/ajouter');
        self::assertSame(422, $mauvais->statut());
        $lance = $admin->post('/admin/parametres/modules/ajouter/confirmer', ['archive' => $m[1], 'comprends' => '1', 'mot_de_passe' => self::MOT_DE_PASSE], true, '/admin/parametres/modules/ajouter');
        self::assertSame(303, $lance->statut());
        $operation = Secours::lireJson($this->racine->chemin.'/var/mises-a-jour/en-cours.json')['uuid'] ?? '';
        $etat = Secours::lireJson($this->racine->chemin.'/var/mises-a-jour/'.$operation.'/etat.json') ?? [];
        self::assertSame('televersement', $etat['type'] ?? null);
        self::assertTrue($etat['plan']['relais']['tiers'] ?? false);
        self::assertFileExists($this->racine->chemin.'/var/mises-a-jour/'.$operation.'/composants/relais/archive.zip');
        Secours::liberer($this->racine->chemin);
    }
}
