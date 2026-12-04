<?php

declare(strict_types=1);

namespace Blobora\Core\Http\Controller;

use Blobora\Core\Domain\Catalogue\CatalogueRefuse;
use Blobora\Core\Infrastructure\Persistence\CatalogueDepot;
use Blobora\Core\Infrastructure\Persistence\MisesAJourDepot;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\MiseAJour\Secours;
use Blobora\Core\Service\MiseAJour\MiseAJourPortail;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Core\Service\Reauthentification;
use Blobora\Core\Service\VerificationVersions;

/**
 * Mettre à jour le portail depuis l'interface (docs/specifications/mises-a-jour.md §15, ADR 0040) :
 * confirmation (contrôles, réauthentification), page de progression, et avancement étape par étape.
 *
 * L'avancement répond toujours en JSON, sans gabarit : après le remplacement du code, la même
 * requête ne doit plus rien charger de l'ancienne version.
 */
final class MisesAJourController extends ControleurAbstrait
{
    public const PAGE = '/admin/parametres/modules/mise-a-jour';
    public const ETAPE = '/mise-a-jour/operation';

    public function __construct(
        private readonly Vues $vues,
        private readonly MiseAJourPortail $misesAJour,
        private readonly VerificationVersions $verification,
        private readonly CatalogueDepot $catalogue,
        private readonly MisesAJourDepot $historique,
        private readonly Reauthentification $reauthentification,
        private readonly Traducteur $traducteur,
    ) {
    }

    public function confirmation(Request $requete, ?string $erreur = null, int $statut = 200): Response
    {
        $annonce = $this->catalogue->versions()['core'] ?? null;
        $controles = $this->misesAJour->controles($annonce);

        return $this->vues->reponse('admin/mises_a_jour/confirmation.html.twig', [
            'version' => Kernel::VERSION,
            'annonce' => null !== $annonce && version_compare($annonce['version'], Kernel::VERSION, '>') ? $annonce : null,
            'controles' => $controles,
            'bloque' => MiseAJourPortail::bloque($controles),
            'git' => $this->misesAJour->installationGit(),
            'en_cours' => $this->misesAJour->enCours(),
            'historique' => array_map(static fn (array $h): array => ['plan' => json_decode((string) $h['plan'], true) ?: []] + $h, $this->historique->dernieres()),
            'erreur' => $erreur,
        ], $requete, $statut);
    }

    public function lancer(Request $requete): Response
    {
        $utilisateur = $this->utilisateur($requete);
        $motDePasse = \is_string($requete->post('mot_de_passe')) ? $requete->post('mot_de_passe') : '';
        if (!$this->reauthentification->verifier($utilisateur, $motDePasse, (string) $requete->serveur('REMOTE_ADDR', '0.0.0.0'))) {
            return $this->confirmation($requete, 'core.mises_a_jour.erreurs.mot_de_passe', 422);
        }
        try {
            // Jamais d'après le cache seul : le catalogue est relu et sa signature vérifiée à l'instant.
            $catalogue = $this->verification->catalogueOfficiel(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
            $operation = $this->misesAJour->lancer($utilisateur, $catalogue);
        } catch (CatalogueRefuse) {
            return $this->confirmation($requete, 'core.mises_a_jour.erreurs.catalogue_illisible', 422);
        } catch (OperationRefusee $e) {
            return $this->confirmation($requete, $e->cleMessage, 422);
        }

        return Response::redirection(self::PAGE.'/'.$operation['uuid'], 303)
            ->avecCookie(Secours::COOKIE_OPERATION, $operation['jeton'], ['sameSite' => 'Strict', 'secure' => self::https($requete)]);
    }

    public function progression(Request $requete, string $uuid): Response
    {
        $etat = $this->misesAJour->etat($uuid, (string) $requete->cookie(Secours::COOKIE_OPERATION, ''));
        if (null === $etat) {
            return $this->rediriger($requete, self::PAGE, 'core.mises_a_jour.erreurs.operation', 'erreur');
        }

        return $this->vues->reponse('admin/mises_a_jour/progression.html.twig', [
            'etat' => $etat,
            'etapes' => MiseAJourPortail::ETAPES,
            'adresse_etape' => self::ETAPE,
        ], $requete)->avecEntete('Cache-Control', 'no-store');
    }

    /** Une étape : JSON seulement, autorisé par le jeton de l'opération (cookie) et un en-tête propre à la page. */
    public function etape(Request $requete): Response
    {
        if ('1' !== $requete->entete('X-Blobora-Mise-A-Jour')) {
            return Response::json(['erreur' => 'requete'], 400);
        }
        $uuid = \is_string($requete->post('operation')) ? $requete->post('operation') : '';
        $jeton = (string) $requete->cookie(Secours::COOKIE_OPERATION, '');
        try {
            $reponse = $this->misesAJour->avancer($uuid, $jeton);
        } catch (OperationRefusee $e) {
            return Response::json(['statut' => 'echec', 'erreur' => $this->traducteur->t($e->cleMessage)], 403);
        }

        return Response::json($reponse)->avecEntete('Cache-Control', 'no-store');
    }

    private static function https(Request $requete): bool
    {
        return \in_array(strtolower((string) $requete->serveur('HTTPS', '')), ['on', '1'], true) || '443' === (string) $requete->serveur('SERVER_PORT', '');
    }
}
