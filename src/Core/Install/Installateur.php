<?php

declare(strict_types=1);

namespace Blobora\Core\Install;

use Blobora\Core\Infrastructure\Logger\FichierLogger;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\Migrateur;
use Blobora\Core\Infrastructure\Persistence\MigrationException;
use Blobora\Core\Kernel\Config;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Module\ModuleRegistry;

/**
 * Exécute l'installation étape par étape (INSTALLATION.md §6).
 *
 * Reprise : les étapes réussies sont notées dans var/install-progression.json ;
 * après un échec, une nouvelle tentative avec les mêmes base et administrateur
 * ne les rejoue pas (ACCEPTANCE_TESTS 2.5). Le fichier disparaît à la fin.
 *
 * Garde : une base contenant déjà un administrateur, sans progression en cours,
 * est refusée — sans cela, supprimer installed.lock permettrait de créer un
 * second administrateur et de prendre la main sur un portail existant.
 */
final class Installateur
{
    public const FICHIER_PROGRESSION = 'install-progression.json';

    private readonly string $dossierVar;

    private FichierLogger $logger;

    /** @var \Closure(string, string, string): Connexion */
    private readonly \Closure $fabriqueConnexion;

    /**
     * @param ?\Closure(string, string, string): Connexion $fabriqueConnexion dsn, utilisateur, mot de passe
     */
    public function __construct(
        private readonly string $racine,
        private readonly ModuleRegistry $modules,
        ?\Closure $fabriqueConnexion = null,
        private readonly string $urlBase = '',
    ) {
        $this->dossierVar = rtrim($racine, '/').'/var';
        $this->logger = new FichierLogger($this->dossierVar.'/logs', [], 'debug', '-', 'install');
        $this->fabriqueConnexion = $fabriqueConnexion
            ?? static fn (string $dsn, string $utilisateur, string $motDePasse): Connexion => new Connexion($dsn, $utilisateur, $motDePasse);
    }

    public function estInstalle(): bool
    {
        return is_file($this->dossierVar.'/'.Config::VERROU);
    }

    /**
     * Teste une connexion SQL sans rien conserver. Le message renvoyé est une
     * clé de traduction ; le détail technique part dans le log d'installation.
     *
     * @return array{0: bool, 1: string}
     */
    public function testerConnexion(string $dsn, string $utilisateur, string $motDePasse): array
    {
        $this->logger->ajouterSecret($motDePasse);
        try {
            $pdo = Connexion::ouvrir($dsn, $utilisateur, $motDePasse);
            $version = (string) $pdo->getAttribute(\PDO::ATTR_SERVER_VERSION);
            $this->logger->info('Test de connexion réussi ({version}).', ['version' => $version]);

            return [true, 'core.installation.connexion.reussie'];
        } catch (\PDOException $e) {
            $this->logger->warning('Test de connexion échoué : {message}', ['message' => $e->getMessage()]);

            return [false, self::cleErreurSql($e)];
        }
    }

    /** Traduit une erreur PDO en message compréhensible, sans détail technique. */
    public static function cleErreurSql(\PDOException $e): string
    {
        $code = (int) ($e->errorInfo[1] ?? 0);
        if (0 === $code && 1 === preg_match('/\[(\d{4})\]/', $e->getMessage(), $m)) {
            $code = (int) $m[1];
        }

        return match ($code) {
            1045 => 'core.installation.connexion.identifiants',
            1044, 1049 => 'core.installation.connexion.base',
            2002, 2003, 2005, 2006 => 'core.installation.connexion.serveur',
            default => 'core.installation.connexion.echec',
        };
    }

