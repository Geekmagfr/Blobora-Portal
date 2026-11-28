<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration\Caisse;

use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Core\Infrastructure\Http\ClientHttpEnregistre;
use PortailAsso\Modules\Caisse\Module as ModuleCaisse;
use PortailAsso\Modules\Caisse\Paheko\PasserellePaheko;
use PortailAsso\Modules\Stock\Module as ModuleStock;
use PortailAsso\Tests\Integration\Stock\StockInstalle;
use PortailAsso\Tests\Support\Navigateur;
use PortailAsso\Tests\Support\PahekoSimule;

/**
 * ACCEPTANCE_TESTS phase 35 — passerelle Paheko (modules/adherents/SPECIFICATION.md §7) :
 * réglages et vérification, rien avant validation des comptes, une écriture par pièce
 * (sens, comptes, référence), Paheko arrêté puis renvoi sans doublon, contre-écritures,
 * remise, exercice manquant, secret jamais affiché ni journalisé.
 */
final class PahekoTest extends StockInstalle
{
    private const SECRET = 'secret-api-paheko';

    private PahekoSimule $paheko;

    private int $caisse;

    protected function modulesInstalles(): array
    {
        return [new ModuleStock(), new ModuleCaisse()];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->paheko = new PahekoSimule(debut: date('Y').'-01-01', fin: date('Y').'-12-31');
        ClientHttpEnregistre::$simulateur = \Closure::fromCallable($this->paheko);
        $this->caisse = $this->nombre("SELECT id FROM caisse_caisses WHERE libelle = 'Caisse atelier'");
        $this->creerCompte('bernard', Role::Benevole);
    }

    protected function tearDown(): void
    {
        ClientHttpEnregistre::$simulateur = null;
        parent::tearDown();
    }

    private function admin(): Navigateur
    {
        $admin = $this->navigateur(ip: '192.0.2.43');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $admin->get('/admin/caisse');

        return $admin;
    }

