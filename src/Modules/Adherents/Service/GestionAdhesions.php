<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Adherents\Service;

use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\JournalWriter;
use PortailAsso\Core\Infrastructure\Persistence\TiersDepot;
use PortailAsso\Core\Service\GestionTiers;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Modules\Adherents\Domain\Periode;
use PortailAsso\Modules\Adherents\Domain\Tarif;
use PortailAsso\Modules\Adherents\Infrastructure\AdhesionDepot;
use PortailAsso\Modules\Adherents\Infrastructure\TarifDepot;
use PortailAsso\Modules\Caisse\Domain\Montant;
use PortailAsso\Modules\Caisse\Domain\Nature;
use PortailAsso\Modules\Caisse\Domain\ReglesEncaissement;
use PortailAsso\Modules\Caisse\Infrastructure\ReferentielsCaisseDepot;
use PortailAsso\Modules\Caisse\Service\GestionEncaissements;

/**
 * Adhérer et renouveler (modules/adherents/SPECIFICATION.md §4.1 à §4.3) : la
 * cotisation est encaissée par la Caisse et l'adhésion créée dans la même
 * transaction ; l'annulation de l'encaissement annule l'adhésion et recalcule
 * les suivantes.
 */
final class GestionAdhesions
{
    public const TYPE = 'adherents.adhesion';

    /** Lien polymorphe de l'encaissement de la cotisation. */
    public const ENTITE = 'adherents.adhesion';

    public const QUALITE = 'adherent';

