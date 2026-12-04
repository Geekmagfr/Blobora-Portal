<?php

declare(strict_types=1);

namespace Blobora\Core\Kernel\Console;

use Blobora\Core\Domain\Courriel\Courriel;
use Blobora\Core\Domain\Environnement\EnvironnementPortail;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\EtatModulesDepot;
use Blobora\Core\Infrastructure\Persistence\Migrateur;
use Blobora\Core\Infrastructure\Persistence\MigrationException;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;
use Blobora\Core\Install\DemoApresInstallation;
use Blobora\Core\Install\DonneesInstallation;
use Blobora\Core\Install\FichierConfiguration;
use Blobora\Core\Install\Installateur;
use Blobora\Core\Install\ResultatEtape;
use Blobora\Core\Kernel\Environnement;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Module\VerificateurModules;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Core\Service\GestionDemo;
use Blobora\Core\Service\GestionEnvironnement;
use Blobora\Core\Service\GestionModules;
use Blobora\Core\Service\OperationRefusee;

/**
 * Console d'administration (développement, VPS, CI). Volontairement minimale :
 * pas de dépendance à symfony/console tant que les besoins restent simples.
 * Les modules pourront y ajouter leurs commandes en phase 5.
 */
final class Console
{
    /** @var resource */
    private $sortie;

    /** @var resource */
    private $erreur;

    /** @var resource */
    private $entree;

    /**
     * @param resource|null $sortie
     * @param resource|null $erreur
     * @param resource|null $entree
     */
    public function __construct(private readonly Kernel $kernel, $sortie = null, $erreur = null, $entree = null)
    {
        $this->sortie = $sortie ?? STDOUT;
        $this->erreur = $erreur ?? STDERR;
        $this->entree = $entree ?? STDIN;
    }

    /** @param list<string> $arguments argv sans le nom du script */
    public function executer(array $arguments): int
    {
        $commande = $arguments[0] ?? 'aide';

        return match ($commande) {
            'install' => $this->installer(self::options(\array_slice($arguments, 1))),
            'migrate', 'migrations:appliquer' => $this->migrer(),
            'migrations:etat' => $this->etatMigrations(),
            'environnement:declarer' => $this->declarerEnvironnement(\array_slice($arguments, 1)),
            'taches' => $this->taches(self::options(\array_slice($arguments, 1))),
            'modules' => $this->listerModules(),
            'modules:verifier' => $this->verifierModules(),
            'modules:activer' => $this->changerModule((string) ($arguments[1] ?? ''), true),
            'modules:desactiver' => $this->changerModule((string) ($arguments[1] ?? ''), false),
            'version' => $this->ecrire('Blobora '.Kernel::VERSION),
            'demo:charger' => $this->chargerDemo(self::options(\array_slice($arguments, 1))),
            'demo:supprimer' => $this->supprimerDemo(self::options(\array_slice($arguments, 1))),
            'aide', 'help', '--help', '-h' => $this->aide(),
            default => $this->commandeDeModule($commande, \array_slice($arguments, 1)),
        };
    }

    /** @return array<string, CommandeInterface> commandes des modules actifs, par nom */
    private function commandesDesModules(): array
    {
        if (!$this->kernel->config()->estInstallee()) {
            return [];
        }
        $commandes = [];
        try {
            $this->kernel->demarrer();
            foreach ($this->kernel->modules()->actifs() as $module) {
                foreach ($module->commandes($this->kernel->conteneur()) as $commande) {
                    if (str_starts_with($commande->nom(), $module->id().':')) {
                        $commandes[$commande->nom()] = $commande;
                    }
                }
            }
        } catch (\Throwable) {
            // Base injoignable : seules les commandes du noyau sont proposées.
            return [];
        }

        return $commandes;
    }

    /** @param list<string> $arguments */
    private function commandeDeModule(string $nom, array $arguments): int
    {
        $commande = $this->commandesDesModules()[$nom] ?? null;
        if (null === $commande) {
            return $this->inconnue($nom);
        }

        return $commande->executer($arguments, function (string $ligne): void {
            $this->ecrire($ligne);
        });
    }

