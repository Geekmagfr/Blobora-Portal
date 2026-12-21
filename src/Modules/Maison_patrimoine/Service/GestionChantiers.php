<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Service;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\ListeDepot;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Core\Service\ChampsPersonnalises;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Maison_patrimoine\Domain\CodePublic;
use Blobora\Modules\Maison_patrimoine\Domain\Dates;
use Blobora\Modules\Maison_patrimoine\Domain\EtatChantier;
use Blobora\Modules\Maison_patrimoine\Domain\ModeleChantier;
use Blobora\Modules\Maison_patrimoine\Domain\Montant;
use Blobora\Modules\Maison_patrimoine\Domain\Rattachement;
use Blobora\Modules\Maison_patrimoine\Infrastructure\ChantierDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\CibleChampsChantier;
use Blobora\Modules\Maison_patrimoine\Infrastructure\InterventionDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\JalonDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\LigneDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\PieceDepot;

/**
 * Chantiers (SPECIFICATION §4.2). Le budget n'est lu dans la saisie que si $finances est
 * vrai ; il est journalisé sous le type des finances, jamais sous celui du chantier (§4.7).
 */
final class GestionChantiers
{
    public const TYPE = 'maison_patrimoine.chantier';

    public const LISTE_TYPES = 'maison_patrimoine.type_travaux';

    public const TITRE_MAX = 150;

    private const DESCRIPTION_MAX = 10_000;

    public const MOTIF_MAX = 500;

    public function __construct(
        private readonly ChantierDepot $chantiers,
        private readonly JalonDepot $jalons,
        private readonly LigneDepot $lignes,
        private readonly InterventionDepot $interventions,
        private readonly PieceDepot $pieces,
        private readonly ListeDepot $listes,
        private readonly ChampsPersonnalises $champs,
        private readonly CibleChampsChantier $cible,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
        private readonly Traducteur $traducteur,
        private readonly GestionCahier $cahier,
    ) {
    }

    /**
     * Crée un chantier ; un modèle ajoute son type de travaux (s'il n'est pas choisi) et ses jalons.
     *
     * @param array<string, mixed> $saisie
     *
     * @return array{0: ?string, 1: array<string, string>} code, erreurs
     */
    public function creer(array $saisie, Utilisateur $auteur, bool $finances): array
    {
        $s = new Saisie($saisie);
        $modele = ModeleChantier::tryFrom($s->brut('modele'));
        if (null === $modele && '' !== $s->brut('modele')) {
            $s->erreurs['modele'] = 'maison_patrimoine.erreurs.valeur';
        }
        [$d, $pieces, $budget] = $this->valider($s, null, $finances);
        if (null !== $modele && null === $d['type_id']) {
            $type = $this->listes->valeurParCode(self::LISTE_TYPES, $modele->typeTravaux());
            $d['type_id'] = null !== $type && $type->actif ? $type->id : null;
        }
        if ([] !== $s->erreurs) {
            return [null, $s->erreurs];
        }
        $code = CodePublic::generer();
        $this->connexion->transaction(function () use ($code, $d, $pieces, $budget, $modele, $auteur): void {
            $id = $this->chantiers->creer($code, $d, $budget, $auteur->id);
            $this->chantiers->definirPieces($id, $pieces);
            foreach (null === $modele ? [] : $modele->jalons() as $jalon) {
                $this->jalons->creer($id, ['libelle' => $this->traducteur->t('maison_patrimoine.modeles.jalons.'.$jalon), 'date_prevue' => null, 'debut_reel' => null, 'fin_reelle' => null, 'commentaire' => null]);
            }
            $this->journal->ecrire($auteur, self::TYPE, 'creation', ['entite_id' => $id, 'entite_code' => $code, 'contexte' => null === $modele ? [] : ['modele' => $modele->value]]);
            $this->journaliserBudget($auteur, $id, $code, null, $budget);
            if (null !== $modele?->plan()) {
                $this->cahier->ouvrir($id, $code, $modele->plan(), $auteur);
            }
        });

        return [$code, []];
    }

