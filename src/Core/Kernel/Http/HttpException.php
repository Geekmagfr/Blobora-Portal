<?php

declare(strict_types=1);

namespace PortailAsso\Core\Kernel\Http;

/**
 * Exception portant un statut HTTP : elle devient une page d'erreur propre
 * (404, 403, 409…) sans trace technique pour l'utilisateur.
 */
class HttpException extends \RuntimeException
{
    /** @param array<string, string> $entetes */
    public function __construct(
        private readonly int $statut,
        string $message = '',
        private readonly array $entetes = [],
        ?\Throwable $precedente = null,
    ) {
        parent::__construct($message, $statut, $precedente);
    }

    public static function introuvable(string $message = ''): self
    {
        return new self(404, $message);
    }

    public static function interdit(string $message = ''): self
    {
        return new self(403, $message);
    }

    public static function nonAuthentifie(string $message = ''): self
    {
        return new self(401, $message);
    }

    public static function conflit(string $message = ''): self
    {
        return new self(409, $message);
    }

    /** @param list<string> $methodesAutorisees */
    public static function methodeNonAutorisee(array $methodesAutorisees): self
    {
        return new self(405, '', ['Allow' => implode(', ', $methodesAutorisees)]);
    }

    public function statut(): int
    {
        return $this->statut;
    }

    /** @return array<string, string> */
    public function entetes(): array
    {
        return $this->entetes;
    }
}
