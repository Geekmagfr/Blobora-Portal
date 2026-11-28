<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Controller;

use PortailAsso\Core\Domain\Fichier\FichierRefuse;
use PortailAsso\Core\Domain\Securite\DureeSession;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Domain\Temps\Ecoule;
use PortailAsso\Core\Domain\Tiers\ConservationTiers;
use PortailAsso\Core\Infrastructure\Export\Csv;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\ListeDepot;
use PortailAsso\Core\Infrastructure\Persistence\ParametreDepot;
use PortailAsso\Core\Kernel\Environnement;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Kernel;
use PortailAsso\Core\Kernel\Traducteur;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\FichierService;
use PortailAsso\Core\Service\GestionCorbeille;
use PortailAsso\Core\Service\GestionModules;
use PortailAsso\Core\Service\GestionTiers;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Core\Taches\Planificateur;
use Psr\Log\LoggerInterface;

/**
 * Paramètres généraux (ACCEPTANCE_TESTS 4.9, docs/specifications/parametres-generaux.md) :
 * un sommaire en tuiles, puis une sous-page par sujet, chacune avec son propre bouton
 * Enregistrer et qui n'écrit que ses propres réglages. Toute écriture passe par
 * ParametreDepot, qui la journalise. Les tâches automatiques sont dans Maintenance.
 */
