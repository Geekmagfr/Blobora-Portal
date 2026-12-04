<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Noyau;

use Blobora\Core\Domain\Courriel\Courriel;
use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Infrastructure\Courriel\TransportEnregistre;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Service\Courriels;
use Blobora\Core\Service\ReglagesCourriels;
use Blobora\Tests\Support\Navigateur;
use Blobora\Tests\Support\PortailInstalle;

/**
 * Phase 54 — courriels du noyau (ADR 0042) : réglages de l'administrateur avec
 * mot de passe chiffré, boîte d'envoi dans la transaction métier, réessais,
 * abandon, test, et page réservée à l'administrateur.
 */
final class CourrielsTest extends PortailInstalle
{
    private const SECRET = 'mot-de-passe-smtp-tres-secret';

    protected function tearDown(): void
    {
        TransportEnregistre::$erreur = null;
        parent::tearDown();
    }

    private function admin(): Navigateur
    {
        $this->pdo->exec("UPDATE utilisateurs SET email = 'eric@exemple.fr' WHERE identifiant = 'eric'");
        $nav = $this->navigateur(ip: '192.0.2.54');
        $nav->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $nav->oublierJeton();

        return $nav;
    }

    private function kernel(): Kernel
    {
        $kernel = $this->navigateur()->kernel();
        $kernel->demarrer();

        return $kernel;
    }

    /** @return list<array<string, mixed>> */
    private function envoyes(): array
    {
        return TransportEnregistre::lire($this->racine->chemin.'/var/courriels-sortants.jsonl');
    }

    private function activer(Navigateur $admin): void
    {
        $reponse = $admin->post('/admin/parametres/courriels', [
            'actif' => '1', 'expediteur' => 'portail@exemple.fr', 'expediteur_nom' => 'Le portail', 'mode' => 'smtp',
            'hote' => 'smtp.exemple.fr', 'securite' => 'tls', 'port' => '', 'identifiant' => 'portail@exemple.fr', 'mot_de_passe' => self::SECRET,
        ], true, '/admin/parametres/courriels');
        self::assertSame(303, $reponse->statut(), $reponse->corps());
        self::assertSame('/admin/parametres/courriels', $reponse->entete('Location'), 'on reste sur la page des courriels');
    }

    public function testReglagesEnregistresSansJamaisMontrerNiJournaliserLeMotDePasse(): void
    {
        $admin = $this->admin();
        $page = $admin->get('/admin/parametres/courriels');
        self::assertSame(200, $page->statut());
        self::assertStringContainsString('Activer l&#039;envoi des courriels', $page->corps());
        self::assertStringContainsString('href="/admin/parametres/courriels"', $admin->get('/admin/parametres')->corps(), 'tuile du sommaire');
        self::assertStringContainsString('Envoi désactivé', $admin->get('/admin/parametres')->corps());

        $this->activer($admin);
        $reglages = json_decode((string) $this->pdo->query("SELECT valeur FROM parametres WHERE cle = 'courriel.reglages'")->fetchColumn(), true);
        self::assertSame(['actif' => true, 'mode' => 'smtp', 'hote' => 'smtp.exemple.fr', 'port' => 25, 'securite' => 'tls',
            'identifiant' => 'portail@exemple.fr', 'expediteur' => 'portail@exemple.fr', 'expediteur_nom' => 'Le portail'], $reglages);
        $chiffre = (string) $this->pdo->query("SELECT valeur FROM parametres WHERE cle = 'courriel.smtp_secret'")->fetchColumn();
        self::assertStringStartsWith('"v1:', $chiffre, 'mot de passe chiffré');
        self::assertStringNotContainsString(self::SECRET, $chiffre);
        $journal = (string) json_encode($this->pdo->query("SELECT * FROM journal WHERE entite_type = 'parametre'")->fetchAll());
        self::assertStringNotContainsString(self::SECRET, $journal);
        self::assertStringNotContainsString('v1:', $journal, 'pas même la valeur chiffrée');
        self::assertSame(self::SECRET, $this->kernel()->conteneur()->get(ReglagesCourriels::class)->motDePasse());

        $page = $admin->get('/admin/parametres/courriels')->corps();
        self::assertStringNotContainsString(self::SECRET, $page);
        self::assertStringContainsString('Un mot de passe est enregistré', $page);
        self::assertStringContainsString('Actif · smtp.exemple.fr · portail@exemple.fr', $admin->get('/admin/parametres')->corps());

        // Enregistrer sans retaper le mot de passe le garde ; « Effacer » le retire.
        $admin->post('/admin/parametres/courriels', ['actif' => '1', 'expediteur' => 'portail@exemple.fr', 'mode' => 'smtp', 'hote' => 'smtp2.exemple.fr', 'securite' => 'ssl', 'port' => '465', 'identifiant' => 'x', 'mot_de_passe' => ''], true, '/admin/parametres/courriels');
        self::assertSame(self::SECRET, $this->kernel()->conteneur()->get(ReglagesCourriels::class)->motDePasse());
        self::assertSame(465, $this->kernel()->conteneur()->get(ReglagesCourriels::class)->reglages()->port, 'port saisi conservé');
        $admin->post('/admin/parametres/courriels', ['actif' => '1', 'expediteur' => 'portail@exemple.fr', 'mode' => 'php', 'oublier_mot_de_passe' => '1'], true, '/admin/parametres/courriels');
        self::assertNull($this->kernel()->conteneur()->get(ReglagesCourriels::class)->motDePasse());
    }

