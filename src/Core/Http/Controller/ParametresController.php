<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Controller;

use PortailAsso\Core\Domain\Fichier\FichierRefuse;
use PortailAsso\Core\Domain\Securite\DureeSession;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Domain\Tiers\ConservationTiers;
use PortailAsso\Core\Infrastructure\Export\Csv;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\ListeDepot;
use PortailAsso\Core\Infrastructure\Persistence\ParametreDepot;
use PortailAsso\Core\Kernel\Environnement;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Kernel;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\FichierService;
use PortailAsso\Core\Service\GestionCorbeille;
use PortailAsso\Core\Service\GestionModules;
use PortailAsso\Core\Service\GestionTiers;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Core\Taches\Planificateur;
use Psr\Log\LoggerInterface;

/**
 * Paramètres du portail (ACCEPTANCE_TESTS 4.9) : association (nom, logo),
 * durée des sessions, tâches automatiques (dernières exécutions, jeton de cron).
 * Toute écriture passe par ParametreDepot, qui la journalise.
 */
final class ParametresController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly ParametreDepot $parametres,
        private readonly FichierService $fichiers,
        private readonly Planificateur $planificateur,
        private readonly Connexion $connexion,
        private readonly Kernel $kernel,
        private readonly LoggerInterface $logger,
        private readonly GestionModules $gestionModules,
        private readonly ListeDepot $listes,
    ) {
    }

    /** @return array<string, string> code de qualité => années de conservation (texte) */
    private function conservationEnregistree(): array
    {
        $durees = ConservationTiers::depuisParametre($this->parametres->lire(ConservationTiers::PARAMETRE, []));
        $annees = [];
        foreach ($this->listes->valeursActives(GestionTiers::LISTE_QUALITES) as $q) {
            $annees[$q->code] = (string) intdiv($durees[$q->code] ?? ConservationTiers::jours(ConservationTiers::ANNEES_PAR_DEFAUT), 365);
        }

        return $annees;
    }

    /** Coche ou décoche les modules ; un module activé avec des migrations mène à la mise à jour. */
    public function enregistrerModules(Request $requete): Response
    {
        $saisie = $requete->post('modules');
        $ids = \is_array($saisie) ? array_values(array_filter($saisie, 'is_string')) : [];
        try {
            $nouveaux = $this->gestionModules->definirActifs($ids, $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/admin/parametres#modules', $e->cleMessage, 'erreur');
        }
        if ($this->gestionModules->ontDesMigrations($nouveaux)) {
            return $this->rediriger($requete, '/mise-a-jour', 'core.modules.messages.mise_a_jour');
        }

        return $this->rediriger($requete, '/admin/parametres#modules', 'core.modules.messages.enregistres');
    }

    public function formulaire(Request $requete): Response
    {
        return $this->afficher($requete, $this->valeursEnregistrees(), []);
    }

    /** @return array<string, string|array<string, string>> */
    private function valeursEnregistrees(): array
    {
        return [
            'association' => (string) $this->parametres->lire('association.nom', ''),
            'session_duree' => (string) $this->parametres->lire('session.duree', DureeSession::Illimitee->value),
            'separateur_csv' => (string) $this->parametres->lire(Csv::PARAMETRE, 'point_virgule'),
            'retention_corbeille' => (string) GestionCorbeille::retention($this->parametres),
            'conservation' => $this->conservationEnregistree(),
        ];
    }

    public function enregistrer(Request $requete): Response
    {
        $association = \is_string($requete->post('association')) ? trim($requete->post('association')) : '';
        $duree = DureeSession::tryFrom(\is_string($requete->post('session_duree')) ? $requete->post('session_duree') : '');
        $separateur = $requete->post('separateur_csv');
        $retention = \is_string($requete->post('retention_corbeille')) ? $requete->post('retention_corbeille') : (string) GestionCorbeille::retention($this->parametres);
        $valeurs = ['association' => $association, 'session_duree' => (string) $requete->post('session_duree'), 'separateur_csv' => \is_string($separateur) ? $separateur : (string) $this->parametres->lire(Csv::PARAMETRE, 'point_virgule'),
            'retention_corbeille' => $retention];
        $conservation = \is_array($requete->post('conservation')) ? $requete->post('conservation') : [];
        $valeurs['conservation'] = $this->conservationEnregistree();
        $durees = [];
        foreach (array_keys($valeurs['conservation']) as $code) {
            $annees = \is_string($conservation[$code] ?? null) ? $conservation[$code] : $valeurs['conservation'][$code];
            $valeurs['conservation'][$code] = $annees;
            $durees[$code] = ConservationTiers::jours((int) $annees);
        }
        $erreurs = [];
        foreach ($valeurs['conservation'] as $annees) {
            if (!ctype_digit($annees) || !\in_array((int) $annees, ConservationTiers::ANNEES, true)) {
                $erreurs['conservation'] = 'core.parametres.erreurs.conservation';
            }
        }
        if (!\in_array((int) $retention, GestionCorbeille::RETENTIONS, true) || !ctype_digit($retention)) {
            $erreurs['retention_corbeille'] = 'core.parametres.erreurs.retention';
        }
        if (null !== $separateur && !isset(Csv::REGLAGES[\is_string($separateur) ? $separateur : ''])) {
            $erreurs['separateur_csv'] = 'core.parametres.erreurs.separateur';
        }
        if ('' === $association || mb_strlen($association) > 150) {
            $erreurs['association'] = 'core.parametres.erreurs.association';
        }
        if (null === $duree) {
            $erreurs['session_duree'] = 'core.parametres.erreurs.duree';
        }
        if ([] !== $erreurs || null === $duree) {
            return $this->afficher($requete, $valeurs, $erreurs, 422);
        }

        $auteur = $this->utilisateur($requete);
        $televersement = $requete->fichiers()['logo'] ?? null;
        $nouveauLogo = null;
        if (\is_array($televersement) && UPLOAD_ERR_NO_FILE !== (int) ($televersement['error'] ?? UPLOAD_ERR_NO_FILE)) {
            try {
                /** @var array<string, mixed> $televersement */
                // Origine (is_uploaded_file) toujours vérifiée, sauf en environnement de test.
                $nouveauLogo = $this->fichiers->depuisTeleversement($televersement, $auteur, true, Environnement::Test !== $this->kernel->config()->environnement());
            } catch (FichierRefuse $e) {
                return $this->afficher($requete, $valeurs, ['logo' => $e->cleMessage], 422, $e->parametres);
            }
        }

        $this->parametres->ecrire('association.nom', $association, $auteur);
        $this->parametres->ecrire('session.duree', $duree->value, $auteur);
        $this->parametres->ecrire(GestionCorbeille::PARAMETRE, (int) $retention, $auteur);
        $this->parametres->ecrire(ConservationTiers::PARAMETRE, $durees, $auteur);
        if (\is_string($separateur)) {
            $this->parametres->ecrire(Csv::PARAMETRE, $separateur, $auteur);
        }
        if (null !== $nouveauLogo) {
            $this->remplacerLogo($nouveauLogo->uuid, $auteur);
        } elseif ('1' === $requete->post('supprimer_logo')) {
            $this->remplacerLogo(null, $auteur);
        }
        $this->logger->info('Paramètres modifiés par {auteur}.', ['auteur' => $auteur->identifiant]);

        return $this->rediriger($requete, '/admin/parametres', 'core.parametres.enregistres');
    }

    /** Lance toutes les tâches maintenant (bouton « Exécuter maintenant »). */
    public function lancerTaches(Request $requete): Response
    {
        $resultats = $this->planificateur->executer('admin', true);
        if (null === $resultats) {
            return $this->rediriger($requete, '/admin/parametres#taches', 'core.taches.deja_en_cours', 'info');
        }
        $erreurs = \count(array_filter($resultats, static fn (array $r): bool => 'erreur' === $r['statut']));

        return 0 === $erreurs
            ? $this->rediriger($requete, '/admin/parametres#taches', 'core.taches.executees', 'succes', ['nombre' => \count($resultats)])
            : $this->rediriger($requete, '/admin/parametres#taches', 'core.taches.erreurs', 'erreur', ['nombre' => $erreurs]);
    }

    /**
     * Nouveau jeton pour /cron/{jeton} : affiché une seule fois, seule son
     * empreinte est enregistrée (ACCEPTANCE_TESTS 4.11). L'ancien est invalidé.
     */
    public function genererJetonCron(Request $requete): Response
    {
        $jeton = bin2hex(random_bytes(32));
        $this->parametres->ecrire('cron.jeton_hash', hash('sha256', $jeton), $this->utilisateur($requete));

        return $this->afficher($requete, $this->valeursEnregistrees(), [], 200, [], $jeton)->avecEntete('Cache-Control', 'no-store');
    }

    private function remplacerLogo(?string $uuid, Utilisateur $auteur): void
    {
        $ancienUuid = $this->parametres->lire('association.logo');
        $ancien = \is_string($ancienUuid) ? $this->fichiers->parUuid($ancienUuid) : null;
        $nouveau = null === $uuid ? null : $this->fichiers->parUuid($uuid);
        $this->connexion->transaction(function () use ($nouveau, $ancien, $uuid, $auteur): void {
            $this->parametres->ecrire('association.logo', $uuid, $auteur);
            if (null !== $nouveau) {
                $this->fichiers->referencer($nouveau);
            }
            if (null !== $ancien) {
                $this->fichiers->dereferencer($ancien);
            }
        });
        if (null !== $ancien) {
            $relu = $this->fichiers->parUuid($ancien->uuid);
            if (null !== $relu && 0 === $relu->nbReferences) {
                $this->fichiers->supprimer($relu);
            }
        }
    }

    /**
     * @param array<string, string|array<string, string>> $valeurs
     * @param array<string, string> $erreurs
     * @param array<string, scalar> $parametresErreur
     */
    private function afficher(Request $requete, array $valeurs, array $erreurs, int $statut = 200, array $parametresErreur = [], ?string $jetonCron = null): Response
    {
        $logo = $this->parametres->lire('association.logo');
        $racine = $this->kernel->racine();

        return $this->vues->reponse('admin/parametres.html.twig', [
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
            'parametres_erreur' => $parametresErreur + ['maximum' => $this->fichiers->tailleMaximumMo()],
            'durees' => DureeSession::cases(),
            'qualites' => $this->listes->valeursActives(GestionTiers::LISTE_QUALITES),
            'annees_conservation' => ConservationTiers::ANNEES,
            'logo' => \is_string($logo) ? $logo : null,
            'taille_max_mo' => $this->fichiers->tailleMaximumMo(),
            'taches' => $this->planificateur->taches(),
            'executions' => $this->planificateur->dernieresExecutions(10),
            'ligne_crontab' => sprintf('7 * * * * php %s/bin/console taches >/dev/null 2>&1', $racine),
            'jeton_cron' => $jetonCron,
            'jeton_cron_existe' => \is_string($this->parametres->lire('cron.jeton_hash')),
            'url_cron' => null === $jetonCron ? null : rtrim($requete->origine(), '/').'/cron/'.$jetonCron,
            // Réglages propres à un module actif : route « <module>.reglages » s'il en déclare une.
            'modules' => array_map(fn ($m): array => ['id' => $m->id(), 'libelle' => $m->libelle(), 'version' => $m->version(), 'actif' => $this->kernel->modules()->estActif($m->id()),
                'reglages' => $this->kernel->modules()->estActif($m->id()) && $this->kernel->routes()->aNom($m->id().'.reglages') ? $this->kernel->routes()->url($m->id().'.reglages') : null], array_values($this->kernel->modules()->disponibles())),
            'commande_cron' => null === $jetonCron ? null : '0 * * * * curl -fsS '.rtrim($requete->origine(), '/').'/cron/'.$jetonCron.' >/dev/null',
        ], $requete, $statut);
    }
}
