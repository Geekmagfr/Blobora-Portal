<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Service;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\ListeDepot;
use Blobora\Modules\Sco\Domain\Horaire;
use Blobora\Modules\Sco\Domain\TypeSignalement;
use Blobora\Modules\Sco\Infrastructure\JourneeDepot;

/** Fournitures ponctuelles et signalements d'un jour (SPECIFICATION §4.3). */
final class GestionJournee
{
    public function __construct(
        private readonly JourneeDepot $journee,
        private readonly ListeDepot $listes,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /**
     * Une ou plusieurs fournitures de la liste, et éventuellement un libellé libre, pour un jour.
     *
     * @param array<string, mixed> $i inscription
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     */
    public function ajouterFournitures(array $i, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $jour = $s->date('jour', true);
        $commentaire = $s->ligne('commentaire', 200);
        $libre = $s->ligne('libelle', 100);
        $valeurs = $this->listes->valeursActives(GestionInscriptions::FOURNITURES);
        $choisies = [];
        foreach (\is_array($saisie['fournitures'] ?? null) ? $saisie['fournitures'] : [] as $id) {
            if (\is_string($id) && ctype_digit($id) && GestionInscriptions::dansLaListe($valeurs, (int) $id)) {
                $choisies[(int) $id] = (int) $id;
            }
        }
        if ([] === $choisies && null === $libre) {
            $s->erreurs['fournitures'] = 'sco.fournitures.erreurs.aucune';
        }
        if ([] !== $s->erreurs) {
            return $s->erreurs;
        }
        $this->connexion->transaction(function () use ($i, $jour, $choisies, $libre, $commentaire, $auteur): void {
            foreach ($choisies as $id) {
                $this->journee->creerFourniture((int) $i['id'], ['jour' => (string) $jour, 'fourniture_id' => $id, 'libelle' => null, 'commentaire' => $commentaire], $auteur->id);
            }
            if (null !== $libre) {
                $this->journee->creerFourniture((int) $i['id'], ['jour' => (string) $jour, 'fourniture_id' => null, 'libelle' => $libre, 'commentaire' => $commentaire], $auteur->id);
            }
            $this->tracer($i, $auteur, 'fourniture_ajoutee', (string) $jour);
        });

        return [];
    }

    /**
     * @param array<string, mixed> $i
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     */
    public function signaler(array $i, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $type = TypeSignalement::tryFrom($s->brut('type'));
        if (null === $type) {
            $s->erreurs['type'] = 'sco.erreurs.requis';
        }
        $d = ['jour' => (string) $s->date('jour', true), 'type' => null === $type ? '' : $type->value, 'debut' => $s->heure('debut'), 'fin' => $s->heure('fin'),
            'arrivee' => $s->heure('arrivee'), 'sortie' => $s->heure('sortie'), 'commentaire' => $s->ligne('commentaire', 300)];
        if ((null === $d['debut']) !== (null === $d['fin'])) {
            $s->erreurs['fin'] = 'sco.signalements.erreurs.plage';
        } elseif (null !== $d['debut'] && null !== $d['fin'] && Horaire::minutes($d['fin']) <= Horaire::minutes($d['debut'])) {
            $s->erreurs['fin'] = 'sco.erreurs.heures_inversees';
        }
        if ([] !== $s->erreurs) {
            return $s->erreurs;
        }
        $this->connexion->transaction(function () use ($i, $d, $auteur): void {
            $this->journee->creerSignalement((int) $i['id'], $d, $auteur->id);
            $this->tracer($i, $auteur, 'signalement_ajoute', $d['jour'].' '.$d['type']);
        });

        return [];
    }

    /**
     * @param array<string, mixed> $i
     * @param array<string, mixed> $element
     */
    public function supprimer(string $table, array $i, array $element, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($table, $i, $element, $auteur): void {
            $this->journee->supprimer($table, (int) $element['id']);
            $this->tracer($i, $auteur, JourneeDepot::FOURNITURES === $table ? 'fourniture_supprimee' : 'signalement_supprime', (string) $element['jour']);
        });
    }

    /** @param array<string, mixed> $i */
    private function tracer(array $i, Utilisateur $auteur, string $evenement, string $commentaire): void
    {
        $this->journal->ecrire($auteur, GestionInscriptions::TYPE, $evenement, ['entite_id' => (int) $i['id'], 'entite_code' => (string) $i['code'], 'commentaire' => $commentaire]);
    }
}
