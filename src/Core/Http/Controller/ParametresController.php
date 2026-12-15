<?php

declare(strict_types=1);

namespace Blobora\Core\Http\Controller;

use Blobora\Core\Domain\Courriel\Courriel;
use Blobora\Core\Domain\Fichier\FichierRefuse;
use Blobora\Core\Domain\Securite\DureeSession;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Domain\Temps\Ecoule;
use Blobora\Core\Domain\Tiers\ConservationTiers;
use Blobora\Core\Infrastructure\Export\Csv;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\ListeDepot;
use Blobora\Core\Infrastructure\Persistence\ParametreDepot;
use Blobora\Core\Kernel\Environnement;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Core\Kernel\Vocabulaire;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\Courriels;
use Blobora\Core\Service\FichierService;
use Blobora\Core\Service\GestionCorbeille;
use Blobora\Core\Service\GestionModules;
use Blobora\Core\Service\GestionTiers;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Core\Service\ReglagesCourriels;
use Blobora\Core\Taches\Planificateur;
use Psr\Log\LoggerInterface;

/**
 * Paramètres généraux (ACCEPTANCE_TESTS 4.9, docs/specifications/parametres-generaux.md) :
 * un sommaire en tuiles, puis une sous-page par sujet, chacune avec son propre bouton
 * Enregistrer et qui n'écrit que ses propres réglages. Toute écriture passe par
 * ParametreDepot, qui la journalise. Les tâches automatiques sont dans Maintenance.
 */
