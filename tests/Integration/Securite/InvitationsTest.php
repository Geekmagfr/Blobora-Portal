<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Securite;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Infrastructure\Courriel\TransportEnregistre;
use Blobora\Core\Infrastructure\Persistence\JetonReinitialisationDepot;
use Blobora\Core\Taches\PurgeJetons;
use Blobora\Tests\Support\BaseDeTest;
use Blobora\Tests\Support\Navigateur;
use Blobora\Tests\Support\PortailInstalle;

/**
 * CORE-44 — Invitations des nouveaux comptes (docs/specifications/mot-de-passe-oublie.md §5) :
 * la personne invitée choisit son premier mot de passe sans que l'administrateur le connaisse.
 */
final class InvitationsTest extends PortailInstalle
{
    private const ADRESSE = 'https://portail.test';

    private const CHOISI = 'mon tout premier mot de passe';

    private function nav(string $ip = '192.0.2.44', string $adresse = self::ADRESSE): Navigateur
    {
        return new Navigateur($this->racine->chemin, [], $ip, '' === $adresse ? [] : ['PORTAIL_APP_URL' => $adresse]);
    }

    private function admin(): Navigateur
    {
        $admin = $this->nav('192.0.2.210');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);

        return $admin;
    }

    private function activerCourriels(): void
    {
        $admin = $this->admin();
        $admin->oublierJeton();
        $reponse = $admin->post('/admin/parametres/courriels', ['actif' => '1', 'expediteur' => 'portail@exemple.fr', 'mode' => 'php'], true, '/admin/parametres/courriels');
        self::assertSame(303, $reponse->statut(), $reponse->corps());
    }

    /** @param array<string, string> $champs */
    private function creer(Navigateur $admin, array $champs): \Blobora\Core\Kernel\Http\Response
    {
        $admin->oublierJeton();

        return $admin->post('/admin/utilisateurs', $champs + ['identifiant' => 'camille', 'nom_affiche' => 'Camille', 'email' => 'camille@exemple.fr', 'role' => 'contributeur', 'mode' => 'invitation'], true, '/admin/utilisateurs/nouveau');
    }

    /** @return list<array<string, mixed>> */
    private function invitationsEnvoyees(): array
    {
        $tous = TransportEnregistre::lire($this->racine->chemin.'/var/courriels-sortants.jsonl');

        return array_values(array_filter($tous, static fn (array $c): bool => str_contains((string) ($c['sujet'] ?? ''), 'Votre compte sur')));
    }

    private function dernierLien(): string
    {
        $invitations = $this->invitationsEnvoyees();
        self::assertNotEmpty($invitations, 'une invitation a été envoyée');
        $derniere = end($invitations);
        self::assertSame(1, preg_match('#'.preg_quote(self::ADRESSE, '#').'/mot-de-passe/nouveau/([A-Za-z0-9_-]{43})\n#', (string) $derniere['texte'], $m), (string) $derniere['texte']);

        return $m[1];
    }

    private function compter(string $sql): int
    {
        return (int) $this->pdo->query($sql)->fetchColumn();
    }

    public function testInvitationEnvoyeeCompteBloqueJusquALAcceptationPuisConnexionDirecte(): void
    {
        $this->activerCourriels();
        $admin = $this->admin();
        $formulaire = $admin->get('/admin/utilisateurs/nouveau')->corps();
        self::assertMatchesRegularExpression('#value="invitation" checked#', $formulaire, 'invitation proposée par défaut');

        $reponse = $this->creer($admin, []);
        self::assertSame(303, $reponse->statut(), $reponse->corps());
        $id = $this->idDe('camille');
        self::assertStringContainsString('Une invitation a été envoyée', $admin->get('/admin/utilisateurs/'.$id)->corps());
        self::assertSame(0, $this->compter("SELECT doit_changer_mdp FROM utilisateurs WHERE id = $id"));
        $adminId = $this->idDe(self::ADMIN);
        self::assertSame(1, $this->compter("SELECT COUNT(*) FROM journal WHERE type_evenement = 'invitation_envoyee' AND entite_id = $id AND utilisateur_id = $adminId"));

        // Le courriel donne l'identifiant et un lien de 7 jours ; la boîte d'envoi ne garde pas le lien.
        $invitations = $this->invitationsEnvoyees();
        self::assertCount(1, $invitations);
        self::assertSame('camille@exemple.fr', $invitations[0]['a']);
        self::assertStringContainsString('Votre identifiant : camille', (string) $invitations[0]['texte']);
        self::assertStringContainsString('dans les 7 jours', (string) $invitations[0]['texte']);
        $lien = $this->dernierLien();
        $corps = (string) $this->pdo->query("SELECT corps FROM courriels_sortants WHERE origine = 'core.compte.invitation'")->fetchColumn();
        self::assertStringNotContainsString($lien, $corps);
        self::assertSame(1, $this->compter("SELECT COUNT(*) FROM jetons_reinitialisation WHERE utilisateur_id = $id AND nature = 'invitation' AND expire_le BETWEEN UTC_TIMESTAMP() + INTERVAL 6 DAY AND UTC_TIMESTAMP() + INTERVAL 7 DAY"));

        // Comptes : état visible, la personne ne peut pas se connecter.
        self::assertStringContainsString('Invitation envoyée le '.date('d/m/Y'), $admin->get('/admin/utilisateurs')->corps());
        self::assertStringContainsString('Renvoyer l&#039;invitation', $admin->get('/admin/utilisateurs/'.$id)->corps());
        self::assertSame(422, $this->nav('192.0.2.50')->connecter('camille', '')->statut());
        self::assertSame(422, $this->nav('192.0.2.51')->connecter('camille', self::CHOISI)->statut());

        // Acceptation : même page que « Mot de passe oublié », titrée « Choisir votre mot de passe ».
        $nav = $this->nav('192.0.2.52');
        $page = $nav->get('/mot-de-passe/nouveau/'.$lien);
        self::assertSame(200, $page->statut());
        self::assertStringContainsString('Choisir votre mot de passe', $page->corps());
        self::assertStringContainsString('Compte : camille', $page->corps());
        $reponse = $nav->post('/mot-de-passe/nouveau/'.$lien, ['nouveau' => self::CHOISI, 'confirmation' => self::CHOISI], true, '/mot-de-passe/nouveau/'.$lien);
        self::assertSame(303, $reponse->statut(), $reponse->corps());
        $accueil = $nav->get('/');
        self::assertSame(200, $accueil->statut(), 'connecté directement');
        self::assertStringContainsString('Bienvenue ! Votre mot de passe est enregistré', $accueil->corps());

        self::assertSame(1, $this->compter("SELECT COUNT(*) FROM journal WHERE type_evenement = 'invitation_acceptee' AND entite_id = $id AND utilisateur_id = $id"));
        self::assertSame(0, $this->compter("SELECT COUNT(*) FROM journal WHERE type_evenement = 'mot_de_passe_reinitialise'"));
        $alertes = array_filter(TransportEnregistre::lire($this->racine->chemin.'/var/courriels-sortants.jsonl'), static fn (array $c): bool => str_contains((string) ($c['sujet'] ?? ''), 'a été changé'));
        self::assertSame([], $alertes, 'pas d\'alerte pour le premier mot de passe');
        self::assertSame(303, $this->nav('192.0.2.53')->connecter('camille', self::CHOISI)->statut());
        self::assertStringNotContainsString('Invitation envoyée', $admin->get('/admin/utilisateurs')->corps());
        self::assertSame(410, $this->nav('192.0.2.54')->get('/mot-de-passe/nouveau/'.$lien)->statut(), 'usage unique');
    }

    public function testRenvoiAnnuleLAncienLienEtExpiration(): void
    {
        $this->activerCourriels();
        $admin = $this->admin();
        self::assertSame(303, $this->creer($admin, [])->statut());
        $id = $this->idDe('camille');
        $premier = $this->dernierLien();

        $admin->oublierJeton();
        $reponse = $admin->post('/admin/utilisateurs/'.$id.'/invitation', [], true, '/admin/utilisateurs/'.$id);
        self::assertSame(303, $reponse->statut(), $reponse->corps());
        $second = $this->dernierLien();
        self::assertNotSame($premier, $second);
        self::assertSame(410, $this->nav('192.0.2.60')->get('/mot-de-passe/nouveau/'.$premier)->statut(), 'l\'ancien lien est annulé');
        self::assertSame(200, $this->nav('192.0.2.61')->get('/mot-de-passe/nouveau/'.$second)->statut());
        self::assertSame(2, $this->compter("SELECT COUNT(*) FROM journal WHERE type_evenement = 'invitation_envoyee' AND entite_id = $id"));

        // Expiration : lien refusé, état « Invitation expirée », renvoi toujours possible.
        $this->pdo->exec('UPDATE jetons_reinitialisation SET expire_le = UTC_TIMESTAMP() - INTERVAL 1 MINUTE');
        self::assertSame(410, $this->nav('192.0.2.62')->get('/mot-de-passe/nouveau/'.$second)->statut());
        self::assertStringContainsString('Invitation expirée', $admin->get('/admin/utilisateurs')->corps());
        self::assertStringContainsString('L&#039;invitation a expiré', $admin->get('/admin/utilisateurs/'.$id)->corps());
        $admin->oublierJeton();
        self::assertSame(303, $admin->post('/admin/utilisateurs/'.$id.'/invitation', [], true, '/admin/utilisateurs/'.$id)->statut());
        self::assertSame(200, $this->nav('192.0.2.63')->get('/mot-de-passe/nouveau/'.$this->dernierLien())->statut());

        // Réservé aux administrateurs des comptes ; pas de renvoi sans invitation en attente.
        $this->creerCompte('gestion', Role::Gestionnaire);
        $gestion = $this->nav('192.0.2.64');
        $gestion->connecter('gestion', self::MOT_DE_PASSE);
        $gestion->oublierJeton();
        self::assertSame(403, $gestion->post('/admin/utilisateurs/'.$id.'/invitation', [], true, '/')->statut());
        $adminId = $this->idDe(self::ADMIN);
        $this->pdo->exec("UPDATE utilisateurs SET email = 'eric@exemple.fr' WHERE id = $adminId");
        $admin->oublierJeton();
        $refus = $admin->post('/admin/utilisateurs/'.$adminId.'/invitation', [], true, '/admin/utilisateurs/'.$adminId);
        self::assertSame(303, $refus->statut());
        self::assertStringContainsString('pas d&#039;invitation en attente', $admin->get('/admin/utilisateurs/'.$adminId)->corps());
    }

    public function testInvitationImpossibleSansCourrielsOuSansAdresse(): void
    {
        $admin = $this->admin();
        $formulaire = $admin->get('/admin/utilisateurs/nouveau')->corps();
        self::assertStringNotContainsString('value="invitation"', $formulaire, 'courriels désactivés : pas de choix');
        self::assertStringContainsString('L&#039;invitation par courriel n&#039;est pas proposée', $formulaire);
        $reponse = $this->creer($admin, []);
        self::assertSame(422, $reponse->statut());
        self::assertStringContainsString('choisissez un mot de passe provisoire', $reponse->corps());

        $this->activerCourriels();
        $admin = $this->admin();
        $reponse = $this->creer($admin, ['email' => '']);
        self::assertSame(422, $reponse->statut());
        self::assertStringContainsString('Une invitation a besoin d&#039;une adresse e-mail.', $reponse->corps());
        self::assertSame(0, $this->compter("SELECT COUNT(*) FROM utilisateurs WHERE identifiant = 'camille'"));

        // Le mot de passe provisoire reste possible, sans adresse.
        $reponse = $this->creer($admin, ['email' => '', 'mode' => 'provisoire', 'mot_de_passe' => 'provisoire de dix', 'confirmation' => 'provisoire de dix']);
        self::assertSame(303, $reponse->statut(), $reponse->corps());
        self::assertSame(1, $this->compter("SELECT doit_changer_mdp FROM utilisateurs WHERE identifiant = 'camille'"));
        self::assertSame([], $this->invitationsEnvoyees());
    }

    public function testMotDePasseProvisoireAnnuleLInvitationEtLaPurgeGardeUneInvitationEnAttente(): void
    {
        $this->activerCourriels();
        $admin = $this->admin();
        self::assertSame(303, $this->creer($admin, [])->statut());
        $id = $this->idDe('camille');
        $lien = $this->dernierLien();
        $admin->oublierJeton();
        $reponse = $admin->post('/admin/utilisateurs/'.$id.'/mot-de-passe', ['mot_de_passe' => 'provisoire de dix', 'confirmation' => 'provisoire de dix'], true, '/admin/utilisateurs/'.$id);
        self::assertSame(303, $reponse->statut(), $reponse->corps());
        self::assertSame(410, $this->nav('192.0.2.80')->get('/mot-de-passe/nouveau/'.$lien)->statut());
        self::assertStringNotContainsString('Invitation envoyée', $admin->get('/admin/utilisateurs')->corps());

        // Purge : une invitation en attente de plus de 30 jours reste visible, sans adresse IP.
        self::assertSame(303, $this->creer($admin, ['identifiant' => 'dominique', 'email' => 'dominique@exemple.fr'])->statut());
        $dominique = $this->idDe('dominique');
        $this->pdo->exec("UPDATE jetons_reinitialisation SET cree_le = UTC_TIMESTAMP() - INTERVAL 40 DAY, expire_le = UTC_TIMESTAMP() - INTERVAL 33 DAY, ip = UNHEX('C0000201')");
        $depot = $this->nav()->kernel()->conteneur()->get(JetonReinitialisationDepot::class);
        (new PurgeJetons($depot))->executer();
        self::assertSame(1, $this->compter('SELECT COUNT(*) FROM jetons_reinitialisation'), 'seule l\'invitation en attente est gardée');
        self::assertSame(1, $this->compter("SELECT COUNT(*) FROM jetons_reinitialisation WHERE utilisateur_id = $dominique AND ip IS NULL"));
        self::assertStringContainsString('Invitation expirée', $admin->get('/admin/utilisateurs')->corps());
    }

    public function testRenvoiPendantLAcceptationNeRemplacePasUneInvitationAcceptee(): void
    {
        $this->activerCourriels();
        $admin = $this->admin();
        self::assertSame(303, $this->creer($admin, [])->statut());
        $id = $this->idDe('camille');

        $admin->oublierJeton();
        $admin->get('/admin/utilisateurs/'.$id); // jeton du formulaire pris avant, pour que le renvoi parte aussitôt

        // Un autre processus accepte l'invitation et garde sa transaction ouverte 3 s.
        $script = '$p = new PDO($argv[1], $argv[2], $argv[3], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);'
            .'$p->beginTransaction();'
            .'$p->exec("UPDATE jetons_reinitialisation SET utilise_le = UTC_TIMESTAMP() WHERE utilisateur_id = ".(int) $argv[4]." AND nature = \'invitation\' AND utilise_le IS NULL AND annule_le IS NULL");'
            .'fwrite(STDERR, "pret\n"); usleep(3000000); $p->commit(); fwrite(STDERR, "fini\n");';
        $processus = proc_open([PHP_BINARY, '-r', $script, BaseDeTest::dsn(), BaseDeTest::utilisateur(), BaseDeTest::motDePasse(), (string) $id], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tubes);
        self::assertIsResource($processus);
        self::assertSame("pret\n", fgets($tubes[2]), 'le processus a pris le verrou');

        // Renvoi au même moment : il attend l'acceptation, puis la constate et refuse.
        $reponse = $admin->post('/admin/utilisateurs/'.$id.'/invitation', [], true, '/admin/utilisateurs/'.$id);
        self::assertSame("fini\n", fgets($tubes[2]));
        proc_close($processus);
        self::assertSame(303, $reponse->statut());
        self::assertStringContainsString('pas d&#039;invitation en attente', $admin->get('/admin/utilisateurs/'.$id)->corps());
        self::assertSame(1, $this->compter("SELECT COUNT(*) FROM jetons_reinitialisation WHERE utilisateur_id = $id"), 'aucun nouveau lien');
        self::assertSame(1, $this->compter("SELECT COUNT(*) FROM journal WHERE type_evenement = 'invitation_envoyee' AND entite_id = $id"));
    }

    public function testAdresseTropLonguePourLEnvoiRefuseeDansLeFormulaire(): void
    {
        $this->activerCourriels();
        $admin = $this->admin();
        $adresse = str_repeat('a', 60).'@'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.fr';
        self::assertGreaterThan(190, mb_strlen($adresse));
        self::assertNotFalse(filter_var($adresse, FILTER_VALIDATE_EMAIL), 'adresse bien formée');
        $reponse = $this->creer($admin, ['email' => $adresse]);
        self::assertSame(422, $reponse->statut(), 'refus sur le champ, pas d\'erreur serveur');
        self::assertStringContainsString('Adresse e-mail invalide.', $reponse->corps());
        self::assertSame(0, $this->compter("SELECT COUNT(*) FROM utilisateurs WHERE identifiant = 'camille'"));
    }
}
