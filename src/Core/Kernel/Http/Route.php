<?php

declare(strict_types=1);

namespace PortailAsso\Core\Kernel\Http;

/**
 * Une route : méthode(s), motif, gestionnaire, nom, middlewares et permission requise.
 * Le motif accepte des paramètres nommés : /objets/{code} ou /objets/{id:\d+}.
 */
final class Route
{
    /** Paramètre « {nom} » ou « {nom:contrainte} », la contrainte pouvant contenir des quantificateurs « {m,n} ». */
    private const MOTIF_PARAMETRE = '#\{([a-zA-Z_][a-zA-Z0-9_]*)(?::((?:[^{}]|\{[^{}]*\})+))?\}#';

    private readonly string $regex;

    /** @var list<string> */
    private readonly array $nomsParametres;

    /**
     * @param list<string> $methodes
     * @param array{0: class-string, 1: string}|\Closure $gestionnaire
     * @param list<class-string<MiddlewareInterface>|MiddlewareInterface> $middlewares
     */
    public function __construct(
        private readonly array $methodes,
        private readonly string $motif,
        private readonly array|\Closure $gestionnaire,
        private readonly ?string $nom = null,
        private readonly array $middlewares = [],
        private readonly ?string $permission = null,
        private readonly string $composant = 'core',
        private readonly bool $public = false,
        /** Route publique appelée de serveur à serveur, authentifiée autrement (secret, jeton) : pas de jeton anti-CSRF. */
        private readonly bool $sansCsrf = false,
    ) {
        if ($sansCsrf && !$public) {
            throw new \LogicException('Seule une route publique, authentifiée par ailleurs, peut se passer du jeton anti-CSRF : '.$motif);
        }
        [$this->regex, $this->nomsParametres] = self::compiler($motif);
    }

    /** @return array{0: string, 1: list<string>} */
    private static function compiler(string $motif): array
    {
        $noms = [];
        $regex = preg_replace_callback(
            self::MOTIF_PARAMETRE,
            static function (array $m) use (&$noms): string {
                $noms[] = $m[1];
                $contrainte = $m[2] ?? '[^/]+';

                return '(?P<'.$m[1].'>'.$contrainte.')';
            },
            $motif,
        );

        return ['#^'.$regex.'$#u', $noms];
    }

    /** @return list<string> */
    public function methodes(): array
    {
        return $this->methodes;
    }

    public function motif(): string
    {
        return $this->motif;
    }

    /** @return array{0: class-string, 1: string}|\Closure */
    public function gestionnaire(): array|\Closure
    {
        return $this->gestionnaire;
    }

    public function nom(): ?string
    {
        return $this->nom;
    }

    /** @return list<class-string<MiddlewareInterface>|MiddlewareInterface> */
    public function middlewares(): array
    {
        return $this->middlewares;
    }

    public function permission(): ?string
    {
        return $this->permission;
    }

    /** Accessible sans être connecté ; sinon, une connexion est exigée. */
    public function estPublique(): bool
    {
        return $this->public;
    }

    public function sansCsrf(): bool
    {
        return $this->sansCsrf;
    }

    public function composant(): string
    {
        return $this->composant;
    }

    public function estEcriture(): bool
    {
        foreach ($this->methodes as $methode) {
            if (!in_array($methode, ['GET', 'HEAD', 'OPTIONS'], true)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, string>|null paramètres si le chemin correspond */
    public function correspond(string $chemin): ?array
    {
        if (1 !== preg_match($this->regex, $chemin, $m)) {
            return null;
        }
        $parametres = [];
        foreach ($this->nomsParametres as $nom) {
            $parametres[$nom] = rawurldecode($m[$nom]);
        }

        return $parametres;
    }

    /** @param array<string, string|int> $parametres */
    public function generer(array $parametres = []): string
    {
        $manquants = [];
        $url = (string) preg_replace_callback(self::MOTIF_PARAMETRE, static function (array $m) use ($parametres, &$manquants): string {
            if (!\array_key_exists($m[1], $parametres)) {
                $manquants[] = $m[1];

                return '';
            }

            return rawurlencode((string) $parametres[$m[1]]);
        }, $this->motif);
        if ([] !== $manquants) {
            throw new \InvalidArgumentException(sprintf('Paramètres manquants pour générer la route "%s" : %s.', $this->motif, implode(', ', $manquants)));
        }

        return $url;
    }
}