    public function testSaisieInvalideRefusee(): void
    {
        $admin = $this->admin();
        $reponse = $admin->post('/admin/parametres/courriels', ['actif' => '1', 'expediteur' => 'pas une adresse', 'mode' => 'smtp', 'hote' => 'smtp exemple', 'port' => '99999', 'securite' => 'quantique', 'mot_de_passe' => 'abc'], true, '/admin/parametres/courriels');
        self::assertSame(422, $reponse->statut());
        foreach (['Indiquez une adresse de courriel valide', 'Indiquez l&#039;adresse du serveur SMTP', 'Indiquez un port entre 1 et 65535', 'Choisissez un chiffrement proposé'] as $message) {
            self::assertStringContainsString($message, $reponse->corps());
        }
        self::assertStringNotContainsString('value="abc"', $reponse->corps(), 'mot de passe jamais renvoyé');
        self::assertFalse($this->pdo->query("SELECT valeur FROM parametres WHERE cle = 'courriel.reglages'")->fetchColumn());
    }

    public function testPageReserveeALAdministrateur(): void
    {
        $this->creerCompte('gisele', Role::Gestionnaire);
        $nav = $this->navigateur(ip: '192.0.2.55');
        $nav->connecter('gisele', self::MOT_DE_PASSE);
        self::assertSame(403, $nav->get('/admin/parametres/courriels')->statut());
        self::assertSame(403, $nav->post('/admin/parametres/courriels', ['actif' => '1'], true, '/accueil')->statut());
        self::assertSame(403, $nav->post('/admin/parametres/courriels/test', [], true, '/accueil')->statut());
    }

    public function testRienNEstProgrammeTantQueLEnvoiEstDesactive(): void
    {
        $courriels = $this->kernel()->conteneur()->get(Courriels::class);
        self::assertFalse($courriels->actif());
        self::assertFalse($courriels->programmer('core.essai', new Courriel('marie@exemple.fr', 'Sujet', 'Texte')));
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM courriels_sortants')->fetchColumn());
    }

