<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Aide\Domain;

use PortailAsso\Core\Domain\Securite\Role;

/**
 * Un article d'aide compilé (modules/aide/SPECIFICATION.md §5).
 * Sa clé se déduit de son emplacement : « stock.prets.preter » pour
 * src/Modules/Stock/Aide/fr/prets/preter.md.
 */
final class Article
{
    public const TYPES = ['guide', 'reference'];

    /** Encadrés acceptés dans le corps : « ::: astuce » … « ::: ». */
    public const ENCADRES = ['astuce', 'attention', 'gestionnaires'];

    /**
     * @param list<string> $routes noms de route, ou préfixes terminés par « * » (stock.prets.*)
     * @param list<string> $requiert modules qui doivent être actifs en plus de son composant
     * @param list<string> $motsCles
     * @param list<string> $voirAussi clés d'autres articles
     * @param list<array{encadre: ?string, modules: list<string>, html: string}> $segments
     * @param list<array{id: string, titre: string}> $sommaire titres de niveau 2
     * @param list<string> $liens clés visées par les liens « aide:… » du corps
     * @param list<string> $images fichiers d'images référencés (dossier images/)
     */
    public function __construct(
        public readonly string $cle,
        public readonly string $composant,
        public readonly ?string $rubrique,
        public readonly string $slug,
        public readonly string $titre,
        public readonly string $resume,
        public readonly string $type,
        public readonly int $ordre,
        public readonly Role $roleMin,
        public readonly array $routes,
        public readonly array $requiert,
        public readonly array $motsCles,
        public readonly array $voirAussi,
        public readonly bool $brouillon,
        public readonly array $segments,
        public readonly array $sommaire,
        public readonly array $liens,
        public readonly array $images,
        public readonly string $fichier,
    ) {
    }

    public function url(): string
    {
        return '/aide/'.$this->composant.'/'.(null === $this->rubrique ? '' : $this->rubrique.'/').$this->slug;
    }

    /**
     * Précision de la correspondance avec une route : 0 = aucune ; un nom exact
     * l'emporte sur tout préfixe, un préfixe long sur un préfixe court.
     */
    public function correspondance(string $route): int
    {
        $meilleure = 0;
        foreach ($this->routes as $motif) {
            if ($motif === $route) {
                return 1000;
            }
            if (str_ends_with($motif, '*') && str_starts_with($route, substr($motif, 0, -1))) {
                $meilleure = max($meilleure, \strlen($motif));
            }
        }

        return $meilleure;
    }

    /** @return array<string, mixed> */
    public function versTableau(): array
    {
        return [
            'cle' => $this->cle, 'composant' => $this->composant, 'rubrique' => $this->rubrique, 'slug' => $this->slug,
            'titre' => $this->titre, 'resume' => $this->resume, 'type' => $this->type, 'ordre' => $this->ordre,
            'role_min' => $this->roleMin->value, 'routes' => $this->routes, 'requiert' => $this->requiert,
            'mots_cles' => $this->motsCles, 'voir_aussi' => $this->voirAussi, 'brouillon' => $this->brouillon,
            'segments' => $this->segments, 'sommaire' => $this->sommaire, 'liens' => $this->liens, 'images' => $this->images,
            'fichier' => $this->fichier,
        ];
    }

    /** @param array<string, mixed> $t */
    public static function depuisTableau(array $t): self
    {
        /** @var list<array{encadre: ?string, modules: list<string>, html: string}> $segments */
        $segments = $t['segments'];
        /** @var list<array{id: string, titre: string}> $sommaire */
        $sommaire = $t['sommaire'];

        return new self(
            (string) $t['cle'], (string) $t['composant'], null === $t['rubrique'] ? null : (string) $t['rubrique'], (string) $t['slug'],
            (string) $t['titre'], (string) $t['resume'], (string) $t['type'], (int) $t['ordre'],
            Role::from((string) $t['role_min']), self::liste($t['routes']), self::liste($t['requiert']),
            self::liste($t['mots_cles']), self::liste($t['voir_aussi']), (bool) $t['brouillon'],
            $segments, $sommaire, self::liste($t['liens']), self::liste($t['images']), (string) $t['fichier'],
        );
    }

    /** @return list<string> */
    private static function liste(mixed $valeur): array
    {
        return \is_array($valeur) ? array_values(array_map('strval', $valeur)) : [];
    }
}
