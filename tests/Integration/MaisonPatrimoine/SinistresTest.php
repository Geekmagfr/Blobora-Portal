<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\MaisonPatrimoine;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Modules\Maison_patrimoine\Domain\Montant;
use Blobora\Modules\Maison_patrimoine\Module as ModuleMaison;
use Blobora\Tests\Integration\Stock\StockInstalle;
use Blobora\Tests\Support\Images;
use Blobora\Tests\Support\Navigateur;

/** MAI-05 — sinistres et suivi d'assurance (SPECIFICATION §7, §13, §15). */
final class SinistresTest extends StockInstalle
{
    private const URL = '/maison-patrimoine/sinistres';

    protected function modulesInstalles(): array
    {
        return [new ModuleMaison()];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerCompte('parent', Role::Contributeur);
        $this->creerCompte('lecteur', Role::Lecteur);
        $this->creerCompte('gestion', Role::Gestionnaire);
    }

    private function connecte(string $identifiant, string $ip): Navigateur
    {
        $nav = $this->navigateur(ip: $ip);
        $nav->connecter($identifiant, self::MOT_DE_PASSE);
        $nav->oublierJeton();
        $nav->get(self::URL);

        return $nav;
    }

    /** @param array<string, mixed> $saisie */
    private function sinistre(Navigateur $nav, array $saisie = []): string
    {
        $reponse = $nav->post(self::URL, $saisie + ['type' => 'degat_des_eaux', 'date' => self::jour('-3 days'), 'heure' => '07:30', 'circonstances' => 'Fuite sous l\'évier.'], true, self::URL.'/nouveau');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));

        return self::URL.'/'.$this->ligne('SELECT code FROM maison_patrimoine_sinistres ORDER BY id DESC LIMIT 1')['code'];
    }

    /** @param array<string, string|list<string>> $saisie */
    private function poster(Navigateur $nav, string $fiche, string $suite, array $saisie = [], int $attendu = 303): void
    {
        $reponse = $nav->post($fiche.$suite, $saisie, true, $fiche);
        self::assertSame($attendu, $reponse->statut(), $suite.' : '.self::texte($reponse->corps()));
    }

    private function version(): string
    {
        return (string) $this->nombre('SELECT version FROM maison_patrimoine_sinistres ORDER BY id DESC LIMIT 1');
    }

    private static function jour(string $decalage = ''): string
    {
        return (new \DateTimeImmutable('today '.$decalage))->format('Y-m-d');
    }

    public function testResteAChargeExactEtSuiviDAssuranceReserveAuxFinances(): void
    {
        $gestion = $this->connecte('gestion', '192.0.2.10');
        $url = $this->sinistre($gestion);
        $this->poster($gestion, $url, '/assurance', ['numero_dossier' => 'DOS-77-XY', 'expertise_le' => self::jour('-1 day'), 'expertise' => 'Franchise appliquée', 'version' => $this->version()]);
        foreach ([['depense', 'Plombier', '95,50'], ['depense', 'Peintre', '640'], ['indemnisation', 'Indemnité versée', '490']] as [$nature, $libelle, $montant]) {
            $this->poster($gestion, $url, '/montants', ['nature' => $nature, 'libelle' => $libelle, 'montant' => $montant, 'date_montant' => self::jour(), 'percue' => '1']);
        }
        // Annoncée mais pas encore perçue : hors du reste à charge.
        $this->poster($gestion, $url, '/montants', ['nature' => 'indemnisation', 'libelle' => 'Solde annoncé', 'montant' => '100', 'date_montant' => self::jour()]);
        foreach ([['nature' => 'autre', 'montant' => '10'], ['nature' => 'depense', 'montant' => '0'], ['nature' => 'depense', 'montant' => '-5'], ['nature' => 'depense', 'montant' => 'abc']] as $refus) {
            $this->poster($gestion, $url, '/montants', $refus + ['libelle' => 'X', 'date_montant' => self::jour()], 422);
        }
        self::assertSame(4, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_sinistres_montants'));

        $fiche = self::texte($gestion->get($url)->corps());
        self::assertStringContainsString('Reste à charge'.Montant::afficher(24_550), $fiche, '735,50 − 490,00');
        self::assertStringContainsString('Indemnisations attendues'.Montant::afficher(10_000), $fiche);
        self::assertStringContainsString('DOS-77-XY', $gestion->get($url)->corps());

        // Sans `finances` : ni dossier, ni expertise, ni montant, ni historique financier.
        foreach (['parent' => '192.0.2.11', 'lecteur' => '192.0.2.12'] as $compte => $ip) {
            $nav = $this->connecte($compte, $ip);
            $html = $nav->get($url)->corps();
            self::assertSame(200, $nav->get($url)->statut());
            foreach (['DOS-77-XY', 'Franchise appliquée', 'Plombier', 'Indemnité versée', '€', 'Suivi d\'assurance', '/montants', '/assurance'] as $secret) {
                self::assertStringNotContainsString($secret, $html, $compte.' : '.$secret);
            }
            self::assertStringNotContainsString('DOS-77-XY', $nav->get(self::URL)->corps());
        }
        $parent = $this->connecte('parent', '192.0.2.13');
        $parent->get($url);
        $this->poster($parent, $url, '/assurance', ['numero_dossier' => 'X', 'version' => $this->version()], 403);
        $this->poster($parent, $url, '/montants', ['nature' => 'depense', 'libelle' => 'X', 'montant' => '1', 'date_montant' => self::jour()], 403);
        $id = (string) $this->nombre('SELECT MIN(id) FROM maison_patrimoine_sinistres_montants');
        $this->poster($parent, $url, '/montants/'.$id.'/supprimer', [], 403);

        // Un montant d'un autre sinistre ne se retire pas depuis celui-ci.
        $autre = $this->sinistre($gestion, ['type' => 'grele']);
        $gestion->get($autre);
        $gestion->post($autre.'/montants/'.$id.'/supprimer', [], true, $autre);
        self::assertSame(4, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_sinistres_montants'));
        $gestion->get($url);
        $this->poster($gestion, $url, '/montants/'.$id.'/supprimer');
        self::assertStringContainsString('Reste à charge'.Montant::afficher(15_000), self::texte($gestion->get($url)->corps()));
    }

    public function testDeclarationEtatsPiecesEtValidation(): void
    {
        $gestion = $this->connecte('gestion', '192.0.2.20');
        foreach (['Cuisine', 'Grenier'] as $nom) {
            self::assertSame(303, $gestion->post('/admin/maison-patrimoine/pieces', ['nom' => $nom, 'niveau' => 'rez_de_chaussee'], true, '/admin/maison-patrimoine')->statut());
        }
        $pieces = array_map('strval', $this->pdo->query('SELECT id FROM maison_patrimoine_pieces ORDER BY id')->fetchAll(\PDO::FETCH_COLUMN));
        $parent = $this->connecte('parent', '192.0.2.21');
        $parent->get(self::URL.'/nouveau');
        foreach ([['type' => 'seisme'], ['heure' => '25:00'], ['date' => ''], ['date' => self::jour('+1 day')], ['circonstances' => ''], ['pieces' => ['999999']]] as $refus) {
            $saisie = $refus + ['type' => 'incendie', 'date' => self::jour(), 'heure' => '', 'circonstances' => 'Feu de cheminée'];
            self::assertSame(422, $parent->post(self::URL, $saisie, true, self::URL.'/nouveau')->statut(), json_encode($refus) ?: '');
        }
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_sinistres'));

        $url = $this->sinistre($parent, ['type' => 'tempete', 'heure' => '', 'pieces' => $pieces]);
        $x = $this->ligne('SELECT * FROM maison_patrimoine_sinistres');
        self::assertSame(['tempete', 'ouvert', self::jour('-3 days').' 00:00:00'], [$x['type'], $x['etat'], $x['survenu_le']]);
        self::assertSame(2, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_sinistres_pieces'));
        self::assertStringContainsString('Cuisine, Grenier', self::texte($parent->get($url)->corps()));

        // Changement d'état, pièce retirée ; noté dans l'historique.
        $parent->get($url.'/modifier');
        $this->poster($parent, $url, '', ['type' => 'tempete', 'etat' => 'declare', 'date' => self::jour('-3 days'), 'heure' => '22:15', 'circonstances' => 'Tuiles envolées', 'pieces' => [$pieces[1]], 'version' => $this->version()]);
        $x = $this->ligne('SELECT * FROM maison_patrimoine_sinistres');
        self::assertSame(['declare', self::jour('-3 days').' 22:15:00'], [$x['etat'], $x['survenu_le']]);
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_sinistres_pieces'));
        $page = '/admin/maison-patrimoine';
        self::assertLessThan(500, $gestion->post($page.'/pieces/'.$pieces[1].'/supprimer', [], true, $page)->statut());
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_pieces WHERE id = ?', [$pieces[1]]), 'une pièce touchée par un sinistre ne se supprime pas');
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'maison_patrimoine.sinistre' AND type_evenement = 'changement_etat'"));
        self::assertStringContainsString('Déclaré', self::texte($parent->get($url)->corps()));
        self::assertStringContainsString('Tuiles envolées', self::texte($this->connecte('lecteur', '192.0.2.22')->get(self::URL)->corps()).self::texte($this->connecte('lecteur', '192.0.2.23')->get($url)->corps()));

        // Un état inconnu est refusé ; un envoi avec une version dépassée donne un conflit.
        $parent->get($url.'/modifier');
        $this->poster($parent, $url, '', ['type' => 'tempete', 'etat' => 'perdu', 'date' => self::jour(), 'circonstances' => 'X', 'version' => $this->version()], 422);
        $this->poster($parent, $url, '', ['type' => 'tempete', 'etat' => 'clos', 'date' => self::jour(), 'circonstances' => 'X', 'version' => '1'], 409);
        self::assertSame('declare', $this->ligne('SELECT etat FROM maison_patrimoine_sinistres')['etat']);
    }

    public function testDroitsSurChaqueRoute(): void
    {
        $gestion = $this->connecte('gestion', '192.0.2.30');
        $url = $this->sinistre($gestion);
        $lecteur = $this->connecte('lecteur', '192.0.2.31');
        self::assertSame(200, $lecteur->get(self::URL)->statut());
        self::assertSame(200, $lecteur->get($url)->statut());
        foreach ([self::URL.'/nouveau', $url.'/modifier'] as $page) {
            self::assertSame(403, $lecteur->get($page)->statut(), $page);
        }
        foreach ([self::URL, $url, $url.'/corbeille', $url.'/photos', $url.'/photos/1/supprimer', $url.'/assurance', $url.'/montants', $url.'/montants/1/supprimer'] as $page) {
            self::assertSame(403, $lecteur->post($page, ['type' => 'autre'], true, $url)->statut(), 'POST '.$page);
        }
        $anonyme = $this->navigateur(ip: '192.0.2.32');
        foreach ([self::URL, self::URL.'/nouveau', $url, $url.'/modifier'] as $page) {
            self::assertSame(302, $anonyme->get($page)->statut(), $page);
        }
        self::assertSame(404, $gestion->get(self::URL.'/AAAAAAAAAA')->statut());
        $parent = $this->connecte('parent', '192.0.2.33');
        $parent->get($url.'/modifier');
        self::assertSame(403, $parent->post($url, ['type' => 'autre', 'version' => $this->version(), '_csrf' => 'faux'], false)->statut());
    }

    public function testCorbeillePhotosEtSuppressionDefinitive(): void
    {
        $gestion = $this->connecte('gestion', '192.0.2.40');
        $url = $this->sinistre($gestion, ['circonstances' => 'Canalisation gelée']);
        $autre = $this->sinistre($gestion, ['type' => 'panne', 'circonstances' => 'Chaudière arrêtée']);
        $dossier = sys_get_temp_dir().'/maison-'.bin2hex(random_bytes(4));
        mkdir($dossier);
        $gestion->get($url);
        self::assertSame(422, $gestion->post($url.'/photos', ['moment' => 'constat'], true, $url)->statut());
        $envoi = $gestion->televerserPlusieurs($url.'/photos', ['moment' => 'constat'], 'photos', [Images::jpegAvecGps($dossier, 1200, 900)], $url);
        self::assertSame(303, $envoi->statut(), self::texte($envoi->corps()));
        $gestion->get($url);
        self::assertSame(303, $gestion->televerserPlusieurs($url.'/photos', ['moment' => 'remise'], 'photos', [Images::jpegAvecGps($dossier, 800, 600)], $url)->statut());
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM photos WHERE entite_type = 'maison_patrimoine.sinistre_constat'"));
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM photos WHERE entite_type = 'maison_patrimoine.sinistre_remise'"));
        self::assertStringContainsString('Photo ajoutée', self::texte($gestion->get($url)->corps()), 'photos dans l\'historique');
        $uuid = (string) $this->ligne("SELECT f.uuid FROM photos p JOIN fichiers f ON f.id = p.fichier_id WHERE p.entite_type = 'maison_patrimoine.sinistre_constat'")['uuid'];

        $lecteur = $this->connecte('lecteur', '192.0.2.41');
        self::assertStringContainsString($url.'/images/'.$uuid, $lecteur->get($url)->corps());
        $image = $lecteur->get($url.'/images/'.$uuid);
        self::assertSame(200, $image->statut());
        self::assertStringNotContainsString('GPS', $image->corps());
        self::assertSame(200, $lecteur->get($url.'/images/'.$uuid.'/miniature')->statut());
        self::assertSame(404, $lecteur->get($autre.'/images/'.$uuid)->statut(), 'photo d\'un autre sinistre');

        // Avec un montant, un parent ne peut pas mettre le sinistre à la corbeille.
        $gestion->get($url);
        $this->poster($gestion, $url, '/montants', ['nature' => 'depense', 'libelle' => 'Plombier', 'montant' => '120', 'date_montant' => self::jour(), 'percue' => '1']);
        $parent = $this->connecte('parent', '192.0.2.42');
        $parent->get($url);
        $parent->post($url.'/corbeille', [], true, $url);
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_sinistres WHERE supprime_le IS NOT NULL'));
        $parent->get($autre);
        $this->poster($parent, $autre, '/corbeille');
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_sinistres WHERE supprime_le IS NOT NULL'), 'sans montant : un parent peut');

        $id = $this->nombre('SELECT id FROM maison_patrimoine_sinistres WHERE code = ?', [substr($url, -10)]);
        $gestion->get($url);
        $this->poster($gestion, $url, '/corbeille');
        self::assertSame(404, $lecteur->get($url)->statut());
        self::assertSame(404, $lecteur->get($url.'/images/'.$uuid)->statut(), 'à la corbeille : image non servie');
        $corbeille = self::texte($gestion->get('/corbeille')->corps());
        self::assertStringContainsString('Canalisation gelée', $corbeille);
        self::assertStringNotContainsString('120', $corbeille);
        self::assertSame(303, $gestion->post('/corbeille/maison_patrimoine.sinistre/'.$id.'/restaurer', [], true, '/corbeille')->statut());
        self::assertSame(200, $lecteur->get($url)->statut());
        $gestion->get($url);
        $this->poster($gestion, $url, '/corbeille');
        self::assertContains($gestion->post('/corbeille/maison_patrimoine.sinistre/'.$id.'/supprimer', ['confirmer' => '1'], true, '/corbeille')->statut(), [302, 303]);
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_sinistres WHERE id = ?', [$id]));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_sinistres_montants'));
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM photos WHERE entite_type LIKE 'maison_patrimoine.sinistre%'"));
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'maison_patrimoine.sinistre' AND type_evenement = 'suppression_definitive'"), 'le journal reste');
    }
}
