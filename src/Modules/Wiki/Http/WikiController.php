<?php

declare(strict_types=1);

namespace Blobora\Modules\Wiki\Http;

use Blobora\Core\Domain\Identite\Application;
use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Http\Controller\ControleurAbstrait;
use Blobora\Core\Infrastructure\Identite\ApplicationDepot;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Http\SecurityHeadersMiddleware;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\Identite\Emetteur;
use Blobora\Core\Service\Identite\GroupesTransmis;
use Blobora\Modules\Wiki\BookStack\CadreBookStack;
use Blobora\Modules\Wiki\BookStack\ResultatEssai;
use Blobora\Modules\Wiki\Module;
use Blobora\Modules\Wiki\Service\ReglagesWiki;

/** Page « Wiki » (BookStack dans le portail) et Administration › Wiki (modules/wiki/SPECIFICATION.md §3). */
final class WikiController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly ReglagesWiki $reglages,
        private readonly Emetteur $emetteur,
        private readonly ApplicationDepot $applications,
        private readonly GroupesTransmis $groupes,
    ) {
    }

    /** BookStack dans un cadre (la barre du portail reste), ou à la place de la page si réglé ainsi. */
    public function ouvrir(Request $requete): Response
    {
        $adresse = $this->reglages->adresse();
        $origine = CadreBookStack::origine($adresse);
        if ('' === $adresse || null === $origine) {
            return $this->vues->reponse('@wiki/non_configure.html.twig', [], $requete);
        }
        if (CadreBookStack::AFFICHAGE_ONGLET === $this->reglages->affichage()) {
            return Response::redirection($adresse);
        }

        // Seule l'origine de BookStack est admise dans le cadre de cette page (CSP frame-src).
        return $this->vues->reponse('@wiki/cadre.html.twig', ['bookstack' => $adresse, 'pleine_page' => true], $requete)
            ->avecEntete(SecurityHeadersMiddleware::CADRE, $origine);
    }

    public function reglages(Request $requete): Response
    {
        return $this->page($requete, [], 200);
    }

    public function enregistrer(Request $requete): Response
    {
        $saisie = [
            'adresse' => self::texte($requete, 'adresse'),
            'jeton_id' => self::texte($requete, 'jeton_id'),
            'jeton_secret' => self::texte($requete, 'jeton_secret'),
            'effacer_jeton' => '1' === $requete->post('effacer_jeton'),
            'affichage' => self::texte($requete, 'affichage'),
        ];
        $erreurs = $this->reglages->enregistrer($saisie, $this->utilisateur($requete));

        // Le secret saisi n'est jamais renvoyé dans la page, même en cas d'erreur.
        return [] === $erreurs
            ? $this->rediriger($requete, '/admin/wiki', 'wiki.messages.enregistre')
            : $this->page($requete, $erreurs, 422, ['adresse' => $saisie['adresse'], 'jeton_id' => $saisie['jeton_id'], 'affichage' => $saisie['affichage']]);
    }

    /** Essai en lecture sur l'API de BookStack ; le résultat s'affiche sur la page des réglages. */
    public function essayer(Request $requete): Response
    {
        $resultat = $this->reglages->essayer();
        if (null === $resultat) {
            return $this->rediriger($requete, '/admin/wiki#essai', 'wiki.erreurs.non_configure', 'erreur');
        }

        return $this->page($requete, [], 200, [], $resultat);
    }

    /**
     * @param array<string, string> $erreurs
     * @param array<string, string> $saisie
     */
    private function page(Request $requete, array $erreurs, int $statut, array $saisie = [], ?ResultatEssai $essai = null): Response
    {
        $portail = $this->emetteur->adresse($requete);
        $adresse = $this->reglages->adresse();

        return $this->vues->reponse('@wiki/reglages.html.twig', [
            // Connexion unique (WIK-03, ADR 0049) : application créée avec le profil BookStack, ou lien pour la proposer.
            'application' => $this->applicationBookStack(),
            'proposer' => '' === $adresse ? null : '/admin/applications/proposee?'.http_build_query(['profil' => Module::PROFIL_BOOKSTACK, 'adresse' => $adresse, 'retour' => '/admin/wiki']),
            'groupe_exemple' => $this->groupes->prefixe().$this->groupes->nomDuRole(Role::Contributeur),
            'adresse' => $saisie['adresse'] ?? $this->reglages->adresse(),
            'jeton_id' => $saisie['jeton_id'] ?? $this->reglages->jetonId(),
            'secret_defini' => $this->reglages->secretDefini(),
            'affichage' => $saisie['affichage'] ?? $this->reglages->affichage(),
            'ligne_env' => CadreBookStack::ligneEnv($portail),
            'essai' => $essai,
            'erreurs' => $erreurs,
        ], $requete, $statut)->avecEntete('Cache-Control', 'no-store');
    }

    /** Application connectée créée avec le profil BookStack ; la plus récente active d'abord. */
    private function applicationBookStack(): ?Application
    {
        $candidates = array_filter($this->applications->toutes(), static fn (Application $a): bool => Module::PROFIL_BOOKSTACK === $a->profil);
        usort($candidates, static fn (Application $a, Application $b): int => [$b->active, $b->id] <=> [$a->active, $a->id]);

        return $candidates[0] ?? null;
    }

    private static function texte(Request $requete, string $champ): string
    {
        $valeur = $requete->post($champ);

        return \is_string($valeur) ? $valeur : '';
    }
}
