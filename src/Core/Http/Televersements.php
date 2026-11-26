<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http;

/**
 * Fichiers réellement choisis dans un formulaire, qu'il s'agisse d'un champ
 * simple (`photo`) ou multiple (`photos[]`, forme « par attribut » de $_FILES).
 * Les champs laissés vides (UPLOAD_ERR_NO_FILE) sont ignorés.
 */
final class Televersements
{
    /**
     * @param array<string, mixed> $fichiers $_FILES ou Request::fichiers()
     * @param list<string> $champs
     *
     * @return list<array<string, mixed>>
     */
    public static function choisis(array $fichiers, array $champs, int $maximum = 20): array
    {
        $liste = [];
        foreach ($champs as $champ) {
            $fichier = $fichiers[$champ] ?? null;
            if (!\is_array($fichier)) {
                continue;
            }
            if (\is_array($fichier['name'] ?? null)) {
                foreach (array_keys($fichier['name']) as $i) {
                    $liste[] = array_map(static fn (mixed $attribut): mixed => \is_array($attribut) ? ($attribut[$i] ?? null) : null, $fichier);
                }
            } else {
                $liste[] = $fichier;
            }
        }
        $liste = array_values(array_filter($liste, static fn (array $f): bool => UPLOAD_ERR_NO_FILE !== (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE)));

        return \array_slice($liste, 0, $maximum);
    }
}
