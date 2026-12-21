<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Service;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Sco\Infrastructure\AnneeDepot;

/** Années scolaires (SPECIFICATION §4.1) : dates sans chevauchement, suppression seulement si inutilisée. */
final class GestionAnnees
{
    public const TYPE = 'sco.annee';

    public function __construct(
        private readonly AnneeDepot $annees,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /**
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     */
    public function creer(array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $d = $this->valider($s, 0);
        if ([] !== $s->erreurs) {
            return $s->erreurs;
        }
        $this->connexion->transaction(function () use ($d, $auteur): void {
            $id = $this->annees->creer($d);
            $this->journal->ecrire($auteur, self::TYPE, 'creation', ['entite_id' => $id, 'commentaire' => $d['libelle']]);
        });

        return [];
    }

    /**
     * @param array<string, mixed> $annee
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     *
     * @throws ConflitDeVersion
     */
    public function modifier(array $annee, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $d = $this->valider($s, (int) $annee['id']);
        if ([] !== $s->erreurs) {
            return $s->erreurs;
        }
        $this->connexion->transaction(function () use ($annee, $d, $s, $auteur): void {
            if (!$this->annees->modifier((int) $annee['id'], $s->version(), $d)) {
                throw new ConflitDeVersion();
            }
            $changements = [];
            foreach ($d as $champ => $nouvelle) {
                $changements[$champ] = [(string) $annee[$champ], $nouvelle];
            }
            $this->journal->ecrireModifications($auteur, self::TYPE, (int) $annee['id'], null, $changements);
        });

        return [];
    }

    /**
     * @param array<string, mixed> $annee
     *
     * @throws OperationRefusee année utilisée par une inscription
     */
    public function supprimer(array $annee, Utilisateur $auteur): void
    {
        if ((int) $annee['nb_inscriptions'] > 0) {
            throw new OperationRefusee('sco.annees.erreurs.utilisee');
        }
        $this->connexion->transaction(function () use ($annee, $auteur): void {
            $this->annees->supprimer((int) $annee['id']);
            $this->journal->ecrire($auteur, self::TYPE, 'suppression', ['entite_id' => (int) $annee['id'], 'commentaire' => (string) $annee['libelle']]);
        });
    }

    /** @return array{libelle: string, debut: string, fin: string} */
    private function valider(Saisie $s, int $saufId): array
    {
        $d = ['libelle' => $s->ligne('libelle', 20, true) ?? '', 'debut' => $s->date('debut', true) ?? '', 'fin' => $s->date('fin', true) ?? ''];
        if ('' !== $d['debut'] && '' !== $d['fin']) {
            if ($d['fin'] <= $d['debut']) {
                $s->erreurs['fin'] = 'sco.erreurs.dates_inversees';
            } elseif ($this->annees->chevauche($d['debut'], $d['fin'], $saufId)) {
                $s->erreurs['debut'] = 'sco.annees.erreurs.chevauchement';
            }
        }

        return $d;
    }
}
