<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Service;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\TiersDepot;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Maison_patrimoine\Domain\Bilan;
use Blobora\Modules\Maison_patrimoine\Domain\EtatChantier;
use Blobora\Modules\Maison_patrimoine\Domain\Ligne;
use Blobora\Modules\Maison_patrimoine\Domain\Montant;
use Blobora\Modules\Maison_patrimoine\Domain\NatureLigne;
use Blobora\Modules\Maison_patrimoine\Infrastructure\ChantierDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\LigneDepot;

/**
 * Coûts des chantiers (SPECIFICATION §4.4) : à n'appeler que pour un compte qui a
 * `maison_patrimoine.finances`. Tout est journalisé sous un type d'entité distinct de
 * celui du chantier (§4.7) ; un tiers n'y figure que par son identifiant.
 */
final class GestionCouts
{
    public const TYPE = 'maison_patrimoine.finance';

    public function __construct(
        private readonly LigneDepot $lignes,
        private readonly ChantierDepot $chantiers,
        private readonly TiersDepot $tiers,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
        private readonly Traducteur $traducteur,
    ) {
    }

    /**
     * Bilans des chantiers donnés.
     *
     * @param list<array<string, mixed>> $chantiers
     *
     * @return array<int, Bilan> identifiant => bilan
     */
    public function bilans(array $chantiers): array
    {
        $ids = array_map(static fn (array $c): int => (int) $c['id'], $chantiers);
        $lignes = $this->lignes->desChantiers($ids);
        $budgets = $this->chantiers->budgets($ids);
        $bilans = [];
        foreach ($chantiers as $c) {
            $id = (int) $c['id'];
            $bilans[$id] = Bilan::calculer(EtatChantier::from((string) $c['etat']), $budgets[$id] ?? null, array_map(Ligne::depuisBase(...), $lignes[$id] ?? []));
        }

        return $bilans;
    }

    /**
     * Vue consolidée (§4.4.3) : les chantiers envisagés sont totalisés à part.
     *
     * @param list<array<string, mixed>> $chantiers
     *
     * @return array{bilans: array<int, Bilan>, engages: list<array<string, mixed>>, envisages: list<array<string, mixed>>, total: Bilan, total_envisages: Bilan}
     */
    public function consolider(array $chantiers): array
    {
        $bilans = $this->bilans($chantiers);
        $envisage = static fn (array $c): bool => EtatChantier::Envisage->value === $c['etat'];
        $engages = array_values(array_filter($chantiers, static fn (array $c): bool => !$envisage($c)));
        $envisages = array_values(array_filter($chantiers, $envisage));
        $total = static fn (array $liste): Bilan => Bilan::total(array_map(static fn (array $c): Bilan => $bilans[(int) $c['id']], $liste));

        return ['bilans' => $bilans, 'engages' => $engages, 'envisages' => $envisages, 'total' => $total($engages), 'total_envisages' => $total($envisages)];
    }

    /**
     * Lignes d'un chantier, avec le nom du tiers et le libellé du devis lié.
     *
     * @return list<array<string, mixed>>
     */
    public function lignes(int $chantierId): array
    {
        $lignes = $this->lignes->duChantier($chantierId);
        $libelles = array_column($lignes, 'libelle', 'id');

        return array_map(fn (array $l): array => ['montant_affiche' => Montant::afficher(Montant::depuisBase($l['montant'])), 'tiers' => null === $l['tiers_id'] ? null : $this->tiers->nomDe((int) $l['tiers_id']),
            'devis' => null === $l['devis_id'] ? null : ($libelles[$l['devis_id']] ?? null)] + $l, $lignes);
    }

