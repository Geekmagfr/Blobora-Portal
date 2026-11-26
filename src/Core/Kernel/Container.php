<?php

declare(strict_types=1);

namespace PortailAsso\Core\Kernel;

/**
 * Conteneur de services minimal : fabriques explicites + autowiring par
 * réflexion pour les classes concrètes dont le constructeur ne demande que
 * des services connus. Suffisant pour le projet ; pas de dépendance externe.
 */
final class Container
{
    /** @var array<string, callable(self): object> */
    private array $fabriques = [];

    /** @var array<string, object> */
    private array $instances = [];

    /** @var array<string, true> */
    private array $enCours = [];

    public function __construct()
    {
        // Le conteneur se fournit lui-même (widgets, tâches et références des modules en ont besoin).
        $this->instances[self::class] = $this;
    }

    /**
     * @template T of object
     *
     * @param class-string<T>|string $id
     * @param callable(self): T $fabrique
     */
    public function definir(string $id, callable $fabrique): void
    {
        $this->fabriques[$id] = $fabrique;
        unset($this->instances[$id]);
    }

    public function instance(string $id, object $objet): void
    {
        $this->instances[$id] = $objet;
    }

    /** Le service a-t-il déjà été construit pendant cette requête ? */
    public function estConstruit(string $id): bool
    {
        return isset($this->instances[$id]);
    }

    public function a(string $id): bool
    {
        return isset($this->instances[$id]) || isset($this->fabriques[$id]) || (class_exists($id) && $this->estAutowirable($id));
    }

    /**
     * @template T of object
     *
     * @param class-string<T>|string $id
     *
     * @return ($id is class-string<T> ? T : object)
     */
    public function get(string $id): object
    {
        if (isset($this->instances[$id])) {
            /** @var T $instance */
            $instance = $this->instances[$id];

            return $instance;
        }
        if (isset($this->enCours[$id])) {
            throw new \LogicException(sprintf('Dépendance circulaire détectée pour "%s".', $id));
        }
        $this->enCours[$id] = true;
        try {
            if (isset($this->fabriques[$id])) {
                $objet = ($this->fabriques[$id])($this);
            } elseif (class_exists($id)) {
                $objet = $this->construire($id);
            } else {
                throw new \RuntimeException(sprintf('Service "%s" inconnu.', $id));
            }
        } finally {
            unset($this->enCours[$id]);
        }
        $this->instances[$id] = $objet;

        /** @var T $objet */
        return $objet;
    }

    /** @param class-string $classe */
    private function estAutowirable(string $classe): bool
    {
        $reflexion = new \ReflectionClass($classe);

        return $reflexion->isInstantiable();
    }

    /** @param class-string $classe */
    private function construire(string $classe): object
    {
        $reflexion = new \ReflectionClass($classe);
        if (!$reflexion->isInstantiable()) {
            throw new \RuntimeException(sprintf('"%s" n\'est pas instanciable.', $classe));
        }
        $constructeur = $reflexion->getConstructor();
        if (null === $constructeur) {
            return new $classe();
        }
        $arguments = [];
        foreach ($constructeur->getParameters() as $parametre) {
            $type = $parametre->getType();
            if ($type instanceof \ReflectionNamedType && !$type->isBuiltin()) {
                $arguments[] = $this->get($type->getName());
                continue;
            }
            if ($parametre->isDefaultValueAvailable()) {
                $arguments[] = $parametre->getDefaultValue();
                continue;
            }
            throw new \RuntimeException(sprintf(
                'Impossible de construire "%s" : le paramètre "$%s" n\'est pas résolvable automatiquement.',
                $classe,
                $parametre->getName(),
            ));
        }

        return $reflexion->newInstanceArgs($arguments);
    }
}
