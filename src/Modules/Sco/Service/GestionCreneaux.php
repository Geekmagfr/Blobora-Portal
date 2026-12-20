<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Service;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\ListeDepot;
use Blobora\Core\Infrastructure\Persistence\TiersDepot;
use Blobora\Modules\Sco\Domain\Horaire;
use Blobora\Modules\Sco\Domain\Semaine;
use Blobora\Modules\Sco\Infrastructure\CreneauDepot;

/** Emploi du temps d'une inscription (SPECIFICATION §4.2) : pas de chevauchement sur une même semaine. */
final class GestionCreneaux
{
    public function __construct(
        private readonly CreneauDepot $creneaux,
        private readonly ListeDepot $listes,
        private readonly TiersDepot $tiers,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /**
     * @param array<string, mixed> $i inscription
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     */
    public function creer(array $i, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $d = $this->valider($s, $i);
        if ([] !== $s->erreurs) {
            return $s->erreurs;
        }

        return $this->connexion->transaction(function () use ($i, $d, $auteur): array {
            if ($this->chevauche($i, $d, 0)) {
                return ['debut' => 'sco.creneaux.erreurs.chevauchement'];
            }
            $this->creneaux->creer((int) $i['id'], $d);
            $this->tracer($i, $auteur, 'creneau_ajoute', $d);

            return [];
        });
    }

    /**
     * @param array<string, mixed> $i
     * @param array<string, mixed> $c
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     *
     * @throws ConflitDeVersion
     */
    public function modifier(array $i, array $c, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $d = $this->valider($s, $i);
        if ([] !== $s->erreurs) {
            return $s->erreurs;
        }

        return $this->connexion->transaction(function () use ($i, $c, $d, $s, $auteur): array {
            if ($this->chevauche($i, $d, (int) $c['id'])) {
                return ['debut' => 'sco.creneaux.erreurs.chevauchement'];
            }
            if (!$this->creneaux->modifier((int) $c['id'], $s->version(), $d)) {
                throw new ConflitDeVersion();
            }
            $this->tracer($i, $auteur, 'creneau_modifie', $d);

            return [];
        });
    }

    /**
     * @param array<string, mixed> $i
     * @param array<string, mixed> $c
     */
    public function supprimer(array $i, array $c, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($i, $c, $auteur): void {
            $this->creneaux->supprimer((int) $c['id']);
            $this->tracer($i, $auteur, 'creneau_supprime', $c);
        });
    }

    /**
     * @param array<string, mixed> $i
     * @param array<string, mixed> $d
     */
    private function chevauche(array $i, array $d, int $saufId): bool
    {
        foreach ($this->creneaux->desInscriptions([(int) $i['id']])[(int) $i['id']] ?? [] as $autre) {
            if ((int) $autre['id'] !== $saufId && (int) $autre['jour'] === $d['jour'] && Semaine::from((string) $autre['semaine'])->rencontre(Semaine::from($d['semaine']))
                && Horaire::chevauchent((string) $autre['debut'], (string) $autre['fin'], $d['debut'], $d['fin'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $i
     *
     * @return array{jour: int, debut: string, fin: string, matiere_id: int, salle: ?string, enseignant_id: ?int, semaine: string}
     */
    private function valider(Saisie $s, array $i): array
    {
        $jour = (int) $s->brut('jour');
        if ($jour < 1 || $jour > 6) {
            $s->erreurs['jour'] = 'sco.erreurs.requis';
        }
        $debut = $s->heure('debut', true);
        $fin = $s->heure('fin', true);
        if (null !== $debut && null !== $fin && Horaire::minutes($fin) <= Horaire::minutes($debut)) {
            $s->erreurs['fin'] = 'sco.erreurs.heures_inversees';
        }
        $matiere = $s->id('matiere_id');
        if (null === $matiere || !GestionInscriptions::dansLaListe($this->listes->valeursActives(GestionInscriptions::MATIERES), $matiere)) {
            $s->erreurs['matiere_id'] = 'sco.erreurs.requis';
        }
        $enseignant = $s->id('enseignant_id');
        if (null !== $enseignant && null === $this->tiers->parId($enseignant)) {
            $s->erreurs['enseignant_id'] = 'sco.erreurs.tiers';
        }
        // Sans alternance, un créneau a lieu toutes les semaines.
        $semaine = 1 === (int) $i['alternance'] ? (Semaine::tryFrom($s->brut('semaine')) ?? Semaine::Toutes) : Semaine::Toutes;

        return ['jour' => $jour, 'debut' => (string) $debut, 'fin' => (string) $fin, 'matiere_id' => (int) $matiere, 'salle' => $s->ligne('salle', 40),
            'enseignant_id' => $enseignant, 'semaine' => $semaine->value];
    }

    /**
     * @param array<string, mixed> $i
     * @param array<string, mixed> $c
     */
    private function tracer(array $i, Utilisateur $auteur, string $evenement, array $c): void
    {
        $this->journal->ecrire($auteur, GestionInscriptions::TYPE, $evenement, ['entite_id' => (int) $i['id'], 'entite_code' => (string) $i['code'],
            'commentaire' => $c['jour'].' '.Horaire::lire((string) $c['debut']).'–'.Horaire::lire((string) $c['fin'])]);
    }
}
