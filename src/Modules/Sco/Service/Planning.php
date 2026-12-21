<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Service;

use Blobora\Core\Domain\Enfant\Enfant;
use Blobora\Core\Domain\Enfant\HebergementEnfantsInterface;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Modules\Sco\Domain\JourneeScolaire;
use Blobora\Modules\Sco\Domain\Semaine;
use Blobora\Modules\Sco\Domain\SemaineAlternee;
use Blobora\Modules\Sco\Infrastructure\CreneauDepot;
use Blobora\Modules\Sco\Infrastructure\DevoirDepot;
use Blobora\Modules\Sco\Infrastructure\InscriptionDepot;
use Blobora\Modules\Sco\Infrastructure\JourneeDepot;
use Blobora\Modules\Sco\Infrastructure\SortieDepot;
use Psr\Log\LoggerInterface;

/**
 * Vues Aujourd'hui, Demain et Semaine (SPECIFICATION §4.4) : pour chaque enfant visible
 * inscrit cette année-là, les créneaux qui ont lieu, les signalements, les heures
 * effectives, les devoirs dus et les fournitures. Rien n'est enregistré.
 */
final class Planning
{
    public function __construct(
        private readonly EnfantsSco $enfants,
        private readonly InscriptionDepot $inscriptions,
        private readonly CreneauDepot $creneaux,
        private readonly DevoirDepot $devoirs,
        private readonly JourneeDepot $journee,
        private readonly SortieDepot $sorties,
        private readonly HebergementEnfantsInterface $hebergement,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Une carte par enfant visible pour ce jour.
     *
     * @return list<array<string, mixed>>
     */
    public function jour(Utilisateur $compte, \DateTimeImmutable $jour): array
    {
        $cartes = [];
        foreach ($this->periode($compte, $jour, $jour) as $e) {
            $cartes[] = ['enfant' => $e['enfant'], 'inscription' => $e['inscription']] + $e['jours'][$jour->format('Y-m-d')];
        }

        return $cartes;
    }

    /**
     * Semaine du lundi au samedi, par enfant visible inscrit.
     *
     * @return list<array{enfant: Enfant, inscription: ?array<string, mixed>, jours: array<string, array<string, mixed>>}>
     */
    public function semaine(Utilisateur $compte, \DateTimeImmutable $jour): array
    {
        $lundi = SemaineAlternee::lundi($jour);

        return $this->periode($compte, $lundi, $lundi->modify('+5 days'));
    }

    /**
     * @return list<array{enfant: Enfant, inscription: ?array<string, mixed>, jours: array<string, array<string, mixed>>}>
     */
    private function periode(Utilisateur $compte, \DateTimeImmutable $du, \DateTimeImmutable $au): array
    {
        $enfants = $this->enfants->visibles($compte);
        // L'inscription est cherchée jour par jour : une semaine peut chevaucher la fin d'une année et le début de la suivante.
        $parJour = [];
        $ids = [];
        for ($d = $du; $d <= $au; $d = $d->modify('+1 day')) {
            $parJour[$d->format('Y-m-d')] = $this->inscriptions->duJour(array_keys($enfants), $d->format('Y-m-d'));
            foreach ($parJour[$d->format('Y-m-d')] as $i) {
                $ids[(int) $i['id']] = (int) $i['id'];
            }
        }
        $ids = array_values($ids);
        $creneaux = $this->creneaux->desInscriptions($ids);
        [$debut, $fin] = [$du->format('Y-m-d'), $au->format('Y-m-d')];
        $devoirs = self::parInscriptionEtJour($this->devoirs->entre($ids, $debut, $fin), 'echeance');
        $fournitures = self::parInscriptionEtJour($this->journee->fournitures($ids, $debut, $fin), 'jour');
        $signalements = self::parInscriptionEtJour($this->journee->signalements($ids, $debut, $fin), 'jour');
        $sorties = self::parInscriptionEtJour($this->sorties->desInscriptions($ids, $debut, $fin), 'jour');

        $resultat = [];
        foreach ($enfants as $id => $enfant) {
            $affichee = null;
            $jours = [];
            $hebergements = $this->hebergements($compte, $id, $du, $au);
            for ($d = $du; $d <= $au; $d = $d->modify('+1 day')) {
                $cle = $d->format('Y-m-d');
                $i = $parJour[$cle][$id] ?? null;
                if (null === $i) {
                    $jours[$cle] = ['date' => $d, 'inscrit' => false, 'creneaux' => [], 'arrivee' => null, 'sortie' => null, 'pas_de_cours' => false,
                        'signalements' => [], 'devoirs' => [], 'fournitures' => [], 'sorties' => [], 'lettre' => null, 'hebergement' => $hebergements[$cle] ?? null];
                    continue;
                }
                $iid = (int) $i['id'];
                // En tête de la semaine : l'inscription du dernier jour couvert, la plus utile pour la suite.
                $affichee = $i;
                $lettre = 1 === (int) $i['alternance'] && null !== $i['semaine_a'] ? SemaineAlternee::lettre(new \DateTimeImmutable((string) $i['semaine_a']), $d) : null;
                $duJour = array_values(array_filter($creneaux[$iid] ?? [], static fn (array $c): bool => (int) $c['jour'] === (int) $d->format('N')
                    && Semaine::from((string) $c['semaine'])->aLieu($lettre)));
                $sig = $signalements[$iid][$cle] ?? [];
                $jours[$cle] = ['date' => $d, 'inscrit' => true, 'lettre' => $lettre?->value, 'hebergement' => $hebergements[$cle] ?? null, 'signalements' => $sig, 'devoirs' => $devoirs[$iid][$cle] ?? [],
                    'fournitures' => $fournitures[$iid][$cle] ?? [], 'sorties' => $sorties[$iid][$cle] ?? []] + JourneeScolaire::calculer($duJour, $sig);
            }
            $resultat[] = ['enfant' => $enfant, 'inscription' => $affichee, 'jours' => $jours];
        }

        return $resultat;
    }

    /**
     * @param list<array<string, mixed>> $lignes
     *
     * @return array<int, array<string, list<array<string, mixed>>>>
     */
    private static function parInscriptionEtJour(array $lignes, string $champ): array
    {
        $groupes = [];
        foreach ($lignes as $l) {
            $groupes[(int) $l['inscription_id']][(string) $l[$champ]][] = $l;
        }

        return $groupes;
    }

    /**
     * Libellé d'hébergement par jour (« chez Papa »), SPECIFICATION §5. Sans fournisseur : rien.
     * Une erreur du fournisseur n'empêche jamais l'affichage : la ligne est omise et l'erreur journalisée.
     *
     * @return array<string, string>
     */
    private function hebergements(Utilisateur $compte, int $enfantId, \DateTimeImmutable $du, \DateTimeImmutable $au): array
    {
        $parJour = [];
        try {
            if (!$this->hebergement->disponible()) {
                return [];
            }
            foreach ($this->hebergement->hebergements($compte, $enfantId, $du, $au) as $jour) {
                $parJour[$jour->cle()] ??= $jour->libelle;
            }
        } catch (\Throwable $e) {
            $this->logger->warning('Vie scolaire : hébergement indisponible', ['fournisseur' => $this->hebergement::class, 'erreur' => $e->getMessage()]);

            return [];
        }

        return $parJour;
    }
}
