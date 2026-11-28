<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Controller;

use PortailAsso\Core\Domain\Temps\Ecoule;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\ParametreDepot;
use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Kernel;
use PortailAsso\Core\Kernel\Module\ModuleRegistry;
use PortailAsso\Core\Kernel\Traducteur;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\Maintenance\GestionMaintenance;
use PortailAsso\Core\Service\Maintenance\GestionOrphelins;
use PortailAsso\Core\Taches\Planificateur;

/**
 * Écran Maintenance (/admin/maintenance, administrateur) : informations,
 * contrôles de cohérence et réparations, fichiers orphelins, tâches automatiques
 * (une carte par tâche, lancement à la main, adresse secrète de déclenchement).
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
    ) {
    }

    public function page(Request $requete): Response
    {
        return $this->afficher($requete);
    }

    private function afficher(Request $requete, ?string $jetonCron = null): Response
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
        ], $requete);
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
