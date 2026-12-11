<?php

declare(strict_types=1);

namespace Blobora\Modules\Git\Domain;

/**
 * Requête validée du contrat Git Core v1 (schéma git-core-request v1).
 *
 * Seuls des identifiants logiques sont acceptés : aucun chemin, option Git,
 * argument, variable d'environnement ou URL ne fait partie du contrat.
 */
final class RequeteGit
{
    public const VERSION_CONTRAT = '1';

    private const CHAMPS = ['contract_version', 'request_id', 'operation', 'repository_id', 'limit'];

    private function __construct(
        public readonly string $identifiant,
        public readonly OperationGit $operation,
        public readonly ?string $depot,
        public readonly ?int $limite,
    ) {
    }

    /** Requête construite par le portail lui-même (contrôleurs, tâches). */
    public static function nouvelle(OperationGit $operation, ?string $depot = null, ?int $limite = null): self
    {
        return self::depuisTableau(array_filter([
            'contract_version' => self::VERSION_CONTRAT,
            'request_id' => 'portal-'.bin2hex(random_bytes(8)),
            'operation' => $operation->value,
            'repository_id' => $depot,
            'limit' => $limite,
        ], static fn (mixed $valeur): bool => null !== $valeur));
    }

    /**
     * @param array<mixed> $donnees requête décodée, non fiable
     *
     * @throws ErreurGit
     */
    public static function depuisTableau(array $donnees): self
    {
        foreach (array_keys($donnees) as $champ) {
            if (!\in_array($champ, self::CHAMPS, true)) {
                throw new ErreurGit(CodeErreurGit::RequeteInvalide);
            }
        }

        $version = $donnees['contract_version'] ?? null;
        if (!\is_string($version)) {
            throw new ErreurGit(CodeErreurGit::RequeteInvalide);
        }
        if (self::VERSION_CONTRAT !== $version) {
            throw new ErreurGit(CodeErreurGit::VersionContratNonPriseEnCharge);
        }

        $identifiant = $donnees['request_id'] ?? null;
        if (!\is_string($identifiant) || 1 !== preg_match('/^[A-Za-z0-9._:-]{1,128}$/', $identifiant)) {
            throw new ErreurGit(CodeErreurGit::RequeteInvalide);
        }

        $nomOperation = $donnees['operation'] ?? null;
        if (!\is_string($nomOperation)) {
            throw new ErreurGit(CodeErreurGit::RequeteInvalide);
        }
        $operation = OperationGit::tryFrom($nomOperation) ?? throw new ErreurGit(CodeErreurGit::OperationNonPriseEnCharge);

        $depot = $donnees['repository_id'] ?? null;
        if (null !== $depot && (!\is_string($depot) || 1 !== preg_match('/^[a-z0-9][a-z0-9._-]{0,79}$/', $depot))) {
            throw new ErreurGit(CodeErreurGit::RequeteInvalide);
        }
        if ($operation->exigeDepot() && null === $depot) {
            throw new ErreurGit(CodeErreurGit::RequeteInvalide);
        }

        $limite = $donnees['limit'] ?? null;
        if (null !== $limite && (!\is_int($limite) || $limite < 1 || $limite > 100)) {
            throw new ErreurGit(CodeErreurGit::RequeteInvalide);
        }

        return new self($identifiant, $operation, $depot, $limite);
    }

    /** Identifiant de requête utilisable dans une réponse, même si la requête est invalide. */
    public static function identifiantSur(mixed $valeur): string
    {
        return \is_string($valeur) && 1 === preg_match('/^[A-Za-z0-9._:-]{1,128}$/', $valeur) ? $valeur : 'invalid';
    }
}