    private function encaisser(Navigateur $nav, string $montant, string $moyen = 'especes'): string
    {
        $reponse = $nav->post('/caisse/encaissements', ['montant' => $montant, 'nature' => (string) $this->nombre("SELECT id FROM caisse_natures WHERE code = 'don'"),
            'moyen' => $moyen, 'caisse' => (string) $this->caisse], true, '/caisse/encaisser');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));

        return substr((string) $reponse->entete('Location'), \strlen('/caisse/encaissements/'));
    }

    /** @return array<string, mixed> */
    private function envoi(string $piece): array
    {
        return $this->ligne('SELECT statut, derniere_erreur, externe_id FROM caisse_envois WHERE piece = ?', [$piece]);
    }

    public function testDeBoutEnBout(): void
    {
        $admin = $this->admin();
        // Adresse en clair refusée en production seulement ; ici (test), http est accepté.
        self::assertSame(422, $admin->post('/admin/caisse/paheko', ['adresse' => 'ftp://paheko.test', 'identifiant' => 'portail'], true, '/admin/caisse')->statut());
        self::assertSame(303, $admin->post('/admin/caisse/paheko', ['adresse' => 'http://paheko.test/', 'identifiant' => 'portail', 'secret' => self::SECRET,
            'depuis' => date('Y').'-01-01'], true, '/admin/caisse')->statut());
        $page = $admin->get('/admin/caisse')->corps();
        self::assertStringNotContainsString(self::SECRET, $page);
        self::assertStringContainsString('valider la correspondance des comptes', self::texte($page));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM journal WHERE commentaire LIKE ? OR contexte LIKE ?', ['%'.self::SECRET.'%', '%'.self::SECRET.'%']));
        // Le secret chiffré n'est pas non plus recopié (paramètre « caisse.paheko.secret »).
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE champ = 'caisse.paheko.secret' AND ancienne_valeur IS NULL AND nouvelle_valeur IS NULL"));
        self::assertStringNotContainsString(self::SECRET, (string) @file_get_contents($this->racine->chemin.'/var/http-sortant.jsonl'));

        // Vérifier : connexion, exercice, comptes (plan sans 5112 : signalé).
        $this->paheko->comptes = ['512', '530', '754', '756', '706', '707'];
        $verification = self::texte($admin->post('/admin/caisse/paheko/verifier', [], true, '/admin/caisse')->corps());
        self::assertStringContainsString('Connexion réussie. Exercice(s) ouvert(s) : Exercice 2026.', $verification);
        self::assertStringContainsString('Comptes absents du plan comptable de Paheko : 5112.', $verification);
        $this->paheko->comptes[] = '5112';
        self::assertStringContainsString('comptes utilisés existent dans Paheko', self::texte($admin->post('/admin/caisse/paheko/verifier', [], true, '/admin/caisse')->corps()));
        $this->paheko->secret = 'autre';
        self::assertStringContainsString('Paheko refuse l\'identifiant', self::texte($admin->post('/admin/caisse/paheko/verifier', [], true, '/admin/caisse')->corps()));
        $this->paheko->secret = self::SECRET;

        // Rien n'est envoyé tant que les comptes ne sont pas validés.
        $bernard = $this->navigateur(ip: '192.0.2.150');
        $bernard->connecter('bernard', self::MOT_DE_PASSE);
        $bernard->get('/');
        $avant = $this->encaisser($bernard, '3');
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM caisse_envois'));
        self::assertSame(303, $admin->post('/admin/caisse/paheko/comptes', ['valides' => '1'], true, '/admin/caisse')->statut());
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM caisse_envois'), 'un encaissement antérieur à la validation n\'est pas rattrapé d\'office');

        // Une écriture par encaissement : référence, sens, comptes, montant.
        $piece = $this->encaisser($bernard, '10');
        self::assertSame(['envoye', null, 1], array_values(array_map(static fn ($v) => is_numeric($v) ? (int) $v : $v, $this->envoi($piece))));
        $e = $this->paheko->ecritures[0];
        self::assertSame([$piece, 'REVENUE', '530', '754', '10,00', date('Y-m-d')], [$e['reference'], $e['type'], $e['debit'], $e['credit'], $e['amount'], $e['date']]);
        self::assertStringNotContainsString($avant, json_encode($this->paheko->ecritures, JSON_THROW_ON_ERROR));

        // Paheko arrêté : l'encaissement est enregistré, l'écriture attend ; puis « Renvoyer », sans doublon.
        $this->paheko->arrete = true;
        $cheque = $this->encaisser($bernard, '25', 'cheque');
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM caisse_encaissements WHERE numero = ?', [$cheque]));
        self::assertSame(['erreur', 'Paheko injoignable'], [$this->envoi($cheque)['statut'], $this->envoi($cheque)['derniere_erreur']]);
        self::assertStringContainsString('1 écriture(s) non transmise(s) à Paheko', self::texte($admin->get('/')->corps()));
        $this->paheko->arrete = false;
        self::assertSame(303, $admin->post('/admin/caisse/paheko/envois/'.$cheque.'/renvoyer', [], true, '/admin/caisse')->statut());
        self::assertSame('envoye', $this->envoi($cheque)['statut']);
        self::assertSame(['5112', '754'], [$this->paheko->ecritures[1]['debit'], $this->paheko->ecritures[1]['credit']]);
        // Rejouer un envoi déjà fait dans Paheko (réponse perdue) : retrouvé par sa référence, pas recréé.
        $this->pdo->prepare("UPDATE caisse_envois SET statut = 'erreur' WHERE piece = ?")->execute([$cheque]);
        self::assertSame(303, $admin->post('/admin/caisse/paheko/envois/'.$cheque.'/renvoyer', [], true, '/admin/caisse')->statut());
        self::assertCount(2, $this->paheko->ecritures);
        self::assertSame(['envoye', 2], [$this->envoi($cheque)['statut'], (int) $this->envoi($cheque)['externe_id']]);

        // Annulation : contre-écriture.
        $gaelle = $this->gestionnaire('/caisse/encaissements/'.$piece);
        self::assertSame(303, $gaelle->post('/caisse/encaissements/'.$piece.'/annuler', ['motif' => 'Erreur'], true, '/caisse/encaissements/'.$piece)->statut());
        $contre = $this->paheko->ecritures[2];
        self::assertSame([$piece.'-ANNUL', '754', '530', '10,00'], [$contre['reference'], $contre['debit'], $contre['credit'], $contre['amount']]);

        // Remise : virement interne vers la banque, une écriture par moyen.
        $especes = $this->encaisser($bernard, '40');
        $ids = array_map('strval', [$this->nombre('SELECT id FROM caisse_encaissements WHERE numero = ?', [$especes]), $this->nombre('SELECT id FROM caisse_encaissements WHERE numero = ?', [$cheque])]);
        $remise = $gaelle->post('/caisse/remises', ['caisse' => (string) $this->caisse, 'encaissements' => $ids, 'date' => date('Y-m-d')], true, '/caisse/remises/nouvelle?caisse='.$this->caisse);
        $numero = substr((string) $remise->entete('Location'), \strlen('/caisse/remises/'));
        $virements = array_values(array_filter($this->paheko->ecritures, static fn (array $e): bool => str_starts_with($e['reference'], $numero)));
        self::assertSame([[$numero.'-ESP', 'TRANSFER', '512', '530', '40,00'], [$numero.'-CHQ', 'TRANSFER', '512', '5112', '25,00']],
            array_map(static fn (array $e): array => [$e['reference'], $e['type'], $e['debit'], $e['credit'], $e['amount']], $virements));

        // Exercice absent de Paheko : erreur claire, rien de perdu.
        $this->paheko->fin = date('Y').'-01-01';
        $hors = $this->encaisser($bernard, '7');
        self::assertStringContainsString('aucun exercice ouvert dans Paheko', (string) $this->envoi($hors)['derniere_erreur']);
        self::assertStringContainsString('aucun exercice ouvert', self::texte($admin->get('/admin/caisse')->corps()));
        // Suspendre : plus rien n'est planifié.
        self::assertSame(303, $admin->post('/admin/caisse/paheko/comptes', ['valides' => '0'], true, '/admin/caisse')->statut());
        $this->encaisser($bernard, '2');
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM caisse_envois e JOIN caisse_encaissements c ON c.numero = e.piece WHERE c.montant_centimes = 200'));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM journal WHERE commentaire LIKE ? OR contexte LIKE ?', ['%'.self::SECRET.'%', '%'.self::SECRET.'%']));
    }

    public function testRattrapageParLaTache(): void
    {
        $admin = $this->admin();
        $admin->post('/admin/caisse/paheko', ['adresse' => 'http://paheko.test', 'identifiant' => 'portail', 'secret' => self::SECRET, 'depuis' => date('Y').'-01-01'], true, '/admin/caisse');
        $admin->post('/admin/caisse/paheko/comptes', ['valides' => '1'], true, '/admin/caisse');
        $this->paheko->arrete = true;
        $bernard = $this->navigateur(ip: '192.0.2.151');
        $bernard->connecter('bernard', self::MOT_DE_PASSE);
        $bernard->get('/');
        $piece = $this->encaisser($bernard, '12');
        self::assertSame('erreur', $this->envoi($piece)['statut']);
        $this->paheko->arrete = false;
        // Plus d'une heure plus tard, la tâche réémet ; la boîte d'envoi part à la fin de la requête.
        $this->pdo->exec('UPDATE caisse_envois SET emis_le = UTC_TIMESTAMP() - INTERVAL 2 HOUR');
        $kernel = $this->navigateur()->kernel();
        $kernel->handle(\PortailAsso\Core\Kernel\Http\Request::creer('GET', '/connexion', [], ['Host' => 'portail.test']));
        self::assertSame(1, $kernel->conteneur()->get(PasserellePaheko::class)->rattraper());
        $kernel->terminer();
        self::assertSame('envoye', $this->envoi($piece)['statut']);
        self::assertCount(1, $this->paheko->ecritures);
    }
}
