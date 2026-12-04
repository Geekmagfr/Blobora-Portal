<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Caisse;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Infrastructure\Http\ClientHttpEnregistre;
use Blobora\Modules\Caisse\Module as ModuleCaisse;
use Blobora\Modules\Caisse\Paheko\PasserellePaheko;
use Blobora\Modules\Messagerie\Module as ModuleMessagerie;
use Blobora\Modules\Stock\Module as ModuleStock;
use Blobora\Tests\Integration\Stock\StockInstalle;
use Blobora\Tests\Support\Navigateur;
use Blobora\Tests\Support\PahekoSimule;

/**
 * Phase 59 — la Caisse dans une copie d'essai (docs/specifications/environnements.md §11, ADR 0043) :
 * aucune écriture dans Paheko, pièces « à envoyer », mention « SPÉCIMEN », export renommé,
 * effets affichés dans le panneau Détails.
 */
final class EnvironnementCaisseTest extends StockInstalle
{
    private const SECRET = 'secret-api-paheko';

    private PahekoSimule $paheko;

    protected function modulesInstalles(): array
    {
        return [new ModuleStock(), new ModuleCaisse(), new ModuleMessagerie()];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->paheko = new PahekoSimule(debut: date('Y').'-01-01', fin: date('Y').'-12-31');
        ClientHttpEnregistre::$simulateur = \Closure::fromCallable($this->paheko);
    }

    protected function tearDown(): void
    {
        ClientHttpEnregistre::$simulateur = null;
        parent::tearDown();
    }

    private function recette(string $ip): Navigateur
    {
        return new Navigateur($this->racine->chemin, $this->modulesInstalles(), $ip, ['PORTAIL_ENVIRONNEMENT' => 'recette']);
    }

    /** Passerelle réglée et comptes validés, comme sur un portail de production restauré. */
    private function configurerPaheko(): Navigateur
    {
        $admin = $this->recette('192.0.2.59');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $admin->get('/admin/caisse');
        self::assertSame(303, $admin->post('/admin/caisse/paheko', ['adresse' => 'http://paheko.test/', 'identifiant' => 'portail', 'secret' => self::SECRET,
            'depuis' => date('Y').'-01-01'], true, '/admin/caisse')->statut());
        self::assertSame(303, $admin->post('/admin/caisse/paheko/comptes', ['valides' => '1'], true, '/admin/caisse')->statut());

        return $admin;
    }

    public function testAucuneEcritureDansPahekoEnRecette(): void
    {
        $admin = $this->configurerPaheko();
        self::assertStringContainsString('aucune écriture n&#039;est envoyée à Paheko', $admin->get('/admin/caisse')->corps());

        $this->creerCompte('bernard', Role::Contributeur);
        $bernard = $this->recette('192.0.2.159');
        $bernard->connecter('bernard', self::MOT_DE_PASSE);
        $bernard->get('/');
        $caisse = $this->nombre("SELECT id FROM caisse_caisses WHERE libelle = 'Caisse atelier'");
        $reponse = $bernard->post('/caisse/encaissements', ['montant' => '10', 'nature' => (string) $this->nombre("SELECT id FROM caisse_natures WHERE code = 'don'"),
            'moyen' => 'especes', 'caisse' => (string) $caisse], true, '/caisse/encaisser');
        self::assertSame(303, $reponse->statut());
        $piece = substr((string) $reponse->entete('Location'), \strlen('/caisse/encaissements/'));

        // L'envoi est planifié (rien n'est perdu) mais jamais transmis : la boîte d'envoi le retient.
        self::assertSame([], $this->paheko->ecritures);
        self::assertSame('attente', $this->ligne('SELECT statut FROM caisse_envois WHERE piece = ?', [$piece])['statut']);
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM evenements_sortants WHERE statut = 'retenu'"));

        // Un appel direct de la passerelle ne part pas non plus, et le rattrapage ne réémet rien.
        $kernel = $this->recette('192.0.2.60')->kernel();
        $kernel->demarrer();
        $passerelle = $kernel->conteneur()->get(PasserellePaheko::class);
        self::assertSame('retenu : environnement recette', $passerelle->envoyerPiece($piece));
        self::assertSame(0, $passerelle->rattraper());
        self::assertSame([], $this->paheko->ecritures);
        self::assertSame('attente', $this->ligne('SELECT statut FROM caisse_envois WHERE piece = ?', [$piece])['statut'], 'la pièce reste à envoyer');

        // Document officiel : mention « SPÉCIMEN » sur la pièce et export renommé.
        $fiche = $admin->get('/caisse/encaissements/'.$piece)->corps();
        self::assertStringContainsString('class="specimen"', $fiche);
        self::assertStringContainsString('carte--specimen', $fiche);
        self::assertStringContainsString('filename="SPECIMEN-caisse-encaissements-', (string) $admin->get('/caisse/export')->entete('Content-Disposition'));

        // Panneau Détails : ce que deviennent les effets déclarés par le module.
        $details = $admin->get('/admin/parametres/modules/caisse/details')->corps();
        self::assertStringContainsString('Effets hors du portail, dans cet environnement (Recette)', $details);
        self::assertStringContainsString('Documents officiels (pièces numérotées, reçus) : simulés', $details);
    }

    public function testRienNeChangeEnProduction(): void
    {
        $admin = $this->navigateur(ip: '192.0.2.61');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $caisse = $this->nombre("SELECT id FROM caisse_caisses WHERE libelle = 'Caisse atelier'");
        $admin->get('/caisse/encaisser');
        $reponse = $admin->post('/caisse/encaissements', ['montant' => '5', 'nature' => (string) $this->nombre("SELECT id FROM caisse_natures WHERE code = 'don'"),
            'moyen' => 'especes', 'caisse' => (string) $caisse], true, '/caisse/encaisser');
        $piece = substr((string) $reponse->entete('Location'), \strlen('/caisse/encaissements/'));

        self::assertStringNotContainsString('class="specimen"', $admin->get('/caisse/encaissements/'.$piece)->corps());
        self::assertStringContainsString('filename="caisse-encaissements-', (string) $admin->get('/caisse/export')->entete('Content-Disposition'));
        self::assertStringContainsString('Envois vers d&#039;autres applications (Paheko, Nextcloud Talk…) : réels', $admin->get('/admin/parametres/modules/messagerie/details')->corps());
    }
}
