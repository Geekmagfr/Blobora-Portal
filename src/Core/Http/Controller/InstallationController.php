<?php

declare(strict_types=1);

namespace Blobora\Core\Http\Controller;

use Blobora\Core\Domain\Catalogue\CatalogueRefuse;
use Blobora\Core\Domain\Environnement\EnvironnementPortail;
use Blobora\Core\Domain\MiseAJour\EchecMiseAJour;
use Blobora\Core\Install\DemoApresInstallation;
use Blobora\Core\Install\DonneesInstallation;
use Blobora\Core\Install\Installateur;
use Blobora\Core\Install\JetonFormulaire;
use Blobora\Core\Install\Prerequis;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Module\ModuleRegistry;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\MiseAJour\InstallationModules;

/**
 * Assistant d'installation (INSTALLATION.md §6). Ces routes n'existent que tant
 * que var/installed.lock est absent (ACCEPTANCE_TESTS 2.7).
 *
 * Pas de jeton d'installation (décision du 19/11/2026) : le premier visiteur
 * peut installer. Risque documenté dans SECURITY.md §8.
 */
final class InstallationController
{
    /** Champs réaffichés après un aller-retour (les mots de passe administrateur ne le sont jamais). */
    private const CHAMPS_CONSERVES = ['db_hote', 'db_port', 'db_base', 'db_utilisateur', 'db_mot_de_passe', 'nom_portail', 'fuseau', 'admin_identifiant', 'admin_nom', 'modules', 'demo', 'telecharger', 'environnement'];

    public function __construct(
        private readonly Vues $vues,
        private ModuleRegistry $modules,
        private readonly Kernel $kernel,
        private readonly InstallationModules $distants,
    ) {
    }

    public function afficher(Request $requete): Response
    {
        $defauts = [
            'db_hote' => 'localhost',
            'db_port' => '3306',
            'fuseau' => 'Europe/Paris',
            'modules' => array_keys($this->modules->disponibles()),
        ];
        // Base déjà décrite par l'environnement (Docker) : pré-remplissage, sauf le mot de passe.
        $config = $this->kernel->config();
        if ('' !== $config->chaine('db.dsn')) {
            $defauts = DonneesInstallation::champsDepuisDsn($config->chaine('db.dsn')) + ['db_utilisateur' => $config->chaine('db.utilisateur')] + $defauts;
        }

        return $this->formulaire($requete, $defauts);
    }

    public function traiter(Request $requete): Response
    {
        if (!JetonFormulaire::estValide($requete)) {
            throw new HttpException(400, 'Jeton de formulaire invalide.');
        }
        $saisie = array_intersect_key($requete->toutPost(), array_flip([...self::CHAMPS_CONSERVES, 'admin_mot_de_passe', 'admin_confirmation']));

        if ('tester' === $requete->post('action')) {
            return $this->tester($requete, $saisie);
        }
        if ('chercher_modules' === $requete->post('action')) {
            return $this->chercherModules($requete, $saisie);
        }

        $prerequis = $this->prerequis($requete)->verifier();
        if (Prerequis::bloque($prerequis)) {
            return $this->formulaire($requete, $saisie, ['general' => 'core.installation.erreurs.prerequis'], null, 422);
        }

        // Modules officiels à télécharger (mises-a-jour.md §11.2) : rangés dans src/Modules/, puis activés.
        $telecharger = array_values(array_filter((array) ($saisie['telecharger'] ?? []), static fn ($id): bool => \is_string($id) && 1 === preg_match('/^[a-z][a-z0-9_]{1,29}$/', $id)));
        if ([] !== $telecharger) {
            try {
                $installes = $this->distants->installer($this->distants->catalogue(), $telecharger, array_keys($this->modules->disponibles()));
            } catch (CatalogueRefuse) {
                return $this->formulaire($requete, $saisie, ['telecharger' => 'core.installation.modules.catalogue_injoignable'], null, 422);
            } catch (EchecMiseAJour $e) {
                return $this->formulaire($requete, $saisie, ['telecharger_detail' => $e->getMessage()], null, 422);
            }
            $this->modules = ModuleRegistry::decouvrir($this->kernel->racine().'/src/Modules');
            $saisie['modules'] = array_values(array_unique([...array_filter((array) ($saisie['modules'] ?? []), 'is_string'), ...$installes]));
            unset($saisie['telecharger']);
        }

        [$donnees, $erreurs] = DonneesInstallation::valider($saisie, array_keys($this->modules->disponibles()));
        if (null === $donnees) {
            return $this->formulaire($requete, $saisie, $erreurs, null, 422);
        }

        $installateur = $this->installateur($requete);
        [$connexionOk, $messageConnexion] = $installateur->testerConnexion($donnees->dsn(), $donnees->dbUtilisateur, $donnees->dbMotDePasse);
        if (!$connexionOk) {
            return $this->formulaire($requete, $saisie, ['db' => $messageConnexion], null, 422);
        }

        $resultats = $installateur->installer($donnees);
        $reussie = Installateur::reussie($resultats);
        [$comptesDemo, $erreurDemo] = $reussie && $donnees->demo
            ? DemoApresInstallation::charger($this->kernel->racine(), $this->modules, $donnees->adminIdentifiant)
            : [[], null];

        $reponse = $this->vues->reponse('installation/resultat.html.twig', [
            'resultats' => $resultats,
            'reussie' => $reussie,
            'demo_comptes' => $comptesDemo,
            'demo_erreur' => $erreurDemo,
            'jeton' => JetonFormulaire::lireOuCreer($requete),
            'saisie' => $this->saisieAffichable($saisie),
        ], $requete, $reussie ? 200 : 500);
        if ([] !== $comptesDemo) {
            $reponse->avecEntete('Cache-Control', 'no-store');
        }

        return JetonFormulaire::poser($reponse, JetonFormulaire::lireOuCreer($requete), $requete->estSecurisee());
    }

