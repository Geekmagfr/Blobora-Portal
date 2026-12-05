<?php

declare(strict_types=1);

namespace Blobora\Core\Service\MiseAJour;

use Blobora\Core\Domain\Catalogue\CatalogueVersions;
use Blobora\Core\Domain\MiseAJour\EchecMiseAJour;
use Blobora\Core\Domain\MiseAJour\PlanMiseAJour;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Archive\ArchiveRefusee;
use Blobora\Core\Infrastructure\Archive\ExtracteurArchive;
use Blobora\Core\Infrastructure\Catalogue\SignatureCatalogue;
use Blobora\Core\Infrastructure\Catalogue\SignatureModule;
use Blobora\Core\Infrastructure\Http\ClientHttpInterface;
use Blobora\Core\Infrastructure\MiseAJour\PreparationComposant;
use Blobora\Core\Infrastructure\MiseAJour\ReinsertionJournal;
use Blobora\Core\Infrastructure\MiseAJour\RemplacementNoyau;
use Blobora\Core\Infrastructure\MiseAJour\SauvegardeBase;
use Blobora\Core\Infrastructure\Persistence\AuteursConfianceDepot;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\EtatModulesDepot;
use Blobora\Core\Infrastructure\Persistence\Migrateur;
use Blobora\Core\Infrastructure\Persistence\MisesAJourDepot;
use Blobora\Core\Infrastructure\Persistence\ParametreDepot;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Module\Manifeste;
use Blobora\Core\Kernel\Module\ModuleAbstrait;
use Blobora\Core\Kernel\Module\ModuleRegistry;
use Blobora\Core\MiseAJour\Secours;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Core\Service\RevueBlobora;
use Psr\Log\LoggerInterface;

/**
 * Mise à jour du portail et des modules officiels depuis l'interface (docs/specifications/mises-a-jour.md
 * §6 à §11, ADR 0040, 0041) : un plan de composants (portail, modules à mettre à jour ou à installer).
 *
 * Une opération avance par étapes courtes, une par requête : préparer (télécharger, contrôler
 * l'empreinte, extraire, vérifier signature.json), mettre en maintenance, sauvegarder la base
 * (par tranches), remplacer le code, migrer (nouvelle requête, donc nouveau code), vérifier,
 * terminer. L'état vit dans var/mises-a-jour/<uuid>/etat.json (format stable, voir Secours).
 *
 * En cas d'échec avant le remplacement du code, rien n'a changé : on nettoie. Pendant le
 * remplacement, le code d'avant est remis aussitôt. Après (migrations, vérification), la base a pu
 * changer : l'opération passe en « retour » et la page de secours remet base puis code.
 *
 * Revenir à la version précédente (§9.2, phase 52) est une opération du même moteur, de type
 * « retour », dont les étapes sont dans un autre ordre : tout ce qui touche à la base (sauvegarde de
 * l'état actuel, restauration de la base d'avant, réinsertion du journal) se fait AVANT de remettre
 * l'ancien code, et la remise du code termine l'opération dans la même requête. Après elle, plus
 * aucune requête ne passe par ce code : l'ancienne version ne connaît pas le retour.
 */
final class MisesAJour
{
    public const ETAPES = ['preparer', 'maintenance', 'sauvegarder', 'remplacer', 'migrer', 'verifier', 'terminer'];
    public const ETAPES_RETOUR = ['preparer', 'maintenance', 'sauvegarder', 'restaurer', 'reinserer', 'remplacer', 'terminer'];
    /** Les lignes de l'historique écrites par les opérations elles-mêmes (exclues du décompte de ce qui sera perdu). */
    public const TYPE_JOURNAL = MisesAJourDepot::TYPE_JOURNAL;
    public const JOURS_CONSERVATION = 7;
    public const SAUVEGARDES_MAX = 3;
    private const AVANT_CODE = ['preparer', 'maintenance', 'sauvegarder'];

    public function __construct(
        private readonly string $racine,
        private readonly bool $installer,
        private readonly ClientHttpInterface $client,
        private readonly Connexion $connexion,
        private readonly Migrateur $migrateur,
        private readonly EtatModulesDepot $etats,
        private readonly ModuleRegistry $modules,
        private readonly ParametreDepot $parametres,
        private readonly MisesAJourDepot $historique,
        private readonly UtilisateurDepot $utilisateurs,
        private readonly ?string $clePublique,
        private readonly LoggerInterface $logger,
        private readonly ?AuteursConfianceDepot $auteurs = null,
        private readonly bool $tiersAutorises = true,
        private readonly ?RevueBlobora $revue = null,
    ) {
    }

    /** Préparation des archives : clés attendues et environnement du portail (ADR 0045, 0046). */
    private function preparation(): PreparationComposant
    {
        return new PreparationComposant($this->client, $this->clePublique, $this->revue?->cle(), $this->modules->environnement());
    }

    /** @return list<string> étapes d'une opération, selon son type */
    public static function etapes(string $type): array
    {
        return 'retour' === $type ? self::ETAPES_RETOUR : self::ETAPES;
    }

    public function zone(): string
    {
        return $this->racine.'/var/mises-a-jour';
    }

    public function dossier(string $uuid): string
    {
        return $this->zone().'/'.$uuid;
    }

    /** @return array<string, mixed>|null état de l'opération en cours, s'il y en a une */
    public function enCours(): ?array
    {
        $uuid = Secours::lireJson($this->zone().'/en-cours.json')['uuid'] ?? null;

        return \is_string($uuid) && 1 === preg_match('/^[0-9a-f-]{36}$/', $uuid) ? Secours::lireJson($this->dossier($uuid).'/etat.json') : null;
    }

    /** Version du portail présent sur le disque (src/Core/noyau.json, qui suit Kernel::VERSION). */
    public function versionInstallee(): string
    {
        $version = Secours::lireJson($this->racine.'/src/Core/noyau.json')['version'] ?? null;

        return \is_string($version) ? $version : Kernel::VERSION;
    }

    /** Installation par Git : la mise à jour se fait avec git pull && ./deploy.sh. */
    public function installationGit(): bool
    {
        return is_dir($this->racine.'/.git');
    }

    /** Les boutons de mise à jour sont proposés (configuration, installation par Git). */
    public function possible(): bool
    {
        return $this->installer && !$this->installationGit();
    }

    /**
     * Ce qui est installé : le portail et chaque module officiel (les modules tiers suivent leur
     * propre catalogue, phase 53).
     *
     * @return array<string, array{version: string, actif: bool, noyau: ?string, dossier: ?string}>
     */
    public function installes(): array
    {
        $installes = ['core' => ['version' => $this->versionInstallee(), 'actif' => true, 'noyau' => null, 'dossier' => null]];
        foreach ($this->modules->disponibles() as $id => $module) {
            if ($this->modules->estTiers($id)) {
                continue;
            }
            $installes[$id] = [
                'version' => $module->version(),
                'actif' => $this->modules->estActif($id),
                'noyau' => $module->manifeste()?->noyau,
                'dossier' => basename(\dirname((string) (new \ReflectionClass($module))->getFileName())),
            ];
        }

        return $installes;
    }

    /**
     * Annonces du catalogue (relu à l'instant, ou mémorisé pour l'affichage), sous une forme commune.
     *
     * @param array<string, array<string, mixed>> $composants CatalogueVersions::$composants ou CatalogueDepot::versions()
     *
     * @return array<string, array{version: string, noyau: ?string, installable: bool, officiel: bool, dependances: array<string, string>,
     *     archive: ?string, sha256: ?string, taille: ?int, php: ?string, nom: ?string, nouveautes: string, tiers: bool}>
     */
    public static function annonces(array $composants): array
    {
        $annonces = [];
        foreach ($composants as $id => $c) {
            $archive = \is_string($c['archive'] ?? null) ? $c['archive'] : null;
            $sha256 = \is_string($c['sha256'] ?? null) ? $c['sha256'] : null;
            $taille = \is_int($c['taille'] ?? null) ? $c['taille'] : null;
            $version = (string) ($c['version'] ?? '0.0.0');
            // Une version retirée n'est jamais installée (catalogue-blobora.md §6.4).
            $retiree = \is_array($c['retirees'] ?? null) && null !== CatalogueVersions::motifRetrait($c['retirees'], $version);
            $annonces[(string) $id] = [
                'version' => $version,
                'noyau' => \is_string($c['noyau'] ?? null) ? $c['noyau'] : null,
                'installable' => null !== $archive && null !== $sha256 && null !== $taille && !$retiree,
                'officiel' => 'core' === $id || true === ($c['officiel'] ?? false),
                'dependances' => \is_array($c['dependances'] ?? null) ? array_map('strval', $c['dependances']) : [],
                'archive' => $archive,
                'sha256' => $sha256,
                'taille' => $taille,
                'php' => \is_string($c['php'] ?? null) ? $c['php'] : null,
                'nom' => \is_string($c['nom'] ?? null) ? $c['nom'] : null,
                'nouveautes' => (string) ($c['nouveautes'] ?? ''),
                'tiers' => true === ($c['tiers'] ?? false),
            ];
        }

        return $annonces;
    }

