<?php

declare(strict_types=1);

namespace Blobora\Modules\Catalogue_blobora\Taches;

use Blobora\Core\Taches\RapportTache;
use Blobora\Core\Taches\TacheReseauInterface;
use Blobora\Modules\Catalogue_blobora\Domain\EtatCatalogue;
use Blobora\Modules\Catalogue_blobora\Service\EchecPublication;
use Blobora\Modules\Catalogue_blobora\Service\LectureCatalogue;
use Blobora\Modules\Catalogue_blobora\Service\PublicationCatalogue;
use Blobora\Modules\Catalogue_blobora\Service\Secrets;

/**
 * Tâche quotidienne « catalogue_blobora.renouvellement » (catalogue-blobora.md §4.5) : lit le catalogue
 * en ligne et, à partir de 10 jours avant son expiration, le renouvelle, le dépose et le vérifie si
 * tout est mémorisé. Sinon, ou en cas d'échec, l'« À faire » de l'accueil prend le relais. Tâche réseau :
 * jamais lancée à la connexion d'une personne, seulement par le cron ou l'adresse secrète des tâches.
 */
final class RenouvellementCatalogue implements TacheReseauInterface
{
    public function __construct(
        private readonly LectureCatalogue $lecture,
        private readonly PublicationCatalogue $publication,
    ) {
    }

    public function nom(): string
    {
        return 'catalogue_blobora.renouvellement';
    }

    public function libelle(): string
    {
        return 'catalogue_blobora.taches.renouvellement';
    }

    public function icone(): string
    {
        return '🔏';
    }

    public function intervalle(): int
    {
        return 86400;
    }

    public function executer(): RapportTache
    {
        $maintenant = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->publication->nettoyer($maintenant);
        $etats = array_values(array_filter($this->lecture->actualiser($maintenant), static fn (EtatCatalogue $e): bool => $e->lisible()));
        if ([] === $etats) {
            return new RapportTache('Catalogue en ligne illisible : aucune adresse ne répond avec une signature valide.', true);
        }
        usort($etats, static fn (EtatCatalogue $a, EtatCatalogue $b): int => $a->expireLe <=> $b->expireLe);
        $plusProche = $etats[0];
        $echeance = $plusProche->expireLe?->format('d/m/Y') ?? '?';
        if (!$plusProche->aRenouveler($maintenant)) {
            return new RapportTache('Catalogue valable jusqu\'au '.$echeance.' : rien à renouveler.');
        }
        if (!$this->publication->automatiquePossible()) {
            return new RapportTache('Le catalogue expire le '.$echeance.' : renouvellement à faire depuis la Gestion du catalogue (clés et accès non mémorisés).', true);
        }
        try {
            $this->publication->renouveler(null, new Secrets());
        } catch (EchecPublication $e) {
            return new RapportTache('Renouvellement automatique impossible ('.$e->cle.') : à faire depuis la Gestion du catalogue.', true);
        }

        return new RapportTache('Catalogue renouvelé, déposé et vérifié automatiquement.');
    }
}
