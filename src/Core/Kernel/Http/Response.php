<?php

declare(strict_types=1);

namespace Blobora\Core\Kernel\Http;

final class Response
{
    /** @var array<string, string> */
    private array $entetes = [];

    /** @var list<string> valeurs complètes d'en-têtes Set-Cookie */
    private array $cookies = [];

    /** Fichier envoyé tel quel, par morceaux, à la place du corps (gros téléchargements). */
    private ?string $fichier = null;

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

    /**
     * Téléchargement d'un fichier du serveur, lu par morceaux à l'envoi (jamais chargé en mémoire).
     * Le chemin doit avoir été vérifié par l'appelant.
     */
    public static function fichier(string $chemin, string $type, string $nom): self
    {
        $reponse = new self('', 200, [
            'Content-Type' => $type,
            'Content-Disposition' => 'attachment; filename="'.preg_replace('/[^A-Za-z0-9._-]/', '_', $nom).'"',
            'Content-Length' => (string) (int) filesize($chemin),
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $reponse->fichier = $chemin;

        return $reponse;
    }

    public function cheminFichier(): ?string
    {
        return $this->fichier;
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

    /**
     * Ajoute un cookie. Par défaut : HttpOnly, SameSite=Lax, chemin « / ».
     *
     * @param array{chemin?: string, expire?: int, secure?: bool, httpOnly?: bool, sameSite?: 'Lax'|'Strict'|'None'} $options
     */
    public function avecCookie(string $nom, string $valeur, array $options = []): self
    {
        if (1 !== preg_match('/^[A-Za-z0-9_-]+$/', $nom)) {
            throw new \InvalidArgumentException(sprintf('Nom de cookie invalide : "%s".', $nom));
        }
        $parties = [$nom.'='.rawurlencode($valeur), 'Path='.($options['chemin'] ?? '/')];
        if (isset($options['expire'])) {
            $parties[] = 'Expires='.gmdate('D, d M Y H:i:s', $options['expire']).' GMT';
            $parties[] = 'Max-Age='.max(0, $options['expire'] - time());
        }
        if ($options['secure'] ?? false) {
            $parties[] = 'Secure';
        }
        if ($options['httpOnly'] ?? true) {
            $parties[] = 'HttpOnly';
        }
        $parties[] = 'SameSite='.($options['sameSite'] ?? 'Lax');
        $this->cookies[] = implode('; ', $parties);

        return $this;
    }

    /** @return list<string> */
    public function cookies(): array
    {
        return $this->cookies;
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
            foreach ($this->cookies as $cookie) {
                header('Set-Cookie: '.$cookie, false);
            }
        }
        if (null !== $this->fichier) {
            $flux = fopen($this->fichier, 'rb');
            if (false !== $flux) {
                while (!feof($flux)) {
                    echo (string) fread($flux, 1048576);
                    flush();
                }
                fclose($flux);
            }

            return;
        }
        echo $this->corps;
    }

    private function normaliserNom(string $nom): string
    {
        return implode('-', array_map('ucfirst', explode('-', strtolower($nom))));
    }
}
