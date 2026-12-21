<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\MaisonPatrimoine;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Modules\Maison_patrimoine\Module as ModuleMaison;
use Blobora\Tests\Integration\Stock\StockInstalle;
use Blobora\Tests\Support\Images;
use Blobora\Tests\Support\Navigateur;

/** MAI-13 — cahier des charges d'un chantier et plan d'abri paramétrable (SPECIFICATION §4.8). */
final class CahierTest extends StockInstalle
{
    private const URL = '/maison-patrimoine/chantiers';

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

    /** @return string adresse du chantier créé */
    private function chantier(Navigateur $nav, string $titre, string $modele = ''): string
    {
        $reponse = $nav->post(self::URL, ['titre' => $titre, 'modele' => $modele], true, self::URL.'/nouveau');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));

        return self::URL.'/'.$this->pdo->query('SELECT code FROM maison_patrimoine_chantiers ORDER BY id DESC LIMIT 1')->fetchColumn();
    }

    private function photo(Navigateur $nav, string $url): int
    {
        $dossier = sys_get_temp_dir().'/cahier-'.bin2hex(random_bytes(4));
        mkdir($dossier);
        $reponse = $nav->televerserPlusieurs($url.'/photos', ['moment' => 'avant', 'prise_le' => '', 'legende' => 'Vue du terrain'], 'photos', [Images::jpegAvecGps($dossier, 1200, 900)], $url.'/photos/ajouter');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));

        return $this->nombre('SELECT MAX(id) FROM maison_patrimoine_photos');
    }

    public function testCahierLibreRubriquesPhotoEtPdf(): void
    {
        $parent = $this->connecte('parent', '192.0.2.10');
        $url = $this->chantier($parent, 'Terrasse');
        self::assertStringContainsString('pas encore de cahier', self::texte($parent->get($url.'/cahier')->corps()));
        self::assertSame(404, $parent->get($url.'/cahier/pdf')->statut(), 'aucun cahier');
        self::assertSame(404, $parent->get($url.'/cahier/rubriques/nouvelle')->statut());

        self::assertSame(303, $parent->post($url.'/cahier', [], true, $url.'/cahier')->statut());
        self::assertSame(7, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_rubriques'));
        $parent->post($url.'/cahier', [], true, $url.'/cahier');
        self::assertSame([1, 7], [$this->nombre('SELECT COUNT(*) FROM maison_patrimoine_cahiers'), $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_rubriques')], 'une seconde ouverture ne double rien');
        self::assertSame(404, $parent->get($url.'/cahier/planches/1')->statut(), 'pas de plan joint');

        $photo = $this->photo($parent, $url);
        $contenu = "Lames en douglas.\n\n# Matériel <script>alert(1)</script>\n- 40 lames\n\n| Article | Quantité |\n| Vis inox | 400 |";
        self::assertSame(422, $parent->post($url.'/cahier/rubriques', ['titre' => '', 'contenu' => $contenu], true, $url.'/cahier')->statut());
        self::assertSame(303, $parent->post($url.'/cahier/rubriques', ['titre' => 'Platelage', 'contenu' => $contenu, 'photo_id' => (string) $photo], true, $url.'/cahier')->statut());
        $id = $this->nombre('SELECT MAX(id) FROM maison_patrimoine_rubriques');
        $html = $parent->get($url.'/cahier')->corps();
        self::assertStringNotContainsString('<script>alert(1)', $html);
        self::assertStringContainsString('<td>Vis inox</td>', $html);
        self::assertStringContainsString('<li>40 lames</li>', $html);
        self::assertStringContainsString('Vue du terrain', $html);

        $pdf = $parent->get($url.'/cahier/pdf');
        self::assertSame([200, 'application/pdf'], [$pdf->statut(), $pdf->entete('Content-Type')]);
        self::assertStringContainsString('/DCTDecode', $pdf->corps(), 'photo imprimée');
        self::assertStringNotContainsString('GPS', $pdf->corps(), 'aucune position dans le PDF');

        // Ordre, conflit, suppression.
        self::assertSame(303, $parent->post($url.'/cahier/rubriques/'.$id.'/monter', [], true, $url.'/cahier')->statut());
        self::assertSame($id, $this->nombre('SELECT id FROM maison_patrimoine_rubriques ORDER BY ordre DESC LIMIT 1 OFFSET 1'));
        $page = $url.'/cahier/rubriques/'.$id;
        self::assertSame(303, $parent->post($page, ['titre' => 'Lames', 'contenu' => $contenu, 'version' => '1'], true, $page.'/modifier')->statut());
        self::assertSame(409, $parent->post($page, ['titre' => 'Trop tard', 'version' => '1'], true, $page.'/modifier')->statut());
        self::assertSame(2, $this->nombre("SELECT COUNT(*) FROM journal WHERE type_evenement = 'rubrique_modifiee'"), 'titre et photo');
        self::assertSame(303, $parent->post($page.'/supprimer', [], true, $page.'/modifier')->statut());
        self::assertSame(7, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_rubriques'));
        self::assertStringContainsString('Cahier des charges commencé', self::texte($parent->get($url)->corps()), 'historique du chantier');
    }

    public function testModeleAbriEtReglageDuPlan(): void
    {
        $parent = $this->connecte('parent', '192.0.2.11');
        $url = $this->chantier($parent, 'Abri à vélos', 'abri_velos');
        self::assertSame([8, 5], [$this->nombre('SELECT COUNT(*) FROM maison_patrimoine_jalons'), $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_rubriques')]);
        $html = $parent->get($url.'/cahier')->corps();
        self::assertSame(7, substr_count($html, '/cahier/planches/') / 2);
        self::assertStringContainsString('3034 mm', $html);
        for ($n = 1; $n <= 7; ++$n) {
            $planche = $parent->get($url.'/cahier/planches/'.$n);
            self::assertSame(200, $planche->statut());
            self::assertStringStartsWith('image/svg+xml', (string) $planche->entete('Content-Type'));
            self::assertStringContainsString('Planche '.$n.'/7', $planche->corps());
        }
        self::assertSame(404, $parent->get($url.'/cahier/planches/8')->statut());
        self::assertSame(200, $parent->get($url.'/cahier/pdf')->statut());

        // MAI-14 : maquette 3D pour la visionneuse et pour SketchUp, chargée à la demande.
        self::assertStringContainsString('data-donnees="'.$url.'/cahier/maquette?v=', $html);
        self::assertStringContainsString('/assets/vendor/three/three.module.min.js', $html);
        $maquette = $parent->get($url.'/cahier/maquette');
        self::assertSame(200, $maquette->statut());
        self::assertStringStartsWith('application/json', (string) $maquette->entete('Content-Type'));
        $donnees = json_decode($maquette->corps(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('Fondations', $donnees['calques'][1]['nom']);
        self::assertGreaterThan(100, $donnees['pieces']);
        $sketchup = $parent->get($url.'/cahier/maquette/sketchup');
        self::assertSame(200, $sketchup->statut());
        self::assertStringContainsString('attachment; filename="abri-', (string) $sketchup->entete('Content-Disposition'));
        self::assertStringContainsString('<unit name="millimeter" meter="0.001"/>', $sketchup->corps());
        self::assertStringContainsString('name="Chevron 45×195"', $sketchup->corps());

        $plan = $url.'/cahier/plan';
        $refus = $parent->post($plan, ['largeur' => '9999', 'version' => '1'], true, $plan);
        self::assertSame(422, $refus->statut());
        self::assertStringContainsString('comprise entre 2000 et 4500', self::texte($refus->corps()));
        $refus = $parent->post($plan, ['largeur' => '2000', 'version' => '1'], true, $plan);
        self::assertSame(422, $refus->statut(), 'porte plus large que le mur');
        self::assertStringContainsString('400 mm de mur', self::texte($refus->corps()));
        self::assertStringContainsString('value="2000"', $refus->corps(), 'saisie gardée');
        self::assertSame(303, $parent->post($plan, ['largeur' => '3600', 'pente' => '8,5', 'version' => '1'], true, $plan)->statut());
        self::assertSame(409, $parent->post($plan, ['largeur' => '3700', 'version' => '1'], true, $plan)->statut());
        self::assertStringContainsString('3600 intérieur', $parent->get($url.'/cahier/planches/1')->corps());
        self::assertSame(2, $this->nombre("SELECT COUNT(*) FROM journal WHERE type_evenement = 'plan_modifie'"), 'un événement par réglage changé');
        self::assertStringContainsString('Largeur intérieure', self::texte($parent->get($url)->corps()));

        // MAI-15 : abri sur cuve enterrée, deux planches de plus ; une cuve impossible est refusée.
        $formulaire = $parent->get($plan)->corps();
        self::assertStringContainsString('<option value="cuve">Pieux et poutres acier au-dessus d&#039;une cuve enterrée</option>', $formulaire);
        self::assertStringContainsString('name="maison_distance"', $formulaire);
        $refus = $parent->post($plan, ['fondations' => 'cuve', 'largeur' => '3000', 'regard_position' => '3200', 'version' => '2'], true, $plan);
        self::assertSame(422, $refus->statut());
        self::assertStringContainsString('Le regard doit rester sur la cuve', self::texte($refus->corps()));
        self::assertSame(303, $parent->post($plan, ['fondations' => 'cuve', 'largeur' => '3000', 'surete' => 'oui', 'maison_cote' => 'droite', 'version' => '2'], true, $plan)->statut());
        $html = $parent->get($url.'/cahier')->corps();
        self::assertSame(9, substr_count($html, '/cahier/planches/') / 2);
        self::assertStringContainsString('Planche 9/9', $parent->get($url.'/cahier/planches/9')->corps());
        self::assertStringContainsString('IPE 180', $parent->get($url.'/cahier/planches/2')->corps());
        self::assertSame(200, $parent->get($url.'/cahier/pdf')->statut());
        self::assertSame(200, $parent->get($url.'/cahier/maquette')->statut());
        $journal = self::texte($parent->get($url)->corps());
        self::assertStringContainsString('Pieux et poutres acier au-dessus d\'une cuve enterrée', $journal);
        self::assertStringContainsString('Abri renforcé contre le vol', $journal);
        self::assertSame(303, $parent->post($plan, ['fondations' => 'plots', 'version' => '3'], true, $plan)->statut());
        self::assertSame(404, $parent->get($url.'/cahier/planches/9')->statut(), 'retour aux plots, sept planches');

        self::assertSame(303, $parent->post($plan.'/retirer', ['version' => '4'], true, $plan)->statut());
        self::assertSame(404, $parent->get($url.'/cahier/planches/1')->statut());
        self::assertSame(404, $parent->get($url.'/cahier/maquette')->statut());
        self::assertSame(404, $parent->get($url.'/cahier/maquette/sketchup')->statut());
        self::assertStringNotContainsString('data-maquette', $parent->get($url.'/cahier')->corps());
        self::assertSame(5, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_rubriques'), 'rubriques gardées');
        self::assertSame(303, $parent->post($plan, ['version' => '5'], true, $plan)->statut(), 'le plan se rajoute');
    }

    public function testDroitsEtCloisonnement(): void
    {
        $parent = $this->connecte('parent', '192.0.2.12');
        $a = $this->chantier($parent, 'Abri', 'abri_velos');
        $b = $this->chantier($parent, 'Autre', 'abri_velos');
        $photoB = $this->photo($parent, $b);
        $rubriqueB = $this->nombre('SELECT MAX(id) FROM maison_patrimoine_rubriques');
        $refus = $parent->post($a.'/cahier/rubriques', ['titre' => 'Vol', 'photo_id' => (string) $photoB], true, $a.'/cahier');
        self::assertSame(422, $refus->statut(), 'photo d\'un autre chantier');
        self::assertSame(404, $parent->get($a.'/cahier/rubriques/'.$rubriqueB.'/modifier')->statut());
        self::assertSame(404, $parent->post($a.'/cahier/rubriques/'.$rubriqueB.'/supprimer', [], true, $a.'/cahier')->statut());
        self::assertSame(403, $parent->post($a.'/cahier/rubriques', ['titre' => 'Sans jeton'], false)->statut());

        $lecteur = $this->connecte('lecteur', '192.0.2.13');
        foreach (['', '/pdf', '/planches/1', '/maquette', '/maquette/sketchup'] as $suite) {
            self::assertSame(200, $lecteur->get($a.'/cahier'.$suite)->statut());
        }
        self::assertStringNotContainsString('/cahier/plan"', $lecteur->get($a.'/cahier')->corps());
        foreach (['/plan', '/rubriques/nouvelle'] as $suite) {
            self::assertSame(403, $lecteur->get($a.'/cahier'.$suite)->statut());
        }
        foreach (['', '/plan', '/plan/retirer', '/rubriques'] as $suite) {
            self::assertSame(403, $lecteur->post($a.'/cahier'.$suite, ['titre' => 'x', 'version' => '1'], true, $a)->statut(), $suite);
        }
        $anonyme = $this->navigateur(ip: '192.0.2.14');
        self::assertNotSame(200, $anonyme->get($a.'/cahier/pdf')->statut());
        self::assertNotSame(200, $anonyme->get($a.'/cahier/maquette/sketchup')->statut());

        // À la corbeille, plus rien n'est servi.
        $this->pdo->exec('UPDATE maison_patrimoine_chantiers SET supprime_le = NOW()');
        foreach (['', '/pdf', '/planches/1', '/maquette', '/maquette/sketchup'] as $suite) {
            self::assertSame(404, $parent->get($a.'/cahier'.$suite)->statut());
        }
    }

    public function testUnMontantDuChantierNePasseJamaisDansLePdf(): void
    {
        $gestion = $this->connecte('gestion', '192.0.2.15');
        $reponse = $gestion->post(self::URL, ['titre' => 'Budget', 'modele' => '', 'budget' => '7777'], true, self::URL.'/nouveau');
        self::assertSame(303, $reponse->statut());
        $url = self::URL.'/'.$this->pdo->query('SELECT code FROM maison_patrimoine_chantiers')->fetchColumn();
        $this->pdo->exec('UPDATE maison_patrimoine_chantiers SET type_id = (SELECT MIN(v.id) FROM listes_valeurs v JOIN listes l ON l.id = v.liste_id WHERE l.code = \'maison_patrimoine.type_travaux\')');
        $gestion->post($url.'/cahier', [], true, $url.'/cahier');
        $pdf = $gestion->get($url.'/cahier/pdf')->corps();
        $texte = '';
        preg_match_all('/stream\n(.*?)\nendstream/s', $pdf, $flux);
        foreach ($flux[1] as $f) {
            preg_match_all('/<([0-9a-f]+)> Tj/', (string) gzuncompress($f), $m);
            $texte .= implode(' ', array_map(static fn (string $h): string => (string) hex2bin($h), $m[1]));
        }
        self::assertStringContainsString('Cahier des charges', $texte);
        self::assertStringNotContainsString('7777', $texte);
        self::assertStringContainsString('Type de travaux', $texte);
        self::assertStringNotContainsString('maison_patrimoine.', $texte, 'aucun libellé manquant');
    }
}
