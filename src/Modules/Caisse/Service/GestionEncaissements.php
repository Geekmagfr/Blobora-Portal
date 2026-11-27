<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Caisse\Service;

use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\JournalWriter;
use PortailAsso\Core\Infrastructure\Persistence\TiersDepot;
use PortailAsso\Core\Service\GestionTiers;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Modules\Caisse\Domain\Encaissement;
use PortailAsso\Modules\Caisse\Domain\Montant;
use PortailAsso\Modules\Caisse\Domain\Moyen;
use PortailAsso\Modules\Caisse\Domain\Nature;
use PortailAsso\Modules\Caisse\Domain\ReglesEncaissement;
use PortailAsso\Modules\Caisse\Domain\TypePiece;
use PortailAsso\Modules\Caisse\Infrastructure\EncaissementDepot;
use PortailAsso\Modules\Caisse\Infrastructure\ReferentielsCaisseDepot;
use PortailAsso\Modules\Caisse\Infrastructure\SequenceDepot;
use PortailAsso\Modules\Caisse\Paheko\PasserellePaheko;

/**
 * Encaisser et annuler (modules/adherents/SPECIFICATION.md §3.1, §3.2, ADR 0030).
 * Un encaissement ne se modifie jamais : une erreur s'annule avec un motif.
 */
final class GestionEncaissements
{
    public const TYPE = 'caisse.encaissement';

    /** Lien polymorphe qualifié : « stock.sortie », « adherents.adhesion »… */
    private const ENTITE = '/^[a-z][a-z0-9]*\.[a-z][a-z0-9_]*$/';

    public function __construct(
        private readonly EncaissementDepot $encaissements,
        private readonly ReferentielsCaisseDepot $referentiels,
        private readonly SequenceDepot $sequences,
        private readonly TiersDepot $tiers,
        private readonly GestionTiers $gestionTiers,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
        private readonly LiaisonsCaisse $liaisons,
        private readonly PasserellePaheko $passerelle,
    ) {
    }

    /**
     * Encaissement saisi dans le formulaire du portail.
     *
     * @param array<string, mixed> $saisie montant, nature, moyen, caisse, cheque_numero, cheque_banque, tiers (id | nouveau), tiers_*, date, commentaire, entite_type, entite_id
     *
     * @return array{0: ?string, 1: array<string, string>, 2: list<array{id: int, nom: string}>} numéro, erreurs, doublons possibles du nouveau tiers
     *
     * @throws OperationRefusee fiche déjà encaissée
     */
    public function encaisser(array $saisie, Utilisateur $auteur, ?string $natureImposee = null): array
    {
        $erreurs = [];
        $montant = Montant::lire($saisie['montant'] ?? null);
        if (null === $montant) {
            $erreurs['montant'] = 'caisse.erreurs.montant';
        }
        $nature = $this->nature($saisie['nature'] ?? null, $natureImposee);
        if (null === $nature) {
            $erreurs['nature'] = 'caisse.erreurs.nature';
        }
        [$paiement, $erreursPaiement] = $this->paiement($saisie);
        $erreurs += $erreursPaiement;
        [$date, $erreurDate] = ReglesEncaissement::date($saisie['date'] ?? null, new \DateTimeImmutable('today'));
        if (null !== $erreurDate) {
            $erreurs['date'] = $erreurDate;
        }
        $commentaire = ReglesEncaissement::texte($saisie['commentaire'] ?? null, ReglesEncaissement::COMMENTAIRE_MAX);
        if (false === $commentaire) {
            $erreurs['commentaire'] = 'caisse.erreurs.trop_long';
        }
        $choixTiers = \is_scalar($saisie['tiers'] ?? null) ? trim((string) $saisie['tiers']) : '';
        $nouveau = 'nouveau' === $choixTiers;
        $tiersId = null;
        if (!$nouveau && '' !== $choixTiers) {
            $tiers = 1 === preg_match('/^[1-9]\d{0,18}$/', $choixTiers) ? $this->tiers->parId((int) $choixTiers) : null;
            if (null === $tiers || $tiers->estAnonymise()) {
                $erreurs['tiers'] = 'caisse.erreurs.tiers_inconnu';
            } else {
                $tiersId = $tiers->id;
            }
        } elseif ('' === $choixTiers && null !== $nature && $nature->nomObligatoire) {
            $erreurs['tiers'] = 'caisse.erreurs.tiers_obligatoire';
        }
        [$entiteType, $entiteId] = self::lien($saisie);
        // Une fiche gérée par un autre module (adhésion…) ne se rattache pas depuis le formulaire libre.
        if (null !== $entiteType && null !== $this->liaisons->pour($entiteType)) {
            [$entiteType, $entiteId] = [null, null];
        }
        if (null !== $entiteType && null !== $entiteId && $this->encaissements->lienActifExiste($entiteType, $entiteId)) {
            throw new OperationRefusee('caisse.erreurs.deja_encaisse');
        }
        if ([] !== $erreurs || null === $montant || null === $nature || null === $date || null === $paiement || false === $commentaire) {
            return [null, $erreurs, []];
        }

        return $this->connexion->transaction(function () use ($saisie, $nouveau, $tiersId, $montant, $nature, $paiement, $date, $commentaire, $entiteType, $entiteId, $auteur): array {
            if ($nouveau) {
                [$tiers, $erreursTiers, $doublons] = $this->gestionTiers->creer(self::saisieTiers($saisie), $auteur);
                if (null === $tiers) {
                    $prefixees = [];
                    foreach ($erreursTiers as $champ => $cle) {
                        $prefixees['tiers_'.$champ] = $cle;
                    }

                    return [null, $prefixees + ([] === $doublons ? [] : ['tiers_doublon' => 'caisse.erreurs.doublon']), $doublons];
                }
                $tiersId = $tiers->id;
            }

            return [$this->enregistrer($montant, $nature, $paiement, $date, $tiersId, $commentaire, $entiteType, $entiteId, $auteur), [], []];
        });
    }

