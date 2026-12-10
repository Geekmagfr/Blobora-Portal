<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Securite;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Infrastructure\Courriel\TransportEnregistre;
use Blobora\Core\Infrastructure\Persistence\JetonReinitialisationDepot;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Service\ReinitialisationMotDePasse;
use Blobora\Core\Taches\PurgeJetons;
use Blobora\Tests\Support\BaseDeTest;
use Blobora\Tests\Support\Navigateur;
use Blobora\Tests\Support\PortailInstalle;

/**
 * CORE-43 — Mot de passe oublié (docs/specifications/mot-de-passe-oublie.md, ADR 0044) :
 * même réponse quel que soit le compte, lien à usage unique valable 1 heure, connexion
 * directe, autres appareils déconnectés, alertes, limites, jeton jamais conservé en clair.
 */
final class MotDePasseOublieTest extends PortailInstalle
{
    private const ADRESSE = 'https://portail.test';

    private const NOUVEAU = 'une toute nouvelle phrase de passe';

    private const REPONSE = 'Si un compte correspond et qu&#039;il a une adresse de courriel, un lien vient d&#039;y être envoyé.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->exec("UPDATE utilisateurs SET email = 'eric@exemple.fr' WHERE identifiant = 'eric'");
    }

    /** Navigateur dont le portail connaît son adresse (`app.url`), comme en production. */
    private function nav(string $ip = '192.0.2.43', string $adresse = self::ADRESSE): Navigateur
    {
        return new Navigateur($this->racine->chemin, [], $ip, '' === $adresse ? [] : ['PORTAIL_APP_URL' => $adresse]);
    }

    private function activerCourriels(): void
    {
        $admin = $this->nav('192.0.2.200');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $admin->oublierJeton();
        $reponse = $admin->post('/admin/parametres/courriels', ['actif' => '1', 'expediteur' => 'portail@exemple.fr', 'mode' => 'php'], true, '/admin/parametres/courriels');
        self::assertSame(303, $reponse->statut(), $reponse->corps());
        $this->pdo->exec('DELETE FROM sessions');
        $this->pdo->exec('DELETE FROM tentatives_connexion');
    }

    private function demander(Navigateur $nav, string $saisie): Response
    {
        $nav->oublierJeton();

        return $nav->post('/mot-de-passe/oublie', ['identifiant' => $saisie], true, '/mot-de-passe/oublie');
    }

    /** @return list<array<string, mixed>> courriels réellement envoyés (transport de test) */
    private function envoyes(string $sujet = ''): array
    {
        $tous = TransportEnregistre::lire($this->racine->chemin.'/var/courriels-sortants.jsonl');

        return array_values(array_filter($tous, static fn (array $c): bool => '' === $sujet || str_contains((string) ($c['sujet'] ?? ''), $sujet)));
    }

    /** Jeton du dernier lien envoyé. */
    private function dernierJeton(): string
    {
        $liens = $this->envoyes('Réinitialiser');
        self::assertNotEmpty($liens, 'un lien a été envoyé');
        $dernier = end($liens);
        self::assertSame(1, preg_match('#'.preg_quote(self::ADRESSE, '#').'/mot-de-passe/nouveau/([A-Za-z0-9_-]{43})\n#', (string) $dernier['texte'], $m), (string) $dernier['texte']);

        return $m[1];
    }

    private function compter(string $sql): int
    {
        return (int) $this->pdo->query($sql)->fetchColumn();
    }

    public function testLienMasqueEt404QuandLaFonctionEstIndisponible(): void
    {
        // Courriels désactivés.
        $nav = $this->nav();
        $connexion = $nav->get('/connexion')->corps();
        self::assertStringNotContainsString('href="/mot-de-passe/oublie"', $connexion);
        self::assertStringContainsString('Mot de passe oublié ? Adressez-vous à un administrateur du portail.', $connexion);
        self::assertSame(404, $nav->get('/mot-de-passe/oublie')->statut());
        self::assertSame(404, $nav->get('/mot-de-passe/nouveau/'.str_repeat('a', 43))->statut());

        $this->activerCourriels();
        self::assertStringContainsString('href="/mot-de-passe/oublie"', $this->nav()->get('/connexion')->corps());
        self::assertSame(200, $this->nav()->get('/mot-de-passe/oublie')->statut());

        // Production sans HTTPS : le lien circulerait en clair.
        $http = $this->nav('192.0.2.44', 'http://portail.test');
        self::assertStringNotContainsString('href="/mot-de-passe/oublie"', $http->get('/connexion')->corps());
        self::assertSame(404, $http->get('/mot-de-passe/oublie')->statut());
        $http->connecter(self::ADMIN, self::MOT_DE_PASSE);
        self::assertStringContainsString('Lien masqué : l&#039;adresse du portail (app.url) n&#039;est pas en HTTPS', $http->get('/admin/maintenance')->corps());

        // Sans adresse du portail : jamais de lien construit sur l'en-tête Host de la requête.
        self::assertSame(404, $this->nav('192.0.2.45', '')->get('/mot-de-passe/oublie')->statut());
        self::assertStringContainsString('Lien proposé sur la page de connexion', $this->connecteAdmin()->get('/admin/maintenance')->corps());
    }

    private function connecteAdmin(): Navigateur
    {
        $admin = $this->nav('192.0.2.201');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);

        return $admin;
    }

    public function testMemeReponsePourTousLesComptesEtCourrielSeulementPourUnCompteValable(): void
    {
        $this->activerCourriels();
        $this->creerCompte('sansadresse', Role::Contributeur);
        $this->creerCompte('desactive', Role::Contributeur, false);
        $this->pdo->exec("UPDATE utilisateurs SET email = 'desactive@exemple.fr' WHERE identifiant = 'desactive'");

        $corps = [];
        foreach (['inconnu', 'sansadresse', 'desactive', 'personne@exemple.fr', self::ADMIN] as $saisie) {
            $reponse = $this->demander($this->nav(), $saisie);
            self::assertSame(200, $reponse->statut(), $saisie);
            self::assertStringContainsString(self::REPONSE, $reponse->corps(), $saisie);
            $corps[$saisie] = preg_replace('/name="_csrf" value="[a-f0-9]{64}"/', '', $reponse->corps());
        }
        self::assertCount(1, array_unique($corps), 'même page, au caractère près');
        self::assertCount(1, $this->envoyes('Réinitialiser'), 'un seul courriel : le compte actif avec une adresse');
        self::assertSame('eric@exemple.fr', $this->envoyes('Réinitialiser')[0]['a']);
        self::assertSame(1, $this->compter("SELECT COUNT(*) FROM journal WHERE type_evenement = 'lien_mot_de_passe_envoye' AND utilisateur_id IS NULL"));
        self::assertSame(1, $this->compter('SELECT COUNT(*) FROM jetons_reinitialisation'));

        // Par l'adresse de courriel, sans tenir compte des majuscules : nouveau lien, l'ancien est annulé.
        $this->demander($this->nav(), 'Eric@Exemple.FR');
        self::assertCount(2, $this->envoyes('Réinitialiser'));
        self::assertSame(1, $this->compter('SELECT COUNT(*) FROM jetons_reinitialisation WHERE annule_le IS NULL'), 'un seul lien actif');

        // Le courriel rappelle l'identifiant, sans adresse IP ni mot de passe.
        $texte = (string) $this->envoyes('Réinitialiser')[1]['texte'];
        self::assertStringContainsString('votre compte « eric » sur Léognan en transition', $texte);
        self::assertStringContainsString('Le lien ne sert qu\'une fois.', $texte);
        self::assertStringNotContainsString('192.0.2', $texte);
    }

    public function testLienValableMotDePasseChangeConnexionDirecteEtAutresAppareilsDeconnectes(): void
    {
        $this->activerCourriels();
        $id = $this->idDe(self::ADMIN);
        // Un autre appareil connecté, et une application connectée qui a délivré un jeton.
        $autre = $this->nav('192.0.2.70');
        $autre->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $this->pdo->exec("INSERT INTO applications_connectees (nom, client_id, secret_hash, adresses_retour, role_minimal, cree_le, modifie_le) VALUES ('Nuage', '".str_repeat('c', 32)."', 'x', '[]', 'lecteur', UTC_TIMESTAMP(), UTC_TIMESTAMP())");
        $application = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO applications_comptes (application_id, utilisateur_id, premiere_connexion, derniere_connexion) VALUES ($application, $id, UTC_TIMESTAMP(), UTC_TIMESTAMP())");
        $this->pdo->exec("INSERT INTO oidc_jetons (identifiant, application_id, utilisateur_id, expire_le) VALUES ('".str_repeat('j', 80)."', $application, $id, UTC_TIMESTAMP() + INTERVAL 1 HOUR)");

        $this->demander($this->nav(), self::ADMIN);
        $jeton = $this->dernierJeton();
        $nav = $this->nav('192.0.2.71');
        $page = $nav->get('/mot-de-passe/nouveau/'.$jeton);
        self::assertSame(200, $page->statut());
        self::assertStringContainsString('Choisir un nouveau mot de passe', $page->corps());
        self::assertStringContainsString('Compte : eric', $page->corps());
        self::assertSame('no-store', $page->entete('Cache-Control'));
        self::assertSame('no-referrer', $page->entete('Referrer-Policy'));
        self::assertSame(1, $this->compter('SELECT COUNT(*) FROM jetons_reinitialisation WHERE utilise_le IS NULL'), 'afficher la page ne consomme pas le lien');

        $reponse = $nav->post('/mot-de-passe/nouveau/'.$jeton, ['nouveau' => self::NOUVEAU, 'confirmation' => self::NOUVEAU, 'retour' => '//pirate.example'], true, '/mot-de-passe/nouveau/'.$jeton);
        self::assertSame(303, $reponse->statut(), $reponse->corps());
        self::assertSame('/', $reponse->entete('Location'), 'toujours vers l\'accueil, jamais vers un « retour »');
        $accueil = $nav->get('/');
        self::assertSame(200, $accueil->statut(), 'connecté directement');
        self::assertStringContainsString('Votre mot de passe a été changé. Vous êtes connecté.', $accueil->corps());

        self::assertSame(302, $autre->get('/')->statut(), 'l\'autre appareil est déconnecté');
        self::assertSame(1, $this->compter("SELECT COUNT(*) FROM sessions WHERE revoquee_le IS NULL AND utilisateur_id = $id"), 'seule la nouvelle session est ouverte');
        self::assertSame(1, $this->compter("SELECT revoque FROM oidc_jetons WHERE utilisateur_id = $id"), 'jetons des applications révoqués');
        self::assertSame(422, $this->nav('192.0.2.72')->connecter(self::ADMIN, self::MOT_DE_PASSE)->statut(), 'ancien mot de passe refusé');
        self::assertSame(303, $this->nav('192.0.2.73')->connecter(self::ADMIN, self::NOUVEAU)->statut(), 'nouveau mot de passe accepté');
        self::assertSame(1, $this->compter("SELECT COUNT(*) FROM journal WHERE type_evenement = 'mot_de_passe_reinitialise' AND utilisateur_id = $id AND entite_id = $id"));
        self::assertSame(0, $this->compter("SELECT doit_changer_mdp FROM utilisateurs WHERE id = $id"));

        // Alerte programmée et envoyée, sans lien ni mot de passe.
        $alertes = $this->envoyes('Votre mot de passe a été changé');
        self::assertCount(1, $alertes);
        self::assertStringContainsString('Votre mot de passe a été changé à l\'aide du lien reçu par courriel (le ', (string) $alertes[0]['texte']);
        self::assertStringNotContainsString('http', (string) $alertes[0]['texte']);
        self::assertStringNotContainsString(self::NOUVEAU, (string) $alertes[0]['texte']);

        // Lien réutilisé : même message que tout lien invalide.
        $encore = $this->nav('192.0.2.74')->get('/mot-de-passe/nouveau/'.$jeton);
        self::assertSame(410, $encore->statut());
        self::assertStringContainsString('Ce lien n&#039;est plus valable. Demandez-en un nouveau.', $encore->corps());
    }

    public function testEnregistrementEnEchecAucuneSessionOuverte(): void
    {
        $this->activerCourriels();
        $this->demander($this->nav(), self::ADMIN);
        $jeton = $this->dernierJeton();
        $nav = $this->nav('192.0.2.80');

        $reponse = $nav->post('/mot-de-passe/nouveau/'.$jeton, ['nouveau' => 'court', 'confirmation' => 'court'], true, '/mot-de-passe/nouveau/'.$jeton);
        self::assertSame(422, $reponse->statut());
        self::assertStringContainsString('au moins 12 caractères', $reponse->corps());
        $reponse = $nav->post('/mot-de-passe/nouveau/'.$jeton, ['nouveau' => self::NOUVEAU, 'confirmation' => 'autre chose encore'], true, '/mot-de-passe/nouveau/'.$jeton);
        self::assertSame(422, $reponse->statut());
        self::assertArrayNotHasKey('pa_session', $nav->cookies);
        self::assertSame(0, $this->compter('SELECT COUNT(*) FROM sessions'), 'aucune session ouverte');
        self::assertSame(303, $this->nav('192.0.2.81')->connecter(self::ADMIN, self::MOT_DE_PASSE)->statut(), 'mot de passe inchangé');
        self::assertSame(1, $this->compter('SELECT COUNT(*) FROM jetons_reinitialisation WHERE utilise_le IS NULL AND annule_le IS NULL'), 'lien toujours utilisable');
    }

    public function testLienExpireReutiliseAnnuleOuInconnuMemeMessage(): void
    {
        $this->activerCourriels();
        $this->demander($this->nav(), self::ADMIN);
        $annule = $this->dernierJeton();
        $this->demander($this->nav(), self::ADMIN);
        $expire = $this->dernierJeton();
        $this->pdo->exec('UPDATE jetons_reinitialisation SET expire_le = UTC_TIMESTAMP() - INTERVAL 1 SECOND WHERE annule_le IS NULL');

        $messages = [];
        foreach (['annulé' => $annule, 'expiré' => $expire, 'inconnu' => str_repeat('A', 43), 'tronqué' => substr($annule, 0, 20)] as $cas => $jeton) {
            $nav = $this->nav('192.0.2.90');
            $page = $nav->get('/mot-de-passe/nouveau/'.$jeton);
            self::assertSame(410, $page->statut(), $cas);
            self::assertSame('no-referrer', $page->entete('Referrer-Policy'), $cas);
            $envoi = $nav->post('/mot-de-passe/nouveau/'.$jeton, ['nouveau' => self::NOUVEAU, 'confirmation' => self::NOUVEAU], true, '/mot-de-passe/oublie');
            self::assertSame(410, $envoi->statut(), $cas);
            $messages[$cas] = preg_replace('/name="_csrf" value="[a-f0-9]{64}"/', '', $page->corps());
        }
        self::assertCount(1, array_unique($messages), 'un seul message, sans détail');
        self::assertSame(0, $this->compter('SELECT COUNT(*) FROM sessions'));
        self::assertSame(0, $this->compter("SELECT COUNT(*) FROM journal WHERE type_evenement = 'mot_de_passe_reinitialise'"));
    }

    public function testDeuxEnvoisSimultanesUnSeulReussit(): void
    {
        $this->activerCourriels();
        $this->demander($this->nav(), self::ADMIN);
        $empreinte = hash('sha256', $this->dernierJeton());
        $reclamation = 'UPDATE jetons_reinitialisation SET utilise_le = UTC_TIMESTAMP() WHERE jeton_hash = ? AND utilise_le IS NULL AND annule_le IS NULL AND expire_le > UTC_TIMESTAMP()';

        // Deux connexions à la base, comme deux requêtes en parallèle.
        $premiere = BaseDeTest::pdoOuIgnorer($this);
        $seconde = BaseDeTest::pdoOuIgnorer($this);
        $seconde->exec('SET SESSION innodb_lock_wait_timeout = 1');
        $premiere->beginTransaction();
        $requete = $premiere->prepare($reclamation);
        $requete->execute([$empreinte]);
        self::assertSame(1, $requete->rowCount(), 'la première réclame le lien');
        try {
            $seconde->prepare($reclamation)->execute([$empreinte]);
            self::fail('la seconde attend la fin de la première au lieu de réussir aussi');
        } catch (\PDOException $e) {
            self::assertStringContainsString('Lock wait timeout', $e->getMessage());
        }
        $premiere->commit();
        $requete = $seconde->prepare($reclamation);
        $requete->execute([$empreinte]);
        self::assertSame(0, $requete->rowCount(), 'une fois la première validée, le lien est consommé');

        // Par le service : le second envoi du formulaire échoue avec le message commun.
        $this->pdo->exec('UPDATE jetons_reinitialisation SET utilise_le = NULL');
        $service = $this->nav()->kernel()->conteneur()->get(ReinitialisationMotDePasse::class);
        $jeton = $this->dernierJeton();
        self::assertTrue($service->reinitialiser($jeton, self::NOUVEAU, self::NOUVEAU, null)->estReussie());
        self::assertTrue($service->reinitialiser($jeton, self::NOUVEAU.' bis', self::NOUVEAU.' bis', null)->lienInvalide);
    }

    public function testLeJetonNApparaitNiDansLaBoiteDEnvoiNiDansLesLogsNiDansLeJournal(): void
    {
        $this->activerCourriels();
        $this->demander($this->nav(), self::ADMIN);
        $jeton = $this->dernierJeton();
        $this->nav('192.0.2.95')->post('/mot-de-passe/nouveau/'.$jeton, ['nouveau' => self::NOUVEAU, 'confirmation' => self::NOUVEAU], true, '/mot-de-passe/nouveau/'.$jeton);

        $corps = (string) $this->pdo->query("SELECT corps FROM courriels_sortants WHERE origine = 'core.mot_de_passe.lien'")->fetchColumn();
        self::assertStringContainsString('[lien retiré après envoi]', $corps);
        self::assertStringNotContainsString($jeton, $corps);
        self::assertStringNotContainsString('/mot-de-passe/nouveau/', $corps);
        self::assertStringNotContainsString($jeton, (string) json_encode($this->pdo->query('SELECT * FROM journal')->fetchAll()));
        self::assertStringNotContainsString($jeton, (string) json_encode($this->pdo->query('SELECT * FROM jetons_reinitialisation')->fetchAll()), 'seule l\'empreinte est stockée');
        self::assertSame(hash('sha256', $jeton), (string) $this->pdo->query('SELECT jeton_hash FROM jetons_reinitialisation')->fetchColumn());
        $logs = '';
        foreach (glob($this->racine->chemin.'/var/logs/*') ?: [] as $fichier) {
            $logs .= (string) file_get_contents($fichier);
        }
        self::assertNotSame('', $logs, 'des logs ont bien été écrits');
        self::assertStringNotContainsString($jeton, $logs);
    }

    public function testLimitesParCompteEtParAdresseIpSansBloquerLaConnexion(): void
    {
        $this->activerCourriels();
        for ($i = 0; $i < 4; ++$i) {
            self::assertStringContainsString(self::REPONSE, $this->demander($this->nav('192.0.2.'.(100 + $i)), self::ADMIN)->corps());
        }
        self::assertCount(3, $this->envoyes('Réinitialiser'), '3 liens par compte et par heure');

        $this->pdo->exec('DELETE FROM jetons_reinitialisation');
        $ip = '198.51.100.7';
        for ($i = 0; $i < 10; ++$i) {
            $this->demander($this->nav($ip), 'inconnu'.$i);
        }
        $reponse = $this->demander($this->nav($ip), self::ADMIN);
        self::assertStringContainsString(self::REPONSE, $reponse->corps(), 'même réponse au-delà de la limite');
        self::assertCount(3, $this->envoyes('Réinitialiser'), '10 demandes par adresse IP et par heure : rien de plus n\'est envoyé');
        self::assertSame(10, $this->compter("SELECT COUNT(*) FROM tentatives_connexion WHERE nature = 'reinitialisation' AND ip = INET6_ATON('$ip')"));
        self::assertSame(0, $this->compter("SELECT COUNT(*) FROM tentatives_connexion WHERE nature = 'reinitialisation' AND identifiant <> ''"), 'la saisie n\'est pas conservée');
        self::assertSame(303, $this->nav($ip)->connecter(self::ADMIN, self::MOT_DE_PASSE)->statut(), 'la connexion n\'est pas bloquée par les demandes de lien');
    }

    public function testAlerteAChaqueChangementDeMotDePasseSansJamaisLeMotDePasse(): void
    {
        $this->activerCourriels();
        $this->creerCompte('bernard', Role::Contributeur);
        $this->pdo->exec("UPDATE utilisateurs SET email = 'bernard@exemple.fr' WHERE identifiant = 'bernard'");
        $this->creerCompte('sansadresse', Role::Contributeur);

        // Par la personne elle-même.
        $bernard = $this->nav('192.0.2.110');
        $bernard->connecter('bernard', self::MOT_DE_PASSE);
        $bernard->oublierJeton();
        self::assertSame(303, $bernard->post('/mot-de-passe', ['actuel' => self::MOT_DE_PASSE, 'nouveau' => self::NOUVEAU, 'confirmation' => self::NOUVEAU], true, '/mot-de-passe')->statut());
        $alertes = $this->envoyes('Votre mot de passe a été changé');
        self::assertCount(1, $alertes);
        self::assertSame('bernard@exemple.fr', $alertes[0]['a']);
        self::assertStringContainsString('Vous avez changé votre mot de passe (le ', (string) $alertes[0]['texte']);
        self::assertStringNotContainsString(self::NOUVEAU, (string) $alertes[0]['texte']);

        // Mot de passe provisoire attribué par un administrateur : alerte sans le mot de passe ; un lien en cours est annulé.
        $this->demander($this->nav(), 'bernard');
        $lien = $this->dernierJeton();
        $admin = $this->connecteAdmin();
        $admin->oublierJeton();
        $provisoire = 'un provisoire bien choisi';
        self::assertSame(303, $admin->post('/admin/utilisateurs/'.$this->idDe('bernard').'/mot-de-passe', ['mot_de_passe' => $provisoire, 'confirmation' => $provisoire], true, '/admin/utilisateurs/'.$this->idDe('bernard'))->statut());
        $alertes = $this->envoyes('Votre mot de passe a été changé');
        self::assertCount(2, $alertes);
        self::assertStringContainsString('Un administrateur vous a attribué un mot de passe provisoire.', (string) $alertes[1]['texte']);
        self::assertStringNotContainsString($provisoire, (string) $alertes[1]['texte']);
        self::assertSame(410, $this->nav('192.0.2.111')->get('/mot-de-passe/nouveau/'.$lien)->statut(), 'lien annulé par le mot de passe provisoire');

        // Compte sans adresse : rien n'est envoyé.
        $sans = $this->nav('192.0.2.112');
        $sans->connecter('sansadresse', self::MOT_DE_PASSE);
        $sans->oublierJeton();
        $sans->post('/mot-de-passe', ['actuel' => self::MOT_DE_PASSE, 'nouveau' => self::NOUVEAU, 'confirmation' => self::NOUVEAU], true, '/mot-de-passe');
        self::assertCount(2, $this->envoyes('Votre mot de passe a été changé'));

        // Repère « sans adresse » dans Comptes.
        self::assertStringContainsString('Sans adresse de courriel', $admin->get('/admin/utilisateurs')->corps());
    }

    public function testDesactivationEtAnonymisationAnnulentLesLiensPuisPurge(): void
    {
        $this->activerCourriels();
        $this->creerCompte('bernard', Role::Contributeur);
        $this->pdo->exec("UPDATE utilisateurs SET email = 'bernard@exemple.fr' WHERE identifiant = 'bernard'");
        $id = $this->idDe('bernard');
        $this->demander($this->nav(), 'bernard');
        $lien = $this->dernierJeton();

        $admin = $this->connecteAdmin();
        $admin->oublierJeton();
        self::assertSame(303, $admin->post('/admin/utilisateurs/'.$id.'/desactiver', [], true, '/admin/utilisateurs/'.$id)->statut());
        self::assertSame(410, $this->nav('192.0.2.120')->get('/mot-de-passe/nouveau/'.$lien)->statut());
        self::assertSame(0, $this->compter("SELECT COUNT(*) FROM jetons_reinitialisation WHERE utilisateur_id = $id AND annule_le IS NULL"));

        // Purge : seules les lignes de plus de 30 jours disparaissent.
        $this->pdo->exec('UPDATE jetons_reinitialisation SET cree_le = UTC_TIMESTAMP() - INTERVAL 31 DAY');
        $this->demander($this->nav(), self::ADMIN);
        $depot = $this->nav()->kernel()->conteneur()->get(JetonReinitialisationDepot::class);
        $rapport = (new PurgeJetons($depot))->executer();
        self::assertStringContainsString('1 lien « Mot de passe oublié » supprimé.', $rapport->texte);
        self::assertSame(1, $this->compter('SELECT COUNT(*) FROM jetons_reinitialisation'));
    }
}
