<?php

declare(strict_types=1);

namespace PortailAsso\Core\Kernel\Http;

final class Response
{
    /** @var array<string, string> */
    private array $entetes = [];

    /** @param array<string, string> $entetes */
    public function __construct(
        private string $corps = '',
        private int $statut = 200,
        array $entetes = [],
    ) {
        foreach ($entetes as $nom => $valeur) {
            $this->avecEntete((string) $nom, (string) $valeur);
        }
    }

    public static function html(string $corps, int $statut = 200): self
    {
        return new self($corps, $statut, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    public static function texte(string $corps, int $statut = 200): self
    {
        return new self($corps, $statut, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    /** @param array<mixed> $donnees */
    public static function json(array $donnees, int $statut = 200): self
    {
        $json = json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return new self($json, $statut, ['Content-Type' => 'application/json; charset=utf-8']);
    }

    public static function redirection(string $url, int $statut = 302): self
    {
        return new self('', $statut, ['Location' => $url]);
    }

    public function avecEntete(string $nom, string $valeur): self
    {
        $this->entetes[$this->normaliserNom($nom)] = $valeur;

        return $this;
    }

    public function sansEntete(string $nom): self
    {
        unset($this->entetes[$this->normaliserNom($nom)]);

        return $this;
    }

    public function aEntete(string $nom): bool
    {
        return isset($this->entetes[$this->normaliserNom($nom)]);
    }

    public function entete(string $nom): ?string
    {
        return $this->entetes[$this->normaliserNom($nom)] ?? null;
    }

    /** @return array<string, string> */
    public function entetes(): array
    {
        return $this->entetes;
    }

    public function statut(): int
    {
        return $this->statut;
    }

    public function avecStatut(int $statut): self
    {
        $this->statut = $statut;

        return $this;
    }

    public function corps(): string
    {
        return $this->corps;
    }

    public function avecCorps(string $corps): self
    {
        $this->corps = $corps;

        return $this;
    }

    public function envoyer(): void
    {
        if (!headers_sent()) {
            http_response_code($this->statut);
            foreach ($this->entetes as $nom => $valeur) {
                header($nom.': '.$valeur, true);
            }
        }
        echo $this->corps;
    }

    private function normaliserNom(string $nom): string
    {
        return implode('-', array_map('ucfirst', explode('-', strtolower($nom))));
    }
}
