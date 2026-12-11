<?php

declare(strict_types=1);

namespace Blobora\Modules\Git\Domain;

/** Réponse normalisée du contrat Git Core v1 (schéma git-core-response v1). */
final class ReponseGit
{
    public const SUCCES = 'success';
    public const AVERTISSEMENT = 'warning';
    public const ERREUR = 'error';
    public const IGNOREE = 'skipped';

    /**
     * @param array<string, mixed>|null $resultat
     */
    private function __construct(
        public readonly string $identifiant,
        public readonly string $operation,
        public readonly ?string $depot,
        public readonly string $statut,
        public readonly ?array $resultat,
        public readonly ?ErreurGit $erreur,
        public readonly int $dureeMs,
    ) {
    }

    /** @param array<string, mixed> $resultat */
    public static function succes(RequeteGit $requete, array $resultat, int $dureeMs, bool $avertissement = false): self
    {
        return new self(
            $requete->identifiant,
            $requete->operation->value,
            $requete->depot,
            $avertissement ? self::AVERTISSEMENT : self::SUCCES,
            $resultat,
            null,
            max(0, $dureeMs),
        );
    }

    public static function echec(string $identifiant, string $operation, ?string $depot, ErreurGit $erreur, int $dureeMs): self
    {
        return new self(
            RequeteGit::identifiantSur($identifiant),
            '' === $operation ? 'unknown' : mb_substr($operation, 0, 80),
            $depot,
            self::ERREUR,
            null,
            $erreur,
            max(0, $dureeMs),
        );
    }

    public function codeErreur(): ?CodeErreurGit
    {
        return $this->erreur?->codeErreur();
    }

    /**
     * Représentation canonique JSON du contrat.
     *
     * @return array<string, mixed>
     */
    public function versTableau(): array
    {
        $erreur = null;
        if (null !== $this->erreur) {
            $code = $this->erreur->codeErreur();
            $erreur = [
                'code' => $code->value,
                'message' => mb_substr($code->message(), 0, 500),
                'retryable' => $code->reessayable(),
            ];
            if ([] !== $this->erreur->details()) {
                $erreur['details'] = $this->erreur->details();
            }
        }

        return [
            'contract_version' => RequeteGit::VERSION_CONTRAT,
            'request_id' => $this->identifiant,
            'operation' => $this->operation,
            'repository_id' => $this->depot,
            'status' => $this->statut,
            'result' => $this->resultat,
            'error' => $erreur,
            'duration_ms' => $this->dureeMs,
        ];
    }
}
