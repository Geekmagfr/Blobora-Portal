<?php

declare(strict_types=1);

namespace Blobora\Modules\Securite\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Persiste les liens déclarés ou suggérés entre composants et modules Blobora. */
final class ConsommateurDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @param array<string, mixed>|null $preuve */
    public function lier(int $analyseId, int $composantId, string $moduleId, string $origine, ?array $preuve = null): int
    {
        $requete = $this->connexion->pdo()->prepare(
            'INSERT INTO securite_consommateurs (analyse_id, composant_id, module_id, origine_lien, preuve) '
            .'VALUES (:analyse, :composant, :module, :origine, :preuve)',
        );
        $requete->execute([
            'analyse' => $analyseId,
            'composant' => $composantId,
            'module' => $moduleId,
            'origine' => $origine,
            'preuve' => null === $preuve ? null : json_encode($preuve, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ]);

        return (int) $this->connexion->pdo()->lastInsertId();
    }
}