final class ParametresController extends ControleurAbstrait
{
    public const PAGES = ['portail', 'donnees', 'connexion', 'vocabulaire', 'courriels', 'exports', 'modules'];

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
        private readonly ReglagesCourriels $reglagesCourriels,
        private readonly Courriels $courriels,
    ) {
    }

    public function sommaire(Request $requete): Response
    {
        $nom = (string) $this->parametres->lire('portail.nom', '');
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
                'portail' => $this->traducteur->t(\is_string($this->parametres->lire('portail.logo')) ? 'core.parametres.valeurs.logo_defini' : 'core.parametres.valeurs.sans_logo', ['nom' => $nom]),
                'donnees' => $this->traducteur->t('core.parametres.valeurs.donnees', [
                    'corbeille' => $this->traducteur->t('core.parametres.retentions.'.GestionCorbeille::retention($this->parametres)),
                    'conservation' => 1 === \count($conservation) ? $this->traducteur->t('core.parametres.annees_court', ['nombre' => (string) reset($conservation)]) : $this->traducteur->t('core.parametres.valeurs.conservation_variable'),
                ]),
                'connexion' => $this->traducteur->t('core.parametres.durees.'.$this->parametres->lire('session.duree', DureeSession::Illimitee->value)),
                'vocabulaire' => $this->traducteur->t('core.parametres.valeurs.vocabulaire', [
                    'contributeur' => $this->kernel->vocabulaire()->forme('contributeur'),
                    'personne' => $this->kernel->vocabulaire()->forme('personne'),
                ]),
                'courriels' => $this->resumeCourriels(),
                'exports' => $this->traducteur->t('core.parametres.separateurs.'.$this->parametres->lire(Csv::PARAMETRE, 'point_virgule')),
                'modules' => $this->traducteur->t('core.parametres.valeurs.modules', ['actifs' => \count(array_filter($modules, static fn (array $m): bool => $m['actif'])), 'total' => \count($modules)]),
            ],
            'taches' => ['resultat' => $resume['resultat'], 'quand' => $quand],
        ], $requete);
    }

    public function portail(Request $requete): Response
    {
        return $this->afficher($requete, 'portail', ['nom' => (string) $this->parametres->lire('portail.nom', '')]);
    }

    public function donnees(Request $requete): Response
    {
        return $this->afficher($requete, 'donnees', ['retention_corbeille' => (string) GestionCorbeille::retention($this->parametres), 'conservation' => $this->conservationEnregistree()]);
    }

    public function connexion(Request $requete): Response
    {
        return $this->afficher($requete, 'connexion', ['session_duree' => (string) $this->parametres->lire('session.duree', DureeSession::Illimitee->value)]);
    }

    /** Vocabulaire du portail (SPECIFICATION.md §17 bis) : termes en vigueur, leur origine, et le choix de l'administrateur. */
    public function vocabulaire(Request $requete): Response
    {
        $saisie = [];
        foreach (array_keys(Vocabulaire::TERMES) as $terme) {
            [$formes, $erreurs] = Vocabulaire::validerFormes($this->parametres->lire(Vocabulaire::PARAMETRE_PREFIXE.$terme));
            $saisie[$terme] = [] === $erreurs ? ['mode' => 'perso'] + $formes : ['mode' => 'auto'] + $this->kernel->vocabulaire()->formes($terme);
        }

        return $this->afficher($requete, 'vocabulaire', $saisie, contexte: ['termes' => $this->termesVocabulaire()]);
    }

    public function enregistrerVocabulaire(Request $requete): Response
    {
        $envoi = $requete->post('vocabulaire');
        $envoi = \is_array($envoi) ? $envoi : [];
        $saisie = [];
        $choix = [];
        $erreurs = [];
        foreach (array_keys(Vocabulaire::TERMES) as $terme) {
            $ligne = \is_array($envoi[$terme] ?? null) ? $envoi[$terme] : [];
            $mode = 'perso' === ($ligne['mode'] ?? null) ? 'perso' : 'auto';
            [$formes, $fautes] = Vocabulaire::validerFormes(array_intersect_key($ligne, array_flip(Vocabulaire::FORMES)));
            $saisie[$terme] = ['mode' => $mode] + $formes;
            if ('auto' === $mode) {
                $choix[$terme] = null;
                continue;
            }
            foreach ($fautes as $forme => $cle) {
                $erreurs[$terme.'.'.$forme] = $cle;
            }
            $choix[$terme] = $formes;
        }
        if ([] !== $erreurs) {
            return $this->afficher($requete, 'vocabulaire', $saisie, $erreurs, 422, contexte: ['termes' => $this->termesVocabulaire()]);
        }
        $auteur = $this->utilisateur($requete);
        foreach ($choix as $terme => $formes) {
            $this->parametres->ecrire(Vocabulaire::PARAMETRE_PREFIXE.$terme, $formes, $auteur);
        }

        return $this->enregistre($requete, $auteur, 'vocabulaire');
    }

    /**
     * Pour chaque terme : forme neutre du noyau, proposition des modules actifs et origine du mot en vigueur.
     *
     * @return list<array{terme: string, defaut: array{singulier: string, pluriel: string, un: string}, automatique: array{singulier: string, pluriel: string, un: string}, en_vigueur: array{singulier: string, pluriel: string, un: string}, source: string, modules: list<string>}>
     */
    private function termesVocabulaire(): array
    {
        $vocabulaire = $this->kernel->vocabulaire();
        $registre = $this->kernel->modules();
        $termes = [];
        foreach (Vocabulaire::TERMES as $terme => $defaut) {
            $propositions = $vocabulaire->propositions($terme);
            $source = $vocabulaire->source($terme);
            $termes[] = [
                'terme' => $terme,
                'defaut' => $defaut,
                'automatique' => [] === $propositions ? $defaut : $propositions[(string) array_key_first($propositions)],
                'en_vigueur' => $vocabulaire->formes($terme),
                'source' => str_starts_with($source, 'module:') ? 'module' : $source,
                'modules' => array_values(array_map(fn (string $id): string => $this->traducteur->t($registre->disponibles()[$id]->libelle()), array_filter(array_keys($propositions), static fn (string $id): bool => isset($registre->disponibles()[$id])))),
            ];
        }

        return $termes;
    }

    public function exports(Request $requete): Response
    {
        return $this->afficher($requete, 'exports', ['separateur_csv' => (string) $this->parametres->lire(Csv::PARAMETRE, 'point_virgule')]);
    }

    public function enregistrerPortail(Request $requete): Response
    {
        $nom = \is_string($requete->post('nom')) ? trim($requete->post('nom')) : '';
        $valeurs = ['nom' => $nom];
        if ('' === $nom || mb_strlen($nom) > 150) {
            return $this->afficher($requete, 'portail', $valeurs, ['nom' => 'core.parametres.erreurs.nom'], 422);
        }
        $auteur = $this->utilisateur($requete);
        $televersement = $requete->fichiers()['logo'] ?? null;
        $nouveauLogo = null;
        if (\is_array($televersement) && UPLOAD_ERR_NO_FILE !== (int) ($televersement['error'] ?? UPLOAD_ERR_NO_FILE)) {
            try {
                /** @var array<string, mixed> $televersement */
                // Origine (is_uploaded_file) toujours vérifiée, sauf en environnement de test.
                $nouveauLogo = $this->fichiers->depuisTeleversement($televersement, $auteur, 'core', true, Environnement::Test !== $this->kernel->config()->environnement());
            } catch (FichierRefuse $e) {
                return $this->afficher($requete, 'portail', $valeurs, ['logo' => $e->cleMessage], 422, $e->parametres);
            }
        }
        $this->parametres->ecrire('portail.nom', $nom, $auteur);
        if (null !== $nouveauLogo) {
            $this->remplacerLogo($nouveauLogo->uuid, $auteur);
        } elseif ('1' === $requete->post('supprimer_logo')) {
            $this->remplacerLogo(null, $auteur);
        }

        return $this->enregistre($requete, $auteur, 'portail');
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

    /** Envoi des courriels (ADR 0042) : serveur SMTP ou fonction mail() de l'hébergement, test, derniers envois. */
    public function courriels(Request $requete): Response
    {
        return $this->afficherCourriels($requete, $this->reglagesCourriels->reglages()->enTableau(), []);
    }

    public function enregistrerCourriels(Request $requete): Response
    {
        $auteur = $this->utilisateur($requete);
        $erreurs = $this->reglagesCourriels->enregistrer($requete->toutPost(), $auteur);
        if ([] !== $erreurs) {
            $saisie = $requete->toutPost();
            unset($saisie['mot_de_passe']);

            return $this->afficherCourriels($requete, $saisie, $erreurs, 422);
        }
        $this->logger->info('Paramètres ({page}) modifiés par {auteur}.', ['page' => 'courriels', 'auteur' => $auteur->identifiant]);

        // On reste sur la page : l'étape suivante est souvent le courriel de test.
        return $this->rediriger($requete, '/admin/parametres/courriels', 'core.parametres.enregistres');
    }

    /** Longueur maximale du message libre d'un courriel de test. */
    private const MESSAGE_TEST_MAX = 2000;

    /** Envoie tout de suite un courriel de test au destinataire et avec le message saisis. */
    public function testerCourriels(Request $requete): Response
    {
        $auteur = $this->utilisateur($requete);
        $adresse = \is_string($requete->post('destinataire')) ? trim($requete->post('destinataire')) : '';
        $message = \is_string($requete->post('message')) ? trim(str_replace("\r\n", "\n", $requete->post('message'))) : '';
        $erreurs = [];
        if (!Courriel::adresseValide($adresse)) {
            $erreurs['destinataire'] = 'core.courriels.test.erreurs.destinataire';
        }
        if ('' === $message || mb_strlen($message) > self::MESSAGE_TEST_MAX) {
            $erreurs['message'] = 'core.courriels.test.erreurs.message';
        }
        $saisieTest = ['destinataire' => $adresse, 'message' => $message];
        if ([] !== $erreurs) {
            return $this->afficherCourriels($requete, $this->reglagesCourriels->reglages()->enTableau(), [], 422, ['erreurs' => $erreurs] + $saisieTest);
        }
        $erreur = $this->courriels->envoyerTest(new Courriel($adresse, $this->traducteur->t('core.courriels.test.sujet', ['portail' => $this->nomPortail()]), $message));
        $this->logger->info('Courriel de test demandé par {auteur} vers {destinataire} : {resultat}.',
            ['auteur' => $auteur->identifiant, 'destinataire' => Courriels::masquer($adresse), 'resultat' => null === $erreur ? 'envoyé' : 'échec']);
        if (null !== $erreur) {
            return $this->afficherCourriels($requete, $this->reglagesCourriels->reglages()->enTableau(), [], 200, ['echec' => $erreur, 'conseil' => self::conseilEchec($erreur)] + $saisieTest);
        }

        return $this->rediriger($requete, '/admin/parametres/courriels', 'core.courriels.messages.test_envoye');
    }

    public function renvoyerCourriel(Request $requete, string $id): Response
    {
        $remis = $this->courriels->renvoyer((int) $id);

        return $this->rediriger($requete, '/admin/parametres/courriels', $remis ? 'core.courriels.messages.renvoye' : 'core.courriels.messages.deja_envoye', $remis ? 'succes' : 'erreur');
    }

    /**
     * Piste de correction pour une erreur fréquente : le certificat du serveur SMTP
     * est au nom d'une autre machine (« Peer certificate CN=`a' did not match expected CN=`b' »).
     */
    private function conseilEchec(string $erreur): string
    {
        if (1 === preg_match("/certificate CN=`([A-Za-z0-9.*-]{1,253})' did not match expected CN=`([A-Za-z0-9.-]{1,253})'/", $erreur, $m)) {
            return $this->traducteur->t('core.courriels.test.conseils.certificat', ['certificat' => $m[1], 'hote' => $m[2]]);
        }

        return '';
    }

    private function nomPortail(): string
    {
        $nom = $this->parametres->lire('portail.nom', 'Blobora');

        return \is_string($nom) && '' !== $nom ? $nom : 'Blobora';
    }

    private function resumeCourriels(): string
    {
        $reglages = $this->reglagesCourriels->reglages();
        if (!$reglages->actif) {
            return $this->traducteur->t('core.courriels.valeurs.inactif');
        }

        return $this->traducteur->t('smtp' === $reglages->mode ? 'core.courriels.valeurs.smtp' : 'core.courriels.valeurs.php', ['hote' => $reglages->hote, 'expediteur' => $reglages->expediteur]);
    }

    /**
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     * @param array<string, string|array<string, string>> $test destinataire, message, erreurs du test, echec
     */
    private function afficherCourriels(Request $requete, array $valeurs, array $erreurs, int $statut = 200, array $test = []): Response
    {
        $valeurs = array_map(static fn (mixed $v): string => \is_bool($v) ? ($v ? '1' : '') : (\is_scalar($v) ? (string) $v : ''), $valeurs);
        // Expéditeur proposé tant qu'aucun n'est enregistré : noreply@ le domaine du portail.
        $domaine = preg_replace('/^www\./', '', (string) parse_url($requete->origine(), PHP_URL_HOST));
        if ('' === ($valeurs['expediteur'] ?? '') && \is_string($domaine) && '' !== $domaine && Courriel::adresseValide('noreply@'.$domaine)) {
            $valeurs['expediteur'] = 'noreply@'.$domaine;
        }
        $test += [
            'destinataire' => $this->utilisateur($requete)->email ?? '',
            'message' => $this->traducteur->t('core.courriels.test.texte', ['portail' => $this->nomPortail()]),
            'erreurs' => [],
        ];

        return $this->afficher($requete, 'courriels', $valeurs, $erreurs, $statut, [], [
            'par_configuration' => $this->reglagesCourriels->parLaConfiguration(),
            'mot_de_passe_defini' => $this->reglagesCourriels->motDePasseDefini(),
            'actif' => $this->reglagesCourriels->reglages()->actif,
            'recents' => $this->courriels->recents(),
            'test' => $test,
        ]);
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
        $ancienUuid = $this->parametres->lire('portail.logo');
        $ancien = \is_string($ancienUuid) ? $this->fichiers->parUuid($ancienUuid) : null;
        $nouveau = null === $uuid ? null : $this->fichiers->parUuid($uuid);
        $this->connexion->transaction(function () use ($nouveau, $ancien, $uuid, $auteur): void {
            $this->parametres->ecrire('portail.logo', $uuid, $auteur);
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
     * @param array<string, mixed> $contexte variables propres à la page
     */
    private function afficher(Request $requete, string $page, array $valeurs, array $erreurs = [], int $statut = 200, array $parametresErreur = [], array $contexte = []): Response
    {
        $logo = $this->parametres->lire('portail.logo');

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
        ] + $contexte, $requete, $statut);
    }
}