    /**
     * Installation en ligne de commande (développement, CI). Base de données :
     * celle de la configuration courante (variables PORTAIL_DB_* ou var/config.php).
     * Mot de passe administrateur : variable PORTAIL_ADMIN_MOT_DE_PASSE, sinon
     * première ligne de l'entrée standard (jamais en argument : il serait visible
     * dans la liste des processus et l'historique du shell).
     *
     * @param array<string, string|true> $options
     */
    private function installer(array $options): int
    {
        if ($this->kernel->config()->estInstallee()) {
            return $this->echec('Le portail est déjà installé (var/installed.lock présent).');
        }
        $admin = $options['admin'] ?? null;
        if (!\is_string($admin)) {
            return $this->echec('Usage : bin/console install --admin <identifiant> --environnement <production|preproduction|recette|qualification|developpement> [--nom "Nom du portail"] [--modules stock,…] [--fuseau Europe/Paris] [--demo]');
        }
        $config = $this->kernel->config();
        if ('' === $config->chaine('db.dsn')) {
            return $this->echec('Aucune base configurée : définissez PORTAIL_DB_DSN, PORTAIL_DB_UTILISATEUR et PORTAIL_DB_MOT_DE_PASSE.');
        }
        $motDePasse = (string) getenv('PORTAIL_ADMIN_MOT_DE_PASSE');
        if ('' === $motDePasse) {
            fwrite($this->sortie, 'Mot de passe administrateur : ');
            $motDePasse = rtrim((string) fgets($this->entree), "\r\n");
        }
        $modules = \is_string($options['modules'] ?? null) ? array_values(array_filter(array_map('trim', explode(',', $options['modules'])))) : [];

        $saisie = DonneesInstallation::champsDepuisDsn($config->chaine('db.dsn')) + [
            'db_utilisateur' => $config->chaine('db.utilisateur'),
            'db_mot_de_passe' => $config->chaine('db.mot_de_passe'),
            // --association : ancien nom de l'option (avant Blobora), toujours accepté.
            'nom_portail' => \is_string($options['nom'] ?? $options['association'] ?? null) ? (string) ($options['nom'] ?? $options['association']) : 'Mon portail',
            'fuseau' => \is_string($options['fuseau'] ?? null) ? $options['fuseau'] : 'Europe/Paris',
            'admin_identifiant' => $admin,
            'admin_mot_de_passe' => $motDePasse,
            'admin_confirmation' => $motDePasse,
            'modules' => $modules,
            'demo' => isset($options['demo']) ? '1' : '0',
            // Environnement du portail (ADR 0043) : --environnement, sinon PORTAIL_ENVIRONNEMENT,
            // sinon « developpement » pour une installation en mode dev (docker compose).
            'environnement' => \is_string($options['environnement'] ?? null) ? $options['environnement']
                : ('' !== $config->chaine('environnement.nom') ? $config->chaine('environnement.nom')
                    : (Environnement::Developpement === $config->environnement() ? 'developpement' : '')),
        ];
        $registre = $this->kernel->modules();
        [$donnees, $erreurs] = DonneesInstallation::valider($saisie, array_keys($registre->disponibles()));
        $traducteur = $this->kernel->conteneur()->get(Traducteur::class);
        if (null === $donnees) {
            foreach ($erreurs as $champ => $cle) {
                $this->echec(sprintf('%s : %s', $champ, $traducteur->t($cle, ['minimum' => DonneesInstallation::MOT_DE_PASSE_MINIMUM])));
            }

            return 1;
        }

        $installateur = new Installateur($this->kernel->racine(), $registre, null, $config->chaine('app.url'));
        $resultats = $installateur->installer($donnees, function (ResultatEtape $r) use ($traducteur): void {
            $this->ecrire(sprintf(
                '  [%s] %s%s',
                $traducteur->t('core.installation.etapes.statuts.'.$r->statut->value),
                $traducteur->t('core.installation.etapes.'.$r->etape->value),
                null === $r->message ? '' : ' — '.$traducteur->t($r->message),
            ));
        });
        if (!Installateur::reussie($resultats)) {
            return $this->echec('Installation interrompue : corrigez la cause puis relancez la même commande (les étapes réussies ne seront pas refaites).');
        }

        $this->ecrire('Installation terminée. Administrateur : '.$donnees->adminIdentifiant);
        if ($donnees->demo) {
            [$comptes, $erreur] = DemoApresInstallation::charger($this->kernel->racine(), $registre, $donnees->adminIdentifiant);
            if (null !== $erreur) {
                return $this->echec('Démonstration non chargée : '.$traducteur->t($erreur));
            }
            $this->afficherComptesDemo($comptes);
        }

        return 0;
    }

