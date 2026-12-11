<?php

declare(strict_types=1);

namespace Blobora\Modules\Git\Infrastructure;

/**
 * Configuration d'exploitation du module Git.
 *
 * Le fichier PHP est fourni par l'administrateur système, hors de la racine Web.
 * Aucune valeur de cette configuration ne provient d'une requête HTTP.
 */
final class ConfigurationGit
{
    /**
     * @param list<string> $racinesAutorisees
     * @param array<string, string> $depots id logique => chemin canonique
     * @param array{timeout_seconds: int, max_stdout_bytes: int, max_stderr_bytes: int, max_history_entries: int, max_diff_files: int} $execution
     * @param list<string> $proprietairesAcceptes ids des dépôts dont le propriétaire système peut différer du compte PHP
     */
    private function __construct(
        private readonly string $binaireGit,
        private readonly array $racinesAutorisees,
        private readonly array $depots,
        private readonly array $execution,
        private readonly array $proprietairesAcceptes = [],
    ) {
    }

    /** Charge le fichier indiqué par BLOBORA_GIT_CONFIG. */
    public static function charger(): self
    {
        $fichier = getenv('BLOBORA_GIT_CONFIG');
        if (!\is_string($fichier) || '' === $fichier || !str_starts_with($fichier, '/')) {
            throw new \RuntimeException('Configuration du module Git absente ou chemin non absolu.');
        }
        if (is_link($fichier)) {
            throw new \RuntimeException('Le fichier de configuration Git ne peut pas être un lien symbolique.');
        }
        $reel = realpath($fichier);
        if (false === $reel || !is_file($reel) || !is_readable($reel)) {
            throw new \RuntimeException('Fichier de configuration Git inaccessible.');
        }

        $documentRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath((string) $_SERVER['DOCUMENT_ROOT']) : false;
        if (false !== $documentRoot && self::estDans($reel, $documentRoot)) {
            throw new \RuntimeException('Le fichier de configuration Git doit être situé hors de la racine Web.');
        }

        $permissions = fileperms($reel);
        if (false === $permissions || 0 !== ($permissions & 0o022)) {
            throw new \RuntimeException('Le fichier de configuration Git doit être protégé contre l’écriture du groupe et des autres utilisateurs.');
        }

        // Fichier de confiance, administré hors du portail. Il retourne un tableau PHP.
        $valeurs = require $reel;
        if (!\is_array($valeurs)) {
            throw new \RuntimeException('Le fichier de configuration Git doit retourner un tableau.');
        }

        return self::depuisTableau($valeurs);
    }

    /** @param array<string, mixed> $valeurs */
    public static function depuisTableau(array $valeurs): self
    {
        $binaire = $valeurs['git_binary'] ?? null;
        if (!\is_string($binaire) || !str_starts_with($binaire, '/') || is_link($binaire)) {
            throw new \InvalidArgumentException('git_binary doit être un chemin absolu de confiance.');
        }
        $binaireReel = realpath($binaire);
        if (false === $binaireReel || !is_file($binaireReel) || !is_executable($binaireReel)) {
            throw new \InvalidArgumentException('Le binaire Git configuré est absent ou non exécutable.');
        }

        $racines = $valeurs['allowed_roots'] ?? null;
        if (!\is_array($racines) || [] === $racines) {
            throw new \InvalidArgumentException('allowed_roots doit contenir au moins une racine.');
        }
        $racinesReelles = [];
        foreach ($racines as $racine) {
            if (!\is_string($racine) || !str_starts_with($racine, '/') || is_link($racine)) {
                throw new \InvalidArgumentException('Chaque racine autorisée doit être absolue et sans lien symbolique.');
            }
            $reel = realpath($racine);
            if (false === $reel || !is_dir($reel)) {
                throw new \InvalidArgumentException('Une racine autorisée est absente ou inaccessible.');
            }
            $racinesReelles[] = rtrim($reel, '/') ?: '/';
        }

        $depots = $valeurs['repositories'] ?? null;
        if (!\is_array($depots)) {
            throw new \InvalidArgumentException('repositories doit être une table d’identifiants logiques.');
        }
        $depotsValides = [];
        $proprietairesAcceptes = [];
        foreach ($depots as $id => $entree) {
            if (!\is_string($id) || 1 !== preg_match('/^[a-z][a-z0-9_-]{1,63}$/', $id)
                || !\is_array($entree) || !\is_string($entree['path'] ?? null)) {
                throw new \InvalidArgumentException('Entrée de dépôt invalide dans la configuration Git.');
            }
            $chemin = $entree['path'];
            if (!str_starts_with($chemin, '/') || is_link($chemin)) {
                throw new \InvalidArgumentException('Les chemins de dépôts doivent être absolus et sans lien symbolique.');
            }
            $reel = realpath($chemin);
            if (false === $reel || !is_dir($reel)) {
                throw new \InvalidArgumentException('Un dépôt configuré est absent ou inaccessible.');
            }
            if (!self::dansUneRacine($reel, $racinesReelles)) {
                throw new \InvalidArgumentException('Un dépôt configuré sort des racines autorisées.');
            }
            foreach ($racinesReelles as $racineAutorisee) {
                if (self::estDans($reel, $racineAutorisee) && self::contientLienDepuis($reel, $racineAutorisee)) {
                    throw new \InvalidArgumentException('Le chemin du dépôt contient un lien symbolique sous une racine autorisée.');
                }
            }
            $depotsValides[$id] = $reel;
            $accepte = $entree['accept_foreign_owner'] ?? false;
            if (!\is_bool($accepte)) {
                throw new \InvalidArgumentException('accept_foreign_owner doit être un booléen.');
            }
            if ($accepte) {
                $proprietairesAcceptes[] = $id;
            }
        }

        $limites = $valeurs['execution'] ?? [];
        if (!\is_array($limites)) {
            throw new \InvalidArgumentException('execution doit être une table de limites.');
        }
        $execution = [
            'timeout_seconds' => self::limite($limites, 'timeout_seconds', 10, 1, 60),
            'max_stdout_bytes' => self::limite($limites, 'max_stdout_bytes', 262144, 1024, 1048576),
            'max_stderr_bytes' => self::limite($limites, 'max_stderr_bytes', 16384, 1024, 262144),
            'max_history_entries' => self::limite($limites, 'max_history_entries', 100, 1, 500),
            'max_diff_files' => self::limite($limites, 'max_diff_files', 100, 1, 500),
        ];

        return new self($binaireReel, $racinesReelles, $depotsValides, $execution, $proprietairesAcceptes);
    }

