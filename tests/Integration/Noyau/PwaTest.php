<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Noyau;

use Blobora\Tests\Support\Images;
use Blobora\Tests\Support\PortailInstalle;

/**
 * ACCEPTANCE_TESTS phase 22 — application installable (PWA) : manifeste au nom
 * de l'association, icônes 192 et 512 px tirées du logo (ou icône par défaut),
 * service worker à la racine qui ne garde en cache que les ressources statiques,
 * page hors ligne.
 */
final class PwaTest extends PortailInstalle
{
    public function testManifesteIconesEtServiceWorker(): void
    {
        $visiteur = $this->navigateur(ip: '192.0.2.221');

        $manifeste = $visiteur->get('/manifest.webmanifest');
        self::assertSame(200, $manifeste->statut());
        self::assertSame('application/manifest+json; charset=utf-8', $manifeste->entete('Content-Type'));
        $donnees = json_decode($manifeste->corps(), true);
        self::assertSame(['standalone', '/', '/'], [$donnees['display'], $donnees['start_url'], $donnees['scope']]);
        self::assertSame(['192x192', '512x512'], array_column($donnees['icons'], 'sizes'));

        $defaut = $visiteur->get('/pwa/icone-192.png');
        self::assertSame(200, $defaut->statut());
        self::assertSame('image/png', $defaut->entete('Content-Type'));
        self::assertSame([192, 192], \array_slice((array) getimagesizefromstring($defaut->corps()), 0, 2));
        // Phase 46 : sans logo du portail, l'icône est le blob de Blobora (jaune à gauche, bleu à droite).
        $image = imagecreatefromstring($defaut->corps());
        self::assertNotFalse($image);
        $jaune = 0;
        $bleu = 0;
        for ($x = 0; $x < 192; $x += 2) {
            for ($y = 0; $y < 192; $y += 2) {
                $c = imagecolorat($image, $x, $y);
                [$r, $v, $b] = [($c >> 16) & 0xFF, ($c >> 8) & 0xFF, $c & 0xFF];
                $jaune += (int) ($r > 200 && $v > 180 && $b < 110);
                $bleu += (int) ($b > 200 && $r < 120);
            }
        }
        self::assertGreaterThan(40, $jaune, 'jaune du blob');
        self::assertGreaterThan(40, $bleu, 'bleu du blob');
        self::assertSame([512, 512], \array_slice((array) getimagesizefromstring($visiteur->get('/pwa/icone-512.png')->corps()), 0, 2));
        self::assertSame(404, $visiteur->get('/pwa/icone-64.png')->statut());

        $sw = $visiteur->get('/sw.js');
        self::assertSame(200, $sw->statut());
        self::assertSame('text/javascript; charset=utf-8', $sw->entete('Content-Type'));
        self::assertSame('/', $sw->entete('Service-Worker-Allowed'));
        self::assertStringContainsString("const CACHE = 'blobora-".\Blobora\Core\Kernel\Kernel::VERSION."'", $sw->corps());
        self::assertStringContainsString("url.pathname.startsWith('/assets/')", $sw->corps(), 'seules les ressources statiques sont mises en cache');

        $horsLigne = $visiteur->get('/hors-ligne');
        self::assertSame(200, $horsLigne->statut());
        self::assertStringContainsString('Pas de connexion', $horsLigne->corps());
        $connexion = $visiteur->get('/connexion')->corps();
        self::assertStringContainsString('<link rel="manifest" href="/manifest.webmanifest">', $connexion);
        self::assertMatchesRegularExpression('#<script src="/assets/js/pwa\.js\?v=[0-9a-f]{10}" defer></script>#', $connexion, 'adresse versionnée : jamais une ancienne copie après une mise à jour');
        self::assertFileExists(\dirname(__DIR__, 3).'/public/assets/js/pwa.js');

        // Nom et logo de l'association (décision du 21/11/2026).
        $admin = $this->navigateur(ip: '192.0.2.222');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $admin->get('/admin/parametres/portail');
        $sources = $this->racine->chemin.'/sources';
        mkdir($sources);
        self::assertSame(303, $admin->televerser('/admin/parametres/portail', ['nom' => 'Léognan en transition'], ['logo' => Images::png($sources, 600, 300)], '/admin/parametres/portail')->statut());
        $donnees = json_decode($visiteur->get('/manifest.webmanifest')->corps(), true);
        self::assertSame(['Léognan en transition', 'Léognan en…'], [$donnees['name'], $donnees['short_name']]);
        $logo = $visiteur->get('/pwa/icone-192.png')->corps();
        self::assertNotSame($defaut->corps(), $logo, 'icône tirée du logo');
        self::assertSame([192, 192], \array_slice((array) getimagesizefromstring($logo), 0, 2));
    }

    /** Phase 28 — proposer l'installation sur le téléphone : bandeau, fenêtre, page /app, lien dans « Plus ». */
    public function testPropositionDInstallation(): void
    {
        $anonyme = $this->navigateur(ip: '192.0.2.225');
        self::assertSame(302, $anonyme->get('/app')->statut(), 'connexion exigée');

        $nav = $this->navigateur(ip: '192.0.2.226');
        $nav->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $accueil = $nav->get('/')->corps();
        // Bandeau caché tant que le script ne l'a pas jugé utile (téléphone, pas installé, pas écarté).
        self::assertMatchesRegularExpression('#<section class="bandeau-installation" data-installation-bandeau hidden#', $accueil);
        self::assertStringContainsString('Le portail sur votre smartphone', $accueil);
        self::assertStringContainsString('<a class="bouton" href="/app" data-installation-ouvrir>', $accueil, 'sans script : la page /app');
        self::assertStringContainsString('<dialog class="fenetre-installation" data-installation-fenetre', $accueil);
        self::assertStringContainsString('<meta name="apple-mobile-web-app-capable" content="yes">', $accueil);
        self::assertMatchesRegularExpression('#<script src="/assets/js/pwa\.js\?v=[0-9a-f]{10}" defer></script>#', $accueil, 'script externe : la CSP reste stricte');

        $page = $nav->get('/app');
        self::assertSame(200, $page->statut());
        $texte = (string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($page->corps())));
        self::assertStringContainsString('Android (Chrome, Edge, Samsung Internet)', $texte);
        self::assertStringContainsString('iPhone et iPad (Safari) Apple ne permet pas de bouton direct', $texte);
        self::assertStringContainsString('Touchez « Ajouter » en haut à droite.', $texte);
        self::assertStringContainsString('href="/app"', $nav->get('/menu')->corps(), 'toujours accessible depuis « Plus »');
    }
}