    /** @param array<string, string|true> $options */
    private function chargerDemo(array $options): int
    {
        $auteur = $this->administrateur($options);
        if (null === $auteur) {
            return $this->echec('Usage : bin/console demo:charger --admin <identifiant d\'un administrateur>');
        }
        try {
            $comptes = $this->kernel->conteneur()->get(GestionDemo::class)->charger($auteur);
        } catch (OperationRefusee $e) {
            return $this->echec($this->kernel->conteneur()->get(Traducteur::class)->t($e->cleMessage));
        }
        $this->ecrire('Démonstration chargée.');
        $this->afficherComptesDemo($comptes);

        return 0;
    }

    /** @param array<string, string|true> $options */
    private function supprimerDemo(array $options): int
    {
        $auteur = $this->administrateur($options);
        if (null === $auteur || $auteur->estDemo) {
            return $this->echec('Usage : bin/console demo:supprimer --admin <identifiant d\'un administrateur réel>');
        }
        $demo = $this->kernel->conteneur()->get(GestionDemo::class);
        $traducteur = $this->kernel->conteneur()->get(Traducteur::class);
        try {
            $bilan = $demo->supprimer($auteur);
        } catch (OperationRefusee $e) {
            $this->echec($traducteur->t($e->cleMessage));
            foreach ($demo->liens() as $lien) {
                $this->echec('  - '.$traducteur->t($lien['cle'], ['nombre' => $lien['nombre']]));
            }

            return 1;
        }

        return $this->ecrire(sprintf('Démonstration supprimée (%d comptes de démo anonymisés, %d tiers supprimés).', $bilan['comptes'], $bilan['tiers']));
    }

    /** @param array<string, string|true> $options */
    private function administrateur(array $options): ?Utilisateur
    {
        if (!$this->kernel->config()->estInstallee() || !\is_string($options['admin'] ?? null)) {
            return null;
        }
        $utilisateur = $this->kernel->conteneur()->get(UtilisateurDepot::class)->avecEmpreinte($options['admin'])[0] ?? null;

        return null !== $utilisateur && $utilisateur->estAdministrateur() && $utilisateur->actif ? $utilisateur : null;
    }

    /** @param list<array{identifiant: string, mot_de_passe: string, role: string}> $comptes */
    private function afficherComptesDemo(array $comptes): void
    {
        $this->ecrire('Comptes de démonstration (mots de passe affichés une seule fois) :');
        foreach ($comptes as $compte) {
            $this->ecrire(sprintf('  %-14s %-20s %s', $compte['role'], $compte['identifiant'], $compte['mot_de_passe']));
        }
    }

    /**
     * --cle=valeur, --cle valeur, --drapeau.
     *
     * @param list<string> $arguments
     *
     * @return array<string, string|true>
     */
    public static function options(array $arguments): array
    {
        $options = [];
        for ($i = 0, $n = \count($arguments); $i < $n; ++$i) {
            if (1 !== preg_match('/^--([a-z][a-z0-9-]*)(?:=(.*))?$/', $arguments[$i], $m)) {
                continue;
            }
            if (isset($m[2])) {
                $options[$m[1]] = $m[2];
            } elseif (isset($arguments[$i + 1]) && !str_starts_with($arguments[$i + 1], '--')) {
                $options[$m[1]] = $arguments[++$i];
            } else {
                $options[$m[1]] = true;
            }
        }

        return $options;
    }

    private function migrer(): int
    {
        if (!$this->kernel->config()->estInstallee()) {
            return $this->echec('Portail non installé : var/config.php absent (ou PORTAIL_INSTALLEE non défini).');
        }
        $migrateur = $this->kernel->conteneur()->get(Migrateur::class);
        try {
            $faites = $migrateur->appliquer(function ($migration, int $duree): void {
                $this->ecrire(sprintf('  ✓ %s (%d ms)', $migration->libelle(), $duree));
            });
        } catch (MigrationException $e) {
            $this->echec($e->getMessage());

            return $this->echec($e->conseilReprise());
        }
        foreach ($this->kernel->conteneur()->get(EtatModulesDepot::class)->synchroniserVersions($this->kernel->modules(), null) as $id => [$ancienne, $nouvelle]) {
            $this->ecrire(sprintf('  Module %s : version %s → %s', $id, $ancienne ?? '?', $nouvelle));
        }
        if ([] === $faites) {
            return $this->ecrire('Aucune migration en attente : la base est à jour.');
        }

        return $this->ecrire(sprintf('%d migration(s) appliquée(s).', \count($faites)));
    }

