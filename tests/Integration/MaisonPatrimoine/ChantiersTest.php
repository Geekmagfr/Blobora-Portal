<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\MaisonPatrimoine;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Modules\Maison_patrimoine\Module as ModuleMaison;
use Blobora\Tests\Integration\Stock\StockInstalle;
use Blobora\Tests\Support\Images;
use Blobora\Tests\Support\Navigateur;

/**
 * MAI-02 — module Blobora: Maison & Patrimoine 1.0.0 (modules/maison_patrimoine/SPECIFICATION.md §4, §13 à §18).
 */
final class ChantiersTest extends StockInstalle
{
    private const URL = '/maison-patrimoine/chantiers';

    private const ADMIN_URL = '/admin/maison-patrimoine';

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
    private function chantier(Navigateur $nav, array $saisie): string
    {
        $reponse = $nav->post(self::URL, $saisie, true, self::URL.'/nouveau');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));

        return (string) $this->pdo->query('SELECT code FROM maison_patrimoine_chantiers ORDER BY id DESC LIMIT 1')->fetchColumn();
    }

    private function id(string $code): int
    {
        return $this->nombre('SELECT id FROM maison_patrimoine_chantiers WHERE code = ?', [$code]);
    }

    private function version(string $code): string
    {
        return (string) $this->nombre('SELECT version FROM maison_patrimoine_chantiers WHERE code = ?', [$code]);
    }

    /** @param array<string, string> $saisie */
    private function ligneCout(Navigateur $nav, string $code, string $nature, array $saisie): int
    {
        $reponse = $nav->post(self::URL.'/'.$code.'/couts', ['nature' => $nature] + $saisie, true, self::URL.'/'.$code);
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));

        return $this->nombre('SELECT MAX(id) FROM maison_patrimoine_lignes');
    }

    /** @param array<string, string> $saisie */
    private function photo(Navigateur $nav, string $code, array $saisie = []): int
    {
        $chemin = Images::jpegAvecGps($this->sources(), 1200, 900);
        $reponse = $nav->televerserPlusieurs(self::URL.'/'.$code.'/photos', $saisie + ['moment' => 'avant', 'prise_le' => ''], 'photos', [$chemin], self::URL.'/'.$code.'/photos/ajouter');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));

        return $this->nombre('SELECT MAX(id) FROM maison_patrimoine_photos');
    }

    private function sources(): string
    {
        $dossier = sys_get_temp_dir().'/maison-'.bin2hex(random_bytes(4));
        mkdir($dossier);

        return $dossier;
    }

    private static function jour(string $decalage): string
    {
        return (new \DateTimeImmutable('today '.$decalage))->format('Y-m-d');
    }

    public function testUnChantierSeCreeAvecSonSeulTitreEtUnModeleAjouteSesJalons(): void
    {
        $parent = $this->connecte('parent', '192.0.2.10');
        $vide = $this->chantier($parent, ['titre' => 'Repeindre le salon']);
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_jalons WHERE chantier_id = ?', [$this->id($vide)]));

        $pac = $this->chantier($parent, ['titre' => 'Pompe à chaleur', 'modele' => 'pompe_a_chaleur']);
        self::assertSame(6, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_jalons WHERE chantier_id = ?', [$this->id($pac)]));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_jalons WHERE date_prevue IS NOT NULL OR debut_reel IS NOT NULL OR fin_reelle IS NOT NULL'));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_lignes'));
        self::assertSame($this->valeurId('maison_patrimoine.type_travaux', 'chauffage'), $this->nombre('SELECT type_id FROM maison_patrimoine_chantiers WHERE code = ?', [$pac]));
        self::assertStringContainsString('Mise en service', self::texte($parent->get(self::URL.'/'.$pac)->corps()));

        $refus = $parent->post(self::URL, ['titre' => '', 'description' => 'À garder'], true, self::URL.'/nouveau');
        self::assertSame(422, $refus->statut());
        self::assertStringContainsString('À garder', $refus->corps(), 'la saisie est conservée');
        self::assertSame(422, $parent->post(self::URL, ['titre' => 'X', 'debut_prevu' => '2026-05-02', 'fin_prevue' => '2026-05-01'], true, self::URL.'/nouveau')->statut());
    }

    public function testJalonEnRetardDansAFaireSaufChantierClosOuALaCorbeille(): void
    {
        $parent = $this->connecte('parent', '192.0.2.11');
        $code = $this->chantier($parent, ['titre' => 'Isolation du grenier']);
        $url = self::URL.'/'.$code;
        self::assertSame(303, $parent->post($url.'/jalons', ['libelle' => 'Pose de la laine', 'date_prevue' => self::jour('-1 day')], true, $url)->statut());
        self::assertStringContainsString('En retard', self::texte($parent->get($url)->corps()));
        self::assertStringContainsString('Pose de la laine', self::texte($parent->get('/')->corps()));
        self::assertStringContainsString('Isolation du grenier', self::texte($parent->get(self::URL.'?retard=1')->corps()));
        self::assertStringNotContainsString('devait être fait', self::texte($this->connecte('lecteur', '192.0.2.12')->get('/')->corps()), '« À faire » : seulement pour qui peut modifier');

        $etat = fn (array $saisie): int => $parent->post($url.'/etat', $saisie + ['version' => $this->version($code)], true, $url)->statut();
        self::assertSame(422, $etat(['etat' => 'abandonne', 'motif_abandon' => '']), 'un motif est demandé');
        foreach ([['etat' => 'termine', 'fin_reelle' => self::jour('')], ['etat' => 'abandonne', 'motif_abandon' => 'Trop tard']] as $clos) {
            self::assertSame(303, $etat($clos));
            self::assertStringNotContainsString('devait être fait', self::texte($parent->get('/')->corps()), $clos['etat']);
            self::assertSame(303, $etat(['etat' => 'envisage']));
            self::assertStringContainsString('devait être fait', self::texte($parent->get('/')->corps()));
        }
        self::assertSame(303, $parent->post($url.'/corbeille', [], true, $url)->statut());
        self::assertStringNotContainsString('devait être fait', self::texte($parent->get('/')->corps()));
        self::assertSame(404, $parent->get($url)->statut());

        // Restauration par un gestionnaire : le retard revient.
        $gestion = $this->connecte('gestion', '192.0.2.13');
        self::assertStringContainsString('Isolation du grenier', self::texte($gestion->get('/corbeille')->corps()));
        self::assertSame(303, $gestion->post('/corbeille/maison_patrimoine.chantier/'.$this->id($code).'/restaurer', [], true, '/corbeille')->statut());
        self::assertSame(200, $parent->get($url)->statut());

        // Commencer puis terminer le jalon propose « En cours », sans l'imposer.
        $jalon = $this->nombre('SELECT id FROM maison_patrimoine_jalons');
        $parent->get($url);
        self::assertSame(303, $parent->post($url.'/jalons/'.$jalon.'/commencer', ['version' => (string) $this->nombre('SELECT version FROM maison_patrimoine_jalons')], true, $url)->statut());
        self::assertStringContainsString('Voulez-vous passer ce chantier', self::texte($parent->get($url)->corps()));
        self::assertSame('envisage', $this->ligne('SELECT etat FROM maison_patrimoine_chantiers')['etat']);
        $parent->post($url.'/jalons/'.$jalon.'/terminer', ['version' => '0'], true, $url);
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_jalons WHERE fin_reelle IS NOT NULL'), 'version périmée : rien ne change');
    }

    public function testAucunMontantPourLecteurNiContributeur(): void
    {
        $gestion = $this->connecte('gestion', '192.0.2.20');
        $code = $this->chantier($gestion, ['titre' => 'Toiture neuve', 'budget' => '17 777,77']);
        $url = self::URL.'/'.$code;
        $devis = $this->ligneCout($gestion, $code, 'devis', ['libelle' => 'DevisSecret', 'montant' => '18888,88', 'etat' => 'retenu', 'reference' => 'REFSECRET']);
        $facture = $this->ligneCout($gestion, $code, 'facture', ['libelle' => 'FactureSecrete', 'montant' => '3333,33', 'date_ligne' => self::jour('-3 days'), 'devis_id' => (string) $devis]);
        $fiche = self::texte($gestion->get($url)->corps());
        self::assertMatchesRegularExpression('/18\s888,88/u', $fiche);
        self::assertMatchesRegularExpression('/17\s777,77/u', self::texte($gestion->get('/maison-patrimoine')->corps().$gestion->get('/maison-patrimoine/couts')->corps()));
        $export = $gestion->get('/maison-patrimoine/couts/export');
        self::assertStringContainsString('text/csv', (string) $export->entete('Content-Type'));
        self::assertStringContainsString('18888,88', $export->corps());

        $secrets = '/17\D{0,8}777|18\D{0,8}888|3\D{0,8}333,33|DevisSecret|FactureSecrete|REFSECRET|Trop-perçu|Coût net/u';
        foreach (['lecteur' => '192.0.2.21', 'parent' => '192.0.2.22'] as $compte => $ip) {
            $nav = $this->connecte($compte, $ip);
            foreach (['/' => '', '/maison-patrimoine' => '', self::URL => '', self::URL.'?affichage=tableau' => '', $url => '', '/recherche?q=Toiture' => '',
                '/recherche?q=REFSECRET' => 'REFSECRET', '/recherche?q=DevisSecret' => 'DevisSecret'] as $page => $cherche) {
                $reponse = $nav->get($page);
                self::assertSame(200, $reponse->statut(), $page);
                // HTML complet, attributs compris ; seul le mot cherché, que la page réaffiche, est retiré.
                self::assertDoesNotMatchRegularExpression($secrets, '' === $cherche ? $reponse->corps() : str_replace($cherche, '', $reponse->corps()), $compte.' '.$page);
                self::assertStringNotContainsString('/couts', $reponse->corps(), $compte.' '.$page);
            }
            foreach (['/maison-patrimoine/couts', '/maison-patrimoine/couts/export', $url.'/couts/nouveau?nature=devis', $url.'/couts/'.$facture.'/modifier'] as $page) {
                self::assertSame(403, $nav->get($page)->statut(), $compte.' '.$page);
            }
            $nav->get($url);
            foreach ([$url.'/couts', $url.'/couts/'.$facture, $url.'/couts/'.$facture.'/supprimer'] as $page) {
                self::assertSame(403, $nav->post($page, ['nature' => 'devis', 'libelle' => 'X', 'montant' => '1'], true, $url)->statut(), $compte.' POST '.$page);
            }
        }
        $parent = $this->connecte('parent', '192.0.2.23');
        $parent->get($url);
        self::assertSame(403, $parent->post($url, ['titre' => 'Toiture neuve', 'budget' => '1', 'version' => $this->version($code)], true, $url)->statut(), 'un budget envoyé sans le droit est refusé');
        self::assertSame(303, $parent->post($url, ['titre' => 'Toiture refaite', 'version' => $this->version($code)], true, $url)->statut());
        self::assertSame('17777.77', $this->ligne('SELECT budget FROM maison_patrimoine_chantiers')['budget'], 'le budget caché ne s\'efface pas');
        $parent->post($url.'/corbeille', [], true, $url);
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_chantiers WHERE supprime_le IS NOT NULL'), 'un chantier avec des coûts : gestionnaires seulement');
        self::assertDoesNotMatchRegularExpression($secrets, self::texte($parent->get($url)->corps()));
    }

    public function testBilanDuDevisRetenuEtChantierAbandonneToujoursCompte(): void
    {
        $gestion = $this->connecte('gestion', '192.0.2.30');
        $code = $this->chantier($gestion, ['titre' => 'Salle de bain', 'budget' => '5000']);
        $autre = $this->chantier($gestion, ['titre' => 'Autre chantier']);
        $url = self::URL.'/'.$code;
        $devis = $this->ligneCout($gestion, $code, 'devis', ['libelle' => 'Plomberie', 'montant' => '6000', 'etat' => 'retenu']);
        $this->ligneCout($gestion, $code, 'facture', ['libelle' => 'Acompte', 'montant' => '2000', 'devis_id' => (string) $devis]);
        self::assertMatchesRegularExpression('/Coût attendu\s*6\s000,00/u', self::texte($gestion->get($url)->corps()), 'facture rattachée : jamais comptée deux fois');
        self::assertSame(422, $gestion->post(self::URL.'/'.$autre.'/couts', ['nature' => 'facture', 'libelle' => 'F', 'montant' => '10', 'devis_id' => (string) $devis], true, $url)->statut(), 'devis d\'un autre chantier');
        self::assertSame(422, $gestion->post($url.'/couts', ['nature' => 'paiement', 'libelle' => 'P', 'montant' => '10'], true, $url)->statut(), 'un paiement est daté');
        self::assertSame(422, $gestion->post($url.'/couts', ['nature' => 'avoir', 'libelle' => 'A', 'montant' => '-10'], true, $url)->statut());
        $gestion->post($url.'/couts/'.$devis.'/supprimer', [], true, $url);
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_lignes WHERE id = ?', [$devis]), 'devis rattaché : non supprimé');

        self::assertSame(303, $gestion->post($url.'/etat', ['etat' => 'abandonne', 'motif_abandon' => 'Artisan indisponible', 'version' => $this->version($code)], true, $url)->statut());
        self::assertMatchesRegularExpression('/Reste à payer\s*2\s000,00/u', self::texte($gestion->get($url)->corps()));
        self::assertMatchesRegularExpression('/Reste à payer\s*2\s000,00/u', self::texte($gestion->get('/maison-patrimoine/couts')->corps()));
    }

    public function testPhotosComparaisonEtRattachementAuMemeChantier(): void
    {
        $parent = $this->connecte('parent', '192.0.2.40');
        $a = $this->chantier($parent, ['titre' => 'Cuisine', 'modele' => 'domotique']);
        $b = $this->chantier($parent, ['titre' => 'Garage', 'modele' => 'domotique']);
        $jalonB = (string) $this->nombre('SELECT MIN(id) FROM maison_patrimoine_jalons WHERE chantier_id = ?', [$this->id($b)]);
        $avant = $this->photo($parent, $a, ['prise_le' => self::jour('-9 days')]);
        $apres = $this->photo($parent, $a, ['moment' => 'apres']);
        $ailleurs = $this->photo($parent, $b);

        $url = self::URL.'/'.$a;
        $version = (string) $this->nombre('SELECT version FROM maison_patrimoine_photos WHERE id = ?', [$avant]);
        self::assertSame(422, $parent->post($url.'/photos/'.$avant, ['moment' => 'avant', 'jalon_id' => $jalonB, 'version' => $version], true, $url)->statut(), 'jalon d\'un autre chantier');
        self::assertSame(404, $parent->post($url.'/photos/'.$ailleurs.'/supprimer', [], true, $url)->statut());
        self::assertSame(422, $parent->post($url.'/comparaisons', ['avant_id' => (string) $avant, 'apres_id' => (string) $ailleurs], true, $url)->statut());
        self::assertSame(422, $parent->post($url.'/comparaisons', ['avant_id' => (string) $avant, 'apres_id' => (string) $avant], true, $url)->statut());
        self::assertSame(303, $parent->post($url.'/comparaisons', ['avant_id' => (string) $avant, 'apres_id' => (string) $apres, 'titre' => 'Plan de travail'], true, $url)->statut());

        $html = $this->connecte('lecteur', '192.0.2.41')->get($url)->corps();
        self::assertStringContainsString('data-comparateur', $html);
        self::assertStringContainsString('type="range"', $html);
        self::assertMatchesRegularExpression('/data-comparateur-reglages hidden/', $html, 'sans script : les deux photos, sans réglage inutile');
        self::assertSame(0, preg_match('/\sstyle="/', $html), 'aucun style en ligne (CSP)');

        // Images : accès contrôlé, adresse propre au chantier, GPS retiré.
        $uuid = (string) $this->pdo->query('SELECT f.uuid FROM maison_patrimoine_photos p JOIN photos n ON n.id = p.photo_id JOIN fichiers f ON f.id = n.fichier_id WHERE p.id = '.$avant)->fetchColumn();
        $image = $parent->get($url.'/images/'.$uuid);
        self::assertSame(200, $image->statut());
        self::assertStringStartsWith('image/', (string) $image->entete('Content-Type'));
        self::assertStringNotContainsString('GPS', $image->corps());
        self::assertStringNotContainsString('Exif', $image->corps());
        self::assertSame(200, $parent->get($url.'/images/'.$uuid.'/miniature')->statut());
        self::assertSame(404, $parent->get(self::URL.'/'.$b.'/images/'.$uuid)->statut());
        self::assertNotSame(200, $this->navigateur(ip: '192.0.2.42')->get($url.'/images/'.$uuid)->statut(), 'jamais sans connexion');

        // Un fichier qui n'est pas une image est refusé.
        $texte = $this->sources().'/photo.jpg';
        file_put_contents($texte, 'ceci n\'est pas une image');
        $parent->televerserPlusieurs($url.'/photos', ['moment' => 'avant'], 'photos', [$texte], $url);
        self::assertSame(2, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_photos WHERE chantier_id = ?', [$this->id($a)]));

        // Supprimer une photo comparée demande une confirmation.
        self::assertSame(422, $parent->post($url.'/photos/'.$avant.'/supprimer', [], true, $url)->statut());
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_comparaisons'));
        self::assertSame(303, $parent->post($url.'/photos/'.$avant.'/supprimer', ['confirmer' => '1'], true, $url)->statut());
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_comparaisons'));
    }

    public function testPieceUtiliseeSArchiveEtNeSeSupprimePas(): void
    {
        $gestion = $this->connecte('gestion', '192.0.2.50');
        self::assertSame(303, $gestion->post(self::ADMIN_URL.'/pieces/courantes', ['courantes' => ['salon', 'cave']], true, self::ADMIN_URL)->statut());
        self::assertSame(422, $gestion->post(self::ADMIN_URL.'/pieces', ['nom' => '', 'niveau' => 'etage'], true, self::ADMIN_URL)->statut());
        $salon = $this->nombre("SELECT id FROM maison_patrimoine_pieces WHERE nom = 'Salon'");
        $cave = $this->nombre("SELECT id FROM maison_patrimoine_pieces WHERE nom = 'Cave'");
        $code = $this->chantier($gestion, ['titre' => 'Parquet', 'pieces' => [(string) $salon]]);
        $gestion->post(self::ADMIN_URL.'/pieces/'.$salon.'/supprimer', [], true, self::ADMIN_URL);
        $gestion->post(self::ADMIN_URL.'/pieces/'.$cave.'/supprimer', [], true, self::ADMIN_URL);
        self::assertSame([$salon], array_map('intval', $this->pdo->query('SELECT id FROM maison_patrimoine_pieces')->fetchAll(\PDO::FETCH_COLUMN)));

        $piece = $this->ligne('SELECT version, ordre FROM maison_patrimoine_pieces');
        self::assertSame(303, $gestion->post(self::ADMIN_URL.'/pieces/'.$salon, ['nom' => 'Salon', 'niveau' => 'rez_de_chaussee', 'ordre' => (string) $piece['ordre'], 'version' => (string) $piece['version']], true, self::ADMIN_URL)->statut());
        self::assertSame(0, $this->nombre('SELECT actif FROM maison_patrimoine_pieces'));
        self::assertStringNotContainsString('name="pieces[]"', $gestion->get(self::URL.'/nouveau')->corps());
        self::assertStringContainsString('Salon', $gestion->get(self::URL.'/'.$code.'/modifier')->corps(), 'le chantier garde sa pièce archivée');
        self::assertSame(403, $this->connecte('parent', '192.0.2.51')->get(self::ADMIN_URL)->statut());
    }

    public function testDeuxModificationsSimultaneesDonnentUnConflit(): void
    {
        $parent = $this->connecte('parent', '192.0.2.60');
        $code = $this->chantier($parent, ['titre' => 'Clôture']);
        $url = self::URL.'/'.$code;
        $version = $this->version($code);
        self::assertSame(303, $parent->post($url, ['titre' => 'Clôture en bois', 'version' => $version], true, $url)->statut());
        $conflit = $parent->post($url, ['titre' => 'Clôture en métal', 'version' => $version], true, $url);
        self::assertSame(409, $conflit->statut());
        self::assertStringContainsString('modifiée entre-temps', self::texte($conflit->corps()));
        self::assertSame('Clôture en bois', $this->ligne('SELECT titre FROM maison_patrimoine_chantiers')['titre']);
        self::assertSame(403, $this->connecte('lecteur', '192.0.2.61')->post($url, ['titre' => 'X', 'version' => $version], true, $url)->statut());
        self::assertSame(403, $parent->post($url, ['titre' => 'X', 'version' => $version, '_csrf' => 'faux'], false)->statut());
    }

    public function testDemonstrationChargeeEtSupprimee(): void
    {
        $admin = $this->navigateur(ip: '192.0.2.70');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $admin->oublierJeton();
        $reel = $this->chantier($admin, ['titre' => 'Chantier réel']);
        $admin->get('/admin/demo');
        $admin->post('/admin/demo/charger', [], true, '/admin/demo');
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_chantiers'), 'refusée sur une base avec des données réelles');
        $this->pdo->prepare('DELETE FROM maison_patrimoine_chantiers WHERE code = ?')->execute([$reel]);

        $charge = $admin->post('/admin/demo/charger', [], true, '/admin/demo');
        self::assertSame(200, $charge->statut(), self::texte($charge->corps()));
        foreach (['pieces' => 8, 'chantiers' => 6, 'cahiers' => 2, 'rubriques' => 12, 'comparaisons' => 2, 'equipements' => 2, 'garanties' => 3, 'entretiens' => 2, 'interventions' => 3, 'frais' => 4, 'frais_montants' => 6, 'tarifs' => 7, 'tarifs_taxes' => 9, 'credits' => 2, 'echeanciers' => 4, 'sinistres' => 2, 'sinistres_montants' => 4, 'journal' => 3] as $table => $attendu) {
            self::assertSame($attendu, $this->nombre("SELECT COUNT(*) FROM maison_patrimoine_{$table} WHERE is_demo = 1"), $table);
        }
        foreach (['pieces', 'chantiers', 'cahiers', 'rubriques', 'jalons', 'lignes', 'photos', 'comparaisons', 'equipements', 'garanties', 'entretiens', 'interventions', 'frais', 'frais_montants', 'tarifs', 'tarifs_taxes', 'credits', 'echeanciers', 'echeances', 'sinistres', 'sinistres_montants', 'journal'] as $table) {
            self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM maison_patrimoine_{$table} WHERE is_demo = 0"), $table);
        }
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM maison_patrimoine_chantiers WHERE etat = 'termine' AND debut_reel IS NOT NULL AND fin_reelle IS NOT NULL"));
        self::assertSame(5, $this->nombre('SELECT COUNT(DISTINCT nature) FROM maison_patrimoine_lignes'));
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM maison_patrimoine_jalons j JOIN maison_patrimoine_chantiers c ON c.id = j.chantier_id WHERE j.fin_reelle IS NULL AND j.date_prevue < CURDATE() AND c.etat IN ('envisage', 'en_cours')"));
        foreach ($this->pdo->query('SELECT code FROM maison_patrimoine_chantiers')->fetchAll(\PDO::FETCH_COLUMN) as $code) {
            self::assertSame(200, $admin->get(self::URL.'/'.$code)->statut());
            self::assertSame(200, $admin->get(self::URL.'/'.$code.'/cahier')->statut());
        }

        foreach ($this->pdo->query('SELECT code FROM maison_patrimoine_equipements')->fetchAll(\PDO::FETCH_COLUMN) as $code) {
            self::assertSame(200, $admin->get('/maison-patrimoine/equipements/'.$code)->statut());
        }
        foreach ($this->pdo->query('SELECT code FROM maison_patrimoine_sinistres')->fetchAll(\PDO::FETCH_COLUMN) as $code) {
            self::assertSame(200, $admin->get('/maison-patrimoine/sinistres/'.$code)->statut());
        }
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM maison_patrimoine_sinistres WHERE etat = 'clos' AND numero_dossier IS NOT NULL"));
        self::assertSame(2, $this->nombre('SELECT COUNT(DISTINCT cree_par) FROM maison_patrimoine_journal'), 'deux parents écrivent');
        self::assertStringContainsString('Plantation du cerisier', self::texte($admin->get('/maison-patrimoine/journal')->corps()));
        $accueil = self::texte($admin->get('/')->corps());
        self::assertStringContainsString('Contrôler le groupe de sécurité', $accueil, 'un entretien en retard');
        self::assertStringContainsString('Nettoyer les bouches', $accueil, 'un entretien proche');
        self::assertStringContainsString('Une garantie finit le', $accueil);

        $admin->get('/admin/demo');
        $admin->post('/admin/demo/supprimer', ['confirmer' => '1'], true, '/admin/demo');
        foreach (['pieces', 'chantiers', 'jalons', 'lignes', 'photos', 'comparaisons', 'equipements', 'garanties', 'entretiens', 'interventions', 'frais', 'frais_montants', 'tarifs', 'tarifs_taxes', 'credits', 'echeanciers', 'echeances', 'sinistres', 'sinistres_montants', 'journal'] as $table) {
            self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM maison_patrimoine_{$table}"), $table);
        }
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM photos WHERE entite_type LIKE 'maison_patrimoine.%'"));
    }
}
