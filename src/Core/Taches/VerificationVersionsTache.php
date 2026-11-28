<?php

declare(strict_types=1);

namespace Blobora\Core\Taches;

use Blobora\Core\Service\VerificationVersions;

/** Tâche quotidienne « core.modules.versions » : lit le catalogue signé des versions disponibles (modules.md §8). */
final class VerificationVersionsTache implements TacheReseauInterface
{
    public function __construct(private readonly VerificationVersions $verification)
    {
    }

    public function nom(): string
    {
        return 'core.modules.versions';
    }

    public function libelle(): string
    {
        return 'core.taches.noms.versions';
    }

    public function icone(): string
    {
        return '🔔';
    }

    public function intervalle(): int
    {
        return 86400;
    }

    public function executer(): RapportTache
    {
        if (!$this->verification->active()) {
            return new RapportTache('Vérification des versions désactivée dans la configuration (MISES_A_JOUR_VERIFIER).');
        }
        $resultats = $this->verification->verifier(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        // Clé du projet pas encore publiée dans noyau.json : rien que l'administrateur puisse corriger.
        if (\in_array('cle_absente', $resultats, true) && 1 === \count($resultats)) {
            return new RapportTache('Vérification des versions en attente : la clé publique du projet n\'est pas encore livrée avec cette version.');
        }
        $echecs = array_filter($resultats, static fn (string $statut): bool => !\in_array($statut, ['ok', 'cle_absente'], true));
        if ([] === $echecs) {
            return new RapportTache(RapportTache::nombre(\count($resultats), 'Aucun catalogue à lire.', 'Catalogue des versions lu et vérifié.', '%d catalogues des versions lus et vérifiés.'));
        }
        $raisons = [
            'injoignable' => 'injoignable', 'signature' => 'signature invalide', 'expire' => 'catalogue expiré',
            'rejeu' => 'ancien catalogue refusé', 'format' => 'format invalide', 'cle_absente' => 'clé de signature absente',
        ];
        $details = array_map(static fn (string $source, string $statut): string => ('officiel' === $source ? 'catalogue officiel' : 'module '.$source).' : '.($raisons[$statut] ?? $statut), array_keys($echecs), $echecs);

        return new RapportTache('Versions disponibles non vérifiées — '.implode(' ; ', $details).'.', true);
    }
}
