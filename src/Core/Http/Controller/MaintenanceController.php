<?php

declare(strict_types=1);

namespace Blobora\Core\Http\Controller;

use Blobora\Core\Domain\Environnement\Effet;
use Blobora\Core\Domain\Environnement\EnvironnementPortail;
use Blobora\Core\Domain\Securite\PermissionsNoyau;
use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Domain\Temps\Ecoule;
use Blobora\Core\Infrastructure\Persistence\CatalogueDepot;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\MisesAJourDepot;
use Blobora\Core\Infrastructure\Persistence\ParametreDepot;
use Blobora\Core\Install\FichierConfiguration;
use Blobora\Core\Kernel\GardeEnvironnement;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Module\ModuleRegistry;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\GestionEnvironnement;
use Blobora\Core\Service\Maintenance\GestionMaintenance;
use Blobora\Core\Service\Maintenance\GestionOrphelins;
use Blobora\Core\Service\MiseAJour\MisesAJour;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Core\Service\Reauthentification;
use Blobora\Core\Service\ReinitialisationMotDePasse;
use Blobora\Core\Service\VerificationVersions;
use Blobora\Core\Taches\Planificateur;

/**
 * Écran Maintenance (/admin/maintenance, administrateur) : informations,
 * contrôles de cohérence et réparations, fichiers orphelins, tâches automatiques
 * (une carte par tâche, lancement à la main, adresse secrète de déclenchement), sauvegardes de
 * mise à jour (docs/specifications/mises-a-jour.md §9.1 : liste, téléchargement de la base,
 * suppression ; réservées aux administrateurs qui peuvent mettre à jour).
 */