final class ParametresController extends ControleurAbstrait
{
    public const PAGES = ['association', 'donnees', 'connexion', 'exports', 'modules'];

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
        private readonly Traducteur $traducteur,
    ) {
    }

    public function sommaire(Request $requete): Response
    {
        $nom = (string) $this->parametres->lire('association.nom', '');
        $conservation = array_unique(array_values($this->conservationEnregistree()));
        $modules = $this->listeModules();
        $resume = $this->planificateur->resume();
        $quand = null;
        if (null !== $resume['dernier']) {
            [$cle, $params] = Ecoule::depuis(new \DateTimeImmutable($resume['dernier'], new \DateTimeZone('UTC')), new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
            $quand = $this->traducteur->t($cle, $params);
        }

        return $this->vues->reponse('admin/parametres/sommaire.html.twig', [
            'pages' => self::PAGES,
            'valeurs' => [
                'association' => $this->traducteur->t(\is_string($this->parametres->lire('association.logo')) ? 'core.parametres.valeurs.logo_defini' : 'core.parametres.valeurs.sans_logo', ['nom' => $nom]),
                'donnees' => $this->traducteur->t('core.parametres.valeurs.donnees', [
                    'corbeille' => $this->traducteur->t('core.parametres.retentions.'.GestionCorbeille::retention($this->parametres)),
                    'conservation' => 1 === \count($conservation) ? $this->traducteur->t('core.parametres.annees_court', ['nombre' => (string) reset($conservation)]) : $this->traducteur->t('core.parametres.valeurs.conservation_variable'),
                ]),
                'connexion' => $this->traducteur->t('core.parametres.durees.'.$this->parametres->lire('session.duree', DureeSession::Illimitee->value)),
                'exports' => $this->traducteur->t('core.parametres.separateurs.'.$this->parametres->lire(Csv::PARAMETRE, 'point_virgule')),
                'modules' => $this->traducteur->t('core.parametres.valeurs.modules', ['actifs' => \count(array_filter($modules, static fn (array $m): bool => $m['actif'])), 'total' => \count($modules)]),
            ],
            'taches' => ['resultat' => $resume['resultat'], 'quand' => $quand],
        ], $requete);
    }

    public function association(Request $requete): Response
    {
        return $this->afficher($requete, 'association', ['association' => (string) $this->parametres->lire('association.nom', '')]);
    }

    public function donnees(Request $requete): Response
    {
        return $this->afficher($requete, 'donnees', ['retention_corbeille' => (string) GestionCorbeille::retention($this->parametres), 'conservation' => $this->conservationEnregistree()]);
    }

    public function connexion(Request $requete): Response
    {
        return $this->afficher($requete, 'connexion', ['session_duree' => (string) $this->parametres->lire('session.duree', DureeSession::Illimitee->value)]);
    }

    public function exports(Request $requete): Response
    {
        return $this->afficher($requete, 'exports', ['separateur_csv' => (string) $this->parametres->lire(Csv::PARAMETRE, 'point_virgule')]);
    }

    public function modules(Request $requete): Response
    {
        return $this->afficher($requete, 'modules', []);
    }

    public function enregistrerAssociation(Request $requete): Response
    {
        $association = \is_string($requete->post('association')) ? trim($requete->post('association')) : '';
        $valeurs = ['association' => $association];
        if ('' === $association || mb_strlen($association) > 150) {
            return $this->afficher($requete, 'association', $valeurs, ['association' => 'core.parametres.erreurs.association'], 422);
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
                return $this->afficher($requete, 'association', $valeurs, ['logo' => $e->cleMessage], 422, $e->parametres);
            }
        }
        $this->parametres->ecrire('association.nom', $association, $auteur);
        if (null !== $nouveauLogo) {
            $this->remplacerLogo($nouveauLogo->uuid, $auteur);
        } elseif ('1' === $requete->post('supprimer_logo')) {
            $this->remplacerLogo(null, $auteur);
        }

        return $this->enregistre($requete, $auteur, 'association');
    }

    public function enregistrerDonnees(Request $requete): Response
    {
        $retention = \is_string($requete->post('retention_corbeille')) ? $requete->post('retention_corbeille') : '';
        $saisie = \is_array($requete->post('conservation')) ? $requete->post('conservation') : [];
        $conservation = $this->conservationEnregistree();
        $durees = [];
        $erreurs = [];
        foreach (array_keys($conservation) as $code) {
            $annees = \is_string($saisie[$code] ?? null) ? $saisie[$code] : $conservation[$code];
            $conservation[$code] = $annees;
            if (!ctype_digit($annees) || !\in_array((int) $annees, ConservationTiers::ANNEES, true)) {
                $erreurs['conservation'] = 'core.parametres.erreurs.conservation';
            }
            $durees[$code] = ConservationTiers::jours((int) $annees);
        }
        if (!ctype_digit($retention) || !\in_array((int) $retention, GestionCorbeille::RETENTIONS, true)) {
            $erreurs['retention_corbeille'] = 'core.parametres.erreurs.retention';
        }
        if ([] !== $erreurs) {
            return $this->afficher($requete, 'donnees', ['retention_corbeille' => $retention, 'conservation' => $conservation], $erreurs, 422);
        }
        $auteur = $this->utilisateur($requete);
        $this->parametres->ecrire(GestionCorbeille::PARAMETRE, (int) $retention, $auteur);
        $this->parametres->ecrire(ConservationTiers::PARAMETRE, $durees, $auteur);

        return $this->enregistre($requete, $auteur, 'donnees');
    }

    public function enregistrerConnexion(Request $requete): Response
    {
        $saisie = \is_string($requete->post('session_duree')) ? $requete->post('session_duree') : '';
        $duree = DureeSession::tryFrom($saisie);
        if (null === $duree) {
            return $this->afficher($requete, 'connexion', ['session_duree' => $saisie], ['session_duree' => 'core.parametres.erreurs.duree'], 422);
        }
        $auteur = $this->utilisateur($requete);
        $this->parametres->ecrire('session.duree', $duree->value, $auteur);

        return $this->enregistre($requete, $auteur, 'connexion');
    }

    public function enregistrerExports(Request $requete): Response
    {
        $separateur = \is_string($requete->post('separateur_csv')) ? $requete->post('separateur_csv') : '';
        if (!isset(Csv::REGLAGES[$separateur])) {
            return $this->afficher($requete, 'exports', ['separateur_csv' => $separateur], ['separateur_csv' => 'core.parametres.erreurs.separateur'], 422);
        }
        $auteur = $this->utilisateur($requete);
        $this->parametres->ecrire(Csv::PARAMETRE, $separateur, $auteur);

        return $this->enregistre($requete, $auteur, 'exports');
    }

    /** Coche ou décoche les modules ; un module activé avec des migrations mène à la mise à jour. */
    public function enregistrerModules(Request $requete): Response
    {
        $saisie = $requete->post('modules');
        $ids = \is_array($saisie) ? array_values(array_filter($saisie, 'is_string')) : [];
        try {
            $nouveaux = $this->gestionModules->definirActifs($ids, $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/admin/parametres/modules', $e->cleMessage, 'erreur');
        }
        if ($this->gestionModules->ontDesMigrations($nouveaux)) {
            return $this->rediriger($requete, '/mise-a-jour', 'core.modules.messages.mise_a_jour');
        }

        return $this->rediriger($requete, '/admin/parametres/modules', 'core.modules.messages.enregistres');
    }

    private function enregistre(Request $requete, Utilisateur $auteur, string $page): Response
    {
        $this->logger->info('Paramètres ({page}) modifiés par {auteur}.', ['page' => $page, 'auteur' => $auteur->identifiant]);

        return $this->rediriger($requete, '/admin/parametres', 'core.parametres.enregistres');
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

    /** @return list<array{id: string, libelle: string, version: string, actif: bool, reglages: ?string}> */
    private function listeModules(): array
    {
        $registre = $this->kernel->modules();

        // Réglages propres à un module actif : route « <module>.reglages » s'il en déclare une.
        return array_map(fn ($m): array => ['id' => $m->id(), 'libelle' => $m->libelle(), 'version' => $m->version(), 'actif' => $registre->estActif($m->id()),
            'reglages' => $registre->estActif($m->id()) && $this->kernel->routes()->aNom($m->id().'.reglages') ? $this->kernel->routes()->url($m->id().'.reglages') : null], array_values($registre->disponibles()));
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
    private function afficher(Request $requete, string $page, array $valeurs, array $erreurs = [], int $statut = 200, array $parametresErreur = []): Response
    {
        $logo = $this->parametres->lire('association.logo');

        return $this->vues->reponse('admin/parametres/'.$page.'.html.twig', [
            'page' => $page,
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
            'parametres_erreur' => $parametresErreur + ['maximum' => $this->fichiers->tailleMaximumMo()],
            'durees' => DureeSession::cases(),
            'qualites' => $this->listes->valeursActives(GestionTiers::LISTE_QUALITES),
            'annees_conservation' => ConservationTiers::ANNEES,
            'logo' => \is_string($logo) ? $logo : null,
            'taille_max_mo' => $this->fichiers->tailleMaximumMo(),
            'modules' => 'modules' === $page ? $this->listeModules() : [],
        ], $requete, $statut);
    }
}
