<?php

declare(strict_types=1);

namespace Blobora\Modules\Cloud\Http;

use Blobora\Core\Http\ContexteSession;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Modules\Cloud\Domain\GalerieWidgets;
use Blobora\Modules\Cloud\Domain\HorlogeLauncher;
use Blobora\Modules\Cloud\Domain\CatalogueVan;
use Blobora\Modules\Cloud\Service\GaragePacks;
use Blobora\Modules\Cloud\Service\SimulateurEnLigne;

/** Pages Cloud et API du simulateur synthétique CLD-04. */
final class CloudController
{
    public function __construct(
        private readonly Vues $vues,
        private readonly SimulateurEnLigne $simulateur,
        private readonly GaragePacks $garage,
    ) {
    }

    public function accueil(Request $requete): Response
    {
        return $this->vues->reponse('@cloud/accueil.html.twig', [
            'route_active' => 'accueil',
            'pleine_page' => true,
            'galerie_widgets' => GalerieWidgets::widgets(),
            'galerie_categories' => GalerieWidgets::categories(),
            'packs_garage' => $this->garage->lister(),
        ], $requete);
    }

    public function packs(Request $requete): Response
    {
        return $this->privee(Response::json(['packs' => $this->garage->lister()]));
    }

    public function televerserPack(Request $requete): Response
    {
        try {
            $id = $this->garage->ajouter($requete->fichiers()['archive'] ?? []);
        } catch (\InvalidArgumentException $e) {
            return $this->privee(Response::json(['erreur' => $e->getMessage()], 422));
        } catch (\Throwable) {
            return $this->privee(Response::json(['erreur' => 'Le portail n’a pas pu ajouter ce pack.'], 500));
        }

        return $this->privee(Response::json(['id' => $id], 201));
    }

    public function archivePack(Request $requete, string $id): Response
    {
        $chemin = $this->garage->chemin($id);
        if (null === $chemin) {
            throw HttpException::introuvable();
        }

        return $this->privee(Response::fichier($chemin, 'application/zip', $id.'.zip')
            ->avecEntete('Content-Disposition', 'inline; filename="'.$id.'.zip"'));
    }

    public function simulateurWeb(Request $requete): Response
    {
        return $this->vues->reponse('@cloud/simulateur-web.html.twig', ['route_active' => 'simulateur', 'pleine_page' => true], $requete);
    }

    public function modeAutoradio(Request $requete): Response
    {
        return $this->vues->reponse('@cloud/mode-autoradio.html.twig', ['route_active' => 'autoradio', 'pleine_page' => true], $requete);
    }

    public function parametres(Request $requete): Response
    {
        return $this->vues->reponse('@cloud/parametres.html.twig', ['route_active' => 'parametres', 'pleine_page' => true], $requete);
    }

    public function entretien(Request $requete): Response
    {
        return $this->vues->reponse('@cloud/entretien.html.twig', ['route_active' => 'entretien', 'pleine_page' => true], $requete);
    }

    public function referentielVan(Request $requete): Response
    {
        return $this->vues->reponse('@cloud/referentiel-van.html.twig', [
            'route_active' => 'van',
            'pleine_page' => true,
            'iden_van' => CatalogueVan::identifiantsDocumentes(),
        ], $requete);
    }

    /** Heure du serveur pour la maquette Launcher (CLD-20), dans le fuseau du portail. */
    public function horloge(Request $requete): Response
    {
        return $this->privee(Response::json(HorlogeLauncher::instantane(new \DateTimeImmutable())));
    }

    public function controle(Request $requete, string $sessionId): Response
    {
        return $this->pageSimulateur($requete, $sessionId, 'controle');
    }

    public function autoradio(Request $requete, string $sessionId): Response
    {
        return $this->pageSimulateur($requete, $sessionId, 'autoradio');
    }