    /**
     * Lance (ou reprend) l'installation.
     *
     * @param ?callable(ResultatEtape): void $progression appelée après chaque étape
     *
     * @return list<ResultatEtape> une entrée par étape ; la première en échec arrête la suite
     */
    public function installer(DonneesInstallation $donnees, ?callable $progression = null): array
    {
        if ($this->estInstalle()) {
            throw new InstallationException('core.installation.erreurs.deja_installe');
        }
        $this->logger->ajouterSecret($donnees->dbMotDePasse);
        $this->logger->ajouterSecret($donnees->adminMotDePasse);

        $empreinte = hash('sha256', $donnees->dsn().'|'.$donnees->dbUtilisateur.'|'.$donnees->adminIdentifiant);
        $faites = $this->lireProgression($empreinte);
        $connexion = ($this->fabriqueConnexion)($donnees->dsn(), $donnees->dbUtilisateur, $donnees->dbMotDePasse);

        $resultats = [];
        $echec = false;
        foreach (Etape::ordre() as $etape) {
            if ($echec) {
                $resultats[] = new ResultatEtape($etape, StatutEtape::NonAtteinte);
                continue;
            }
            if (\in_array($etape->value, $faites, true) && Etape::Connexion !== $etape) {
                $resultat = new ResultatEtape($etape, StatutEtape::DejaFaite);
            } else {
                try {
                    $resultat = $this->executer($etape, $donnees, $connexion, [] !== $faites);
                    if (StatutEtape::Faite === $resultat->statut || StatutEtape::SansObjet === $resultat->statut) {
                        $faites[] = $etape->value;
                        if (Etape::Verrou !== $etape) {
                            $this->ecrireProgression($empreinte, $faites);
                        }
                    }
                    $this->logger->info('Étape {etape} : {statut}', ['etape' => $etape->value, 'statut' => $resultat->statut->value]);
                } catch (\Throwable $e) {
                    $cle = $e instanceof InstallationException ? $e->cleMessage : 'core.installation.erreurs.etape_echouee';
                    $this->logger->error('Échec de l\'étape {etape} : {message}', ['etape' => $etape->value, 'message' => $e->getMessage(), 'exception' => $e]);
                    $resultat = new ResultatEtape($etape, StatutEtape::Echec, $cle);
                    $echec = true;
                }
            }
            $resultats[] = $resultat;
            if (null !== $progression) {
                $progression($resultat);
            }
        }

        return $resultats;
    }

    /** @param list<ResultatEtape> $resultats */
    public static function reussie(array $resultats): bool
    {
        foreach ($resultats as $resultat) {
            if (\in_array($resultat->statut, [StatutEtape::Echec, StatutEtape::NonAtteinte], true)) {
                return false;
            }
        }

        return [] !== $resultats;
    }

    private function executer(Etape $etape, DonneesInstallation $d, Connexion $connexion, bool $reprise): ResultatEtape
    {
        return match ($etape) {
            Etape::Connexion => $this->etapeConnexion($connexion, $d, $reprise),
            Etape::Configuration => $this->etapeConfiguration($d),
            Etape::MigrationsNoyau => $this->etapeMigrations($connexion, ['core' => $this->racine.'/migrations/core']),
            Etape::MigrationsModules => $this->etapeMigrationsModules($connexion, $d),
            Etape::Administrateur => $this->etapeAdministrateur($connexion, $d),
            Etape::Parametres => $this->etapeParametres($connexion, $d),
            Etape::Repertoires => $this->etapeRepertoires(),
            Etape::Demo => $this->etapeDemo($d),
            Etape::Controle => $this->etapeControle($connexion, $d),
            Etape::Verrou => $this->etapeVerrou(),
        };
    }

    private function etapeConnexion(Connexion $connexion, DonneesInstallation $d, bool $reprise): ResultatEtape
    {
        try {
            $connexion->pdo();
        } catch (\PDOException $e) {
            throw new InstallationException(self::cleErreurSql($e), $e);
        }
        if (!$reprise && $connexion->tableExiste('utilisateurs')) {
            $nombre = (int) $connexion->pdo()->query("SELECT COUNT(*) FROM utilisateurs WHERE role = 'admin'")->fetchColumn();
            if ($nombre > 0) {
                throw new InstallationException('core.installation.erreurs.base_deja_utilisee');
            }
        }

        return new ResultatEtape(Etape::Connexion, StatutEtape::Faite);
    }

