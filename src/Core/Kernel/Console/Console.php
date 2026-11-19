<?php

declare(strict_types=1);

namespace PortailAsso\Core\Kernel\Console;

use PortailAsso\Core\Infrastructure\Persistence\Migrateur;
use PortailAsso\Core\Infrastructure\Persistence\MigrationException;
use PortailAsso\Core\Kernel\Kernel;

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

    /**
     * @param resource|null $sortie
     * @param resource|null $erreur
     */
    public function __construct(private readonly Kernel $kernel, $sortie = null, $erreur = null)
    {
        $this->sortie = $sortie ?? STDOUT;
        $this->erreur = $erreur ?? STDERR;
    }

    /** @param list<string> $arguments argv sans le nom du script */
    public function executer(array $arguments): int
    {
        $commande = $arguments[0] ?? 'aide';

        return match ($commande) {
            'migrate', 'migrations:appliquer' => $this->migrer(),
            'migrations:etat' => $this->etatMigrations(),
            'modules' => $this->listerModules(),
            'version' => $this->ecrire('portail-asso '.Kernel::VERSION),
            'aide', 'help', '--help', '-h' => $this->aide(),
            default => $this->inconnue($commande),
        };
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
        if ([] === $faites) {
            return $this->ecrire('Aucune migration en attente : la base est à jour.');
        }

        return $this->ecrire(sprintf('%d migration(s) appliquée(s).', \count($faites)));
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

    private function aide(): int
    {
        return $this->ecrire(<<<'TXT'
            Usage : bin/console <commande>

              migrate            Applique les migrations en attente (noyau puis modules actifs)
              migrations:etat    Liste les migrations et leur état
              modules            Liste les modules disponibles et actifs
              version            Affiche la version du portail
              aide               Affiche cette aide
            TXT);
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
