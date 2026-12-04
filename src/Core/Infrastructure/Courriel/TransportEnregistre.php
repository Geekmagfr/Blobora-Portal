<?php

declare(strict_types=1);

namespace Blobora\Core\Infrastructure\Courriel;

use Blobora\Core\Domain\Courriel\Courriel;
use Blobora\Core\Domain\Courriel\ReglagesEnvoi;

/**
 * En environnement de test seulement : les courriels sont écrits dans un fichier
 * (une ligne JSON par courriel) au lieu de partir. `$erreur` simule une panne.
 */
final class TransportEnregistre implements TransportInterface
{
    public static ?string $erreur = null;

    public function __construct(private readonly string $fichier)
    {
    }

    public function envoyer(Courriel $courriel, ReglagesEnvoi $reglages, ?string $motDePasse): ?string
    {
        if (null !== self::$erreur) {
            return self::$erreur;
        }
        file_put_contents($this->fichier, json_encode([
            'a' => $courriel->destinataire,
            'de' => $reglages->expediteur,
            'sujet' => $courriel->sujet,
            'texte' => $courriel->texte,
            'mode' => $reglages->mode,
            'mot_de_passe' => null === $motDePasse ? null : '***',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);

        return null;
    }

    /** @return list<array<string, mixed>> */
    public static function lire(string $fichier): array
    {
        if (!is_file($fichier)) {
            return [];
        }
        $lignes = [];
        foreach (file($fichier, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $l) {
            $d = json_decode($l, true);
            if (\is_array($d)) {
                $lignes[] = $d;
            }
        }

        return $lignes;
    }
}