    public function creerSession(Request $requete): Response
    {
        $utilisateurId = $this->utilisateurId($requete);
        if (null === $utilisateurId) {
            return $this->jsonErreur('UNAUTHENTICATED', 401);
        }

        return $this->privee(Response::json($this->simulateur->creer($utilisateurId), 201));
    }

    public function etat(Request $requete, string $sessionId): Response
    {
        $utilisateurId = $this->utilisateurId($requete);
        if (null === $utilisateurId) {
            return $this->jsonErreur('UNAUTHENTICATED', 401);
        }
        $apres = $requete->query('afterRevision');
        if (null !== $apres && ((!\is_string($apres) && !\is_int($apres)) || 1 !== preg_match('/^(0|[1-9][0-9]{0,9})$/', (string) $apres))) {
            return $this->jsonErreur('INVALID_INPUT', 400);
        }
        $instantane = $this->simulateur->lire($utilisateurId, $sessionId);
        if (null === $instantane) {
            return $this->jsonErreur('ACCESS_DENIED', 404);
        }
        if (null !== $apres && (int) $apres === $instantane['revision']) {
            return $this->privee(new Response('', 204));
        }

        return $this->privee(Response::json($instantane));
    }

    public function commande(Request $requete, string $sessionId): Response
    {
        $utilisateurId = $this->utilisateurId($requete);
        if (null === $utilisateurId) {
            return $this->jsonErreur('UNAUTHENTICATED', 401);
        }
        $corps = $requete->corps();
        if (strlen($corps) > 4096) {
            return $this->jsonErreur('INVALID_INPUT', 413);
        }
        if (!str_starts_with(strtolower($requete->entete('content-type', '')), 'application/json')) {
            return $this->jsonErreur('INVALID_INPUT', 415);
        }
        try {
            $donnees = json_decode($corps, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $this->jsonErreur('INVALID_INPUT', 400);
        }
        if (!\is_array($donnees)) {
            return $this->jsonErreur('INVALID_INPUT', 400);
        }
        $commande = $this->normaliserCommande($donnees, $sessionId);
        if (null === $commande) {
            return $this->jsonErreur('INVALID_INPUT', 400);
        }
        $resultat = $this->simulateur->executer($utilisateurId, $sessionId, $commande);

        return $this->privee(Response::json($resultat['body'], $resultat['status']));
    }

    private function pageSimulateur(Request $requete, string $sessionId, string $mode): Response
    {
        $utilisateurId = $this->utilisateurId($requete);
        $instantane = null === $utilisateurId ? null : $this->simulateur->lire($utilisateurId, $sessionId);
        if (null === $instantane) {
            throw HttpException::introuvable();
        }

        return $this->vues->reponse('@cloud/simulateur.html.twig', [
            'mode' => $mode,
            'route_active' => 'simulateur',
            'session_id' => $sessionId,
            'instantane' => $instantane,
            'pleine_page' => true,
        ], $requete);
    }

    private function utilisateurId(Request $requete): ?int
    {
        $contexte = $requete->attribut(ContexteSession::ATTRIBUT);

        return $contexte instanceof ContexteSession ? $contexte->utilisateur()?->id : null;
    }

    /**
     * @param array<string, mixed> $donnees
     *
     * @return array{commandId: string, baseRevision: int, type: string, value?: int|float, drive?: array{speedKph: int|float, rpm: int|float|null, gear: string|int, gearMode: string, driveStatus?: string}}|null
     */
    private function normaliserCommande(array $donnees, string $sessionId): ?array
    {
        $clesAttendues = ['protocolVersion', 'sessionId', 'commandId', 'baseRevision', 'type'];
        if (array_key_exists('value', $donnees)) {
            $clesAttendues[] = 'value';
        }
        $cles = array_keys($donnees);
        sort($cles);
        sort($clesAttendues);
        if ($cles !== $clesAttendues
            || 1 !== ($donnees['protocolVersion'] ?? null)
            || $sessionId !== ($donnees['sessionId'] ?? null)
            || !\is_string($donnees['commandId'] ?? null)
            || 1 !== preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $donnees['commandId'])
            || !\is_int($donnees['baseRevision'] ?? null)
            || $donnees['baseRevision'] < 0
            || !\is_string($donnees['type'] ?? null)) {
            return null;
        }
        $commande = [
            'commandId' => $donnees['commandId'],
            'baseRevision' => $donnees['baseRevision'],
            'type' => $donnees['type'],
        ];
        if ('reset' === $commande['type']) {
            return array_key_exists('value', $donnees) ? null : $commande;
        }
        if ('setDrive' === $commande['type']) {
            $conduite = $this->normaliserConduite($donnees['value'] ?? null);
            if (null === $conduite) {
                return null;
            }
            $commande['drive'] = $conduite;

            return $commande;
        }
        if (!in_array($commande['type'], ['setSpeed', 'setRpm'], true)
            || !array_key_exists('value', $donnees)
            || (!\is_int($donnees['value']) && !\is_float($donnees['value']))
            || !is_finite((float) $donnees['value'])) {
            return null;
        }
        $limite = 'setSpeed' === $commande['type'] ? 250 : 9000;
        if ($donnees['value'] < 0 || $donnees['value'] > $limite) {
            return null;
        }

        $commande['value'] = $donnees['value'];

        return $commande;
    }

