<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Service;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Maison_patrimoine\Domain\ConsommationJournaliere;
use Blobora\Modules\Maison_patrimoine\Domain\LectureEcheancier;
use Blobora\Modules\Maison_patrimoine\Domain\ModeReleve;
use Blobora\Modules\Maison_patrimoine\Domain\Quantite;
use Blobora\Modules\Maison_patrimoine\Domain\Releve;
use Blobora\Modules\Maison_patrimoine\Domain\TableauCsv;
use Blobora\Modules\Maison_patrimoine\Infrastructure\CompteurDepot;

/**
 * Relevés des compteurs (SPECIFICATION §10.1) : saisie, import CSV tout ou rien, retrait. Un
 * index inférieur au précédent est refusé, sauf « Changement de compteur ». Un relevé par jour.
 */
final class GestionReleves
{
    public function __construct(
        private readonly CompteurDepot $compteurs,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /**
     * @param array<string, mixed> $c compteur
     * @param array<string, mixed> $saisie date_releve, valeur, changement
     *
     * @return array<string, string> erreurs
     */
    public function saisir(array $c, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $date = $s->date('date_releve', true);
        if (null === $date && !isset($s->erreurs['date_releve'])) {
            $s->erreurs['date_releve'] = 'maison_patrimoine.erreurs.requis';
        }
        try {
            $valeur = Quantite::lire($s->brut('valeur')) ?? throw new \InvalidArgumentException('quantite');
        } catch (\InvalidArgumentException) {
            $s->erreurs['valeur'] = 'maison_patrimoine.releves.erreurs.valeur';
            $valeur = null;
        }
        if ([] !== $s->erreurs || null === $date || null === $valeur) {
            return $s->erreurs;
        }
        $releve = new Releve($date, $valeur, ModeReleve::Index->value === $c['mode'] && $s->coche('changement'));

        return $this->connexion->transaction(function () use ($c, $releve, $auteur): array {
            $this->verrouiller($c);
            $existants = array_column($this->compteurs->releves((int) $c['id']), 'releve');
            if (\in_array($releve->date, array_map(static fn (Releve $r): string => $r->date, $existants), true)) {
                return ['date_releve' => 'maison_patrimoine.releves.erreurs.date_prise'];
            }
            if (ModeReleve::Index->value === $c['mode'] && null !== ($erreur = ConsommationJournaliere::controlerIndex($existants, $releve))) {
                return ['valeur' => 'maison_patrimoine.releves.erreurs.'.$erreur];
            }
            $this->compteurs->ajouterReleve((int) $c['id'], $releve, $auteur->id);
            $this->journal->ecrire($auteur, GestionCompteurs::TYPE, 'releve_ajoute', ['entite_id' => (int) $c['id'], 'entite_code' => (string) $c['code'],
                'nouvelle' => Quantite::versBase($releve->valeur), 'commentaire' => $releve->date.($releve->changement ? ' (changement de compteur)' : '')]);

            return [];
        });
    }

    /**
     * Lecture et contrôle d'un import, sans rien écrire : relevés lus, erreurs de lecture, doublons.
     *
     * @param array<string, mixed> $c
     *
     * @return array{releves: list<Releve>, erreurs: list<array{ligne: int, cle: string, date?: string}>, doublons: list<array{ligne: int, date: string}>}
     */
    public function analyser(array $c, TableauCsv $tableau, ?int $colonneDate, ?int $colonneValeur, bool $entete): array
    {
        if (null === $colonneDate || null === $colonneValeur) {
            return ['releves' => [], 'erreurs' => [['ligne' => 0, 'cle' => null === $colonneDate ? 'colonne_date' : 'colonne_valeur']], 'doublons' => []];
        }
        $existants = array_column($this->compteurs->releves((int) $c['id']), 'releve');
        $prises = array_fill_keys(array_map(static fn (Releve $r): string => $r->date, $existants), true);
        $aujourdhui = Saisie::aujourdhui()->format('Y-m-d');
        $releves = [];
        $erreurs = [];
        $doublons = [];
        foreach ($tableau->lignes as $i => $cellules) {
            if ($entete && 0 === $i) {
                continue;
            }
            $date = LectureEcheancier::date($cellules[$colonneDate] ?? '');
            try {
                $valeur = Quantite::lire($cellules[$colonneValeur] ?? '');
            } catch (\InvalidArgumentException) {
                $valeur = null;
            }
            if (null === $date || $date > $aujourdhui) {
                $erreurs[] = ['ligne' => $i + 1, 'cle' => null === $date ? 'date' : 'date_future'];
                continue;
            }
            if (null === $valeur) {
                $erreurs[] = ['ligne' => $i + 1, 'cle' => 'valeur'];
                continue;
            }
            if (isset($prises[$date])) {
                $doublons[] = ['ligne' => $i + 1, 'date' => $date];
                continue;
            }
            $prises[$date] = true;
            $releves[] = new Releve($date, $valeur);
        }
        usort($releves, static fn (Releve $a, Releve $b): int => $a->date <=> $b->date);
        if (ModeReleve::Index->value === $c['mode']) {
            $tous = [...$existants];
            foreach ($releves as $r) {
                $erreur = ConsommationJournaliere::controlerIndex($tous, $r);
                if (null !== $erreur) {
                    $erreurs[] = ['ligne' => 0, 'cle' => $erreur, 'date' => $r->date];
                    break;
                }
                $tous[] = $r;
                usort($tous, static fn (Releve $a, Releve $b): int => $a->date <=> $b->date);
            }
        }
        if ([] === $releves && [] === $erreurs && [] === $doublons) {
            $erreurs[] = ['ligne' => 0, 'cle' => 'vide'];
        }

        return ['releves' => $releves, 'erreurs' => \array_slice($erreurs, 0, 10), 'doublons' => \array_slice($doublons, 0, 10)];
    }

    /**
     * Tout ou rien : le moindre refus ou doublon n'enregistre aucun relevé.
     *
     * @param array<string, mixed> $c
     *
     * @return array{releves: list<Releve>, erreurs: list<array{ligne: int, cle: string, date?: string}>, doublons: list<array{ligne: int, date: string}>}
     */
    public function importer(array $c, TableauCsv $tableau, ?int $colonneDate, ?int $colonneValeur, bool $entete, Utilisateur $auteur): array
    {
        return $this->connexion->transaction(function () use ($c, $tableau, $colonneDate, $colonneValeur, $entete, $auteur): array {
            $this->verrouiller($c);
            $a = $this->analyser($c, $tableau, $colonneDate, $colonneValeur, $entete);
            if ([] !== $a['erreurs'] || [] !== $a['doublons']) {
                return $a;
            }
            foreach ($a['releves'] as $r) {
                $this->compteurs->ajouterReleve((int) $c['id'], $r, $auteur->id);
            }
            $premier = $a['releves'][0]->date;
            $dernier = $a['releves'][array_key_last($a['releves'])]->date;
            $this->journal->ecrire($auteur, GestionCompteurs::TYPE, 'releves_importes', ['entite_id' => (int) $c['id'], 'entite_code' => (string) $c['code'],
                'commentaire' => \count($a['releves']).' relevé(s) du '.$premier.' au '.$dernier]);

            return $a;
        });
    }

    /**
     * @param array<string, mixed> $c
     *
     * @throws OperationRefusee relevé d'un autre compteur ou introuvable
     */
    public function supprimer(array $c, int $releveId, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($c, $releveId, $auteur): void {
            $this->verrouiller($c);
            $r = $this->compteurs->releve($releveId);
            if (null === $r || $r['compteur_id'] !== (int) $c['id']) {
                throw new OperationRefusee('maison_patrimoine.erreurs.introuvable');
            }
            // Un changement de compteur sépare deux suites d'index : le retirer alors qu'un relevé
            // du nouveau compteur le suit joindrait les deux suites et fausserait les consommations.
            if ($r['releve']->changement) {
                foreach ($this->compteurs->releves((int) $c['id'], $r['releve']->date) as $suivant) {
                    if ($suivant['releve']->date > $r['releve']->date) {
                        if (!$suivant['releve']->changement) {
                            throw new OperationRefusee('maison_patrimoine.releves.erreurs.changement_suivi');
                        }
                        break;
                    }
                }
            }
            $this->compteurs->supprimerReleve($releveId);
            $this->journal->ecrire($auteur, GestionCompteurs::TYPE, 'releve_supprime', ['entite_id' => (int) $c['id'], 'entite_code' => (string) $c['code'],
                'ancienne' => Quantite::versBase($r['releve']->valeur), 'commentaire' => $r['releve']->date]);
        });
    }

    /**
     * @param array<string, mixed> $c
     *
     * @throws OperationRefusee
     */
    private function verrouiller(array $c): void
    {
        $this->compteurs->parId((int) $c['id'], true) ?? throw new OperationRefusee('maison_patrimoine.erreurs.introuvable');
    }
}