    private function etapeConfiguration(DonneesInstallation $d): ResultatEtape
    {
        $config = [
            'app' => [
                'env' => 'prod',
                'url' => $this->urlBase,
                'cle' => bin2hex(random_bytes(32)),
                'fuseau' => $d->fuseau,
                'langue' => 'fr',
            ],
            'db' => [
                'dsn' => $d->dsn(),
                'utilisateur' => $d->dbUtilisateur,
                'mot_de_passe' => $d->dbMotDePasse,
            ],
        ];
        // Environnement du portail (ADR 0043) : choisi dans l'assistant, jamais présélectionné.
        $config['environnement'] = ['nom' => $d->environnement->value];

        // 0640 : lisible par le groupe du serveur web (et le compte qui lance deploy.sh /
        // bin/console s'il en fait partie), jamais par les autres utilisateurs.
        try {
            FichierConfiguration::ecrire($this->dossierVar.'/'.Config::FICHIER, $config, 'l\'assistant d\'installation', 0o640);
        } catch (\RuntimeException $e) {
            throw new InstallationException('core.installation.erreurs.ecriture', $e);
        }

        return new ResultatEtape(Etape::Configuration, StatutEtape::Faite);
    }

    /** @param array<string, string> $dossiers */
    private function etapeMigrations(Connexion $connexion, array $dossiers): ResultatEtape
    {
        try {
            (new Migrateur($connexion, $dossiers, $this->logger))->appliquer();
        } catch (MigrationException $e) {
            throw new InstallationException('core.installation.erreurs.migration', $e);
        }

        return new ResultatEtape(Etape::MigrationsNoyau, StatutEtape::Faite);
    }

    private function etapeMigrationsModules(Connexion $connexion, DonneesInstallation $d): ResultatEtape
    {
        $dossiers = [];
        foreach ($d->modules as $id) {
            $dossier = $this->modules->module($id)->dossierMigrations();
            if (null !== $dossier) {
                $dossiers[$id] = $dossier;
            }
        }
        if ([] === $dossiers) {
            return new ResultatEtape(Etape::MigrationsModules, StatutEtape::SansObjet, 'core.installation.etapes.aucun_module');
        }
        $this->etapeMigrations($connexion, $dossiers);

        return new ResultatEtape(Etape::MigrationsModules, StatutEtape::Faite);
    }

    private function etapeAdministrateur(Connexion $connexion, DonneesInstallation $d): ResultatEtape
    {
        $connexion->transaction(static function (\PDO $pdo) use ($connexion, $d): void {
            $pdo->prepare(
                'INSERT INTO utilisateurs (identifiant, nom_affiche, mot_de_passe_hash, role, actif) VALUES (:identifiant, :nom, :hash, :role, 1)',
            )->execute([
                'identifiant' => $d->adminIdentifiant,
                'nom' => $d->adminNom,
                'hash' => password_hash($d->adminMotDePasse, PASSWORD_DEFAULT),
                'role' => 'admin',
            ]);
            (new JournalWriter($connexion))->ecrire(null, 'utilisateur', 'creation', [
                'entite_id' => (int) $pdo->lastInsertId(),
                'commentaire' => 'Administrateur créé par l\'installation du portail.',
                'contexte' => ['role' => 'admin'],
            ]);
        });

        return new ResultatEtape(Etape::Administrateur, StatutEtape::Faite);
    }