    /**
     * Devis retenus du chantier, proposés pour une facture, un avoir ou un paiement.
     *
     * @return list<array{valeur: string, libelle: string}>
     */
    public function devisRetenus(int $chantierId): array
    {
        $choix = [];
        foreach ($this->lignes->duChantier($chantierId) as $l) {
            if (Ligne::depuisBase($l)->estDevisRetenu()) {
                $choix[] = ['valeur' => (string) $l['id'], 'libelle' => $l['libelle'].' — '.Montant::afficher(Montant::depuisBase($l['montant']))];
            }
        }

        return $choix;
    }

    /**
     * @param array<string, mixed> $c chantier
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     */
    public function creer(array $c, NatureLigne $nature, array $saisie, Utilisateur $auteur): array
    {
        return $this->connexion->transaction(function () use ($c, $nature, $saisie, $auteur): array {
            $this->verrouiller($c);
            $s = new Saisie($saisie);
            $d = $this->valider($s, $c, $nature, null);
            if ([] !== $s->erreurs) {
                return $s->erreurs;
            }
            $this->lignes->creer((int) $c['id'], $nature->value, $d, $auteur->id);
            $this->tracer($c, $auteur, 'ligne_ajoutee', $nature, null, Montant::versBase($d['montant']), $d['libelle']);

            return [];
        });
    }

    /**
     * @param array<string, mixed> $c
     * @param array<string, mixed> $l ligne enregistrée ; sa nature ne change pas
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     *
     * @throws ConflitDeVersion
     */
    public function modifier(array $c, array $l, array $saisie, Utilisateur $auteur): array
    {
        return $this->connexion->transaction(function () use ($c, $l, $saisie, $auteur): array {
            $this->verrouiller($c);
            $s = new Saisie($saisie);
            $nature = NatureLigne::from((string) $l['nature']);
            $d = $this->valider($s, $c, $nature, $l);
            if ([] !== $s->erreurs) {
                return $s->erreurs;
            }
            if (!$this->lignes->modifier((int) $l['id'], $s->version(), $d)) {
                throw new ConflitDeVersion();
            }
            foreach ($this->pourJournal($l + ['centimes' => Montant::depuisBase($l['montant'])]) as $champ => $ancienne) {
                $nouvelle = $this->pourJournal(['centimes' => $d['montant']] + $d)[$champ];
                if ($ancienne !== $nouvelle) {
                    $this->journal->ecrire($auteur, self::TYPE, 'ligne_modifiee', ['entite_id' => (int) $c['id'], 'entite_code' => (string) $c['code'], 'champ' => $champ,
                        'ancienne' => $ancienne, 'nouvelle' => $nouvelle, 'commentaire' => $this->traducteur->t('maison_patrimoine.natures.'.$nature->value).' : '.$d['libelle']]);
                }
            }

            return [];
        });
    }

