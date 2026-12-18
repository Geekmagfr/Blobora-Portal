<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\MaisonPatrimoine;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Modules\Maison_patrimoine\Module as ModuleMaison;
use Blobora\Tests\Integration\Stock\StockInstalle;
use Blobora\Tests\Support\Images;
use Blobora\Tests\Support\Navigateur;

/** MAI-05 — journal de la maison (SPECIFICATION §7, §13, §15). */
final class JournalMaisonTest extends StockInstalle
{
    private const URL = '/maison-patrimoine/journal';

    protected function modulesInstalles(): array
    {
        return [new ModuleMaison()];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerCompte('parent', Role::Contributeur);
        $this->creerCompte('autre', Role::Contributeur);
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

    private function entree(Navigateur $nav, string $titre): string
    {
        $reponse = $nav->post(self::URL, ['date_entree' => self::jour(), 'titre' => $titre, 'texte' => 'Texte de « '.$titre.' »'], true, self::URL);
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));

        return self::URL.'/'.$this->ligne('SELECT code FROM maison_patrimoine_journal ORDER BY id DESC LIMIT 1')['code'];
    }

    private static function jour(string $decalage = ''): string
    {
        return (new \DateTimeImmutable('today '.$decalage))->format('Y-m-d');
    }

    public function testVisibleDeTousEtModifiableParSonSeulAuteur(): void
    {
        $parent = $this->connecte('parent', '192.0.2.10');
        foreach ([['titre' => ''], ['texte' => ''], ['date_entree' => ''], ['date_entree' => '31/02/2026']] as $refus) {
            $saisie = $refus + ['date_entree' => self::jour(), 'titre' => 'T', 'texte' => 'X'];
            self::assertSame(422, $parent->post(self::URL, $saisie, true, self::URL)->statut(), json_encode($refus) ?: '');
        }
        $url = $this->entree($parent, 'Plantation du cerisier');
        $id = $this->nombre('SELECT id FROM maison_patrimoine_journal');
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'maison_patrimoine.journal_maison' AND type_evenement = 'creation'"));

        $lecteur = $this->connecte('lecteur', '192.0.2.11');
        $page = self::texte($lecteur->get(self::URL)->corps());
        self::assertStringContainsString('Plantation du cerisier', $page);
        self::assertStringContainsString('par Parent', $page);
        self::assertStringNotContainsString($url.'/modifier', $lecteur->get(self::URL)->corps());

        // Un autre parent ne modifie pas l'entrée, ni ses photos, et ne la met pas à la corbeille.
        $autre = $this->connecte('autre', '192.0.2.12');
        self::assertStringNotContainsString($url.'/corbeille', $autre->get(self::URL)->corps());
        self::assertSame(403, $autre->get($url.'/modifier')->statut());
        foreach (['', '/corbeille', '/photos', '/photos/1/supprimer'] as $suite) {
            self::assertSame(403, $autre->post($url.$suite, ['date_entree' => self::jour(), 'titre' => 'Piraté', 'texte' => 'X', 'version' => '1'], true, self::URL)->statut(), $suite);
        }
        // Un gestionnaire peut la mettre à la corbeille, mais pas la réécrire.
        $gestion = $this->connecte('gestion', '192.0.2.13');
        self::assertSame(403, $gestion->get($url.'/modifier')->statut());
        self::assertSame('Plantation du cerisier', $this->ligne('SELECT titre FROM maison_patrimoine_journal')['titre']);

        // L'auteur modifie ; une version dépassée donne un conflit.
        $parent->get($url.'/modifier');
        $saisie = ['date_entree' => self::jour('-2 days'), 'titre' => 'Plantation du cerisier et du pommier', 'texte' => 'Au fond du jardin', 'version' => '1'];
        self::assertSame(303, $parent->post($url, $saisie, true, $url.'/modifier')->statut());
        self::assertSame([self::jour('-2 days'), 'Plantation du cerisier et du pommier'], array_values($this->ligne('SELECT date_entree, titre FROM maison_patrimoine_journal')));
        self::assertSame(409, $parent->post($url, ['titre' => 'Autre'] + $saisie, true, $url.'/modifier')->statut());

        $gestion->get(self::URL);
        self::assertSame(303, $gestion->post($url.'/corbeille', [], true, self::URL)->statut());
        self::assertStringNotContainsString('pommier', self::texte($lecteur->get(self::URL)->corps()));
        self::assertSame(404, $parent->get($url.'/modifier')->statut());
        self::assertSame(303, $gestion->post('/corbeille/maison_patrimoine.journal_maison/'.$id.'/restaurer', [], true, '/corbeille')->statut());
        self::assertStringContainsString('pommier', self::texte($lecteur->get(self::URL)->corps()));

        // L'auteur peut aussi retirer sa propre entrée.
        $parent->get(self::URL);
        self::assertSame(303, $parent->post($url.'/corbeille', [], true, self::URL)->statut());
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_journal WHERE supprime_le IS NOT NULL'));
    }

    public function testPhotosDeLAuteurEtDroits(): void
    {
        $parent = $this->connecte('parent', '192.0.2.20');
        $url = $this->entree($parent, 'Premier hiver');
        $autreEntree = $this->entree($parent, 'Le chêne');
        $dossier = sys_get_temp_dir().'/maison-'.bin2hex(random_bytes(4));
        mkdir($dossier);
        $parent->get($url.'/modifier');
        $envoi = $parent->televerserPlusieurs($url.'/photos', [], 'photos', [Images::jpegAvecGps($dossier, 1200, 900)], $url.'/modifier');
        self::assertSame(303, $envoi->statut(), self::texte($envoi->corps()));
        $uuid = (string) $this->ligne("SELECT f.uuid FROM photos p JOIN fichiers f ON f.id = p.fichier_id WHERE p.entite_type = 'maison_patrimoine.journal_maison'")['uuid'];

        $lecteur = $this->connecte('lecteur', '192.0.2.21');
        self::assertStringContainsString($url.'/images/'.$uuid.'/miniature', $lecteur->get(self::URL)->corps());
        $image = $lecteur->get($url.'/images/'.$uuid);
        self::assertSame(200, $image->statut());
        self::assertStringNotContainsString('GPS', $image->corps());
        self::assertSame(404, $lecteur->get($autreEntree.'/images/'.$uuid)->statut(), 'photo d\'une autre entrée');
        self::assertNotSame(200, $this->navigateur(ip: '192.0.2.22')->get($url.'/images/'.$uuid)->statut());

        foreach ([self::URL, $url, $url.'/corbeille', $url.'/photos'] as $page) {
            self::assertSame(403, $lecteur->post($page, ['date_entree' => self::jour(), 'titre' => 'X', 'texte' => 'X'], true, self::URL)->statut(), 'POST '.$page);
        }
        $anonyme = $this->navigateur(ip: '192.0.2.23');
        foreach ([self::URL, $url.'/modifier'] as $page) {
            self::assertSame(302, $anonyme->get($page)->statut(), $page);
        }
        self::assertSame(403, $parent->post(self::URL, ['date_entree' => self::jour(), 'titre' => 'X', 'texte' => 'X', '_csrf' => 'faux'], false)->statut());

        $photo = (string) $this->nombre("SELECT id FROM photos WHERE entite_type = 'maison_patrimoine.journal_maison'");
        $parent->get($url.'/modifier');
        self::assertSame(303, $parent->post($url.'/photos/'.$photo.'/supprimer', [], true, $url.'/modifier')->statut());
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM photos WHERE entite_type = 'maison_patrimoine.journal_maison'"));
    }
}