    public function testBoiteDEnvoiDansLaTransactionPuisEnvoiEtReessais(): void
    {
        $this->activer($this->admin());
        $kernel = $this->kernel();
        $courriels = $kernel->conteneur()->get(Courriels::class);
        $connexion = $kernel->conteneur()->get(Connexion::class);

        // Écriture métier annulée : le courriel ne part pas.
        try {
            $connexion->transaction(function () use ($courriels): void {
                $courriels->programmer('core.essai', new Courriel('marie@exemple.fr', 'Annulé', 'Texte'));
                throw new \RuntimeException('annulation');
            });
        } catch (\RuntimeException) {
        }
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM courriels_sortants')->fetchColumn());
        self::assertFalse($courriels->programmer('core.essai', new Courriel('marie@exemple.fr', 'Démo', 'Texte'), true), 'jamais pour la démo');

        self::assertTrue($courriels->programmer('core.essai', new Courriel('marie@exemple.fr', "Sujet\r\nBcc: pirate@exemple.fr", 'Bonjour Marie')));
        self::assertTrue($courriels->aEnvoyer());
        TransportEnregistre::$erreur = 'SMTP Error: Could not connect to SMTP host.';
        self::assertSame(['envoyes' => 0, 'echecs' => 1, 'abandons' => 0, 'retenus' => 0], $courriels->envoyerEnAttente());
        self::assertSame([], $this->envoyes());
        $ligne = $this->pdo->query('SELECT statut, tentatives, derniere_erreur, sujet FROM courriels_sortants')->fetch();
        self::assertSame(['attente', 1, 'SMTP Error: Could not connect to SMTP host.', 'Sujet Bcc: pirate@exemple.fr'], [$ligne['statut'], (int) $ligne['tentatives'], $ligne['derniere_erreur'], $ligne['sujet']], 'pas d\'injection d\'en-tête');

        // Réessai à l'échéance : envoyé.
        TransportEnregistre::$erreur = null;
        $this->pdo->exec('UPDATE courriels_sortants SET prochain_essai = UTC_TIMESTAMP()');
        self::assertSame(['envoyes' => 1, 'echecs' => 0, 'abandons' => 0, 'retenus' => 0], $courriels->envoyerEnAttente());
        $envoyes = $this->envoyes();
        self::assertCount(1, $envoyes);
        self::assertSame(['marie@exemple.fr', 'portail@exemple.fr', 'Bonjour Marie', '***'], [$envoyes[0]['a'], $envoyes[0]['de'], $envoyes[0]['texte'], $envoyes[0]['mot_de_passe']]);
        self::assertSame(['envoyes' => 0, 'echecs' => 0, 'abandons' => 0, 'retenus' => 0], $courriels->envoyerEnAttente(), 'jamais deux fois');

        // Après 24 h d'échecs : abandonné, signalé dans la tâche ; « Renvoyer » le remet en file.
        $courriels->programmer('core.essai', new Courriel('paul@exemple.fr', 'Rappel', 'Texte'));
        $this->pdo->exec("UPDATE courriels_sortants SET cree_le = UTC_TIMESTAMP() - INTERVAL 25 HOUR WHERE destinataire = 'paul@exemple.fr'");
        TransportEnregistre::$erreur = '535 Authentication failed';
        self::assertSame(['envoyes' => 0, 'echecs' => 0, 'abandons' => 1, 'retenus' => 0], $courriels->envoyerEnAttente());
        $id = (int) $this->pdo->query("SELECT id FROM courriels_sortants WHERE statut = 'abandonne'")->fetchColumn();
        $page = $this->admin()->get('/admin/parametres/courriels')->corps();
        self::assertStringContainsString('p***@exemple.fr', $page, 'adresse masquée en partie');
        self::assertStringNotContainsString('paul@exemple.fr', $page);
        self::assertStringContainsString('Abandonné après 1 essais', $page);
        self::assertTrue($courriels->renvoyer($id));
        self::assertFalse($courriels->renvoyer((int) $this->pdo->query("SELECT id FROM courriels_sortants WHERE statut = 'envoye'")->fetchColumn()));

        // Purge des anciens envois.
        $this->pdo->exec("UPDATE courriels_sortants SET cree_le = UTC_TIMESTAMP() - INTERVAL 31 DAY WHERE statut = 'envoye'");
        self::assertSame(1, $courriels->purger());
    }