    /**
     * Plan d'une opération (§10).
     *
     * @param array<string, array{version: string, noyau: ?string, installable: bool, officiel: bool, dependances: array<string, string>}> $annonces
     * @param list<string> $demandes
     *
     * @return array{composants: array<string, array{avant: ?string, apres: string, raison: string}>, bloquants: list<array{cle: string, parametres: array<string, string>}>, incompatibles: list<string>}
     */
    public function plan(array $annonces, array $demandes): array
    {
        $installes = array_map(static fn (array $i): array => ['version' => $i['version'], 'actif' => $i['actif'], 'noyau' => $i['noyau']], $this->installes());

        return PlanMiseAJour::calculer($installes, $annonces, $demandes);
    }

    /**
     * Composants pour lesquels le catalogue annonce une version installable plus récente
     * (« Tout mettre à jour »).
     *
     * @param array<string, array{version: string, installable: bool}> $annonces
     *
     * @return list<string>
     */
    public function aMettreAJour(array $annonces): array
    {
        $ids = [];
        foreach ($this->installes() as $id => $installe) {
            $annonce = $annonces[$id] ?? null;
            if (null !== $annonce && $annonce['installable'] && version_compare($annonce['version'], $installe['version'], '>')) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * Contrôles avant toute écriture (§6), pour un plan donné.
     *
     * @param array<string, array{avant: ?string, apres: string, raison: string}> $plan
     * @param array<string, array{taille: ?int, php: ?string}> $annonces
     *
     * @return list<array{code: string, ok: bool, bloquant: bool, parametres: array<string, string>}>
     */
    public function controles(array $plan, array $annonces): array
    {
        $controles = [];
        $ajouter = static function (string $code, bool $ok, bool $bloquant = true, array $parametres = []) use (&$controles): void {
            $controles[] = ['code' => $code, 'ok' => $ok, 'bloquant' => $bloquant, 'parametres' => array_map('strval', $parametres)];
        };
        $ajouter('git', !$this->installationGit());
        // Disposition standard : le site est servi depuis public/ (pas la variante « contenu de public/ ailleurs »).
        $script = 'cli' === \PHP_SAPI ? false : realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
        $ajouter('disposition', false === $script || $script === realpath($this->racine.'/public/index.php'));
        $ajouter('desactivee', $this->installer);
        $enCours = $this->enCours();
        $ajouter('en_cours', null === $enCours, true, ['uuid' => (string) ($enCours['uuid'] ?? '')]);
        $ajouter('catalogue', [] !== $plan);
        $php = isset($plan['core']) ? ($annonces['core']['php'] ?? null) : null;
        $ajouter('php', null === $php || ModuleRegistry::satisfait(\PHP_VERSION, $php), true, ['exige' => $php ?? '—', 'actuelle' => \PHP_VERSION]);
        $ajouter('extensions', class_exists(\ZipArchive::class) && \function_exists('sodium_crypto_sign_verify_detached') && \function_exists('gzopen'));
        $remplacement = new RemplacementNoyau($this->racine);
        $entrees = isset($plan['core']) ? $remplacement->entrees($this->racine) : [];
        $installes = $this->installes();
        $parents = ['var', 'src/Modules'];
        foreach (array_keys($plan) as $id) {
            if ('core' === $id) {
                continue;
            }
            if (true === ($annonces[$id]['tiers'] ?? false)) {
                $entrees[] = 'extensions/'.$id;
                $parents[] = 'extensions';
            } else {
                $entrees[] = null !== ($installes[$id]['dossier'] ?? null) ? 'src/Modules/'.$installes[$id]['dossier'] : 'src/Modules';
            }
        }
        $problemes = $remplacement->nonModifiables(array_values(array_unique($entrees)));
        foreach (array_unique($parents) as $dossier) {
            if (is_dir($this->racine.'/'.$dossier) && !is_writable($this->racine.'/'.$dossier)) {
                $problemes[] = $dossier.'/';
            }
        }
        $ajouter('ecriture', [] === $problemes, true, ['chemins' => implode(', ', \array_slice(array_unique($problemes), 0, 8))]);
        try {
            $base = (new SauvegardeBase($this->connexion->pdo()))->tailleEstimee();
        } catch (\Throwable) {
            $base = 0;
        }
        $archives = 0;
        foreach (array_keys($plan) as $id) {
            $archives += (int) ($annonces[$id]['taille'] ?? 0);
        }
        $besoin = 3 * $archives + $base;
        $libre = @disk_free_space($this->racine.'/var');
        $ajouter('espace', false === $libre || $libre >= $besoin, true, ['besoin' => self::mo($besoin), 'libre' => false === $libre ? '?' : self::mo((int) $libre)]);
        $ajouter('migrations', [] === $this->migrateur->enAttente());
        $duree = (int) \ini_get('max_execution_time');
        $ajouter('duree', 0 === $duree || $duree >= 30, false, ['secondes' => (string) $duree]);

        return $controles;
    }

    /**
     * @param list<array{code: string, ok: bool, bloquant: bool, parametres: array<string, string>}> $controles
     */
    public static function bloque(array $controles): bool
    {
        foreach ($controles as $controle) {
            if ($controle['bloquant'] && !$controle['ok']) {
                return true;
            }
        }

        return false;
    }

    /**
     * Crée l'opération d'après le catalogue relu à l'instant (signature vérifiée) : le plan est
     * recalculé, jamais repris de l'écran de confirmation.
     *
     * @param list<string> $demandes composants à mettre à jour ou à installer
     *
     * @return array{uuid: string, jeton: string}
     *
     * @throws OperationRefusee
     */
    public function lancer(Utilisateur $administrateur, CatalogueVersions $catalogue, array $demandes = ['core']): array
    {
        $annonces = self::annonces($catalogue->composants);
        $plan = $this->plan($annonces, $demandes);
        if ([] !== $plan['bloquants'] || [] === $plan['composants']) {
            throw new OperationRefusee('core.mises_a_jour.erreurs.catalogue');
        }
        if (self::bloque($this->controles($plan['composants'], $annonces))) {
            throw new OperationRefusee('core.mises_a_jour.erreurs.controles');
        }
        $installes = $this->installes();
        $composants = [];
        foreach ($plan['composants'] as $id => $ligne) {
            $annonce = $annonces[$id];
            $composants[$id] = [
                'avant' => $ligne['avant'],
                'apres' => $ligne['apres'],
                'raison' => $ligne['raison'],
                'archive' => (string) $annonce['archive'],
                'sha256' => (string) $annonce['sha256'],
                'taille' => (int) $annonce['taille'],
                'nom' => $annonce['nom'],
                'dossier' => $installes[$id]['dossier'] ?? null,
                'tiers' => false,
            ];
        }
        $installation = [] === array_filter($composants, static fn (array $c): bool => null !== $c['avant']);

        return $this->creer($administrateur, $installation ? 'installation' : 'mise_a_jour', $composants);
    }

    /**
     * Prend le verrou et écrit l'état d'une nouvelle opération.
     *
     * @param array<string, array<string, mixed>> $composants plan détaillé (archive, empreinte, taille, destination…)
     *
     * @return array{uuid: string, jeton: string}
     *
     * @throws OperationRefusee
     */
    private function creer(Utilisateur $administrateur, string $type, array $composants): array
    {
        if (!is_dir($this->zone()) && !mkdir($this->zone(), 0o750, true) && !is_dir($this->zone())) {
            throw new OperationRefusee('core.mises_a_jour.erreurs.ecriture');
        }
        // Une seule opération à la fois, pour tout le portail.
        $verrou = @fopen($this->zone().'/verrou', 'x');
        if (false === $verrou) {
            throw new OperationRefusee('core.mises_a_jour.erreurs.en_cours');
        }
        fclose($verrou);
        $uuid = self::uuid();
        $jeton = bin2hex(random_bytes(32));
        $etat = [
            'format' => Secours::FORMAT,
            'uuid' => $uuid,
            'type' => $type,
            'statut' => 'en_cours',
            'etape' => 'preparer',
            'faites' => [],
            'plan' => $composants,
            'prepares' => [],
            'lancee_par' => ['id' => $administrateur->id, 'nom' => $administrateur->nomAffiche],
            'lancee_le' => gmdate('Y-m-d\TH:i:s\Z'),
            'jeton' => hash('sha256', $jeton),
            'formulaire' => bin2hex(random_bytes(16)),
            'sauvegarde' => [],
            'entrees' => [],
            'base_modifiee' => false,
            'restauration' => null,
            'erreur' => null,
            'journalise' => false,
        ];
        Secours::ecrireJson($this->dossier($uuid).'/etat.json', $etat);
        Secours::ecrireJson($this->zone().'/en-cours.json', ['uuid' => $uuid]);
        $this->logger->notice('Mise à jour {uuid} lancée : {plan}.', ['uuid' => $uuid, 'plan' => self::resume($composants)]);

        return ['uuid' => $uuid, 'jeton' => $jeton];
    }

    /** @param array<string, array{avant: ?string, apres: string}> $composants */
    public static function resume(array $composants): string
    {
        $lignes = [];
        foreach ($composants as $id => $c) {
            $lignes[] = ('core' === $id ? 'portail' : $id).' '.($c['avant'] ?? 'nouveau').' → '.$c['apres'];
        }

        return implode(', ', $lignes);
    }

    /**
     * L'état d'une opération, si le jeton est le bon.
     *
     * @return array<string, mixed>|null
     */
    public function etat(string $uuid, string $jeton): ?array
    {
        if (1 !== preg_match('/^[0-9a-f-]{36}$/', $uuid) || '' === $jeton) {
            return null;
        }
        $etat = Secours::lireJson($this->dossier($uuid).'/etat.json');

        return null !== $etat && \is_string($etat['jeton'] ?? null) && hash_equals($etat['jeton'], hash('sha256', $jeton)) ? $etat : null;
    }

    /**
     * Avance l'opération d'une étape (ou d'une tranche de sauvegarde).
     *
     * @return array{statut: string, etape: string, faites: list<string>, erreur: ?string, secours: ?string}
     */
    public function avancer(string $uuid, string $jeton): array
    {
        $etat = $this->etat($uuid, $jeton) ?? throw new OperationRefusee('core.mises_a_jour.erreurs.operation');
        if ('en_cours' !== $etat['statut']) {
            return $this->reponse($etat);
        }
        $etape = (string) $etat['etape'];
        try {
            $etat = 'retour' === $etat['type'] ? match ($etape) {
                'preparer' => $this->preparerRetour($etat),
                'maintenance' => $this->mettreEnMaintenance($etat),
                'sauvegarder' => $this->sauvegarder($etat),
                'restaurer' => $this->restaurer($etat),
                'reinserer' => $this->reinserer($etat),
                'remplacer' => $this->remettreCode($etat),
                default => throw new EchecMiseAJour('Étape inconnue : '.$etape),
            } : match ($etape) {
                'preparer' => $this->preparer($etat),
                'maintenance' => $this->mettreEnMaintenance($etat),
                'sauvegarder' => $this->sauvegarder($etat),
                'remplacer' => $this->remplacer($etat),
                'migrer' => $this->migrer($etat),
                'verifier' => $this->verifier($etat),
                'terminer' => $this->terminer($etat),
                default => throw new EchecMiseAJour('Étape inconnue : '.$etape),
            };
        } catch (\Throwable $e) {
            $etat = $this->echouer(Secours::lireJson($this->dossier($uuid).'/etat.json') ?? $etat, $e);
        }

        return $this->reponse($etat);
    }

    /**
     * Opérations terminées sans le portail (page de secours) : reportées dans l'historique et le
     * journal. Puis suppression des sauvegardes et dossiers de plus de 7 jours (3 sauvegardes au plus).
     *
     * @return array{rattrapees: int, supprimees: int}
     */
    public function entretenir(\DateTimeImmutable $maintenant): array
    {
        $rattrapees = 0;
        $supprimees = 0;
        $enCours = $this->enCours()['uuid'] ?? null;
        $dossiers = glob($this->zone().'/*/etat.json') ?: [];
        foreach ($dossiers as $fichier) {
            $etat = Secours::lireJson($fichier);
            if (null === $etat || ($etat['uuid'] ?? null) === $enCours || \in_array($etat['statut'] ?? null, ['en_cours', 'retour'], true)) {
                continue;
            }
            if (true !== ($etat['journalise'] ?? false) && $this->historique->disponible()) {
                $sauvegarde = is_dir($this->racine.'/var/sauvegardes/'.$etat['uuid']) ? 'var/sauvegardes/'.$etat['uuid'] : null;
                $rattrapees += $this->historique->enregistrer($etat, $sauvegarde) ? 1 : 0;
                $etat['journalise'] = true;
                Secours::ecrireJson($fichier, $etat);
            }
        }
        $limite = $maintenant->modify('-'.self::JOURS_CONSERVATION.' days')->getTimestamp();
        $sauvegardes = glob($this->racine.'/var/sauvegardes/*', \GLOB_ONLYDIR) ?: [];
        usort($sauvegardes, static fn (string $a, string $b): int => filemtime($b) <=> filemtime($a));
        foreach ($sauvegardes as $rang => $dossier) {
            if (basename($dossier) !== $enCours && ($rang >= self::SAUVEGARDES_MAX || filemtime($dossier) < $limite)) {
                Secours::supprimer($dossier);
                $this->historique->sauvegardeSupprimee(basename($dossier), null, false);
                ++$supprimees;
            }
        }
        foreach (glob($this->zone().'/*', \GLOB_ONLYDIR) ?: [] as $dossier) {
            if (basename($dossier) !== $enCours && 'televersements' !== basename($dossier) && filemtime($dossier) < $limite) {
                Secours::supprimer($dossier);
            }
        }
        // Archives téléversées puis abandonnées avant la confirmation.
        foreach (glob($this->zone().'/televersements/*') ?: [] as $fichier) {
            if (filemtime($fichier) < $maintenant->modify('-1 day')->getTimestamp()) {
                Secours::supprimer($fichier);
            }
        }

        return ['rattrapees' => $rattrapees, 'supprimees' => $supprimees];
    }

    // ------------------------------------------------------------------ Étapes

    /**
     * @param array<string, mixed> $etat
     *
     * @return array<string, mixed>
     */
    private function preparer(array $etat): array
    {
        $dossier = $this->dossier($etat['uuid']);
        foreach ($etat['plan'] as $id => $composant) {
            if (isset($etat['prepares'][$id])) {
                continue;
            }
            $racine = $this->preparation()->preparer((string) $id, $composant, $dossier.'/composants/'.$id);
            $etat['prepares'][$id] = substr($racine, \strlen($dossier) + 1);
            // Un composant par requête : la page de progression rappelle aussitôt.
            if (\count($etat['prepares']) < \count($etat['plan'])) {
                Secours::ecrireJson($dossier.'/etat.json', $etat);

                return $etat;
            }
        }

        return $this->suivante($etat);
    }

    /**
     * @param array<string, mixed> $etat
     *
     * @return array<string, mixed>
     */
    private function mettreEnMaintenance(array $etat): array
    {
        // Le secours vient de la version en place, connue pour fonctionner.
        $source = (string) (new \ReflectionClass(Secours::class))->getFileName();
        if (!copy($source, $this->dossier($etat['uuid']).'/secours.php')) {
            throw new EchecMiseAJour('Impossible de préparer la page de secours dans var/.');
        }
        Secours::ecrireJson($this->racine.'/var/maintenance.json', ['uuid' => $etat['uuid'], 'depuis' => gmdate('Y-m-d\TH:i:s\Z')]);

        return $this->suivante($etat);
    }

    /**
     * @param array<string, mixed> $etat
     *
     * @return array<string, mixed>
     */
    private function sauvegarder(array $etat): array
    {
        $dossier = Secours::dossierSauvegarde($this->racine, $this->dossier($etat['uuid']));
        if (!is_dir($dossier) && !mkdir($dossier, 0o750, true) && !is_dir($dossier)) {
            throw new EchecMiseAJour('Impossible de créer le dossier de sauvegarde dans var/sauvegardes/.');
        }
        /** @var array{tables?: list<string>, table?: int, rang?: int} $curseur */
        $curseur = \is_array($etat['sauvegarde']) ? $etat['sauvegarde'] : [];
        $suite = (new SauvegardeBase($this->connexion->pdo()))->exporterTranche($dossier.'/base.sql.gz', $curseur);
        $etat['sauvegarde'] = ['tables' => $suite['tables'], 'table' => $suite['table'], 'rang' => $suite['rang']];
        if (!$suite['fini']) {
            Secours::ecrireJson($this->dossier($etat['uuid']).'/etat.json', $etat);

            return $etat;
        }
        // Repères du journal au moment de la sauvegarde : un retour à la version précédente saura
        // quelles lignes réinsérer après avoir remis cette base (§9.2).
        $reinsertion = new ReinsertionJournal($this->connexion->pdo());
        $etat['reperes'] = $reinsertion->reperes();
        if ('retour' === $etat['type']) {
            $origine = $this->etatOrigine($etat);
            Secours::ecrireJson($this->dossier($etat['uuid']).'/reinsertion.json', $reinsertion->exporter((array) $origine['reperes']));
        }

        return $this->suivante($etat);
    }

    /**
     * @param array<string, mixed> $etat
     *
     * @return array<string, mixed>
     */
    private function remplacer(array $etat): array
    {
        // Tout ce qui sert après le remplacement est chargé avant : jamais de mélange de versions.
        foreach ([RemplacementNoyau::class, Secours::class, EchecMiseAJour::class] as $classe) {
            class_exists($classe);
        }
        $dossier = $this->dossier($etat['uuid']);
        $remplacement = new RemplacementNoyau($this->racine);
        $sources = [];
        foreach ($etat['plan'] as $id => $composant) {
            $extrait = $dossier.'/'.$etat['prepares'][$id];
            if ('core' === $id) {
                foreach ($remplacement->entrees($extrait) as $entree) {
                    $sources[$entree] = $extrait.'/'.$entree;
                }
            } else {
                // Un module se remplace en entier : son seul dossier src/Modules/<Nom> ou extensions/<id>.
                $sources[self::destination((string) $id, $composant, $extrait)] = $extrait;
            }
        }
        $problemes = $remplacement->nonModifiables(array_keys($sources));
        if ([] !== $problemes) {
            throw new EchecMiseAJour('Le serveur web ne peut pas modifier : '.implode(', ', \array_slice($problemes, 0, 8)).'.');
        }
        $fichierEtat = $dossier.'/etat.json';
        $remplacement->remplacerDepuis($sources, Secours::dossierSauvegarde($this->racine, $dossier).'/code', static function (array $lignes) use (&$etat, $fichierEtat): void {
            $etat['entrees'] = $lignes;
            Secours::ecrireJson($fichierEtat, $etat);
        });
        // Gabarits compilés et caches de l'ancienne version.
        foreach (glob($this->racine.'/var/cache/*') ?: [] as $cache) {
            Secours::supprimer($cache);
        }
        // Module d'un autre auteur : sa nouvelle version est acceptée (case cochée à la confirmation,
        // mises-a-jour.md §12.1) avant la requête suivante, qui le chargera avec ses migrations.
        $aAccepter = array_filter((array) $etat['plan'], static fn (array $c): bool => true === ($c['accepter'] ?? false));
        $auteur = [] === $aAccepter ? null : $this->auteur($etat);
        if (null !== $auteur) {
            $etat['base_modifiee'] = true;
            Secours::ecrireJson($fichierEtat, $etat);
            foreach ($aAccepter as $id => $composant) {
                $this->etats->accepterTiers((string) $id, (string) $composant['apres'], $auteur);
            }
        }

        return $this->suivante($etat);
    }

    /**
     * Dossier d'un module, relatif à la racine : extensions/<id> pour un module d'un autre auteur,
     * src/Modules/<Nom> pour un module officiel (nom du dossier de l'archive).
     *
     * @param array<string, mixed> $composant
     */
    private static function destination(string $id, array $composant, string $extrait): string
    {
        return true === ($composant['tiers'] ?? false) ? 'extensions/'.$id : 'src/Modules/'.basename($extrait);
    }

    /**
     * Nouvelle requête : c'est le nouveau code qui applique ses migrations.
     *
     * @param array<string, mixed> $etat
     *
     * @return array<string, mixed>
     */
    private function migrer(array $etat): array
    {
        $etat['base_modifiee'] = true;
        Secours::ecrireJson($this->dossier($etat['uuid']).'/etat.json', $etat);
        $auteur = $this->auteur($etat);
        try {
            $this->migrateur->appliquer();
        } catch (\Throwable $e) {
            throw new EchecMiseAJour('Une migration de la base a échoué : '.$e->getMessage());
        }
        $this->parametres->ecrire('app.version_schema', $this->versionInstallee(), $auteur);
        $this->etats->synchroniserVersions($this->modules, $auteur);

        return $this->suivante($etat);
    }

    /**
     * @param array<string, mixed> $etat
     *
     * @return array<string, mixed>
     */
    private function verifier(array $etat): array
    {
        foreach ($etat['plan'] as $id => $composant) {
            $installee = 'core' === $id
                ? $this->versionInstallee()
                : (Secours::lireJson($this->racine.'/'.self::destination((string) $id, $composant, (string) $etat['prepares'][$id]).'/module.json')['version'] ?? '?');
            if ($installee !== $composant['apres']) {
                throw new EchecMiseAJour(sprintf('Après remplacement, %s annonce la version %s au lieu de %s.', 'core' === $id ? 'le portail' : $id, (string) $installee, $composant['apres']));
            }
        }
        if ([] !== $this->migrateur->enAttente()) {
            throw new EchecMiseAJour('Des migrations restent en attente après la mise à jour.');
        }
        foreach ($this->modules->actifs() as $module) {
            $module->id(); // chaque module actif se charge avec le nouveau noyau
        }

        return $this->suivante($etat);
    }

    /**
     * @param array<string, mixed> $etat
     *
     * @return array<string, mixed>
     */
    private function terminer(array $etat): array
    {
        $dossier = $this->dossier($etat['uuid']);
        $etat['faites'][] = 'terminer';
        $etat['statut'] = 'terminee';
        $etat['termine_le'] = gmdate('Y-m-d\TH:i:s\Z');
        // Ce qui a été remplacé, ajouté ou mis de côté : le retour à la version précédente le défera.
        $etat['remplacees'] = $etat['entrees'];
        $etat['entrees'] = [];
        Secours::ecrireJson($dossier.'/etat.json', $etat);
        Secours::liberer($this->racine);
        foreach (['composants', 'secours.php'] as $inutile) {
            Secours::supprimer($dossier.'/'.$inutile);
        }
        $this->logger->notice('Mise à jour {uuid} terminée : {plan}.', ['uuid' => $etat['uuid'], 'plan' => self::resume($etat['plan'])]);
        $this->journaliser($etat);
        // Ce que l'opération a écrit elle-même (versions, historique) s'arrête ici : au-delà, ce sont
        // des saisies, que le retour à la version précédente annoncera comme perdues.
        $etat = Secours::lireJson($dossier.'/etat.json') ?? $etat;
        try {
            $etat['reperes_fin'] = (new ReinsertionJournal($this->connexion->pdo()))->reperes();
            Secours::ecrireJson($dossier.'/etat.json', $etat);
        } catch (\Throwable) {
            // Sans ce repère, le décompte partira de la sauvegarde : il comptera aussi les lignes de l'opération.
        }
        $this->entretenir(new \DateTimeImmutable());

        return Secours::lireJson($dossier.'/etat.json') ?? $etat;
    }

    // ------------------------------------------------------------------ Modules d'autres auteurs (§12.1)

    /** Taille maximale d'une archive téléversée (§12.2). */
    public const TELEVERSEMENT_MAX = 20 * 1024 * 1024;

    /**
     * Module d'un autre auteur installé et chargé (accepté), avec la clé qui signe ses versions.
     *
     * @return array{version: string, cle: ?string, auteur: ?string, approuve: bool, nom: string, actif: bool}|null
     */
    public function tiersInstalle(string $id): ?array
    {
        $module = $this->modules->disponibles()[$id] ?? null;
        if (null === $module || !$this->modules->estTiers($id) || !$module instanceof ModuleAbstrait || null === $module->manifeste()) {
            return null;
        }
        $manifeste = $module->manifeste();
        $cle = $manifeste->clePublique;
        $auteur = null === $cle ? null : $this->auteurs?->auteurDeCle($cle);

        return [
            'version' => $manifeste->version,
            'cle' => $cle,
            // Clé approuvée localement, ou reconnue par la revue Blobora de la version installée (ADR 0046).
            'auteur' => $auteur ?? (null !== $this->revue?->cleAuteurReconnue($manifeste) ? $manifeste->auteur['nom'] : null),
            'approuve' => null !== $auteur,
            'nom' => $manifeste->nom,
            'actif' => $this->modules->estActif($id),
        ];
    }

    /**
     * Plan de la mise à jour d'un module d'un autre auteur : toujours seul, et compatible avec le
     * portail installé (sinon : mettre d'abord le portail à jour).
     *
     * @param array<string, array{version: string, noyau: ?string, installable: bool, dependances: array<string, string>}> $annonces catalogue de l'auteur
     *
     * @return array{composants: array<string, array{avant: ?string, apres: string, raison: string}>, bloquants: list<array{cle: string, parametres: array<string, string>}>, incompatibles: list<string>}
     */
    public function planTiers(string $id, array $annonces): array
    {
        $bloque = static fn (string $cle, array $parametres): array => ['composants' => [], 'bloquants' => [['cle' => $cle, 'parametres' => array_map('strval', $parametres)]], 'incompatibles' => []];
        $installe = $this->tiersInstalle($id);
        $annonce = $annonces[$id] ?? null;
        if (null === $installe || null === $annonce) {
            return $bloque('absent', ['composant' => $id]);
        }
        if (!version_compare($annonce['version'], $installe['version'], '>')) {
            return $bloque('a_jour', ['composant' => $id, 'version' => $installe['version']]);
        }
        if (!$annonce['installable']) {
            return $bloque('non_installable', ['composant' => $id, 'version' => $annonce['version']]);
        }
        if (null === $installe['auteur']) {
            return $bloque('tiers_cle', ['module' => $id]);
        }
        if (null !== $annonce['noyau'] && !ModuleRegistry::satisfait($this->versionInstallee(), $annonce['noyau'])) {
            return $bloque('tiers_exige_portail', ['module' => $id, 'version' => $annonce['version'], 'noyau' => $annonce['noyau']]);
        }
        foreach (array_keys($annonce['dependances']) as $dependance) {
            if (!isset($this->modules->disponibles()[$dependance])) {
                return $bloque('tiers_dependance', ['module' => $id, 'dependance' => $dependance]);
            }
        }

        return ['composants' => [$id => ['avant' => $installe['version'], 'apres' => $annonce['version'], 'raison' => 'demande']], 'bloquants' => [], 'incompatibles' => []];
    }

    /**
     * Met à jour un module d'un autre auteur d'après son catalogue, relu et vérifié à l'instant avec
     * la clé approuvée de l'auteur. L'archive devra être signée par cette même clé.
     *
     * @return array{uuid: string, jeton: string}
     *
     * @throws OperationRefusee
     */
    public function lancerTiers(Utilisateur $administrateur, string $id, CatalogueVersions $catalogue): array
    {
        $annonces = self::annonces($catalogue->composants);
        if (isset($annonces[$id])) {
            $annonces[$id]['tiers'] = true;
        }
        $plan = $this->planTiers($id, $annonces);
        if ([] !== $plan['bloquants'] || [] === $plan['composants']) {
            throw new OperationRefusee('core.mises_a_jour.erreurs.catalogue');
        }
        if (self::bloque($this->controles($plan['composants'], $annonces))) {
            throw new OperationRefusee('core.mises_a_jour.erreurs.controles');
        }
        $installe = (array) $this->tiersInstalle($id);
        $annonce = $annonces[$id];

        return $this->creer($administrateur, 'mise_a_jour', [$id => [
            'avant' => $plan['composants'][$id]['avant'], 'apres' => $annonce['version'], 'raison' => 'demande',
            'archive' => (string) $annonce['archive'], 'sha256' => (string) $annonce['sha256'], 'taille' => (int) $annonce['taille'],
            'nom' => $installe['nom'] ?? null, 'dossier' => $id, 'tiers' => true, 'cle' => $installe['cle'] ?? null, 'accepter' => true,
            // Clé reconnue par la seule revue : la nouvelle version doit être revue elle aussi (ADR 0046).
            'revue' => !($installe['approuve'] ?? false),
        ]]);
    }

    // ------------------------------------------------------------------ Ajouter un module (§11.3, §12.2)

    /**
     * Garde l'archive téléversée dans var/ le temps de la confirmation.
     *
     * @return string jeton de l'archive (ne désigne qu'elle, pour ce compte)
     *
     * @throws OperationRefusee
     */
    public function deposerTeleversement(Utilisateur $administrateur, string $temporaire, int $taille): string
    {
        if ($taille <= 0 || $taille > self::TELEVERSEMENT_MAX || !is_file($temporaire)) {
            throw new OperationRefusee('core.mises_a_jour.ajouter.erreurs.taille', ['max' => (string) (self::TELEVERSEMENT_MAX / 1048576)]);
        }
        $type = (new \finfo(\FILEINFO_MIME_TYPE))->file($temporaire);
        if (!\in_array($type, ['application/zip', 'application/x-zip-compressed'], true)) {
            throw new OperationRefusee('core.mises_a_jour.ajouter.erreurs.type');
        }
        $dossier = $this->zone().'/televersements';
        if (!is_dir($dossier) && !mkdir($dossier, 0o750, true) && !is_dir($dossier)) {
            throw new OperationRefusee('core.mises_a_jour.erreurs.ecriture');
        }
        $jeton = bin2hex(random_bytes(16));
        if (!copy($temporaire, $dossier.'/'.$jeton.'.zip')) {
            throw new OperationRefusee('core.mises_a_jour.erreurs.ecriture');
        }
        @chmod($dossier.'/'.$jeton.'.zip', 0o600);
        Secours::ecrireJson($dossier.'/'.$jeton.'.json', ['utilisateur' => $administrateur->id, 'le' => gmdate('Y-m-d\TH:i:s\Z')]);

        return $jeton;
    }

    /**
     * Ce que contient une archive téléversée, et si elle peut s'installer : signée par la clé du
     * projet (module officiel, src/Modules/) ou par un auteur de confiance (extensions/). Rien
     * n'est exécuté : l'archive est extraite dans var/ pour être vérifiée, puis effacée.
     *
     * @return array{jeton: string, id: string, version: string, nom: string, description: string, tiers: bool, cle: string, auteur: ?string,
     *     empreinte: string, avant: ?string, accepte: bool, revu_le: ?string, sha256: string, taille: int}
     *
     * @throws OperationRefusee
     */
    public function analyserTeleversement(Utilisateur $administrateur, string $jeton): array
    {
        $archive = $this->archiveTeleversee($administrateur, $jeton);
        $analyse = $this->zone().'/televersements/'.$jeton.'-analyse';
        Secours::supprimer($analyse);
        mkdir($analyse, 0o750, true);
        try {
            try {
                $racine = (new ExtracteurArchive())->extraire($archive, $analyse);
            } catch (ArchiveRefusee $e) {
                throw new OperationRefusee('core.mises_a_jour.ajouter.erreurs.archive', ['raison' => $e->getMessage()]);
            }
            $manifeste = Secours::lireJson($racine.'/module.json');
            $id = \is_string($manifeste['id'] ?? null) ? $manifeste['id'] : '';
            $version = \is_string($manifeste['version'] ?? null) ? $manifeste['version'] : '';
            $nom = basename($racine);
            // Forme d'un module officiel (dossier <Nom>/, Module.php à la racine) : il devra être signé par le
            // projet, même s'il est plus récent que cette version du portail et absent de sa liste.
            $officiel = 'core' !== $id && is_file($racine.'/Module.php')
                && 1 === preg_match('/^[A-Z][A-Za-z0-9_]{1,29}$/', $nom) && strtolower($nom) === $id;
            $tiers = !$officiel && $nom === $id && 1 === preg_match('/^[a-z][a-z0-9_]{1,29}$/', $id) && is_file($racine.'/src/Module.php');
            if ('' === $version || (!$officiel && !$tiers)) {
                throw new OperationRefusee('core.mises_a_jour.ajouter.erreurs.format');
            }
            if ($tiers && \in_array($id, Manifeste::IDENTIFIANTS_RESERVES, true)) {
                throw new OperationRefusee('core.mises_a_jour.ajouter.erreurs.reserve', ['module' => $id]);
            }
            if ($tiers && !$this->tiersAutorises) {
                throw new OperationRefusee('core.mises_a_jour.ajouter.erreurs.tiers_desactives');
            }
            $signature = SignatureModule::verifier($racine, $id, $version);
            $cle = (string) $signature['cle_publique'];
            $empreinte = '' === $cle ? '' : SignatureCatalogue::empreinte($cle);
            if ('absente' === $signature['etat']) {
                throw new OperationRefusee('core.mises_a_jour.ajouter.erreurs.non_signee');
            }
            if ('valide' !== $signature['etat']) {
                throw new OperationRefusee('core.mises_a_jour.ajouter.erreurs.signature', ['raison' => (string) $signature['raison']]);
            }
            $auteur = null;
            if ($officiel && $cle !== $this->clePublique) {
                throw new OperationRefusee('core.mises_a_jour.ajouter.erreurs.pas_projet', ['empreinte' => $empreinte]);
            }
            $revue = $tiers ? $this->revue?->revueDuDossier($racine, $id, $version) : null;
            if ($tiers && null === ($auteur = $this->auteurs?->auteurDeCle($cle))) {
                // Revue Blobora valide : installable sans approuver la clé de l'auteur (ADR 0046).
                if (null === $revue) {
                    throw new OperationRefusee('core.mises_a_jour.ajouter.erreurs.cle_inconnue', ['empreinte' => $empreinte]);
                }
                $auteur = \is_array($manifeste['auteur'] ?? null) && \is_string($manifeste['auteur']['nom'] ?? null) ? $manifeste['auteur']['nom'] : $id;
            }
            $noyau = \is_string($manifeste['noyau'] ?? null) ? $manifeste['noyau'] : null;
            if (null !== $noyau && !ModuleRegistry::satisfait($this->versionInstallee(), $noyau)) {
                throw new OperationRefusee('core.mises_a_jour.ajouter.erreurs.portail', ['module' => $id, 'noyau' => $noyau]);
            }
            [$avant, $accepte] = $this->versionPresente($id, $tiers);
            if (null !== $avant && !version_compare($version, $avant, '>')) {
                throw new OperationRefusee('core.mises_a_jour.ajouter.erreurs.pas_plus_recente', ['module' => $id, 'version' => $version, 'installee' => $avant]);
            }
            // Un module réservé à d'autres environnements ne s'installe pas ici (ADR 0045) ; déjà présent, il se met à jour.
            $environnement = $this->modules->environnement();
            if (null === $avant && null !== $environnement && null !== ($autorises = PreparationComposant::environnementsDuManifeste($manifeste))
                && !\in_array($environnement, $autorises, true)) {
                throw new OperationRefusee('core.mises_a_jour.ajouter.erreurs.environnement', ['raison' => ModuleRegistry::raisonReserve($autorises, $environnement)]);
            }

            return [
                'jeton' => $jeton, 'id' => $id, 'version' => $version,
                'nom' => \is_string($manifeste['nom'] ?? null) ? $manifeste['nom'] : $id,
                'description' => \is_string($manifeste['description'] ?? null) ? $manifeste['description'] : '',
                'tiers' => $tiers, 'cle' => $cle, 'auteur' => $auteur, 'empreinte' => $empreinte, 'avant' => $avant, 'accepte' => $accepte,
                'revu_le' => $revue['revu_le'] ?? null,
                'sha256' => (string) hash_file('sha256', $archive), 'taille' => (int) filesize($archive),
            ];
        } finally {
            Secours::supprimer($analyse);
        }
    }

    /**
     * Contrôles avant l'ajout d'un module téléversé (§6).
     *
     * @param array{id: string, version: string, avant: ?string, tiers: bool, taille: int} $analyse
     *
     * @return list<array{code: string, ok: bool, bloquant: bool, parametres: array<string, string>}>
     */
    public function controlesTeleversement(array $analyse): array
    {
        return $this->controles(
            [$analyse['id'] => ['avant' => $analyse['avant'], 'apres' => $analyse['version'], 'raison' => 'demande']],
            [$analyse['id'] => ['taille' => $analyse['taille'], 'php' => null, 'tiers' => $analyse['tiers']]],
        );
    }

    /**
     * Installe ou met à jour le module d'une archive téléversée : l'archive est revérifiée, puis
     * déposée là où l'opération l'attend (aucun téléchargement).
     *
     * @return array{uuid: string, jeton: string}
     *
     * @throws OperationRefusee
     */
    public function lancerTeleversement(Utilisateur $administrateur, string $jeton): array
    {
        $analyse = $this->analyserTeleversement($administrateur, $jeton);
        if (self::bloque($this->controlesTeleversement($analyse))) {
            throw new OperationRefusee('core.mises_a_jour.erreurs.controles');
        }
        $id = $analyse['id'];
        $operation = $this->creer($administrateur, 'televersement', [$id => [
            'avant' => $analyse['avant'], 'apres' => $analyse['version'], 'raison' => 'demande',
            'archive' => 'televersement', 'sha256' => $analyse['sha256'], 'taille' => $analyse['taille'],
            'nom' => $analyse['nom'], 'dossier' => null, 'tiers' => $analyse['tiers'], 'cle' => $analyse['tiers'] ? $analyse['cle'] : null,
            // Auteur non approuvé, installé grâce à la revue : la revue est revérifiée à la préparation.
            'revue' => $analyse['tiers'] && null !== $analyse['revu_le'] && null === $this->auteurs?->auteurDeCle($analyse['cle']),
            // Un module d'un autre auteur déjà accepté le reste dans sa nouvelle version (case cochée) ; un nouveau s'accepte ensuite.
            'accepter' => $analyse['tiers'] && $analyse['accepte'],
        ]]);
        $composant = $this->dossier($operation['uuid']).'/composants/'.$id;
        mkdir($composant, 0o750, true);
        Secours::deplacer($this->zone().'/televersements/'.$jeton.'.zip', $composant.'/archive.zip');
        Secours::supprimer($this->zone().'/televersements/'.$jeton.'.json');

        return $operation;
    }

    /** Abandonne une archive téléversée (confirmation non donnée). */
    public function oublierTeleversement(string $jeton): void
    {
        if (1 === preg_match('/^[0-9a-f]{32}$/', $jeton)) {
            foreach (['.zip', '.json', '-analyse'] as $suffixe) {
                Secours::supprimer($this->zone().'/televersements/'.$jeton.$suffixe);
            }
        }
    }

    /** @throws OperationRefusee */
    private function archiveTeleversee(Utilisateur $administrateur, string $jeton): string
    {
        $dossier = $this->zone().'/televersements';
        $infos = 1 === preg_match('/^[0-9a-f]{32}$/', $jeton) ? Secours::lireJson($dossier.'/'.$jeton.'.json') : null;
        if (null === $infos || ($infos['utilisateur'] ?? null) !== $administrateur->id || !is_file($dossier.'/'.$jeton.'.zip')) {
            throw new OperationRefusee('core.mises_a_jour.ajouter.erreurs.perdue');
        }

        return $dossier.'/'.$jeton.'.zip';
    }

    /**
     * Version installée d'un module, et s'il est accepté (module d'un autre auteur).
     *
     * @return array{0: ?string, 1: bool}
     */
    private function versionPresente(string $id, bool $tiers): array
    {
        if ($tiers) {
            $installe = $this->tiersInstalle($id);
            if (null !== $installe) {
                return [$installe['version'], true];
            }
            $nonCharge = $this->modules->tiersNonCharges()[$id] ?? null;

            return [null === $nonCharge ? null : $nonCharge['manifeste']->version, false];
        }
        $installe = $this->installes()[$id] ?? null;

        return [null === $installe ? null : $installe['version'], false];
    }

    // ------------------------------------------------------------------ Retour à la version précédente

    /**
     * La dernière opération, si on peut encore revenir sur elle (§9.2) : réussie, il y a moins de
     * 7 jours, sauvegarde complète, aucune autre opération depuis, et faite par une version qui a
     * noté ce qu'il faut pour revenir (1.22.0 et suivantes).
     *
     * @return array{uuid: string, type: string, plan: array<string, array{avant: ?string, apres: string, nom: ?string}>, termine_le: string,
     *     jusqu_au: string, perte: array<string, int>, total: int}|null
     */
    public function retourPossible(\DateTimeImmutable $maintenant): ?array
    {
        if (!$this->possible() || null !== $this->enCours() || !$this->historique->disponible()) {
            return null;
        }
        // Un retour qui a échoué (et a tout remis comme avant) n'empêche pas de réessayer : on regarde l'opération d'avant lui.
        $derniere = null;
        foreach ($this->historique->dernieres(10) as $ligne) {
            if ('retour' !== $ligne['type'] || 'terminee' === $ligne['statut']) {
                $derniere = $ligne;
                break;
            }
        }
        if (null === $derniere || 'terminee' !== $derniere['statut'] || !\in_array($derniere['type'], ['mise_a_jour', 'installation', 'televersement'], true)
            || null === $derniere['retour_possible_jusqu_au'] || null === $derniere['sauvegarde']) {
            return null;
        }
        $jusquAu = new \DateTimeImmutable((string) $derniere['retour_possible_jusqu_au'], new \DateTimeZone('UTC'));
        if ($jusquAu <= $maintenant) {
            return null;
        }
        $uuid = (string) $derniere['uuid'];
        $etat = Secours::lireJson($this->dossier($uuid).'/etat.json');
        if (null === $etat || 'terminee' !== ($etat['statut'] ?? null) || isset($etat['revenue_par'])
            || !\is_array($etat['remplacees'] ?? null) || [] === $etat['remplacees'] || !\is_array($etat['reperes'] ?? null)) {
            return null;
        }
        // Une opération plus récente, même échouée et pas encore reportée dans l'historique, ferme le retour.
        foreach (glob($this->zone().'/*/etat.json') ?: [] as $fichier) {
            $autre = Secours::lireJson($fichier);
            $retourEchoue = 'retour' === ($autre['type'] ?? null) && ($autre['origine'] ?? null) === $uuid && \in_array($autre['statut'] ?? null, ['echouee', 'annulee'], true);
            if (null !== $autre && !$retourEchoue && ($autre['uuid'] ?? null) !== $uuid && (string) ($autre['lancee_le'] ?? '') > (string) ($etat['lancee_le'] ?? '')) {
                return null;
            }
        }
        if (!$this->sauvegardeComplete($uuid, $etat['remplacees'])) {
            return null;
        }
        $perte = (new ReinsertionJournal($this->connexion->pdo()))->decompte(\is_array($etat['reperes_fin'] ?? null) ? $etat['reperes_fin'] : $etat['reperes'], self::TYPE_JOURNAL);
        $plan = [];
        foreach ((array) $etat['plan'] as $id => $c) {
            $plan[(string) $id] = ['avant' => $c['avant'] ?? null, 'apres' => (string) ($c['apres'] ?? '?'), 'nom' => $c['nom'] ?? null];
        }

        return [
            'uuid' => $uuid,
            'type' => (string) $derniere['type'],
            'plan' => $plan,
            // Dates en UTC explicite : l'affichage les met dans le fuseau du portail.
            'termine_le' => (new \DateTimeImmutable((string) $derniere['terminee_le'], new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z'),
            'jusqu_au' => $jusquAu->format('Y-m-d\TH:i:s\Z'),
            'perte' => $perte,
            'total' => array_sum($perte),
        ];
    }

    /**
     * Contrôles avant un retour (§6, appliqués au retour).
     *
     * @param array{uuid: string} $retour
     *
     * @return list<array{code: string, ok: bool, bloquant: bool, parametres: array<string, string>}>
     */
    public function controlesRetour(array $retour): array
    {
        $controles = [];
        $ajouter = static function (string $code, bool $ok, array $parametres = []) use (&$controles): void {
            $controles[] = ['code' => $code, 'ok' => $ok, 'bloquant' => true, 'parametres' => array_map('strval', $parametres)];
        };
        $ajouter('git', !$this->installationGit());
        $ajouter('desactivee', $this->installer);
        $enCours = $this->enCours();
        $ajouter('en_cours', null === $enCours, ['uuid' => (string) ($enCours['uuid'] ?? '')]);
        $ajouter('extensions', \function_exists('gzopen'));
        $etat = Secours::lireJson($this->dossier($retour['uuid']).'/etat.json') ?? [];
        $chemins = array_map(static fn (array $e): string => (string) $e['chemin'], (array) ($etat['remplacees'] ?? []));
        $problemes = (new RemplacementNoyau($this->racine))->nonModifiables($chemins);
        if (!is_writable($this->racine.'/var')) {
            $problemes[] = 'var/';
        }
        $ajouter('ecriture', [] === $problemes, ['chemins' => implode(', ', \array_slice(array_unique($problemes), 0, 8))]);
        try {
            $base = (new SauvegardeBase($this->connexion->pdo()))->tailleEstimee();
        } catch (\Throwable) {
            $base = 0;
        }
        $libre = @disk_free_space($this->racine.'/var');
        // La base actuelle est sauvegardée avant d'être remplacée ; le code, lui, ne fait que changer de dossier.
        $ajouter('espace', false === $libre || $libre >= 2 * $base, ['besoin' => self::mo(2 * $base), 'libre' => false === $libre ? '?' : self::mo((int) $libre)]);

        return $controles;
    }

    /**
     * Crée l'opération de retour sur l'opération $uuid (la dernière, encore réversible).
     *
     * @return array{uuid: string, jeton: string}
     *
     * @throws OperationRefusee
     */
    public function lancerRetour(Utilisateur $administrateur, string $uuid, \DateTimeImmutable $maintenant): array
    {
        $retour = $this->retourPossible($maintenant);
        if (null === $retour || $retour['uuid'] !== $uuid) {
            throw new OperationRefusee('core.mises_a_jour.erreurs.retour_impossible');
        }
        if (self::bloque($this->controlesRetour($retour))) {
            throw new OperationRefusee('core.mises_a_jour.erreurs.controles');
        }
        $verrou = @fopen($this->zone().'/verrou', 'x');
        if (false === $verrou) {
            throw new OperationRefusee('core.mises_a_jour.erreurs.en_cours');
        }
        fclose($verrou);

        // Le plan à l'envers : de la version installée vers celle d'avant (null : module retiré).
        $plan = [];
        foreach ($retour['plan'] as $id => $c) {
            $plan[$id] = ['avant' => $c['apres'], 'apres' => $c['avant'], 'raison' => 'retour', 'nom' => $c['nom']];
        }
        $operation = self::uuid();
        $jeton = bin2hex(random_bytes(32));
        Secours::ecrireJson($this->dossier($operation).'/etat.json', [
            'format' => Secours::FORMAT,
            'uuid' => $operation,
            'type' => 'retour',
            'origine' => $uuid,
            'statut' => 'en_cours',
            'etape' => 'preparer',
            'faites' => [],
            'plan' => $plan,
            'lancee_par' => ['id' => $administrateur->id, 'nom' => $administrateur->nomAffiche],
            'lancee_le' => gmdate('Y-m-d\TH:i:s\Z'),
            'jeton' => hash('sha256', $jeton),
            'formulaire' => bin2hex(random_bytes(16)),
            'sauvegarde' => [],
            'entrees' => [],
            'base_modifiee' => false,
            'restauration' => null,
            'restauration_origine' => 0,
            'erreur' => null,
            'journalise' => false,
        ]);
        Secours::ecrireJson($this->zone().'/en-cours.json', ['uuid' => $operation]);
        $this->logger->notice('Retour à la version précédente {uuid} lancé, sur l\'opération {origine}.', ['uuid' => $operation, 'origine' => $uuid]);

        return ['uuid' => $operation, 'jeton' => $jeton];
    }

    /**
     * @param list<array{chemin: string, remplace: bool, installe: bool}> $remplacees
     */
    private function sauvegardeComplete(string $uuid, array $remplacees): bool
    {
        $sauvegarde = $this->racine.'/var/sauvegardes/'.$uuid;
        if (!is_file($sauvegarde.'/base.sql.gz')) {
            return false;
        }
        foreach ($remplacees as $entree) {
            if (($entree['remplace'] ?? false) && !file_exists($sauvegarde.'/code/'.$entree['chemin'])) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, mixed> $etat
     *
     * @return array<string, mixed>
     */
    private function etatOrigine(array $etat): array
    {
        $origine = \is_string($etat['origine'] ?? null) && 1 === preg_match('/^[0-9a-f-]{36}$/', $etat['origine'])
            ? Secours::lireJson($this->dossier($etat['origine']).'/etat.json') : null;
        if (null === $origine || !\is_array($origine['remplacees'] ?? null) || !\is_array($origine['reperes'] ?? null)) {
            throw new EchecMiseAJour('L\'opération à défaire est introuvable dans var/mises-a-jour/.');
        }

        return $origine;
    }

    /**
     * @param array<string, mixed> $etat
     *
     * @return array<string, mixed>
     */
    private function preparerRetour(array $etat): array
    {
        $origine = $this->etatOrigine($etat);
        if (!$this->sauvegardeComplete((string) $origine['uuid'], $origine['remplacees'])) {
            throw new EchecMiseAJour('La sauvegarde de la mise à jour à défaire est incomplète (var/sauvegardes/'.$origine['uuid'].').');
        }

        return $this->suivante($etat);
    }

    /**
     * La base d'avant la mise à jour remplace la base actuelle, par tranches. La base actuelle a été
     * sauvegardée à l'étape précédente : en cas d'échec, c'est elle qui revient (page de secours).
     *
     * @param array<string, mixed> $etat
     *
     * @return array<string, mixed>
     */
    private function restaurer(array $etat): array
    {
        $origine = $this->etatOrigine($etat);
        if (!$etat['base_modifiee']) {
            $etat['base_modifiee'] = true;
            Secours::ecrireJson($this->dossier($etat['uuid']).'/etat.json', $etat);
        }
        $suite = Secours::restaurerTranche($this->connexion->pdo(), $this->racine.'/var/sauvegardes/'.$origine['uuid'].'/base.sql.gz', (int) $etat['restauration_origine']);
        if (null !== $suite) {
            $etat['restauration_origine'] = $suite;
            Secours::ecrireJson($this->dossier($etat['uuid']).'/etat.json', $etat);

            return $etat;
        }
        $etat['restauration_origine'] = -1;

        return $this->suivante($etat);
    }

    /**
     * Le journal et l'historique écrits depuis la mise à jour reviennent, puis le retour lui-même est
     * enregistré : une seule transaction.
     *
     * @param array<string, mixed> $etat
     *
     * @return array<string, mixed>
     */
    private function reinserer(array $etat): array
    {
        $origine = $this->etatOrigine($etat);
        $lignes = Secours::lireJson($this->dossier($etat['uuid']).'/reinsertion.json')
            ?? throw new EchecMiseAJour('Les lignes du journal à réinsérer sont introuvables.');
        $etat['termine_le'] = gmdate('Y-m-d\TH:i:s\Z');
        $etat['reinserees'] = $this->connexion->transaction(function () use ($etat, $origine, $lignes): int {
            $nombre = (new ReinsertionJournal($this->connexion->pdo()))->reinserer($lignes);
            $this->historique->marquerRevenue((string) $origine['uuid']);
            $this->historique->enregistrer(['statut' => 'terminee'] + $etat, 'var/sauvegardes/'.$etat['uuid']);

            return $nombre;
        });

        return $this->suivante($etat);
    }

    /**
     * Dernière étape : le code d'avant reprend sa place (ce que la mise à jour avait ajouté est mis de
     * côté), puis l'opération se termine dans la même requête.
     *
     * @param array<string, mixed> $etat
     *
     * @return array<string, mixed>
     */
    private function remettreCode(array $etat): array
    {
        // Rien de ce qui sert jusqu'à la fin de cette requête ne doit être chargé depuis l'ancien code.
        foreach ([RemplacementNoyau::class, Secours::class, EchecMiseAJour::class] as $classe) {
            class_exists($classe);
        }
        $origine = $this->etatOrigine($etat);
        $dossier = $this->dossier($etat['uuid']);
        $ancien = $this->racine.'/var/sauvegardes/'.$origine['uuid'].'/code';
        $sources = [];
        foreach (array_reverse($origine['remplacees']) as $entree) {
            $sources[(string) $entree['chemin']] = ($entree['remplace'] ?? false) ? $ancien.'/'.$entree['chemin'] : null;
        }
        $remplacement = new RemplacementNoyau($this->racine);
        $problemes = $remplacement->nonModifiables(array_keys($sources));
        if ([] !== $problemes) {
            throw new EchecMiseAJour('Le serveur web ne peut pas modifier : '.implode(', ', \array_slice($problemes, 0, 8)).'.');
        }
        $fichierEtat = $dossier.'/etat.json';
        $remplacement->remplacerDepuis($sources, Secours::dossierSauvegarde($this->racine, $dossier).'/code', static function (array $lignes) use (&$etat, $fichierEtat): void {
            $etat['entrees'] = $lignes;
            Secours::ecrireJson($fichierEtat, $etat);
        });
        foreach (glob($this->racine.'/var/cache/*') ?: [] as $cache) {
            Secours::supprimer($cache);
        }

        $etat['faites'][] = 'remplacer';
        $etat['faites'][] = 'terminer';
        $etat['etape'] = 'terminer';
        $etat['statut'] = 'terminee';
        $etat['entrees'] = [];
        $etat['journalise'] = true; // historique et journal écrits à l'étape « reinserer », dans la base finale
        Secours::ecrireJson($fichierEtat, $etat);
        $origine['revenue_par'] = $etat['uuid'];
        Secours::ecrireJson($this->dossier((string) $origine['uuid']).'/etat.json', $origine);
        Secours::liberer($this->racine);
        // La sauvegarde défaite a servi : son code est revenu en place et sa base aussi.
        Secours::supprimer($this->racine.'/var/sauvegardes/'.$origine['uuid']);
        Secours::supprimer($dossier.'/secours.php');
        Secours::supprimer($dossier.'/reinsertion.json');
        $this->logger->notice('Retour à la version précédente {uuid} terminé : {plan}.', ['uuid' => $etat['uuid'], 'plan' => self::resume($etat['plan'])]);

        return $etat;
    }

    // ------------------------------------------------------------------ Sauvegardes (Maintenance, §9.1)

    /**
     * Sauvegardes de mise à jour présentes sur le disque, de la plus récente à la plus ancienne.
     *
     * @return list<array{uuid: string, le: string, type: string, plan: array<string, array{avant: ?string, apres: ?string}>, octets: int, base: bool}>
     */
    public function sauvegardes(): array
    {
        $liste = [];
        foreach (glob($this->racine.'/var/sauvegardes/*', \GLOB_ONLYDIR) ?: [] as $dossier) {
            $uuid = basename($dossier);
            if (1 !== preg_match('/^[0-9a-f-]{36}$/', $uuid)) {
                continue;
            }
            $etat = Secours::lireJson($this->dossier($uuid).'/etat.json') ?? [];
            $plan = [];
            foreach (\is_array($etat['plan'] ?? null) ? $etat['plan'] : [] as $id => $c) {
                $plan[(string) $id] = ['avant' => \is_array($c) ? ($c['avant'] ?? null) : null, 'apres' => \is_array($c) ? ($c['apres'] ?? null) : null];
            }
            $liste[] = [
                'uuid' => $uuid,
                'le' => \is_string($etat['lancee_le'] ?? null) ? $etat['lancee_le'] : gmdate('Y-m-d\TH:i:s\Z', (int) filemtime($dossier)),
                'type' => (string) ($etat['type'] ?? 'mise_a_jour'),
                'plan' => $plan,
                'octets' => self::taille($dossier),
                'base' => is_file($dossier.'/base.sql.gz'),
            ];
        }
        usort($liste, static fn (array $a, array $b): int => strcmp($b['le'], $a['le']));

        return $liste;
    }

    /** Fichier de la base d'une sauvegarde, s'il existe. */
    public function baseSauvegardee(string $uuid): ?string
    {
        $fichier = $this->racine.'/var/sauvegardes/'.$uuid.'/base.sql.gz';

        return 1 === preg_match('/^[0-9a-f-]{36}$/', $uuid) && is_file($fichier) ? $fichier : null;
    }

    /** @throws OperationRefusee */
    public function supprimerSauvegarde(Utilisateur $administrateur, string $uuid): void
    {
        $dossier = $this->racine.'/var/sauvegardes/'.$uuid;
        if (1 !== preg_match('/^[0-9a-f-]{36}$/', $uuid) || !is_dir($dossier)) {
            throw new OperationRefusee('core.entretien.sauvegardes.introuvable');
        }
        if (($this->enCours()['uuid'] ?? null) === $uuid) {
            throw new OperationRefusee('core.mises_a_jour.erreurs.en_cours');
        }
        Secours::supprimer($dossier);
        $this->historique->sauvegardeSupprimee($uuid, $administrateur, true);
    }

    private static function taille(string $dossier): int
    {
        $octets = 0;
        $iterateur = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dossier, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterateur as $fichier) {
            if ($fichier instanceof \SplFileInfo && $fichier->isFile() && !$fichier->isLink()) {
                $octets += (int) $fichier->getSize();
            }
        }

        return $octets;
    }

    // ------------------------------------------------------------------ Échec

    /**
     * @param array<string, mixed> $etat
     *
     * @return array<string, mixed>
     */
    private function echouer(array $etat, \Throwable $e): array
    {
        $message = $e instanceof EchecMiseAJour ? $e->getMessage() : 'Erreur inattendue : '.$e->getMessage();
        $this->logger->error('Mise à jour {uuid} : échec à l\'étape {etape} : {message}', ['uuid' => $etat['uuid'], 'etape' => $etat['etape'], 'message' => $message]);
        $etat['erreur'] = mb_substr($message, 0, 1000);
        $dossier = $this->dossier($etat['uuid']);

        if (\in_array($etat['etape'], self::AVANT_CODE, true) || ('remplacer' === $etat['etape'] && !$etat['base_modifiee'])) {
            if ([] !== $etat['entrees']) {
                // Remplacement interrompu : le code d'avant revient tout de suite (rien n'a touché la base).
                Secours::restaurerCode($this->racine, $dossier, $etat['entrees']);
                $etat['entrees'] = [];
            }
            $etat['statut'] = 'echouee';
            $etat['termine_le'] = gmdate('Y-m-d\TH:i:s\Z');
            Secours::ecrireJson($dossier.'/etat.json', $etat);
            Secours::liberer($this->racine);
            Secours::supprimer(Secours::dossierSauvegarde($this->racine, $dossier));
            Secours::supprimer($dossier.'/composants');
            $this->journaliser($etat);

            return Secours::lireJson($dossier.'/etat.json') ?? $etat;
        }

        // La base a pu changer : retour complet par la page de secours (base, puis code).
        $etat['statut'] = 'retour';
        $etat['statut_final'] = 'echouee';
        Secours::ecrireJson($dossier.'/etat.json', $etat);

        return $etat;
    }

    // ------------------------------------------------------------------ Outils

    /**
     * @param array<string, mixed> $etat
     *
     * @return array<string, mixed>
     */
    private function suivante(array $etat): array
    {
        $etat['faites'][] = $etat['etape'];
        $etapes = self::etapes((string) $etat['type']);
        $indice = array_search($etat['etape'], $etapes, true);
        $etat['etape'] = $etapes[(int) $indice + 1] ?? 'terminer';
        Secours::ecrireJson($this->dossier($etat['uuid']).'/etat.json', $etat);

        return $etat;
    }

    /** @param array<string, mixed> $etat */
    private function journaliser(array $etat): void
    {
        try {
            if ($this->historique->disponible()) {
                $sauvegarde = is_dir($this->racine.'/var/sauvegardes/'.$etat['uuid']) ? 'var/sauvegardes/'.$etat['uuid'] : null;
                $this->historique->enregistrer($etat, $sauvegarde);
                $etat['journalise'] = true;
                Secours::ecrireJson($this->dossier($etat['uuid']).'/etat.json', $etat);
            }
        } catch (\Throwable $e) {
            // Rattrapé par la tâche quotidienne : jamais bloquant pour la fin de l'opération.
            $this->logger->warning('Mise à jour {uuid} : historique non écrit : {message}', ['uuid' => $etat['uuid'], 'message' => $e->getMessage()]);
        }
    }

    /** @param array<string, mixed> $etat */
    private function auteur(array $etat): ?Utilisateur
    {
        $id = $etat['lancee_par']['id'] ?? null;

        return \is_int($id) ? $this->utilisateurs->parId($id) : null;
    }

    /**
     * @param array<string, mixed> $etat
     *
     * @return array{statut: string, etape: string, faites: list<string>, erreur: ?string, secours: ?string}
     */
    private function reponse(array $etat): array
    {
        $statut = match ($etat['statut']) {
            'en_cours' => 'continuer',
            'terminee' => 'terminee',
            'retour' => 'retour',
            default => 'echec',
        };

        return [
            'statut' => $statut,
            'etape' => (string) $etat['etape'],
            'faites' => array_values(array_map('strval', (array) $etat['faites'])),
            'erreur' => \is_string($etat['erreur'] ?? null) ? $etat['erreur'] : null,
            'secours' => 'retour' === $statut ? Secours::CHEMIN : null,
        ];
    }

    private static function uuid(): string
    {
        $octets = random_bytes(16);
        $octets[6] = \chr((\ord($octets[6]) & 0x0F) | 0x40);
        $octets[8] = \chr((\ord($octets[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($octets), 4));
    }

    private static function mo(int $octets): string
    {
        return number_format($octets / 1048576, 1, ',', ' ').' Mo';
    }
}