    /**
     * @param array<string, mixed> $c chantier enregistré
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     *
     * @throws ConflitDeVersion
     */
    public function modifier(array $c, array $saisie, Utilisateur $auteur, bool $finances): array
    {
        $s = new Saisie($saisie);
        [$d, $pieces, $budget] = $this->valider($s, $c, $finances);
        if ([] !== $s->erreurs) {
            return $s->erreurs;
        }
        $id = (int) $c['id'];
        $code = (string) $c['code'];
        $this->connexion->transaction(function () use ($c, $d, $pieces, $budget, $finances, $s, $id, $code, $auteur): void {
            $anciennes = $this->chantiers->pieces($id);
            $ancienBudget = $finances ? $this->chantiers->budget($id) : null;
            if (!$this->chantiers->modifier($id, $s->version(), $d)) {
                throw new ConflitDeVersion();
            }
            $this->chantiers->definirPieces($id, $pieces);
            $noms = static function (array $liste): ?string {
                $noms = array_column($liste, 'nom');

                return [] === $noms ? null : implode(', ', $noms);
            };
            $this->journal->ecrireModifications($auteur, self::TYPE, $id, $code, [
                'titre' => [$c['titre'], $d['titre']],
                'type' => [$c['type'], null === $d['type_id'] ? null : $this->listes->valeur((int) $d['type_id'])?->libelle],
                'description' => [$c['description'], $d['description']],
                'debut_prevu' => [$c['debut_prevu'], $d['debut_prevu']],
                'fin_prevue' => [$c['fin_prevue'], $d['fin_prevue']],
                'debut_reel' => [$c['debut_reel'], $d['debut_reel']],
                'fin_reelle' => [$c['fin_reelle'], $d['fin_reelle']],
                'pieces' => [$noms($anciennes), $noms($this->chantiers->pieces($id))],
            ]);
            $this->champs->journaliser($auteur, self::TYPE, $id, $code, $this->cible, ChampsPersonnalises::decoder($c['champs_perso']), ChampsPersonnalises::decoder($d['champs_perso']));
            if ($finances && $ancienBudget !== $budget) {
                $this->chantiers->definirBudget($id, $budget);
                $this->journaliserBudget($auteur, $id, $code, $ancienBudget, $budget);
            }
        });

        return [];
    }

    /**
     * Change l'état (§4.2.2) : « Terminé » exige la date de fin réelle, « Abandonné » un motif ;
     * rouvrir un chantier efface l'une ou l'autre.
     *
     * @param array<string, mixed> $c
     * @param array<string, mixed> $saisie etat, debut_reel, fin_reelle, motif_abandon, version
     *
     * @return array<string, string> erreurs
     *
     * @throws OperationRefusee
     */
    public function changerEtat(array $c, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $etat = EtatChantier::tryFrom($s->brut('etat')) ?? throw new OperationRefusee('maison_patrimoine.erreurs.valeur');
        $debut = null === $c['debut_reel'] ? null : (string) $c['debut_reel'];
        $fin = null;
        $motif = null;
        if (EtatChantier::Envisage === $etat) {
            $debut = null;
        } elseif (EtatChantier::EnCours === $etat) {
            $debut = $s->date('debut_reel', true) ?? $debut;
        } elseif (EtatChantier::Termine === $etat) {
            $fin = $s->date('fin_reelle', true);
            if (null === $fin && !isset($s->erreurs['fin_reelle'])) {
                $s->erreurs['fin_reelle'] = 'maison_patrimoine.chantiers.erreurs.fin_requise';
            }
            if (Dates::inversees($debut, $fin)) {
                $s->erreurs['fin_reelle'] = 'maison_patrimoine.erreurs.dates_inversees';
            }
        } else {
            $motif = $s->texte('motif_abandon', self::MOTIF_MAX);
            if (null === $motif) {
                $s->erreurs['motif_abandon'] = 'maison_patrimoine.chantiers.erreurs.motif_requis';
            }
        }
        if ([] !== $s->erreurs) {
            return $s->erreurs;
        }
        $id = (int) $c['id'];
        $this->connexion->transaction(function () use ($c, $s, $id, $etat, $debut, $fin, $motif, $auteur): void {
            if (!$this->chantiers->changerEtat($id, $s->version(), $etat->value, $debut, $fin, $motif)) {
                throw new ConflitDeVersion();
            }
            $libelle = fn (string $e): string => $this->traducteur->t('maison_patrimoine.etats.'.$e);
            if ($c['etat'] !== $etat->value) {
                $this->journal->ecrire($auteur, self::TYPE, 'changement_etat', ['entite_id' => $id, 'entite_code' => (string) $c['code'], 'champ' => 'etat',
                    'ancienne' => $libelle((string) $c['etat']), 'nouvelle' => $libelle($etat->value), 'commentaire' => $motif]);
            }
            $this->journal->ecrireModifications($auteur, self::TYPE, $id, (string) $c['code'], ['debut_reel' => [$c['debut_reel'], $debut], 'fin_reelle' => [$c['fin_reelle'], $fin]]);
        });

        return [];
    }