    public function testCourrielDeTest(): void
    {
        $admin = $this->admin();
        $page = $admin->get('/admin/parametres/courriels')->corps();
        self::assertStringContainsString('Activez et enregistrez l&#039;envoi', $page);
        self::assertMatchesRegularExpression('/name="port"[^>]*value="25"/', $page, 'port 25 proposé par défaut');
        self::assertMatchesRegularExpression('/name="expediteur"[^>]*value="noreply@[a-z0-9.-]+"/', $page, 'expéditeur noreply@ le domaine du portail');
        $this->activer($admin);
        $page = $admin->get('/admin/parametres/courriels')->corps();
        self::assertStringContainsString('prenom.nom@domaine.com', $page);
        self::assertStringContainsString('Ceci est un test d&#039;envoi de mail depuis « Léognan en transition »', $page, 'message prérempli avec le nom du portail');

        // Destinataire et message libres, validés côté serveur.
        self::assertSame(422, $admin->post('/admin/parametres/courriels/test', ['destinataire' => 'pas une adresse', 'message' => 'Bonjour'], true, '/admin/parametres/courriels')->statut());
        self::assertSame(422, $admin->post('/admin/parametres/courriels/test', ['destinataire' => 'prenom.nom@domaine.com', 'message' => '  '], true, '/admin/parametres/courriels')->statut());
        self::assertSame(422, $admin->post('/admin/parametres/courriels/test', ['destinataire' => "a@b.fr\r\nBcc: x@y.fr", 'message' => 'Bonjour'], true, '/admin/parametres/courriels')->statut(), 'pas d\'injection d\'en-têtes');
        self::assertSame([], $this->envoyes());

        $reponse = $admin->post('/admin/parametres/courriels/test', ['destinataire' => 'prenom.nom@domaine.com', 'message' => "Bonjour,\r\nMessage libre."], true, '/admin/parametres/courriels');
        self::assertSame(303, $reponse->statut());
        $envoyes = $this->envoyes();
        self::assertCount(1, $envoyes);
        self::assertSame('prenom.nom@domaine.com', $envoyes[0]['a']);
        self::assertSame('Léognan en transition : courriel de test', $envoyes[0]['sujet']);
        self::assertSame("Bonjour,\nMessage libre.", $envoyes[0]['texte']);

        TransportEnregistre::$erreur = 'SMTP Error: Could not authenticate.';
        $echec = $admin->post('/admin/parametres/courriels/test', ['destinataire' => 'prenom.nom@domaine.com', 'message' => 'Bonjour'], true, '/admin/parametres/courriels');
        self::assertSame(200, $echec->statut());
        self::assertStringContainsString('SMTP Error: Could not authenticate.', $echec->corps());
        self::assertStringContainsString('value="prenom.nom@domaine.com"', $echec->corps(), 'la saisie est gardée');

        // Certificat au nom d'une autre machine : la piste de correction est donnée.
        TransportEnregistre::$erreur = "SMTP Error: Could not connect to SMTP host. Connection failed. stream_socket_enable_crypto(): Peer certificate CN=`vps623510.ovh.net' did not match expected CN=`lestransitionneurs.fr'";
        $certificat = $admin->post('/admin/parametres/courriels/test', ['destinataire' => 'prenom.nom@domaine.com', 'message' => 'Bonjour'], true, '/admin/parametres/courriels');
        self::assertStringContainsString('Indiquez « vps623510.ovh.net » dans « Adresse du serveur »', $certificat->corps());
    }

    public function testReglagesFournisParLaConfiguration(): void
    {
        $fichier = $this->racine->chemin.'/var/config.php';
        $config = require $fichier;
        $config['courriel'] = ['hote' => 'mail', 'port' => 1025, 'securite' => 'aucune', 'expediteur' => 'dev@exemple.fr', 'mot_de_passe' => 'secret-config'];
        file_put_contents($fichier, '<?php return '.var_export($config, true).';');

        $reglages = $this->kernel()->conteneur()->get(ReglagesCourriels::class);
        self::assertTrue($reglages->parLaConfiguration());
        self::assertSame(['mail', 1025, 'aucune', true], [$reglages->reglages()->hote, $reglages->reglages()->port, $reglages->reglages()->securite, $reglages->reglages()->actif]);
        self::assertSame('secret-config', $reglages->motDePasse());
        $page = $this->admin()->get('/admin/parametres/courriels')->corps();
        self::assertStringContainsString('Réglé par la configuration du serveur', $page);
        self::assertStringNotContainsString('name="hote"', $page);
        self::assertStringNotContainsString('secret-config', $page);
    }
}
