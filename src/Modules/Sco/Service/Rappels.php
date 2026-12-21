<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Service;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Modules\Sco\Domain\RappelVeille;
use Blobora\Modules\Sco\Infrastructure\InscriptionDepot;
use Blobora\Modules\Sco\Infrastructure\JourneeDepot;
use Blobora\Modules\Sco\Infrastructure\RappelDepot;
use Blobora\Modules\Sco\Infrastructure\SortieDepot;
use Blobora\Modules\Sco\Permissions;

/**
 * Rappel de la veille (SPECIFICATION §4.5) : à partir de l'heure réglée, un seul courriel
 * par jour et par parent, listant par enfant rattaché les sorties (SCO-08) et les fournitures du lendemain.
 */
final class Rappels
{
    public function __construct(
        private readonly UtilisateurDepot $utilisateurs,
        private readonly Policy $policy,
        private readonly EnfantsSco $enfants,
        private readonly InscriptionDepot $inscriptions,
        private readonly JourneeDepot $journee,
        private readonly SortieDepot $sorties,
        private readonly Traducteur $traducteur,
        private readonly RappelDepot $rappels,
        private readonly NotificationsSco $notifications,
        private readonly ReglagesSco $reglages,
        private readonly Connexion $connexion,
    ) {
    }

    public function estCoupe(int $compteId): bool
    {
        return $this->rappels->estCoupe($compteId);
    }

    public function couper(int $compteId, bool $coupe): void
    {
        $this->rappels->couper($compteId, $coupe);
    }

    /** @return array{du: bool, courriels: int, ignores: int} */
    public function preparer(\DateTimeImmutable $maintenant): array
    {
        $bilan = ['du' => RappelVeille::estDu($maintenant, $this->reglages->heureRappel()), 'courriels' => 0, 'ignores' => 0];
        if (!$bilan['du'] || !$this->enfants->disponible()) {
            return $bilan;
        }
        $aujourdhui = $maintenant->format('Y-m-d');
        $demain = RappelVeille::jourAnnonce($maintenant);
        $this->rappels->purger($maintenant->modify('-30 days')->format('Y-m-d'));
        foreach ($this->utilisateurs->tous() as $compte) {
            if (!$compte->actif || $compte->estAnonymise() || null === $compte->email || !$this->policy->autorise($compte, Permissions::CONSULTER) || $this->rappels->estCoupe($compte->id)) {
                continue;
            }
            $enfants = array_filter($this->enfants->visibles($compte), static fn ($e): bool => $e->estRattache($compte->id));
            $inscriptions = $this->inscriptions->duJour(array_keys($enfants), $demain);
            $parEnfant = [];
            $ids = array_map(static fn (array $i): int => (int) $i['id'], array_values($inscriptions));
            foreach ($this->sorties->desInscriptions($ids, $demain, $demain) as $so) {
                $ligne = $this->traducteur->t('sco.courriels.rappel.sortie', ['titre' => (string) $so['titre']])
                    .(null === $so['depart'] ? '' : ' '.$this->traducteur->t('sco.sorties.horaires', ['depart' => substr((string) $so['depart'], 0, 5), 'retour' => null === $so['retour'] ? '?' : substr((string) $so['retour'], 0, 5)]))
                    .(null === $so['materiel'] ? '' : ' — '.$this->traducteur->t('sco.sorties.prevoir', ['materiel' => (string) $so['materiel']]));
                $parEnfant[$enfants[(int) $so['enfant_id']]->prenom][] = $ligne;
            }
            foreach ($this->journee->fournitures($ids, $demain, $demain) as $f) {
                foreach ($inscriptions as $enfantId => $i) {
                    if ((int) $i['id'] === (int) $f['inscription_id']) {
                        $parEnfant[$enfants[$enfantId]->prenom][] = (string) $f['nom'].(null === $f['commentaire'] ? '' : ' ('.$f['commentaire'].')');
                    }
                }
            }
            if ([] === $parEnfant) {
                continue;
            }
            try {
                // Réservation et courriel dans la même transaction : un courriel non programmé libère la réservation.
                $programme = $this->connexion->transaction(function () use ($aujourdhui, $compte, $demain, $parEnfant): bool {
                    if (!$this->rappels->reserver($aujourdhui, $compte->id)) {
                        return false;
                    }
                    if (!$this->notifications->rappel($compte, $demain, $parEnfant)) {
                        throw new RappelNonProgramme();
                    }

                    return true;
                });
            } catch (RappelNonProgramme) {
                $programme = null;
            }
            if (true === $programme) {
                ++$bilan['courriels'];
            } elseif (null === $programme) {
                ++$bilan['ignores'];
            }
        }

        return $bilan;
    }
}
