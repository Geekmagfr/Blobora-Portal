<?php

declare(strict_types=1);

namespace Blobora\Core\Http\Controller;

use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\ComposantsTiers;

/**
 * Page « À propos » (ACCEPTANCE_TESTS 7.4) : versions du portail et des modules
 * actifs, nom du portail, auteurs, licence, logiciels libres utilisés, journal des modifications. Réservée
 * aux comptes connectés (les numéros de version ne sont pas affichés au public).
 */
final class AProposController extends ControleurAbstrait
{
    /** Dossier du code (composer.json et CHANGELOG.md sont livrés avec lui, pas avec les données). */
    private const DOSSIER_CODE = __DIR__.'/../../../..';

    public function __construct(
        private readonly Vues $vues,
        private readonly Kernel $kernel,
    ) {
    }

    public function index(Request $requete): Response
    {
        $composer = $this->composer();

        return $this->vues->reponse('a_propos/index.html.twig', [
            'version' => Kernel::VERSION,
            'modules' => array_map(static fn ($m): array => ['libelle' => $m->libelle(), 'version' => $m->version()], $this->kernel->modules()->actifs()),
            'auteurs' => array_values(array_filter(array_map(static fn ($a): ?string => \is_array($a) && \is_string($a['name'] ?? null) ? $a['name'] : null, \is_array($composer['authors'] ?? null) ? $composer['authors'] : []))),
            'licence' => \is_string($composer['license'] ?? null) ? $composer['license'] : '',
            'source' => \is_string($composer['homepage'] ?? null) ? $composer['homepage'] : '',
            'php' => \PHP_VERSION,
            // Logiciels libres utilisés : Composer (automatique) et composants déclarés par le noyau et les modules actifs.
            'bibliotheques' => ($composants = new ComposantsTiers(self::DOSSIER_CODE, $this->kernel->modules()))->bibliotheques(),
            'autres_composants' => $composants->autres(),
        ], $requete);
    }

    /** CHANGELOG.md affiché tel quel (texte échappé), sans le rendre accessible comme fichier. */
    public function changelog(Request $requete): Response
    {
        $chemin = self::DOSSIER_CODE.'/CHANGELOG.md';

        return $this->vues->reponse('a_propos/changelog.html.twig', [
            'contenu' => is_file($chemin) ? (string) file_get_contents($chemin) : '',
        ], $requete);
    }

    /** @return array<string, mixed> */
    private function composer(): array
    {
        $contenu = @file_get_contents(self::DOSSIER_CODE.'/composer.json');
        $donnees = \is_string($contenu) ? json_decode($contenu, true) : null;

        return \is_array($donnees) ? $donnees : [];
    }
}
