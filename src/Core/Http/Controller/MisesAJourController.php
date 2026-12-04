<?php

declare(strict_types=1);

namespace Blobora\Core\Http\Controller;

use Blobora\Core\Domain\Catalogue\CatalogueRefuse;
use Blobora\Core\Infrastructure\Persistence\CatalogueDepot;
use Blobora\Core\Infrastructure\Persistence\MisesAJourDepot;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Module\ModuleRegistry;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\MiseAJour\Secours;
use Blobora\Core\Service\MiseAJour\MisesAJour;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Core\Service\Reauthentification;
use Blobora\Core\Service\VerificationVersions;

/**
 * Mettre à jour le portail et les modules officiels, ou installer un module officiel, depuis
 * l'interface (docs/specifications/mises-a-jour.md §10, §11.1, §15, ADR 0040) :
 * confirmation (contrôles, réauthentification), page de progression, et avancement étape par étape.
 *
 * L'avancement répond toujours en JSON, sans gabarit : après le remplacement du code, la même
 * requête ne doit plus rien charger de l'ancienne version.
 */
final class MisesAJourController extends ControleurAbstrait
{
    public const PAGE = '/admin/parametres/modules/mise-a-jour';
    public const ETAPE = '/mise-a-jour/operation';
    public const RETOUR = '/admin/parametres/modules/mise-a-jour/retour';

    public function __construct(
        private readonly Vues $vues,
        private readonly MisesAJour $misesAJour,
        private readonly VerificationVersions $verification,
        private readonly CatalogueDepot $catalogue,
        private readonly MisesAJourDepot $historique,
        private readonly Reauthentification $reauthentification,
        private readonly Traducteur $traducteur,
        private readonly ModuleRegistry $modules,
    ) {
    }

    public function confirmation(Request $requete, ?string $erreur = null, int $statut = 200): Response
    {
        $annonces = MisesAJour::annonces($this->catalogue->versions());
        $demandes = $this->demandes($requete, $annonces);
        $plan = $this->misesAJour->plan($annonces, $demandes);
        $controles = $this->misesAJour->controles($plan['composants'], $annonces);
        $installes = $this->misesAJour->installes();
        $lignes = [];
        foreach ($plan['composants'] as $id => $ligne) {
            $lignes[] = $ligne + [
                'id' => $id,
                'nom' => 'core' === $id ? 'core.module.nom' : $this->nom($id, $annonces[$id]['nom'] ?? null),
                'nouveautes' => $annonces[$id]['nouveautes'] ?? '',
                'taille' => $annonces[$id]['taille'] ?? null,
            ];
        }
        $installation = [] !== $lignes && [] === array_filter($lignes, static fn (array $l): bool => null !== $l['avant']);
        // Rien d'annoncé ou déjà à jour : « aucune nouvelle version », pas une erreur.
        $bloquants = [] === $lignes && [] === array_filter($plan['bloquants'], static fn (array $b): bool => !\in_array($b['cle'], ['absent', 'a_jour'], true))
            ? [] : $plan['bloquants'];

        return $this->vues->reponse('admin/mises_a_jour/confirmation.html.twig', [
            'version' => $installes['core']['version'],
            'demandes' => implode(',', $demandes),
            'lignes' => $lignes,
            'installation' => $installation,
            'bloquants' => $bloquants,
            'incompatibles' => $plan['incompatibles'],
            'controles' => $controles,
            'bloque' => MisesAJour::bloque($controles) || [] !== $bloquants,
            'git' => $this->misesAJour->installationGit(),
            'en_cours' => $this->misesAJour->enCours(),
            // terminee_le est en UTC dans la base : marqué comme tel pour être affiché dans le fuseau du portail.
            'historique' => array_map(static fn (array $h): array => ['plan' => json_decode((string) $h['plan'], true) ?: [], 'terminee_le' => str_replace(' ', 'T', (string) $h['terminee_le']).'Z'] + $h, $this->historique->dernieres()),
            'retour' => $this->misesAJour->retourPossible(self::maintenant()),
            'erreur' => $erreur,
        ], $requete, $statut);
    }

    /**
     * Revenir à la version précédente (mises-a-jour.md §9.2, §15.1) : ce qui sera perdu, contrôles,
     * mot de passe et case à cocher.
     */
    public function confirmationRetour(Request $requete, ?string $erreur = null, int $statut = 200): Response
    {
        $retour = $this->misesAJour->retourPossible(self::maintenant());
        if (null === $retour) {
            return $this->rediriger($requete, '/admin/parametres/modules?filtre=mises_a_jour', 'core.mises_a_jour.erreurs.retour_impossible', 'erreur');
        }
        $controles = $this->misesAJour->controlesRetour($retour);
        $lignes = [];
        foreach ($retour['plan'] as $id => $c) {
            $lignes[] = ['id' => $id, 'nom' => 'core' === $id ? 'core.module.nom' : $this->nom($id, $c['nom']), 'actuelle' => $c['apres'], 'precedente' => $c['avant']];
        }

        return $this->vues->reponse('admin/mises_a_jour/retour.html.twig', [
            'retour' => $retour,
            'lignes' => $lignes,
            'controles' => $controles,
            'bloque' => MisesAJour::bloque($controles),
            'erreur' => $erreur,
        ], $requete, $statut);
    }