    /**
     * Enregistre un encaissement déjà validé ; dans la transaction de l'appelant s'il y en a une.
     *
     * @param array{moyen: Moyen, caisse: ?int, cheque_numero: ?string, cheque_banque: ?string} $paiement
     *
     * @throws OperationRefusee fiche déjà encaissée
     */
    public function enregistrer(int $montant, Nature $nature, array $paiement, \DateTimeImmutable $date, ?int $tiersId, ?string $commentaire,
        ?string $entiteType, ?int $entiteId, Utilisateur $auteur): string
    {
        return $this->connexion->transaction(function () use ($montant, $nature, $paiement, $date, $tiersId, $commentaire, $entiteType, $entiteId, $auteur): string {
            $numero = $this->sequences->suivant(TypePiece::Encaissement, (int) $date->format('Y'));
            try {
                $id = $this->encaissements->inserer([
                    'numero' => $numero, 'date' => $date->format('Y-m-d'), 'montant' => $montant, 'nature' => $nature->id, 'moyen' => $paiement['moyen']->value,
                    'cheque_numero' => $paiement['cheque_numero'], 'cheque_banque' => $paiement['cheque_banque'], 'caisse' => $paiement['caisse'],
                    'tiers' => $tiersId, 'commentaire' => $commentaire, 'entite_type' => $entiteType, 'entite_id' => $entiteId, 'auteur' => $auteur->id,
                ]);
            } catch (\PDOException $e) {
                // Deux encaissements simultanés de la même fiche : l'index unique tranche.
                if ('23000' === $e->getCode() && null !== $entiteType) {
                    throw new OperationRefusee('caisse.erreurs.deja_encaisse');
                }
                throw $e;
            }
            $this->journal->ecrire($auteur, self::TYPE, 'creation', [
                'entite_id' => $id,
                'entite_code' => $numero,
                'commentaire' => $commentaire,
                'contexte' => array_filter([
                    'montant' => Montant::decimal($montant),
                    'nature' => $nature->libelle,
                    'moyen' => $paiement['moyen']->value,
                    'caisse' => null === $paiement['caisse'] ? null : $this->referentiels->caisse($paiement['caisse'])?->libelle,
                    'date' => $date->format('Y-m-d'),
                    'tiers' => null === $tiersId ? null : GestionTiers::code($tiersId),
                    'lien' => null === $entiteType ? null : $entiteType.':'.$entiteId,
                ], static fn ($v): bool => null !== $v),
            ]);
            if (null !== $tiersId) {
                $this->tiers->noterInteraction($tiersId);
            }
            $this->passerelle->planifier('encaissement', $id);

            return $numero;
        });
    }

    /**
     * Moyen, caisse et chèque saisis.
     *
     * @param array<string, mixed> $saisie
     *
     * @return array{0: ?array{moyen: Moyen, caisse: ?int, cheque_numero: ?string, cheque_banque: ?string}, 1: array<string, string>}
     */
    public function paiement(array $saisie): array
    {
        $erreurs = [];
        $moyen = Moyen::tryFrom(\is_string($saisie['moyen'] ?? null) ? $saisie['moyen'] : '');
        if (null === $moyen) {
            return [null, ['moyen' => 'caisse.erreurs.moyen']];
        }
        $caisseId = null;
        if ($moyen->passeParCaisse()) {
            $choix = \is_scalar($saisie['caisse'] ?? null) ? (string) $saisie['caisse'] : '';
            $caisse = 1 === preg_match('/^[1-9]\d{0,18}$/', $choix) ? $this->referentiels->caisse((int) $choix) : null;
            if (null === $caisse || !$caisse->actif) {
                $erreurs['caisse'] = 'caisse.erreurs.caisse';
            } else {
                $caisseId = $caisse->id;
            }
        }
        $numero = null;
        $banque = null;
        if (Moyen::Cheque === $moyen) {
            $numero = ReglesEncaissement::texte($saisie['cheque_numero'] ?? null, 30);
            $banque = ReglesEncaissement::texte($saisie['cheque_banque'] ?? null, 60);
            if (false === $numero) {
                $erreurs['cheque_numero'] = 'caisse.erreurs.trop_long';
            }
            if (false === $banque) {
                $erreurs['cheque_banque'] = 'caisse.erreurs.trop_long';
            }
        }
        if ([] !== $erreurs || false === $numero || false === $banque) {
            return [null, $erreurs];
        }

        return [['moyen' => $moyen, 'caisse' => $caisseId, 'cheque_numero' => $numero, 'cheque_banque' => $banque], []];
    }