    public function binaireGit(): string
    {
        return $this->binaireGit;
    }

    /** @return list<string> */
    public function racinesAutorisees(): array
    {
        return $this->racinesAutorisees;
    }

    /** @return array<string, string> */
    public function depots(): array
    {
        return $this->depots;
    }

    public function cheminDepot(string $id): string
    {
        return $this->depots[$id] ?? throw new \InvalidArgumentException('Dépôt inconnu.');
    }

    /**
     * L'exploitant a-t-il accepté que ce dépôt appartienne à un autre compte système ?
     *
     * Git refuse par défaut un dépôt dont le propriétaire diffère de l'utilisateur
     * du processus (« dubious ownership »), parce que la configuration d'un tel
     * dépôt peut lancer des programmes. Cette acceptation est explicite, par dépôt.
     */
    public function accepteAutreProprietaire(string $id): bool
    {
        return \in_array($id, $this->proprietairesAcceptes, true);
    }

    /** @return array{timeout_seconds: int, max_stdout_bytes: int, max_stderr_bytes: int, max_history_entries: int, max_diff_files: int} */
    public function execution(): array
    {
        return $this->execution;
    }

    /** @param array<string, mixed> $limites */
    private static function limite(array $limites, string $cle, int $defaut, int $minimum, int $maximum): int
    {
        $valeur = $limites[$cle] ?? $defaut;
        if (!\is_int($valeur) || $valeur < $minimum || $valeur > $maximum) {
            throw new \InvalidArgumentException(sprintf('Limite d’exécution invalide : %s.', $cle));
        }

        return $valeur;
    }

    /** @param list<string> $racines */
    private static function dansUneRacine(string $chemin, array $racines): bool
    {
        foreach ($racines as $racine) {
            if (self::estDans($chemin, $racine)) {
                return true;
            }
        }

        return false;
    }

    private static function estDans(string $chemin, string $racine): bool
    {
        $racine = rtrim($racine, '/') ?: '/';

        return $chemin === $racine || str_starts_with($chemin, '/' === $racine ? '/' : $racine.'/');
    }

    private static function contientLienDepuis(string $chemin, string $racine): bool
    {
        if ($chemin === $racine) {
            return false;
        }
        $prefixe = rtrim($racine, '/') ?: '/';
        $relatif = ltrim(substr($chemin, \strlen($prefixe)), '/');
        $courant = $prefixe;
        foreach (explode('/', $relatif) as $segment) {
            if ('' === $segment) {
                continue;
            }
            $courant = '/' === $courant ? $courant.$segment : $courant.'/'.$segment;
            if (is_link($courant)) {
                return true;
            }
        }

        return false;
    }
}