    /**
     * @param array<string, mixed> $c
     * @param array<string, mixed> $l
     *
     * @throws OperationRefusee devis auquel des lignes sont rattachées
     */
    public function supprimer(array $c, array $l, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($c, $l, $auteur): void {
            $this->verrouiller($c);
            if ($this->lignes->nombreRattachees((int) $l['id']) > 0) {
                throw new OperationRefusee('maison_patrimoine.couts.erreurs.devis_rattache');
            }
            $this->lignes->supprimer((int) $l['id']);
            $this->tracer($c, $auteur, 'ligne_supprimee', NatureLigne::from((string) $l['nature']), (string) $l['montant'], null, (string) $l['libelle']);
        });
    }

    /**
     * @param array<string, mixed> $c
     * @param array<string, mixed>|null $actuelle
     *
     * @return array{libelle: string, tiers_id: ?int, reference: ?string, date_ligne: ?string, montant: int, etat: ?string, solde: bool, devis_id: ?int}
     */
    private function valider(Saisie $s, array $c, NatureLigne $nature, ?array $actuelle): array
    {
        $etat = null;
        if ([] !== $nature->etats()) {
            $etat = '' === $s->brut('etat') ? $nature->etats()[0] : $s->brut('etat');
            if (!\in_array($etat, $nature->etats(), true)) {
                $s->erreurs['etat'] = 'maison_patrimoine.erreurs.valeur';
            }
        }
        $d = ['libelle' => $s->ligne('libelle', 150, true) ?? '', 'tiers_id' => $s->id('tiers_id'), 'reference' => $s->ligne('reference', 80), 'date_ligne' => $s->date('date_ligne'),
            'montant' => 0, 'etat' => $etat, 'solde' => NatureLigne::RETENU === $etat && $s->coche('solde'), 'devis_id' => $nature->accepteDevis() ? $s->id('devis_id') : null];
        try {
            $d['montant'] = Montant::lire($s->brut('montant')) ?? throw new \InvalidArgumentException('montant');
        } catch (\InvalidArgumentException) {
            $s->erreurs['montant'] = 'maison_patrimoine.erreurs.montant';
        }
        if (null === $d['date_ligne'] && !isset($s->erreurs['date_ligne']) && $nature->exigeDate($etat)) {
            $s->erreurs['date_ligne'] = 'maison_patrimoine.couts.erreurs.date_requise';
        }
        if ('' !== $s->brut('tiers_id')) {
            $tiers = null === $d['tiers_id'] ? null : $this->tiers->parId($d['tiers_id']);
            if (null === $tiers || ($tiers->estAnonymise() && $d['tiers_id'] !== (int) ($actuelle['tiers_id'] ?? 0))) {
                $s->erreurs['tiers_id'] = 'maison_patrimoine.erreurs.valeur';
            }
        }
        if ($nature->accepteDevis() && '' !== $s->brut('devis_id')) {
            $devis = null === $d['devis_id'] ? null : $this->lignes->parId($d['devis_id'], (int) $c['id']);
            if (null === $devis || !Ligne::depuisBase($devis)->estDevisRetenu()) {
                $s->erreurs['devis_id'] = 'maison_patrimoine.couts.erreurs.devis';
            }
        }
        if (null !== $actuelle && NatureLigne::Devis === $nature && NatureLigne::RETENU !== $etat && $this->lignes->nombreRattachees((int) $actuelle['id']) > 0) {
            $s->erreurs['etat'] = 'maison_patrimoine.couts.erreurs.devis_rattache';
        }

        return $d;
    }

    /** @param array<string, mixed> $c */
    private function verrouiller(array $c): void
    {
        $this->chantiers->parId((int) $c['id'], false, true) ?? throw new OperationRefusee('maison_patrimoine.erreurs.introuvable');
    }

    /**
     * Valeurs lisibles d'une ligne, sans le nom du tiers.
     *
     * @param array<string, mixed> $l
     *
     * @return array<string, ?string>
     */
    private function pourJournal(array $l): array
    {
        return ['libelle' => (string) $l['libelle'], 'montant' => Montant::versBase($l['centimes']), 'tiers' => null === $l['tiers_id'] ? null : 'T-'.$l['tiers_id'],
            'reference' => null === $l['reference'] ? null : (string) $l['reference'], 'date_ligne' => null === $l['date_ligne'] ? null : (string) $l['date_ligne'],
            'etat_ligne' => null === $l['etat'] ? null : $this->traducteur->t('maison_patrimoine.etats_lignes.'.$l['etat']),
            'solde' => $l['solde'] ? 'oui' : 'non', 'devis' => null === $l['devis_id'] ? null : '#'.$l['devis_id']];
    }

    /** @param array<string, mixed> $c */
    private function tracer(array $c, Utilisateur $auteur, string $evenement, NatureLigne $nature, ?string $ancienne, ?string $nouvelle, string $libelle): void
    {
        $this->journal->ecrire($auteur, self::TYPE, $evenement, ['entite_id' => (int) $c['id'], 'entite_code' => (string) $c['code'], 'champ' => 'nature_'.$nature->value,
            'ancienne' => $ancienne, 'nouvelle' => $nouvelle, 'commentaire' => $libelle]);
    }
}