    public function __construct(
        private readonly AdhesionDepot $adhesions,
        private readonly TarifDepot $tarifs,
        private readonly TiersDepot $tiers,
        private readonly GestionTiers $gestionTiers,
        private readonly GestionEncaissements $encaissements,
        private readonly ReferentielsCaisseDepot $referentielsCaisse,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /**
     * @param array<string, mixed> $saisie tiers (id | nouveau), tiers_*, tarif, montant, moyen, caisse, cheque_*, date, commentaire
     *
     * @return array{0: ?array{tiers: int, numero: string, debut: \DateTimeImmutable, fin: \DateTimeImmutable}, 1: array<string, string>, 2: list<array{id: int, nom: string}>}
     */
    public function adherer(array $saisie, Utilisateur $auteur): array
    {
        $erreurs = [];
        $tarif = $this->tarif($saisie['tarif'] ?? null);
        if (null === $tarif) {
            $erreurs['tarif'] = 'adherents.erreurs.tarif';
        }
        $texteMontant = \is_string($saisie['montant'] ?? null) ? trim($saisie['montant']) : '';
        $montant = '' === $texteMontant && null !== $tarif && $tarif->montantCentimes > 0 ? $tarif->montantCentimes : Montant::lire($texteMontant);
        if (null === $montant) {
            $erreurs['montant'] = 'caisse.erreurs.montant';
        }
        [$paiement, $erreursPaiement] = $this->encaissements->paiement($saisie);
        $erreurs += $erreursPaiement;
        [$date, $erreurDate] = ReglesEncaissement::date($saisie['date'] ?? null, new \DateTimeImmutable('today'));
        if (null !== $erreurDate) {
            $erreurs['date'] = $erreurDate;
        }
        $commentaire = ReglesEncaissement::texte($saisie['commentaire'] ?? null, ReglesEncaissement::COMMENTAIRE_MAX);
        if (false === $commentaire) {
            $erreurs['commentaire'] = 'caisse.erreurs.trop_long';
        }
        $choix = \is_scalar($saisie['tiers'] ?? null) ? trim((string) $saisie['tiers']) : '';
        $nouveau = 'nouveau' === $choix;
        $tiersId = null;
        if (!$nouveau) {
            $tiers = 1 === preg_match('/^[1-9]\d{0,18}$/', $choix) ? $this->tiers->parId((int) $choix) : null;
            if ('' === $choix) {
                $erreurs['tiers'] = 'adherents.erreurs.tiers';
            } elseif (null === $tiers || $tiers->estAnonymise()) {
                $erreurs['tiers'] = 'caisse.erreurs.tiers_inconnu';
            } else {
                $tiersId = $tiers->id;
            }
        }
        $nature = $this->referentielsCaisse->natureParCode(Nature::COTISATION);
        if (null === $nature) {
            throw new OperationRefusee('adherents.erreurs.nature');
        }
        if ([] !== $erreurs || null === $tarif || null === $montant || null === $paiement || null === $date || false === $commentaire) {
            return [null, $erreurs, []];
        }

        return $this->connexion->transaction(function () use ($saisie, $nouveau, $tiersId, $tarif, $montant, $paiement, $date, $commentaire, $nature, $auteur): array {
            if ($nouveau) {
                $donnees = ['type' => 'personne'];
                foreach (['nom', 'prenom', 'telephone', 'email', 'informee', 'confirmer_doublon'] as $champ) {
                    $donnees[$champ] = $saisie['tiers_'.$champ] ?? null;
                }
                [$tiers, $erreursTiers, $doublons] = $this->gestionTiers->creer($donnees, $auteur);
                if (null === $tiers) {
                    $prefixees = [];
                    foreach ($erreursTiers as $champ => $cle) {
                        $prefixees['tiers_'.$champ] = $cle;
                    }

                    return [null, $prefixees + ([] === $doublons ? [] : ['tiers_doublon' => 'caisse.erreurs.doublon']), $doublons];
                }
                $tiersId = $tiers->id;
            }
            \assert(null !== $tiersId);
            $this->adhesions->verrouillerTiers($tiersId);
            $debut = Periode::debut($date, $this->adhesions->derniereFin($tiersId));
            $fin = Periode::fin($debut);
            $id = $this->adhesions->inserer($tiersId, $tarif->id, $montant, $date, $debut, $fin, $auteur->id);
            $numero = $this->encaissements->enregistrer($montant, $nature, $paiement, $date, $tiersId, $commentaire, self::ENTITE, $id, $auteur);
            $this->adhesions->noterEncaissement($id, $numero);
            $this->gestionTiers->ajouterQualite($tiersId, self::QUALITE, $auteur);
            $this->journal->ecrire($auteur, self::TYPE, 'creation', [
                'entite_id' => $id,
                'entite_code' => 'ADH-'.$id,
                'contexte' => ['tiers' => GestionTiers::code($tiersId), 'tarif' => $tarif->libelle, 'montant' => Montant::decimal($montant),
                    'debut' => $debut->format('Y-m-d'), 'fin' => $fin->format('Y-m-d'), 'encaissement' => $numero],
            ]);

            return [['tiers' => $tiersId, 'numero' => $numero, 'debut' => $debut, 'fin' => $fin], [], []];
        });
    }

    /**
     * Annulée avec son encaissement (appelé par la Caisse, dans sa transaction) ;
     * les adhésions suivantes du même tiers sont redatées.
     */
    public function annulerDepuisEncaissement(int $adhesionId, string $motif, Utilisateur $auteur): void
    {
        $adhesion = $this->adhesions->parId($adhesionId);
        if (null === $adhesion || $adhesion->estAnnulee()) {
            return;
        }
        $this->adhesions->verrouillerTiers($adhesion->tiersId);
        $this->adhesions->annuler($adhesionId, $motif);
        $this->journal->ecrire($auteur, self::TYPE, 'annulation', ['entite_id' => $adhesionId, 'entite_code' => 'ADH-'.$adhesionId, 'commentaire' => $motif,
            'contexte' => ['tiers' => GestionTiers::code($adhesion->tiersId), 'encaissement' => $adhesion->encaissementNumero]]);
        $suite = $this->adhesions->suite($adhesion->tiersId);
        foreach (Periode::enchainer(array_map(static fn (array $a): array => ['id' => $a['id'], 'paye_le' => $a['paye_le']], $suite)) as $id => $dates) {
            $avant = array_values(array_filter($suite, static fn (array $a): bool => $a['id'] === $id))[0];
            if ($avant['debut'] !== $dates['debut']->format('Y-m-d') || $avant['fin'] !== $dates['fin']->format('Y-m-d')) {
                $this->adhesions->redater($id, $dates['debut'], $dates['fin']);
                $this->journal->ecrire($auteur, self::TYPE, 'redatee', ['entite_id' => $id, 'entite_code' => 'ADH-'.$id,
                    'contexte' => ['debut' => $dates['debut']->format('Y-m-d'), 'fin' => $dates['fin']->format('Y-m-d'), 'avant' => $avant['debut'].' → '.$avant['fin']]]);
            }
        }
    }

    /** @return list<Tarif> */
    public function tarifsActifs(): array
    {
        return $this->tarifs->tous(true);
    }

    private function tarif(mixed $choix): ?Tarif
    {
        foreach ($this->tarifs->tous(true) as $tarif) {
            if (\is_scalar($choix) && (string) $tarif->id === (string) $choix) {
                return $tarif;
            }
        }

        return null;
    }
}