    /**
     * Annuler (motif obligatoire). Le gestionnaire annule tout ce qui n'est pas
     * remis ; l'auteur annule le sien pendant 15 minutes.
     *
     * @throws OperationRefusee
     */
    public function annuler(Encaissement $encaissement, mixed $motif, Utilisateur $auteur, bool $peutTout): void
    {
        if ($encaissement->estAnnule()) {
            throw new OperationRefusee('caisse.erreurs.deja_annule');
        }
        if ($encaissement->estRemis()) {
            throw new OperationRefusee('caisse.erreurs.annulation_remis');
        }
        if (!$peutTout && !$this->annulableParAuteur($encaissement, $auteur)) {
            throw new OperationRefusee('caisse.erreurs.annulation_droit');
        }
        $texte = ReglesEncaissement::texte($motif, ReglesEncaissement::COMMENTAIRE_MAX);
        if (null === $texte || false === $texte) {
            throw new OperationRefusee('caisse.erreurs.motif');
        }
        $this->connexion->transaction(function () use ($encaissement, $texte, $auteur): void {
            $this->encaissements->verrouiller($encaissement->id);
            if (!$this->encaissements->annuler($encaissement->id, $texte, $auteur->id)) {
                throw new OperationRefusee('caisse.erreurs.conflit');
            }
            $this->journal->ecrire($auteur, self::TYPE, 'annulation', [
                'entite_id' => $encaissement->id,
                'entite_code' => $encaissement->numero,
                'commentaire' => $texte,
                'contexte' => ['montant' => Montant::decimal($encaissement->montantCentimes), 'nature' => $encaissement->natureLibelle],
            ]);
            $this->passerelle->planifier('encaissement', $encaissement->id);
            // Une adhésion payée par cet encaissement est annulée avec lui (§4.3).
            if (null !== $encaissement->entiteType && null !== $encaissement->entiteId) {
                $this->liaisons->pour($encaissement->entiteType)?->encaissementAnnule($encaissement->entiteId, $texte, $auteur);
            }
        });
    }

    public function annulableParAuteur(Encaissement $encaissement, Utilisateur $utilisateur): bool
    {
        return $encaissement->encaissePar === $utilisateur->id && !$encaissement->estAnnule() && !$encaissement->estRemis()
            && ReglesEncaissement::annulableParAuteur($encaissement->creeLe, new \DateTimeImmutable('now'));
    }

    /** @return list<Nature> natures proposées dans le formulaire libre */
    public function naturesLibres(): array
    {
        return array_values(array_filter($this->referentiels->natures(true), static fn (Nature $n): bool => $n->libre));
    }

    private function nature(mixed $choix, ?string $imposee): ?Nature
    {
        if (null !== $imposee) {
            $nature = $this->referentiels->natureParCode($imposee);

            return null !== $nature && $nature->actif ? $nature : null;
        }
        foreach ($this->naturesLibres() as $nature) {
            if (\is_scalar($choix) && (string) $nature->id === (string) $choix) {
                return $nature;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $saisie
     *
     * @return array{0: ?string, 1: ?int}
     */
    private static function lien(array $saisie): array
    {
        $type = \is_string($saisie['entite_type'] ?? null) ? $saisie['entite_type'] : '';
        $id = \is_scalar($saisie['entite_id'] ?? null) ? (string) $saisie['entite_id'] : '';
        if (1 !== preg_match(self::ENTITE, $type) || mb_strlen($type) > 50 || 1 !== preg_match('/^[1-9]\d{0,18}$/', $id)) {
            return [null, null];
        }

        return [$type, (int) $id];
    }

    /**
     * @param array<string, mixed> $saisie
     *
     * @return array<string, mixed>
     */
    private static function saisieTiers(array $saisie): array
    {
        $tiers = ['type' => 'personne'];
        foreach (['nom', 'prenom', 'telephone', 'email', 'informee', 'confirmer_doublon'] as $champ) {
            $tiers[$champ] = $saisie['tiers_'.$champ] ?? null;
        }

        return $tiers;
    }
}