    /**
     * CLD-24 : état de conduite lié (vitesse, régime, rapport) calculé par la page Contrôle.
     * Le serveur ne connaît pas le pack : il valide types et bornes, pas la cohérence physique.
     *
     * @return array{speedKph: int|float, rpm: int|float|null, gear: string|int, gearMode: string, driveStatus?: string}|null
     */
    private function normaliserConduite(mixed $valeur): ?array
    {
        if (!\is_array($valeur)) {
            return null;
        }
        $cles = array_keys($valeur);
        $obligatoires = ['speedKph', 'rpm', 'gear', 'gearMode'];
        if ([] !== array_diff($obligatoires, $cles) || [] !== array_diff($cles, [...$obligatoires, 'driveStatus'])) {
            return null;
        }
        $nombre = static fn (mixed $v, float $max): bool => (\is_int($v) || \is_float($v)) && is_finite((float) $v) && $v >= 0 && $v <= $max;
        $vitesse = $valeur['speedKph'];
        $regime = $valeur['rpm'];
        $rapport = $valeur['gear'];
        $modeRapport = $valeur['gearMode'];
        if (!(\is_int($vitesse) || \is_float($vitesse)) || !$nombre($vitesse, 400)) {
            return null;
        }
        if (null !== $regime && (!(\is_int($regime) || \is_float($regime)) || !$nombre($regime, 12000))) {
            return null;
        }
        if (!\in_array($rapport, ['R', 'N'], true) && !(\is_int($rapport) && $rapport >= 1 && $rapport <= 8)) {
            return null;
        }
        if (!\in_array($modeRapport, ['auto', 'manual'], true)) {
            return null;
        }
        $conduite = ['speedKph' => $vitesse, 'rpm' => $regime, 'gear' => $rapport, 'gearMode' => $modeRapport];
        if (array_key_exists('driveStatus', $valeur)) {
            if (!\in_array($valeur['driveStatus'], ['coupled', 'slipping', 'clutch', 'cutoff', 'neutral'], true)) {
                return null;
            }
            $conduite['driveStatus'] = $valeur['driveStatus'];
        }

        return $conduite;
    }

    private function jsonErreur(string $code, int $statut): Response
    {
        return $this->privee(Response::json(['errorSchemaVersion' => 1, 'code' => $code], $statut));
    }

    private function privee(Response $reponse): Response
    {
        return $reponse
            ->avecEntete('Cache-Control', 'private, no-store')
            ->avecEntete('Pragma', 'no-cache')
            ->avecEntete('X-Content-Type-Options', 'nosniff');
    }
}