    /**
     * Tâches planifiées : à lancer par le cron du serveur (INSTALLATION.md §8).
     *
     * @param array<string, string|true> $options
     */
    private function taches(array $options): int
    {
        if (!$this->kernel->config()->estInstallee()) {
            return $this->echec('Portail non installé.');
        }
        $resultats = $this->kernel->conteneur()->get(\Blobora\Core\Taches\Planificateur::class)->executer('cron', isset($options['toutes']));
        if (null === $resultats) {
            return $this->ecrire('Une exécution est déjà en cours : rien à faire.');
        }
        $erreurs = 0;
        foreach ($resultats as $resultat) {
            if ('pas_due' === $resultat['statut'] && !isset($options['verbeux'])) {
                continue;
            }
            $erreurs += 'erreur' === $resultat['statut'] ? 1 : 0;
            $this->ecrire(sprintf('  [%s] %s %s', $resultat['statut'], $resultat['nom'], $resultat['rapport']));
        }

        return $erreurs > 0 ? 1 : 0;
    }

    /**
     * Déclare l'environnement du portail dans var/config.php (environnements.md §3.1, ADR 0043).
     *
     * @param list<string> $arguments
     */
    private function declarerEnvironnement(array $arguments): int
    {
        $usage = 'Usage : bin/console environnement:declarer <production|preproduction|recette|qualification|developpement> [--courriel-controle adresse] [--forcer]';
        if (!$this->kernel->config()->estInstallee()) {
            return $this->echec('Portail non installé : var/config.php absent.');
        }
        $nom = $arguments[0] ?? '';
        $environnement = EnvironnementPortail::tryFrom($nom);
        if (null === $environnement) {
            return $this->echec('' === $nom ? $usage : sprintf('Environnement inconnu : « %s ». %s', $nom, $usage));
        }
        $options = self::options(\array_slice($arguments, 1));
        $controle = \is_string($options['courriel-controle'] ?? null) ? trim($options['courriel-controle']) : null;
        if (null !== $controle && !Courriel::adresseValide($controle)) {
            return $this->echec('Adresse de contrôle invalide : '.$controle);
        }
        if ($environnement->estProduction()) {
            $controle = null;
        }
        $forcer = isset($options['forcer']);
        $dossierVar = $this->kernel->racine().'/var';
        if (!$forcer && FichierConfiguration::environnementEcrit($dossierVar)) {
            return $this->echec('L\'environnement est déjà déclaré dans var/config.php. Ajoutez --forcer pour le remplacer.');
        }
        try {
            $this->kernel->conteneur()->get(GestionEnvironnement::class)->declarer($environnement, $controle, null, 'console', $forcer);
        } catch (\RuntimeException $e) {
            $this->echec($e->getMessage());

            return $this->echec('Ajoutez vous-même cette ligne dans var/config.php : '.FichierConfiguration::ligne($environnement, $controle));
        }
        $traducteur = $this->kernel->conteneur()->get(Traducteur::class);

        return $this->ecrire(sprintf(
            'Environnement déclaré : %s.%s Copie de l\'ancienne configuration : var/%s',
            $traducteur->t($environnement->libelle()),
            null === $controle ? '' : ' Courriels redirigés vers '.$controle.'.',
            FichierConfiguration::COPIE_AVANT_ENVIRONNEMENT,
        ));
    }

    private function etatMigrations(): int
    {
        if (!$this->kernel->config()->estInstallee()) {
            return $this->echec('Portail non installé.');
        }
        $migrateur = $this->kernel->conteneur()->get(Migrateur::class);
        $appliquees = $migrateur->appliquees();
        foreach ($migrateur->disponibles() as $migration) {
            $faite = in_array($migration->version, $appliquees[$migration->composant] ?? [], true);
            $this->ecrire(sprintf('  [%s] %s', $faite ? 'x' : ' ', $migration->libelle()));
        }

        return $this->ecrire(sprintf('%d migration(s) en attente.', \count($migrateur->enAttente())));
    }