    /**
     * Lit le catalogue officiel, à la demande de la personne qui installe (jamais en arrivant sur la
     * page : sans accès sortant, l'attente serait à chaque affichage).
     *
     * @param array<string, mixed> $saisie
     */
    private function chercherModules(Request $requete, array $saisie): Response
    {
        try {
            $proposes = InstallationModules::proposes($this->distants->catalogue(), array_keys($this->modules->disponibles()));
        } catch (CatalogueRefuse) {
            return $this->formulaire($requete, $saisie, ['telecharger' => 'core.installation.modules.catalogue_injoignable']);
        }

        return $this->formulaire($requete, $saisie, [], null, 200, $proposes);
    }

    /** @param array<string, mixed> $saisie */
    private function tester(Request $requete, array $saisie): Response
    {
        $erreurs = DonneesInstallation::validerBase($saisie);
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $saisie, $erreurs, null, 422);
        }
        [$ok, $message] = $this->installateur($requete)->testerConnexion(
            DonneesInstallation::dsnDepuisSaisie($saisie),
            trim((string) ($saisie['db_utilisateur'] ?? '')),
            \is_string($saisie['db_mot_de_passe'] ?? null) ? $saisie['db_mot_de_passe'] : '',
        );

        return $this->formulaire($requete, $saisie, $ok ? [] : ['db' => $message], $ok ? $message : null);
    }

    /**
     * @param array<string, mixed> $saisie
     * @param array<string, string> $erreurs
     * @param list<array{id: string, nom: string, description: ?string, version: string, dependances: list<string>}>|null $distants modules proposés au téléchargement
     */
    private function formulaire(Request $requete, array $saisie, array $erreurs = [], ?string $succesConnexion = null, int $statut = 200, ?array $distants = null): Response
    {
        $jeton = JetonFormulaire::lireOuCreer($requete);
        $prerequis = $this->prerequis($requete)->verifier();
        $reponse = $this->vues->reponse('installation/assistant.html.twig', [
            'prerequis' => $prerequis,
            'bloque' => Prerequis::bloque($prerequis),
            'saisie' => $this->saisieAffichable($saisie),
            'erreurs' => $erreurs,
            'succes_connexion' => $succesConnexion,
            'modules_disponibles' => array_map(
                static fn ($m): array => ['id' => $m->id(), 'libelle' => $m->libelle(), 'version' => $m->version()],
                array_values($this->modules->disponibles()),
            ),
            'distants' => $distants,
            'fuseaux' => \DateTimeZone::listIdentifiers(\DateTimeZone::EUROPE),
            'environnements' => array_map(static fn (EnvironnementPortail $e): string => $e->value, EnvironnementPortail::cases()),
            'jeton' => $jeton,
            'champ_jeton' => JetonFormulaire::CHAMP,
            'mot_de_passe_minimum' => DonneesInstallation::MOT_DE_PASSE_MINIMUM,
        ], $requete, $statut);

        return JetonFormulaire::poser($reponse, $jeton, $requete->estSecurisee());
    }

    /**
     * @param array<string, mixed> $saisie
     *
     * @return array<string, mixed>
     */
    private function saisieAffichable(array $saisie): array
    {
        $affichable = array_intersect_key($saisie, array_flip(self::CHAMPS_CONSERVES));
        $affichable['modules'] = array_values(array_filter((array) ($saisie['modules'] ?? []), 'is_string'));
        $affichable['telecharger'] = array_values(array_filter((array) ($saisie['telecharger'] ?? []), 'is_string'));

        return $affichable;
    }

    private function prerequis(Request $requete): Prerequis
    {
        // Arriver ici par /install (et non /index.php/install) prouve que la réécriture d'URL fonctionne.
        $reecriture = Prerequis::detecterModRewrite() ?? (str_starts_with($requete->chemin(), '/index.php') ? null : true);

        return new Prerequis($this->kernel->racine().'/var', PHP_VERSION, null, $requete->estSecurisee(), $reecriture, null);
    }

    private function installateur(Request $requete): Installateur
    {
        return new Installateur($this->kernel->racine(), $this->modules, null, $requete->origine());
    }
}