    private function etapeParametres(Connexion $connexion, DonneesInstallation $d): ResultatEtape
    {
        $valeurs = [
            'portail.nom' => $d->nomPortail,
            'modules.actifs' => $d->modules,
            'app.version_schema' => Kernel::VERSION,
            'public.actif' => false,
        ];
        $requete = $connexion->pdo()->prepare(
            'INSERT INTO parametres (cle, valeur) VALUES (:cle, :valeur) ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)',
        );
        foreach ($valeurs as $cle => $valeur) {
            $requete->execute(['cle' => $cle, 'valeur' => json_encode($valeur, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
        }
        // État des modules installés (table `modules`, docs/specifications/modules.md §10).
        $etat = $connexion->pdo()->prepare(
            'INSERT INTO modules (id, version_installee, installe_le, active_le) VALUES (:id, :v, NOW(), NOW()) '
            .'ON DUPLICATE KEY UPDATE version_installee = VALUES(version_installee)',
        );
        foreach ($d->modules as $id) {
            $etat->execute(['id' => $id, 'v' => $this->modules->module($id)->version()]);
        }

        return new ResultatEtape(Etape::Parametres, StatutEtape::Faite);
    }

    private function etapeRepertoires(): ResultatEtape
    {
        foreach (['logs', 'cache', 'uploads'] as $sousDossier) {
            $chemin = $this->dossierVar.'/'.$sousDossier;
            if (!is_dir($chemin) && !@mkdir($chemin, 0o750, true) && !is_dir($chemin)) {
                throw new InstallationException('core.installation.erreurs.repertoire');
            }
            if (!is_writable($chemin)) {
                throw new InstallationException('core.installation.erreurs.repertoire');
            }
        }

        return new ResultatEtape(Etape::Repertoires, StatutEtape::Faite);
    }

    private function etapeDemo(DonneesInstallation $d): ResultatEtape
    {
        // La démo est chargée juste après le verrou, par un noyau complet (DemoApresInstallation) :
        // elle passe par les services des modules et crée ses comptes au nom de l'administrateur.
        return new ResultatEtape(
            Etape::Demo,
            StatutEtape::SansObjet,
            $d->demo ? 'core.installation.etapes.demo_apres' : 'core.installation.etapes.demo_non_demandee',
        );
    }

    private function etapeControle(Connexion $connexion, DonneesInstallation $d): ResultatEtape
    {
        foreach (['migrations', 'parametres', 'utilisateurs'] as $table) {
            if (!$connexion->tableExiste($table)) {
                throw new InstallationException('core.installation.erreurs.controle');
            }
        }
        $requete = $connexion->pdo()->prepare("SELECT mot_de_passe_hash FROM utilisateurs WHERE identifiant = :identifiant AND role = 'admin' AND actif = 1");
        $requete->execute(['identifiant' => $d->adminIdentifiant]);
        $hash = $requete->fetchColumn();
        if (!\is_string($hash) || !password_verify($d->adminMotDePasse, $hash)) {
            throw new InstallationException('core.installation.erreurs.controle');
        }
        $config = Config::charger($this->dossierVar, []);
        if ($config->chaine('db.dsn') !== $d->dsn()) {
            throw new InstallationException('core.installation.erreurs.controle');
        }

        return new ResultatEtape(Etape::Controle, StatutEtape::Faite);
    }

    private function etapeVerrou(): ResultatEtape
    {
        $contenu = json_encode(['installe_le' => gmdate('c'), 'version' => Kernel::VERSION], JSON_THROW_ON_ERROR)."\n";
        $this->ecrireAtomique($this->dossierVar.'/'.Config::VERROU, $contenu, 0o640);
        @unlink($this->dossierVar.'/'.self::FICHIER_PROGRESSION);

        return new ResultatEtape(Etape::Verrou, StatutEtape::Faite);
    }

    /** @return list<string> étapes déjà faites, si la progression correspond aux mêmes base et administrateur */
    private function lireProgression(string $empreinte): array
    {
        $fichier = $this->dossierVar.'/'.self::FICHIER_PROGRESSION;
        if (!is_file($fichier)) {
            return [];
        }
        $donnees = json_decode((string) file_get_contents($fichier), true);
        if (!\is_array($donnees) || ($donnees['empreinte'] ?? null) !== $empreinte || !\is_array($donnees['faites'] ?? null)) {
            // Autre base ou autre administrateur : on repart de zéro (et la garde s'applique).
            @unlink($fichier);

            return [];
        }

        return array_values(array_filter($donnees['faites'], 'is_string'));
    }

    /** @param list<string> $faites */
    private function ecrireProgression(string $empreinte, array $faites): void
    {
        $this->ecrireAtomique(
            $this->dossierVar.'/'.self::FICHIER_PROGRESSION,
            json_encode(['empreinte' => $empreinte, 'faites' => array_values(array_unique($faites))], JSON_THROW_ON_ERROR),
            0o600,
        );
    }

    private function ecrireAtomique(string $fichier, string $contenu, int $droits): void
    {
        $temporaire = $fichier.'.'.bin2hex(random_bytes(4)).'.tmp';
        if (false === @file_put_contents($temporaire, $contenu, LOCK_EX)) {
            throw new InstallationException('core.installation.erreurs.ecriture');
        }
        @chmod($temporaire, $droits);
        if (!@rename($temporaire, $fichier)) {
            @unlink($temporaire);
            throw new InstallationException('core.installation.erreurs.ecriture');
        }
    }
}
