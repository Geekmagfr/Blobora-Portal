<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Controller;

use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Kernel;
use PortailAsso\Core\Kernel\Traducteur;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\FichierService;

/**
 * Application installable (PWA, ARCHITECTURE.md) : manifeste au nom de
 * l'association, icônes tirées de son logo (décision du 21/11/2026), service
 * worker « réseau d'abord » et page hors ligne. Routes publiques : un
 * navigateur les demande avant toute connexion.
 */
final class PwaController
{
    public const TAILLES = [192, 512];

    public const COULEUR = '#1f6b45';

    public function __construct(
        private readonly Vues $vues,
        private readonly Kernel $kernel,
        private readonly FichierService $fichiers,
        private readonly Traducteur $traducteur,
    ) {
    }

    public function manifeste(Request $requete): Response
    {
        $nom = $this->kernel->association()['nom'] ?? null;
        $nom = \is_string($nom) && '' !== $nom ? $nom : 'portail-asso';
        $court = mb_strlen($nom) <= 12 ? $nom : rtrim(mb_substr($nom, 0, 11)).'…';

        return Response::json([
            'name' => $nom,
            'short_name' => $court,
            'description' => $this->traducteur->t('core.pwa.description'),
            'lang' => 'fr',
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => self::COULEUR,
            'icons' => array_map(static fn (int $t): array => ['src' => '/pwa/icone-'.$t.'.png', 'sizes' => $t.'x'.$t, 'type' => 'image/png', 'purpose' => 'any'], self::TAILLES),
        ])->avecEntete('Content-Type', 'application/manifest+json; charset=utf-8')->avecEntete('Cache-Control', 'no-cache');
    }

    /** Page « Installer l'app » (phase 28) : la marche à suivre par système ; pwa.js y ajoute le bouton direct quand le navigateur l'offre. */
    public function installer(Request $requete): Response
    {
        return $this->vues->reponse('pwa/installer.html.twig', [], $requete);
    }

    public function icone(Request $requete, string $taille): Response
    {
        $taille = (int) $taille;
        if (!\in_array($taille, self::TAILLES, true)) {
            throw HttpException::introuvable();
        }
        $logo = $this->kernel->association()['logo'] ?? null;
        $source = null;
        if (\is_string($logo)) {
            $fichier = $this->fichiers->parUuid($logo);
            if (null !== $fichier && $fichier->public) {
                $source = $this->fichiers->cheminAbsolu($fichier);
            }
        }
        $cache = $this->kernel->racine().'/var/cache/pwa/'.(null === $source ? 'defaut' : $logo).'-'.$taille.'.png';
        if (!is_file($cache)) {
            @mkdir(\dirname($cache), 0o750, true);
            $png = self::dessiner($taille, $source);
            if (false === @file_put_contents($cache, $png)) {
                return self::png($png);
            }
        }

        return self::png((string) file_get_contents($cache));
    }

    public function serviceWorker(Request $requete): Response
    {
        $code = str_replace('__VERSION__', Kernel::VERSION, (string) file_get_contents(\dirname(__DIR__).'/Pwa/sw.js'));

        return (new Response($code, 200))
            ->avecEntete('Content-Type', 'text/javascript; charset=utf-8')
            ->avecEntete('Cache-Control', 'no-cache')
            ->avecEntete('Service-Worker-Allowed', '/');
    }

    public function horsLigne(Request $requete): Response
    {
        return $this->vues->reponse('hors_ligne.html.twig', [], $requete)->avecEntete('Cache-Control', 'no-cache');
    }

    private static function png(string $contenu): Response
    {
        return (new Response($contenu, 200))
            ->avecEntete('Content-Type', 'image/png')
            ->avecEntete('Cache-Control', 'public, max-age=86400');
    }

    /** Icône carrée : le logo centré sur fond blanc, ou un vélo blanc sur fond vert. */
    private static function dessiner(int $taille, ?string $logo): string
    {
        $image = imagecreatetruecolor($taille, $taille);
        if (false === $image) {
            throw new \RuntimeException('GD ne peut pas créer d\'image.');
        }
        $source = null === $logo ? false : @imagecreatefromstring((string) file_get_contents($logo));
        if (false !== $source) {
            imagefill($image, 0, 0, (int) imagecolorallocate($image, 255, 255, 255));
            $marge = (int) round($taille * 0.1);
            $cote = $taille - 2 * $marge;
            $l = imagesx($source);
            $h = imagesy($source);
            $echelle = min($cote / $l, $cote / $h);
            $nl = max(1, (int) round($l * $echelle));
            $nh = max(1, (int) round($h * $echelle));
            imagecopyresampled($image, $source, (int) (($taille - $nl) / 2), (int) (($taille - $nh) / 2), 0, 0, $nl, $nh, $l, $h);
        } else {
            imagefill($image, 0, 0, (int) imagecolorallocate($image, 0x1F, 0x6B, 0x45));
            $blanc = (int) imagecolorallocate($image, 255, 255, 255);
            $e = $taille / 192;
            imagesetthickness($image, max(2, (int) round(9 * $e)));
            $vert = (int) imagecolorallocate($image, 0x1F, 0x6B, 0x45);
            foreach ([[60, 118], [132, 118]] as [$x, $y]) {
                // Roue : anneau épais (disque blanc, puis disque vert au centre).
                imagefilledellipse($image, (int) ($x * $e), (int) ($y * $e), (int) (60 * $e), (int) (60 * $e), $blanc);
                imagefilledellipse($image, (int) ($x * $e), (int) ($y * $e), (int) (44 * $e), (int) (44 * $e), $vert);
            }
            foreach ([[60, 118, 92, 118], [92, 118, 120, 76], [60, 118, 82, 76], [82, 76, 120, 76], [120, 76, 132, 118], [76, 66, 92, 66], [114, 66, 128, 62]] as [$x1, $y1, $x2, $y2]) {
                imageline($image, (int) ($x1 * $e), (int) ($y1 * $e), (int) ($x2 * $e), (int) ($y2 * $e), $blanc);
            }
        }
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }
}
