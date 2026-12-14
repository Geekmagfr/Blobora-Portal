<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Noyau;

use Blobora\Core\Domain\Fichier\FichierRefuse;
use Blobora\Core\Infrastructure\Persistence\ParametreDepot;
use Blobora\Core\Service\FichierService;
use Blobora\Tests\Support\Images;
use Blobora\Tests\Support\PortailInstalle;

/** ACCEPTANCE_TESTS 4.5 à 4.8 — téléversement, service des images, références. */
final class FichiersTest extends PortailInstalle
{
    private string $sources;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sources = $this->racine->chemin.'/sources';
        mkdir($this->sources);
    }

    private function service(): FichierService
    {
        $kernel = $this->navigateur()->kernel();
        $kernel->demarrer();

        return $kernel->conteneur()->get(FichierService::class);
    }

    private function refus(callable $action): FichierRefuse
    {
        try {
            $action();
        } catch (FichierRefuse $e) {
            return $e;
        }
        self::fail('Le fichier aurait dû être refusé.');
    }

    public function testPhotoReencodeeRedimensionneeSansExifNiGps(): void
    {
        $source = Images::jpegAvecGps($this->sources, 2400, 1200);
        self::assertArrayHasKey('GPSLatitude', (array) exif_read_data($source), 'la photo d\'essai contient bien une position');

        $fichier = $this->service()->depuisChemin($source, null, 'core');

        self::assertMatchesRegularExpression('#^core/\d{4}/\d{2}/[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}\.jpg$#', $fichier->chemin);
        self::assertSame('core/'.gmdate('Y/m').'/'.$fichier->uuid.'.jpg', $fichier->chemin);
        $chemin = $this->racine->chemin.'/var/uploads/'.$fichier->chemin;
        $miniature = $this->racine->chemin.'/var/uploads/'.$fichier->cheminMiniature;
        self::assertFileExists($chemin);
        self::assertSame([1600, 800], \array_slice((array) getimagesize($chemin), 0, 2));
        self::assertSame([320, 160], \array_slice((array) getimagesize($miniature), 0, 2));
        self::assertSame([1600, 800], [$fichier->largeur, $fichier->hauteur]);
        foreach ([$chemin, $miniature] as $resultat) {
            $contenu = (string) file_get_contents($resultat);
            self::assertStringNotContainsString('Exif', $contenu);
            self::assertStringNotContainsString('TRACE-EXIF', $contenu);
            $exif = @exif_read_data($resultat);
            self::assertArrayNotHasKey('GPSLatitude', \is_array($exif) ? $exif : []);
        }
        self::assertSame(hash_file('sha256', $chemin), $fichier->sha256);
        self::assertSame(0, $fichier->nbReferences);
        self::assertFalse($fichier->public);
    }

    public function testOrientationDuTelephoneAppliquee(): void
    {
        $fichier = $this->service()->depuisChemin(Images::jpegAvecGps($this->sources, 200, 100, 6), null, 'core');

        self::assertSame([100, 200], [$fichier->largeur, $fichier->hauteur], 'photo prise en portrait : remise à l\'endroit');
    }

    public function testPngGardeSaTransparence(): void
    {
        $fichier = $this->service()->depuisChemin(Images::png($this->sources, 400, 200), null, 'core', true);

        self::assertSame('image/png', $fichier->typeMime);
        self::assertStringEndsWith('.png', $fichier->chemin);
        self::assertTrue($fichier->public);
    }

    public function testPhpDeguiseEnJpgRefuse(): void
    {
        file_put_contents($this->sources.'/photo.jpg', "<?php system(\$_GET['c']); ?>");
        $e = $this->refus(fn () => $this->service()->depuisChemin($this->sources.'/photo.jpg', null, 'core'));

        self::assertSame('core.fichiers.erreurs.type', $e->cleMessage);
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM fichiers')->fetchColumn());
    }

    public function testCodeCacheDansUneVraieImageEstEfface(): void
    {
        $source = Images::jpeg($this->sources, 100, 100);
        file_put_contents($source, "<?php system(\$_GET['c']); ?>", FILE_APPEND);

        $fichier = $this->service()->depuisChemin($source, null, 'core');

        self::assertStringNotContainsString('<?php', (string) file_get_contents($this->racine->chemin.'/var/uploads/'.$fichier->chemin));
    }

    public function testTypeHorsListeBlancheEtTailleMaximum(): void
    {
        $gif = imagecreatetruecolor(10, 10);
        imagegif($gif, $this->sources.'/anime.gif');
        self::assertSame('core.fichiers.erreurs.type', $this->refus(fn () => $this->service()->depuisChemin($this->sources.'/anime.gif', null, 'core'))->cleMessage);

        // PNG tronqué : en-tête valide, données absentes.
        file_put_contents($this->sources.'/faux.png', substr((string) file_get_contents(Images::png($this->sources, 50, 50)), 0, 60));
        self::assertSame('core.fichiers.erreurs.illisible', $this->refus(fn () => $this->service()->depuisChemin($this->sources.'/faux.png', null, 'core'))->cleMessage);

        $kernel = $this->navigateur()->kernel();
        $kernel->demarrer();
        $kernel->conteneur()->get(ParametreDepot::class)->ecrire('fichiers.taille_max_mo', 1, null);
        $lourd = Images::jpeg($this->sources, 50, 50);
        file_put_contents($lourd, random_bytes(1_100_000), FILE_APPEND);
        $e = $this->refus(fn () => $this->service()->depuisChemin($lourd, null, 'core'));
        self::assertSame('core.fichiers.erreurs.taille', $e->cleMessage);
        self::assertSame(['maximum' => 1], $e->parametres);

        $e = $this->refus(fn () => $this->service()->depuisTeleversement(['error' => UPLOAD_ERR_INI_SIZE], null, 'core'));
        self::assertSame('core.fichiers.erreurs.taille', $e->cleMessage);
        $e = $this->refus(fn () => $this->service()->depuisTeleversement(['error' => UPLOAD_ERR_OK, 'tmp_name' => $lourd], null, 'core'));
        self::assertSame('core.fichiers.erreurs.envoi', $e->cleMessage, 'un fichier qui ne vient pas d\'un envoi HTTP est refusé');
    }

    public function testReferencesEtSuppression(): void
    {
        $service = $this->service();
        $fichier = $service->depuisChemin(Images::jpeg($this->sources, 400, 300), null, 'core');
        $service->referencer($fichier);
        $service->referencer($fichier);
        self::assertSame(2, $service->parUuid($fichier->uuid)?->nbReferences);

        try {
            $service->supprimer($fichier);
            self::fail('Suppression d\'un fichier référencé acceptée.');
        } catch (\LogicException) {
        }
        self::assertFileExists($service->cheminAbsolu($fichier));

        $service->dereferencer($fichier);
        $service->dereferencer($fichier);
        $service->dereferencer($fichier);
        $relu = $service->parUuid($fichier->uuid);
        self::assertNotNull($relu);
        self::assertSame(0, $relu->nbReferences, 'jamais négatif');
        $service->supprimer($relu);
        self::assertNull($service->parUuid($fichier->uuid));
        self::assertFileDoesNotExist($service->cheminAbsolu($fichier));
        self::assertFileDoesNotExist($service->cheminAbsolu($fichier, true));
    }

    public function testServiceDesImagesSelonLesDroits(): void
    {
        $service = $this->service();
        $prive = $service->depuisChemin(Images::jpeg($this->sources, 400, 300), null, 'core');
        $public = $service->depuisChemin(Images::png($this->sources, 100, 100), null, 'core', true);

        $anonyme = $this->navigateur();
        self::assertSame(403, $anonyme->get('/media/'.$prive->uuid)->statut());
        self::assertSame(403, $anonyme->get('/media/'.$prive->uuid.'/miniature')->statut());
        self::assertSame(404, $anonyme->get('/media/00000000-0000-4000-8000-000000000000')->statut());
        $logo = $anonyme->get('/media/'.$public->uuid);
        self::assertSame(200, $logo->statut());
        self::assertSame('image/png', $logo->entete('Content-Type'));
        self::assertStringStartsWith('public, max-age=31536000', (string) $logo->entete('Cache-Control'));

        $connecte = $this->navigateur();
        $connecte->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $reponse = $connecte->get('/media/'.$prive->uuid);
        self::assertSame(200, $reponse->statut());
        self::assertSame('image/jpeg', $reponse->entete('Content-Type'));
        self::assertSame('nosniff', $reponse->entete('X-Content-Type-Options'));
        self::assertStringStartsWith('private, max-age=31536000', (string) $reponse->entete('Cache-Control'));
        self::assertSame((string) file_get_contents($service->cheminAbsolu($prive)), $reponse->corps());
        $etag = (string) $reponse->entete('ETag');
        self::assertSame(304, $connecte->get('/media/'.$prive->uuid, ['If-None-Match' => $etag])->statut());
        $miniature = $connecte->get('/media/'.$prive->uuid.'/miniature');
        self::assertSame([320, 240], \array_slice((array) getimagesizefromstring($miniature->corps()), 0, 2));
        self::assertNotSame($etag, $miniature->entete('ETag'));
    }

    public function testLogoDeLAssociationDeBoutEnBout(): void
    {
        $admin = $this->navigateur();
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $admin->get('/admin/parametres/portail');
        $champs = ['nom' => 'Léognan en transition'];

        $mauvais = $this->sources.'/script.png';
        file_put_contents($mauvais, '<?php echo 1;');
        $refus = $admin->televerser('/admin/parametres/portail', $champs, ['logo' => $mauvais], '/admin/parametres/portail');
        self::assertSame(422, $refus->statut());
        self::assertStringContainsString('seules les images JPEG, PNG et WebP', $refus->corps());

        $envoi = $admin->televerser('/admin/parametres/portail', $champs, ['logo' => Images::png($this->sources, 600, 300)], '/admin/parametres/portail');
        self::assertSame(303, $envoi->statut());
        // Page Association : aperçu du logo actuel et bouton en français (plus de « Choose File »).
        $page = $admin->get('/admin/parametres/portail')->corps();
        self::assertStringContainsString('Remplacer le logo…', $page);
        self::assertStringContainsString('name="supprimer_logo"', $page);
        $uuid = (string) $this->pdo->query("SELECT JSON_UNQUOTE(valeur) FROM parametres WHERE cle = 'portail.logo'")->fetchColumn();
        $ligne = $this->pdo->query("SELECT public, nb_references FROM fichiers WHERE uuid = '".$uuid."'")->fetch(\PDO::FETCH_ASSOC);
        self::assertSame(['public' => 1, 'nb_references' => 1], array_map('intval', (array) $ligne));
        self::assertStringContainsString('/media/'.$uuid.'/miniature', $admin->get('/')->corps());

        $anonyme = $this->navigateur(ip: '192.0.2.99');
        self::assertStringContainsString('src="/media/'.$uuid.'"', $anonyme->get('/connexion')->corps());
        self::assertSame(200, $anonyme->get('/media/'.$uuid)->statut());

        // Remplacement : l'ancien logo, plus référencé, est effacé.
        $admin->televerser('/admin/parametres/portail', $champs, ['logo' => Images::jpeg($this->sources, 300, 300)], '/admin/parametres/portail');
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM fichiers WHERE uuid = '".$uuid."'")->fetchColumn());
        self::assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM fichiers')->fetchColumn());

        self::assertSame(303, $admin->post('/admin/parametres/portail', $champs + ['supprimer_logo' => '1'], true, '/admin/parametres/portail')->statut());
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM fichiers')->fetchColumn());
        self::assertStringNotContainsString('/media/', $admin->get('/')->corps());
        self::assertSame(3, (int) $this->pdo->query("SELECT COUNT(*) FROM journal WHERE entite_type = 'parametre' AND champ = 'portail.logo'")->fetchColumn());
    }
}