final class MaintenanceController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly GestionMaintenance $maintenance,
        private readonly GestionOrphelins $orphelins,
        private readonly Planificateur $planificateur,
        private readonly Connexion $connexion,
        private readonly ModuleRegistry $modules,
        private readonly ParametreDepot $parametres,
        private readonly Kernel $kernel,
        private readonly Traducteur $traducteur,
        private readonly MisesAJour $misesAJour,
        private readonly MisesAJourDepot $historique,
        private readonly Policy $policy,
        private readonly Reauthentification $reauthentification,
        private readonly GardeEnvironnement $garde,
        private readonly GestionEnvironnement $environnement,
        private readonly CatalogueDepot $catalogue,
        private readonly ReinitialisationMotDePasse $reinitialisation,
    ) {
    }

    public function page(Request $requete): Response
    {
        return $this->afficher($requete);
    }

    private function afficher(Request $requete, ?string $jetonCron = null, ?string $erreurSauvegarde = null, int $statut = 200): Response
    {
        $maintenant = self::maintenant();
        $orphelins = $this->orphelins->liste($maintenant);
        $occupation = $this->orphelins->occupation();
        $libre = @disk_free_space(\dirname(__DIR__, 4).'/var');

        return $this->vues->reponse('admin/maintenance.html.twig', [
            'informations' => [
                'portail' => Kernel::VERSION,
                'modules' => array_map(static fn ($m): array => ['libelle' => $m->libelle(), 'version' => $m->version()], $this->modules->actifs()),
                'php' => \PHP_VERSION,
                'base' => $this->connexion->versionServeur(),
                'fichiers' => $occupation['fichiers'],
                'octets' => $occupation['octets'],
                'libre' => false === $libre ? null : (int) $libre,
                // Pourquoi « Mot de passe oublié ? » est masqué sur la page de connexion (CORE-43).
                'oubli_indisponible' => $this->reinitialisation->raisonIndisponible(),
            ],
            'controles' => $this->maintenance->etat(),
            'orphelins' => $orphelins,
            'orphelins_supprimables' => \count(array_filter($orphelins, static fn (array $o): bool => $o['supprimable'])),
            'delai_grace' => GestionOrphelins::DELAI_GRACE_JOURS,
            'taches' => $this->cartesTaches($maintenant),
            'ligne_crontab' => sprintf('7 * * * * php %s/bin/console taches >/dev/null 2>&1', $this->kernel->racine()),
            'jeton_cron' => $jetonCron,
            'jeton_cron_existe' => \is_string($this->parametres->lire('cron.jeton_hash')),
            'url_cron' => null === $jetonCron ? null : rtrim($requete->origine(), '/').'/cron/'.$jetonCron,
            'commande_cron' => null === $jetonCron ? null : '0 * * * * curl -fsS '.rtrim($requete->origine(), '/').'/cron/'.$jetonCron.' >/dev/null',
            'sauvegardes' => $this->peutGererSauvegardes($requete) ? $this->misesAJour->sauvegardes() : null,
            'sauvegardes_jours' => MisesAJour::JOURS_CONSERVATION,
            'sauvegardes_max' => MisesAJour::SAUVEGARDES_MAX,
            'erreur_sauvegarde' => $erreurSauvegarde,
            'environnement' => $this->environnementAffiche(),
            'versions_retirees' => $this->versionsRetirees(),
        ], $requete, $statut);
    }

    private function peutGererSauvegardes(Request $requete): bool
    {
        return $this->policy->autorise($this->utilisateur($requete), PermissionsNoyau::MISES_A_JOUR_INSTALLER);
    }

    /** Base d'une sauvegarde de mise à jour : mot de passe redemandé, téléchargement journalisé (§9.1, §14). */
    public function telechargerSauvegarde(Request $requete, string $uuid): Response
    {
        $utilisateur = $this->utilisateur($requete);
        $fichier = $this->misesAJour->baseSauvegardee($uuid) ?? throw HttpException::introuvable();
        $motDePasse = \is_string($requete->post('mot_de_passe')) ? $requete->post('mot_de_passe') : '';
        if (!$this->reauthentification->verifier($utilisateur, $motDePasse, (string) $requete->serveur('REMOTE_ADDR', '0.0.0.0'))) {
            return $this->afficher($requete, null, 'core.entretien.sauvegardes.mot_de_passe', 422);
        }
        $this->historique->sauvegardeTelechargee($uuid, $utilisateur);

        return Response::fichier($fichier, 'application/gzip', 'blobora-base-'.$uuid.'.sql.gz');
    }

    public function supprimerSauvegarde(Request $requete, string $uuid): Response
    {
        if ('1' !== $requete->post('confirmer')) {
            return $this->rediriger($requete, '/admin/maintenance#sauvegardes', 'core.entretien.sauvegardes.confirmer', 'erreur');
        }
        try {
            $this->misesAJour->supprimerSauvegarde($this->utilisateur($requete), $uuid);
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/admin/maintenance#sauvegardes', $e->cleMessage, 'erreur');
        }

        return $this->rediriger($requete, '/admin/maintenance#sauvegardes', 'core.entretien.sauvegardes.supprimee', 'succes');
    }

    /**
     * Une carte par tâche : icône, libellé, dernier résultat rédigé, moment et déclencheur.
     *
     * @return list<array{icone: string, libelle: string, resultat: ?string, rapport: ?string, passage: ?string}>
     */
    private function cartesTaches(\DateTimeImmutable $maintenant): array
    {
        $cartes = [];
        foreach ($this->planificateur->etatDesTaches() as $etat) {
            $e = $etat['execution'];
            $passage = null;
            if (null !== $e) {
                [$cle, $params] = Ecoule::depuis(new \DateTimeImmutable($e['debut_le'], new \DateTimeZone('UTC')), $maintenant);
                $passage = $this->traducteur->t('core.taches.passage', ['quand' => $this->traducteur->t($cle, $params), 'declencheur' => $this->traducteur->t('core.taches.declencheurs.'.$e['declencheur'])]);
            }
            $cartes[] = ['icone' => $etat['tache']->icone(), 'libelle' => $etat['tache']->libelle(), 'resultat' => $e['resultat'] ?? null, 'rapport' => $e['rapport'] ?? null, 'passage' => $passage];
        }

        return $cartes;
    }

    /** Lance toutes les tâches maintenant (bouton « Lancer toutes les tâches maintenant »). */
    public function lancerTaches(Request $requete): Response
    {
        $resultats = $this->planificateur->executer('admin', true);
        if (null === $resultats) {
            return $this->rediriger($requete, '/admin/maintenance#taches', 'core.taches.deja_en_cours', 'info');
        }
        $erreurs = \count(array_filter($resultats, static fn (array $r): bool => 'erreur' === $r['statut']));

        return 0 === $erreurs
            ? $this->rediriger($requete, '/admin/maintenance#taches', 'core.taches.executees', 'succes', ['nombre' => \count($resultats)])
            : $this->rediriger($requete, '/admin/maintenance#taches', 'core.taches.erreurs', 'erreur', ['nombre' => $erreurs]);
    }

    /**
     * Nouveau jeton pour /cron/{jeton} : affiché une seule fois, seule son
     * empreinte est enregistrée (ACCEPTANCE_TESTS 4.11). L'ancien est invalidé.
     */
    public function genererJetonCron(Request $requete): Response
    {
        $jeton = bin2hex(random_bytes(32));
        $this->parametres->ecrire('cron.jeton_hash', hash('sha256', $jeton), $this->utilisateur($requete));

        return $this->afficher($requete, $jeton)->avecEntete('Cache-Control', 'no-store');
    }

    /** Abandonne les envois retenus hors production (environnements.md §6) : ils ne partiront jamais. */
    public function abandonnerRetenus(Request $requete): Response
    {
        $nombre = $this->environnement->abandonnerRetenus($this->utilisateur($requete));

        return $this->rediriger($requete, '/admin/maintenance#environnement', 'core.environnement.retenus.abandonnes', 'succes', ['nombre' => $nombre]);
    }

    /**
     * Versions installées retirées par le catalogue (catalogue-blobora.md §6.4).
     *
     * @return array<string, array{version: string, motif: string}>
     */
    private function versionsRetirees(): array
    {
        $installes = ['core' => Kernel::VERSION];
        foreach ($this->modules->disponibles() as $id => $module) {
            $installes[$id] = $module->version();
        }

        return VerificationVersions::retirees($this->catalogue->versions(), $installes);
    }

    /**
     * Section « Environnement » (environnements.md §8) : politique effet par effet, surcharges,
     * envois retenus, avertissements.
     *
     * @return array<string, mixed>
     */
    private function environnementAffiche(): array
    {
        $garde = $this->garde;

        return [
            'environnement' => $garde->environnement(),
            'declare' => $garde->declare(),
            'effets' => array_map(static fn (Effet $e): array => ['effet' => $e, 'mode' => $garde->mode($e)], Effet::cases()),
            'surcharges' => $garde->surcharges(),
            'controle' => $garde->courrielControle(),
            'traces_en_production' => $garde->tracesEnProduction(),
            'modifiable' => $this->environnement->modifiable(),
            'exemple' => FichierConfiguration::ligne(EnvironnementPortail::Recette, null),
            'commande' => 'bin/console environnement:declarer '.EnvironnementPortail::Recette->value,
            'retenus' => $this->environnement->retenus(),
            // Modules demandés actifs mais non chargés : réservés à d'autres environnements (ADR 0045).
            'hors_environnement' => $this->modules->horsEnvironnement(),
        ];
    }

    public function reparer(Request $requete, string $code): Response
    {
        $controle = $this->maintenance->controle($code) ?? throw HttpException::introuvable();
        $nombre = $controle->reparer($this->utilisateur($requete));

        return $this->rediriger($requete, '/admin/maintenance#controles', 'core.entretien.repare', 'succes', ['nombre' => $nombre]);
    }

    public function rechercherOrphelins(Request $requete): Response
    {
        $nombre = $this->orphelins->detecter(self::maintenant());

        return $this->rediriger($requete, '/admin/maintenance#orphelins', 'core.entretien.orphelins.recherches', 'succes', ['nombre' => $nombre]);
    }

    public function purgerOrphelins(Request $requete): Response
    {
        if ('1' !== $requete->post('confirmer')) {
            return $this->rediriger($requete, '/admin/maintenance#orphelins', 'core.entretien.orphelins.confirmer', 'erreur');
        }
        $bilan = $this->orphelins->purger($this->utilisateur($requete), self::maintenant());

        return $this->rediriger($requete, '/admin/maintenance#orphelins', 'core.entretien.orphelins.purges', 'succes', ['nombre' => $bilan['nombre']]);
    }

    private static function maintenant(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
}
