<?php

declare(strict_types=1);

namespace Blobora\Core\Http\Controller;

use Blobora\Core\Domain\Identite\Application;
use Blobora\Core\Domain\Identite\ProfilApplication;
use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Infrastructure\Identite\ApplicationDepot;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\Identite\Emetteur;
use Blobora\Core\Service\Identite\GestionApplications;
use Blobora\Core\Service\Identite\ProfilsApplications;

/**
 * Paramètres → Applications connectées (administrateur, SPECIFICATION.md §17.1).
 * Le secret n'apparaît que dans la réponse qui le crée : jamais en session,
 * jamais en message flash, jamais réaffiché.
 */
final class ApplicationsController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly ApplicationDepot $applications,
        private readonly GestionApplications $gestion,
        private readonly Emetteur $emetteur,
        private readonly ProfilsApplications $profils,
    ) {
    }

    public function liste(Request $requete): Response
    {
        $applications = $this->applications->toutes();

        return $this->vues->reponse('admin/applications/liste.html.twig', [
            'applications' => $applications,
            'etats' => array_combine(array_map(static fn (Application $a): int => $a->id, $applications), array_map($this->profils->etat(...), $applications)) ?: [],
            'decouverte' => $this->emetteur->adresse($requete).'/.well-known/openid-configuration',
            'disponible' => $this->emetteur->disponible($requete),
        ], $requete);
    }

    public function nouvelle(Request $requete): Response
    {
        return $this->formulaire($requete, null, ['nom' => '', 'adresses' => '', 'deconnexion' => '', 'role' => Role::Contributeur->value, 'active' => true], []);
    }

    public function creer(Request $requete): Response
    {
        $saisie = $this->saisie($requete);
        [$application, $secret, $erreurs] = $this->gestion->creer($saisie, $this->utilisateur($requete));
        if (null === $application || null === $secret) {
            return $this->formulaire($requete, null, $saisie + ['active' => true], $erreurs, 422);
        }

        return $this->secret($requete, $application, $secret, 'core.applications.secret.cree');
    }

    /**
     * Application proposée par un module (ADR 0049) : récapitulatif de ce qui
     * sera créé ; rien n'est créé avant la validation de l'administrateur.
     */
    public function proposee(Request $requete): Response
    {
        $declare = $this->declare($requete->query('profil'));
        $adresse = $requete->query('adresse');

        return $this->recapitulatif($requete, $declare, [
            'adresse' => \is_string($adresse) ? $adresse : '',
            'nom' => null,
            'role' => Role::Contributeur->value,
            'retour' => self::retour($requete->query('retour')),
        ], []);
    }

    public function creerProposee(Request $requete): Response
    {
        $declare = $this->declare($requete->post('profil'));
        $saisie = [
            'adresse' => \is_string($requete->post('adresse')) ? $requete->post('adresse') : '',
            'nom' => \is_string($requete->post('nom')) ? $requete->post('nom') : '',
            'role' => \is_string($requete->post('role')) ? $requete->post('role') : '',
            'retour' => self::retour($requete->post('retour')),
        ];
        [$application, $secret, $erreurs] = $this->gestion->creerDepuisProfil($declare, $saisie, $this->utilisateur($requete));
        if (null === $application || null === $secret) {
            return $this->recapitulatif($requete, $declare, $saisie, $erreurs, 422);
        }

        return $this->secret($requete, $application, $secret, 'core.applications.secret.cree', $saisie['retour']);
    }

    public function fiche(Request $requete, string $id): Response
    {
        $application = $this->trouver($id);

        return $this->formulaire($requete, $application, [
            'nom' => $application->nom,
            'adresses' => implode("\n", $application->adressesRetour),
            'deconnexion' => $application->adresseDeconnexion ?? '',
            'role' => $application->roleMinimal->value,
            'active' => $application->active,
            'version' => $application->version,
        ], []);
    }

    public function modifier(Request $requete, string $id): Response
    {
        $application = $this->trouver($id);
        $saisie = $this->saisie($requete) + ['active' => $requete->post('active'), 'version' => $requete->post('version')];
        $erreurs = $this->gestion->modifier($application, $saisie, $this->utilisateur($requete));
        if (isset($erreurs['version'])) {
            return $this->formulaire($requete, $application, $saisie + ['active' => '1' === $saisie['active'], 'version' => $application->version], $erreurs, 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $application, $saisie + ['active' => '1' === $saisie['active']], $erreurs, 422);
        }

        return $this->rediriger($requete, '/admin/applications', 'core.applications.enregistree');
    }

    public function renouvelerSecret(Request $requete, string $id): Response
    {
        $application = $this->trouver($id);
        if ('1' !== $requete->post('confirmer')) {
            return $this->rediriger($requete, '/admin/applications/'.$application->id, 'core.applications.erreurs.confirmer', 'erreur');
        }

        return $this->secret($requete, $application, $this->gestion->renouvelerSecret($application, $this->utilisateur($requete)), 'core.applications.secret.renouvele');
    }

    public function supprimer(Request $requete, string $id): Response
    {
        $application = $this->trouver($id);
        if ($application->active) {
            return $this->rediriger($requete, '/admin/applications/'.$application->id, 'core.applications.erreurs.supprimer_active', 'erreur');
        }
        if ('1' !== $requete->post('confirmer')) {
            return $this->rediriger($requete, '/admin/applications/'.$application->id, 'core.applications.erreurs.confirmer_suppression', 'erreur');
        }
        $this->gestion->supprimer($application, $this->utilisateur($requete));

        return $this->rediriger($requete, '/admin/applications', 'core.applications.supprimee');
    }

    private function secret(Request $requete, Application $application, string $secret, string $titre, ?string $retour = null): Response
    {
        // Profil actif : bloc de configuration à recopier, rempli ici (le secret ne passe jamais par le module).
        $profil = $this->profils->pour($application);
        $configuration = null;
        if (null !== $profil && '' !== $profil->configuration) {
            $configuration = $profil->configurationRemplie([
                'emetteur' => $this->emetteur->adresse($requete),
                'client_id' => $application->clientId,
                'secret' => $secret,
                'portail' => $this->emetteur->adresse($requete),
                'application' => self::adresseApplication($application, $profil),
            ]);
        }

        return $this->vues->reponse('admin/applications/secret.html.twig', [
            'application' => $application,
            'secret' => $secret,
            'titre' => $titre,
            'decouverte' => $this->emetteur->adresse($requete).'/.well-known/openid-configuration',
            'profil' => $profil,
            'configuration' => $configuration,
            'retour' => $retour,
        ], $requete)->avecEntete('Cache-Control', 'no-store');
    }

    /** @return array{module: string, profil: ProfilApplication} */
    private function declare(mixed $code): array
    {
        return \is_string($code) ? ($this->profils->declare($code) ?? throw HttpException::introuvable()) : throw HttpException::introuvable();
    }

    /**
     * @param array{module: string, profil: ProfilApplication} $declare
     * @param array{adresse: string, nom: ?string, role: string, retour: string} $saisie
     * @param array<string, string> $erreurs
     */
    private function recapitulatif(Request $requete, array $declare, array $saisie, array $erreurs, int $statut = 200): Response
    {
        $profil = $declare['profil'];
        $adresse = rtrim(trim($saisie['adresse']), '/');

        return $this->vues->reponse('admin/applications/proposee.html.twig', [
            'profil' => $profil,
            'module' => $declare['module'],
            'valeurs' => $saisie,
            'adresse_retour' => '' !== $adresse ? $profil->adresseRetour($adresse) : null,
            'adresse_deconnexion' => '' !== $adresse ? $profil->adresseDeconnexion($adresse) : null,
            'erreurs' => $erreurs,
            'roles' => array_map(static fn (Role $r): string => $r->value, Role::cases()),
        ], $requete, $statut);
    }

    /** Adresse de l'application, retrouvée depuis sa première adresse de retour. */
    private static function adresseApplication(Application $application, ProfilApplication $profil): string
    {
        $retour = $application->adressesRetour[0] ?? '';

        return str_ends_with($retour, $profil->cheminRetour) ? substr($retour, 0, -\strlen($profil->cheminRetour)) : $retour;
    }

    /** Page du module où revenir : chemin local seulement (jamais une autre origine). */
    private static function retour(mixed $chemin): string
    {
        return \is_string($chemin) && 1 === preg_match('#^/[A-Za-z0-9/_-]*$#', $chemin) && !str_starts_with($chemin, '//') ? $chemin : '/admin/applications';
    }

    /** @return array<string, mixed> */
    private function saisie(Request $requete): array
    {
        return [
            'nom' => \is_string($requete->post('nom')) ? $requete->post('nom') : '',
            'adresses' => \is_string($requete->post('adresses')) ? $requete->post('adresses') : '',
            'role' => \is_string($requete->post('role')) ? $requete->post('role') : '',
            'deconnexion' => \is_string($requete->post('deconnexion')) ? $requete->post('deconnexion') : '',
        ];
    }

    /**
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaire(Request $requete, ?Application $application, array $valeurs, array $erreurs, int $statut = 200): Response
    {
        return $this->vues->reponse('admin/applications/formulaire.html.twig', [
            'application' => $application,
            'etat_profil' => null !== $application ? $this->profils->etat($application) : null,
            'profil' => null !== $application ? $this->profils->pour($application) : null,
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
            'roles' => array_map(static fn (Role $r): string => $r->value, Role::cases()),
            'http_autorise' => $this->emetteur->httpAutorise(),
        ], $requete, $statut);
    }

    private function trouver(string $id): Application
    {
        return $this->applications->parId((int) $id) ?? throw HttpException::introuvable();
    }
}