    /**
     * Met à la corbeille. Un chantier qui porte un coût demande aussi
     * `finances` (§13) ; le refus ne dit rien des montants.
     *
     * @throws OperationRefusee
     */
    public function mettreALaCorbeille(int $id, Utilisateur $auteur, bool $finances): void
    {
        $this->connexion->transaction(function () use ($id, $auteur, $finances): void {
            $c = $this->chantiers->parId($id, false, true) ?? throw new OperationRefusee('maison_patrimoine.erreurs.introuvable');
            if (!$finances && ($this->lignes->nombreDuChantier($id) > 0 || $this->interventions->porteUnCout(Rattachement::chantier($c)))) {
                throw new OperationRefusee('maison_patrimoine.chantiers.erreurs.corbeille_finances');
            }
            $this->chantiers->definirCorbeille($id, true);
            $this->journal->ecrire($auteur, self::TYPE, 'corbeille', ['entite_id' => $id, 'entite_code' => (string) $c['code']]);
        });
    }

    /**
     * @param array<string, mixed>|null $actuel
     *
     * @return array{0: array<string, mixed>, 1: list<int>, 2: ?int} colonnes, pièces, budget en centimes
     */
    private function valider(Saisie $s, ?array $actuel, bool $finances): array
    {
        $d = ['titre' => $s->ligne('titre', self::TITRE_MAX, true), 'description' => $s->texte('description', self::DESCRIPTION_MAX)];
        $d['type_id'] = $s->id('type_id');
        if ('' !== $s->brut('type_id') && !$this->typeValide($d['type_id'], (int) ($actuel['type_id'] ?? 0))) {
            $s->erreurs['type_id'] = 'maison_patrimoine.erreurs.valeur';
        }
        $d['debut_prevu'] = $s->date('debut_prevu');
        $d['fin_prevue'] = $s->date('fin_prevue');
        if (Dates::inversees($d['debut_prevu'], $d['fin_prevue'])) {
            $s->erreurs['fin_prevue'] = 'maison_patrimoine.erreurs.dates_inversees';
        }
        // Dates réelles : seulement celles que l'état du chantier permet (§4.2.2).
        $etat = null === $actuel ? EtatChantier::Envisage : EtatChantier::from((string) $actuel['etat']);
        $d['debut_reel'] = EtatChantier::Envisage === $etat ? null : $s->date('debut_reel', true);
        $d['fin_reelle'] = null;
        if (EtatChantier::Termine === $etat) {
            $d['fin_reelle'] = $s->date('fin_reelle', true);
            if (null === $d['fin_reelle'] && !isset($s->erreurs['fin_reelle'])) {
                $s->erreurs['fin_reelle'] = 'maison_patrimoine.chantiers.erreurs.fin_requise';
            }
        }
        if (Dates::inversees($d['debut_reel'], $d['fin_reelle'])) {
            $s->erreurs['fin_reelle'] = 'maison_patrimoine.erreurs.dates_inversees';
        }
        $dejaLiees = null === $actuel ? [] : array_column($this->chantiers->pieces((int) $actuel['id']), 'id');
        $pieces = [];
        foreach ($s->ids('pieces') as $id) {
            $piece = $this->pieces->parId($id);
            if (null === $piece || (!$piece['actif'] && !\in_array($id, $dejaLiees, true))) {
                $s->erreurs['pieces'] = 'maison_patrimoine.erreurs.valeur';
                continue;
            }
            $pieces[] = $id;
        }
        $budget = null;
        if ($finances) {
            try {
                $budget = Montant::lire($s->brut('budget'));
            } catch (\InvalidArgumentException) {
                $s->erreurs['budget'] = 'maison_patrimoine.erreurs.montant';
            }
        }
        $definitions = $this->champs->pour($this->cible);
        [$valeurs, $erreurs] = $this->champs->valider($this->cible, $definitions, $s->valeur('cp'), null === $actuel ? [] : ChampsPersonnalises::decoder($actuel['champs_perso']));
        $s->erreurs += $erreurs;
        $d['champs_perso'] = ChampsPersonnalises::encoder($valeurs);

        return [$d, $pieces, $budget];
    }

    private function typeValide(?int $id, int $actuel): bool
    {
        $valeur = null === $id ? null : $this->listes->valeur($id);
        $liste = $this->listes->liste(self::LISTE_TYPES);

        return null !== $valeur && null !== $liste && $valeur->listeId === $liste->id && ($valeur->actif || $id === $actuel);
    }

    private function journaliserBudget(Utilisateur $auteur, int $id, string $code, ?int $ancien, ?int $nouveau): void
    {
        $this->journal->ecrireModifications($auteur, GestionCouts::TYPE, $id, $code, ['budget' => [Montant::versBase($ancien), Montant::versBase($nouveau)]]);
    }
}