    private function listerModules(): int
    {
        $registre = $this->kernel->modules();
        foreach ($registre->disponibles() as $id => $module) {
            $this->ecrire(sprintf('  [%s] %s %s', $registre->estActif($id) ? 'actif' : '     ', $id, $module->version()));
        }
        foreach ($this->kernel->modulesRefuses() as $id => $raison) {
            $this->ecrire(sprintf('  [refusé] %s : %s', $id, $raison));
        }
        if ([] === $registre->disponibles()) {
            $this->ecrire('  Aucun module installé.');
        }

        return 0;
    }

    /** Contrôle des manifestes, icônes et contrats des modules (CI ; docs/specifications/modules.md §11). */
    private function verifierModules(): int
    {
        $racine = $this->kernel->racine();
        // Chaque module officiel porte ses traductions dans son dossier (ADR 0041).
        $traducteur = new Traducteur($racine.'/translations', 'fr', Traducteur::dossiersModules($racine.'/src/Modules'));
        $resultat = (new VerificateurModules($racine, $traducteur))->verifier();
        foreach ($resultat['erreurs'] as $erreur) {
            $this->echec('  ✗ '.$erreur);
        }
        if ([] !== $resultat['erreurs']) {
            return $this->echec(sprintf('%d erreur(s) dans les modules.', \count($resultat['erreurs'])));
        }

        return $this->ecrire(sprintf('Modules conformes : %d manifeste(s) vérifié(s).', $resultat['controles']));
    }

    /** Active ou désactive un module ; l'activation est suivie de « migrate » si nécessaire. */
    private function changerModule(string $id, bool $activer): int
    {
        $registre = $this->kernel->modules();
        if (!isset($registre->disponibles()[$id])) {
            return $this->echec(sprintf('Module inconnu : "%s". Voir : bin/console modules', $id));
        }
        $ids = $registre->idsActifs();
        $ids = $activer ? [...$ids, $id] : array_values(array_diff($ids, [$id]));
        try {
            $nouveaux = $this->kernel->conteneur()->get(GestionModules::class)->definirActifs($ids, null);
        } catch (OperationRefusee $e) {
            return $this->echec($this->kernel->conteneur()->get(Traducteur::class)->t($e->cleMessage));
        }
        $this->ecrire(sprintf('Module %s %s.', $id, $activer ? 'activé' : 'désactivé'));
        if ([] !== $nouveaux) {
            $this->ecrire('Appliquez maintenant ses migrations : bin/console migrate');
        }

        return 0;
    }

    private function aide(): int
    {
        $this->ecrire(<<<'TXT'
            Usage : bin/console <commande>

              install --admin <identifiant> --environnement <nom> [--nom "Nom du portail"] [--modules a,b] [--fuseau Zone] [--demo]
                                 Installe le portail sur la base configurée (PORTAIL_DB_*)
                                 Mot de passe : PORTAIL_ADMIN_MOT_DE_PASSE ou entrée standard
                                 Environnement : production, preproduction, recette, qualification, developpement
              environnement:declarer <nom> [--courriel-controle adresse] [--forcer]
                                 Déclare l'environnement du portail dans var/config.php
              modules:activer <id> | modules:desactiver <id>
                                 Active ou désactive un module (puis : migrate)
              migrate            Applique les migrations en attente (noyau puis modules actifs)
              demo:charger --admin <identifiant>
                                 Charge les données de démonstration (base sans donnée réelle)
              demo:supprimer --admin <identifiant>
                                 Supprime les données de démonstration (seulement elles)
              taches [--toutes] [--verbeux]
                                 Exécute les tâches planifiées dues (cron du serveur, toutes les heures)
              migrations:etat    Liste les migrations et leur état
              modules            Liste les modules disponibles et actifs
              modules:verifier   Contrôle les manifestes module.json, icônes et contrats (CI)
              version            Affiche la version du portail
              aide               Affiche cette aide
            TXT);
        foreach ($this->commandesDesModules() as $commande) {
            $this->ecrire(sprintf('  %-18s %s', $commande->nom(), $commande->description()));
        }

        return 0;
    }

    private function inconnue(string $commande): int
    {
        $this->echec(sprintf('Commande inconnue : "%s".', $commande));
        $this->aide();

        return 2;
    }

    private function ecrire(string $ligne): int
    {
        fwrite($this->sortie, $ligne."\n");

        return 0;
    }

    private function echec(string $ligne): int
    {
        fwrite($this->erreur, $ligne."\n");

        return 1;
    }
}
