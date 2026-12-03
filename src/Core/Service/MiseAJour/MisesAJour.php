<?php

declare(strict_types=1);

namespace Blobora\Core\Service\MiseAJour;

use Blobora\Core\Domain\Catalogue\CatalogueVersions;
use Blobora\Core\Domain\MiseAJour\EchecMiseAJour;
use Blobora\Core\Domain\MiseAJour\PlanMiseAJour;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Http\ClientHttpInterface;
use Blobora\Core\Infrastructure\MiseAJour\PreparationComposant;
use Blobora\Core\Infrastructure\MiseAJour\RemplacementNoyau;
use Blobora\Core\Infrastructure\MiseAJour\SauvegardeBase;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\EtatModulesDepot;
use Blobora\Core\Infrastructure\Persistence\Migrateur;
use Blobora\Core\Infrastructure\Persistence\MisesAJourDepot;
use Blobora\Core\Infrastructure\Persistence\ParametreDepot;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Module\ModuleRegistry;
use Blobora\Core\MiseAJour\Secours;
use Blobora\Core\Service\OperationRefusee;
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
 */
final class MisesAJour
{
    public const ETAPES = ['preparer', 'maintenance', 'sauvegarder', 'remplacer', 'migrer', 'verifier', 'terminer'];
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
    ) {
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
     *     archive: ?string, sha256: ?string, taille: ?int, php: ?string, nom: ?string, nouveautes: string}>
     */
    public static function annonces(array $composants): array
    {
        $annonces = [];
        foreach ($composants as $id => $c) {
            $archive = \is_string($c['archive'] ?? null) ? $c['archive'] : null;
            $sha256 = \is_string($c['sha256'] ?? null) ? $c['sha256'] : null;
            $taille = \is_int($c['taille'] ?? null) ? $c['taille'] : null;
            $annonces[(string) $id] = [
                'version' => (string) ($c['version'] ?? '0.0.0'),
                'noyau' => \is_string($c['noyau'] ?? null) ? $c['noyau'] : null,
                'installable' => null !== $archive && null !== $sha256 && null !== $taille,
                'officiel' => 'core' === $id || true === ($c['officiel'] ?? false),
                'dependances' => \is_array($c['dependances'] ?? null) ? array_map('strval', $c['dependances']) : [],
                'archive' => $archive,
                'sha256' => $sha256,
                'taille' => $taille,
                'php' => \is_string($c['php'] ?? null) ? $c['php'] : null,
                'nom' => \is_string($c['nom'] ?? null) ? $c['nom'] : null,
                'nouveautes' => (string) ($c['nouveautes'] ?? ''),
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
        foreach (array_keys($plan) as $id) {
            if ('core' !== $id) {
                $entrees[] = null !== ($installes[$id]['dossier'] ?? null) ? 'src/Modules/'.$installes[$id]['dossier'] : 'src/Modules';
            }
        }
        $problemes = $remplacement->nonModifiables(array_values(array_unique($entrees)));
        foreach (['var', 'src/Modules'] as $dossier) {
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
        if (!is_dir($this->zone()) && !mkdir($this->zone(), 0o750, true) && !is_dir($this->zone())) {
            throw new OperationRefusee('core.mises_a_jour.erreurs.ecriture');
        }
        // Une seule opération à la fois, pour tout le portail.
        $verrou = @fopen($this->zone().'/verrou', 'x');
        if (false === $verrou) {
            throw new OperationRefusee('core.mises_a_jour.erreurs.en_cours');
        }
        fclose($verrou);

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
            ];
        }
        $installation = [] === array_filter($composants, static fn (array $c): bool => null !== $c['avant']);
        $uuid = self::uuid();
        $jeton = bin2hex(random_bytes(32));
        $etat = [
            'format' => Secours::FORMAT,
            'uuid' => $uuid,
            'type' => $installation ? 'installation' : 'mise_a_jour',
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
            $etat = match ($etape) {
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
                ++$supprimees;
            }
        }
        foreach (glob($this->zone().'/*', \GLOB_ONLYDIR) ?: [] as $dossier) {
            if (basename($dossier) !== $enCours && filemtime($dossier) < $limite) {
                Secours::supprimer($dossier);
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
            $racine = (new PreparationComposant($this->client, $this->clePublique))->preparer((string) $id, $composant, $dossier.'/composants/'.$id);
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
                // Un module se remplace en entier : son seul dossier src/Modules/<Nom>.
                $sources['src/Modules/'.basename($extrait)] = $extrait;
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

        return $this->suivante($etat);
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
                : (Secours::lireJson($this->racine.'/src/Modules/'.basename((string) $etat['prepares'][$id]).'/module.json')['version'] ?? '?');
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
        $etat['entrees'] = [];
        Secours::ecrireJson($dossier.'/etat.json', $etat);
        Secours::liberer($this->racine);
        foreach (['composants', 'secours.php'] as $inutile) {
            Secours::supprimer($dossier.'/'.$inutile);
        }
        $this->logger->notice('Mise à jour {uuid} terminée : {plan}.', ['uuid' => $etat['uuid'], 'plan' => self::resume($etat['plan'])]);
        $this->journaliser($etat);
        $this->entretenir(new \DateTimeImmutable());

        return Secours::lireJson($dossier.'/etat.json') ?? $etat;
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
        $indice = array_search($etat['etape'], self::ETAPES, true);
        $etat['etape'] = self::ETAPES[(int) $indice + 1] ?? 'terminer';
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