    public function lancerRetour(Request $requete): Response
    {
        $utilisateur = $this->utilisateur($requete);
        if ('1' !== $requete->post('confirmer')) {
            return $this->confirmationRetour($requete, 'core.mises_a_jour.revenir.confirmer_case', 422);
        }
        $motDePasse = \is_string($requete->post('mot_de_passe')) ? $requete->post('mot_de_passe') : '';
        if (!$this->reauthentification->verifier($utilisateur, $motDePasse, (string) $requete->serveur('REMOTE_ADDR', '0.0.0.0'))) {
            return $this->confirmationRetour($requete, 'core.mises_a_jour.erreurs.mot_de_passe', 422);
        }
        $uuid = \is_string($requete->post('operation')) ? $requete->post('operation') : '';
        try {
            $operation = $this->misesAJour->lancerRetour($utilisateur, $uuid, self::maintenant());
        } catch (OperationRefusee $e) {
            return $this->confirmationRetour($requete, $e->cleMessage, 422);
        }

        return Response::redirection(self::PAGE.'/'.$operation['uuid'], 303)
            ->avecCookie(Secours::COOKIE_OPERATION, $operation['jeton'], ['sameSite' => 'Strict', 'secure' => self::https($requete)]);
    }

    private static function maintenant(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public function lancer(Request $requete): Response
    {
        $utilisateur = $this->utilisateur($requete);
        $motDePasse = \is_string($requete->post('mot_de_passe')) ? $requete->post('mot_de_passe') : '';
        if (!$this->reauthentification->verifier($utilisateur, $motDePasse, (string) $requete->serveur('REMOTE_ADDR', '0.0.0.0'))) {
            return $this->confirmation($requete, 'core.mises_a_jour.erreurs.mot_de_passe', 422);
        }
        try {
            // Jamais d'après le cache seul : le catalogue est relu et sa signature vérifiée à l'instant,
            // et le plan est recalculé à partir de lui.
            $catalogue = $this->verification->catalogueOfficiel(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
            $demandes = $this->demandes($requete, MisesAJour::annonces($catalogue->composants));
            $operation = $this->misesAJour->lancer($utilisateur, $catalogue, $demandes);
        } catch (CatalogueRefuse) {
            return $this->confirmation($requete, 'core.mises_a_jour.erreurs.catalogue_illisible', 422);
        } catch (OperationRefusee $e) {
            return $this->confirmation($requete, $e->cleMessage, 422);
        }

        return Response::redirection(self::PAGE.'/'.$operation['uuid'], 303)
            ->avecCookie(Secours::COOKIE_OPERATION, $operation['jeton'], ['sameSite' => 'Strict', 'secure' => self::https($requete)]);
    }

    /**
     * Composants demandés : « tout » (toutes les mises à jour installables), une liste
     * (« composants=core,stock »), ou le portail par défaut.
     *
     * @param array<string, array{version: string, installable: bool}> $annonces
     *
     * @return list<string>
     */
    private function demandes(Request $requete, array $annonces): array
    {
        $valeur = $requete->post('composants') ?? $requete->query('composants');
        if ('tout' === $valeur) {
            return $this->misesAJour->aMettreAJour($annonces);
        }
        $ids = array_values(array_unique(array_filter(explode(',', \is_string($valeur) ? $valeur : 'core'), static fn (string $id): bool => 1 === preg_match('/^[a-z][a-z0-9_]{1,29}$/', $id))));

        return \array_slice($ids, 0, 20);
    }

    public function progression(Request $requete, string $uuid): Response
    {
        $etat = $this->misesAJour->etat($uuid, (string) $requete->cookie(Secours::COOKIE_OPERATION, ''));
        if (null === $etat) {
            return $this->rediriger($requete, self::PAGE, 'core.mises_a_jour.erreurs.operation', 'erreur');
        }

        return $this->vues->reponse('admin/mises_a_jour/progression.html.twig', [
            'etat' => $etat,
            'etapes' => MisesAJour::etapes((string) ($etat['type'] ?? 'mise_a_jour')),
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

    /** Nom d'un module : clé de traduction de son manifeste s'il est installé, sinon nom du catalogue. */
    private function nom(string $id, ?string $catalogue): string
    {
        $module = $this->modules->disponibles()[$id] ?? null;

        return $module?->manifeste()->nom ?? $catalogue ?? $id;
    }

    private static function https(Request $requete): bool
    {
        return \in_array(strtolower((string) $requete->serveur('HTTPS', '')), ['on', '1'], true) || '443' === (string) $requete->serveur('SERVER_PORT', '');
    }
}
