<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Service;

use PortailAsso\Core\Domain\Listes\ValeurListe;
use PortailAsso\Core\Domain\Paiement\DemandeEncaissement;
use PortailAsso\Core\Domain\Paiement\EncaissementsInterface;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\JournalWriter;
use PortailAsso\Core\Infrastructure\Persistence\ListeDepot;
use PortailAsso\Core\Infrastructure\Persistence\TiersDepot;
use PortailAsso\Core\Service\GestionTiers;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Modules\Stock\Domain\Disponibilite;
use PortailAsso\Modules\Stock\Domain\Intervention\Intervention;
use PortailAsso\Modules\Stock\Domain\Intervention\StatutIntervention;
use PortailAsso\Modules\Stock\Domain\Objet;
use PortailAsso\Modules\Stock\Domain\ReglesObjet;
use PortailAsso\Modules\Stock\Domain\ReglesSortie;
use PortailAsso\Modules\Stock\Infrastructure\InterventionDepot;
use PortailAsso\Modules\Stock\Infrastructure\MouvementObjetDepot;
use PortailAsso\Modules\Stock\Infrastructure\ObjetDepot;
use PortailAsso\Modules\Stock\Infrastructure\PretDepot;

/**
 * Sorties définitives (SPECIFICATION.md §11.2, ACCEPTANCE_TESTS phase 13) :
 * vendre, donner, détruire, déclarer perdu ou volé, transférer un objet de
 * l'association ; annuler une sortie faite par erreur. Réservées au gestionnaire.
 *
 * Décisions du 20/11/2026 : sortie refusée tant qu'un prêt ou une réservation est
 * en cours ; les interventions ouvertes sont annulées avec le motif « Objet sorti » ;
 * une sortie peut être annulée (l'objet revient dans son lieu).
 */
final class GestionSorties
{
    public function __construct(
        private readonly ObjetDepot $objets,
        private readonly MouvementObjetDepot $mouvements,
        private readonly PretDepot $prets,
        private readonly InterventionDepot $interventions,
        private readonly ListeDepot $listes,
        private readonly TiersDepot $tiers,
        private readonly Disponibilites $disponibilites,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
        private readonly EncaissementsInterface $encaissements,
    ) {
    }

    /** Lien polymorphe de l'encaissement d'une vente (modules/adherents/SPECIFICATION.md §3.5). */
    public const ENTITE_SORTIE = 'stock.sortie';

    public const TYPE_VENTE = 'vendu';

    /**
     * Une vente peut être encaissée en même temps (case « encaisser », moyen et caisse
     * préfixés « encaissement_ »), dans la même transaction, si un module de caisse est actif.
     *
     * @param array<string, mixed> $saisie type_sortie, date, tiers, prix, commentaire, version, encaisser, encaissement_*
     *
     * @return array<string, string> erreurs par champ
     *
     * @throws OperationRefusee objet confié, déjà sorti, en prêt, ou modifié entre-temps
     */
    public function sortir(Objet $objet, array $saisie, Utilisateur $auteur): array
    {
        $this->exigerSortable($objet);
        $erreurs = [];
        $type = $this->typeSortie($saisie['type_sortie'] ?? null);
        if (null === $type) {
            $erreurs['type_sortie'] = 'stock.sorties.erreurs.type';
        }
        [$date, $erreurDate] = ReglesSortie::date($saisie['date'] ?? null, new \DateTimeImmutable('today'));
        if (null !== $erreurDate) {
            $erreurs['date'] = $erreurDate;
        }
        $tiersId = (int) (\is_scalar($saisie['tiers'] ?? null) ? $saisie['tiers'] : 0);
        if (0 !== $tiersId) {
            $tiers = $this->tiers->parId($tiersId);
            if (null === $tiers || $tiers->estAnonymise()) {
                $erreurs['tiers'] = 'stock.sorties.erreurs.tiers_inconnu';
            }
        } elseif (null !== $type && ReglesSortie::tiersObligatoire($type->code)) {
            $erreurs['tiers'] = 'stock.sorties.erreurs.tiers';
        }
        $prix = null;
        $textePrix = \is_string($saisie['prix'] ?? null) ? trim($saisie['prix']) : '';
        if ('' !== $textePrix) {
            $prix = ReglesObjet::prix($textePrix);
            if (null === $prix) {
                $erreurs['prix'] = 'stock.sorties.erreurs.prix';
            }
        } elseif (null !== $type && ReglesSortie::prixObligatoire($type->code)) {
            $erreurs['prix'] = 'stock.sorties.erreurs.prix_obligatoire';
        }
        $commentaire = \is_string($saisie['commentaire'] ?? null) ? trim($saisie['commentaire']) : '';
        if (mb_strlen($commentaire) > 2000) {
            $erreurs['commentaire'] = 'stock.sorties.erreurs.trop_long';
        }
        $paiement = null;
        if (null !== $type && self::TYPE_VENTE === $type->code && null !== $prix && self::centimes($prix) > 0 && $this->encaissements->disponible() && '1' === ($saisie['encaisser'] ?? null)) {
            $paiement = [];
            foreach (['moyen', 'caisse', 'cheque_numero', 'cheque_banque'] as $champ) {
                $paiement[$champ] = $saisie['encaissement_'.$champ] ?? null;
            }
            foreach ($this->encaissements->valider($paiement) as $champ => $cle) {
                $erreurs['encaissement_'.$champ] = $cle;
            }
        }
        if ([] !== $erreurs || null === $type || null === $date) {
            return $erreurs;
        }
        $version = (int) (\is_scalar($saisie['version'] ?? null) ? $saisie['version'] : 0);
        $this->connexion->transaction(function () use ($objet, $type, $date, $tiersId, $prix, $commentaire, $version, $auteur, $paiement): void {
            $this->objets->verrouiller([$objet->id]);
            if (null !== $this->prets->ligneActive($objet->id)) {
                throw new OperationRefusee('stock.sorties.erreurs.pret');
            }
            foreach ($this->interventions->pourObjet($objet->id) as $ligne) {
                $intervention = $ligne['intervention'];
                \assert($intervention instanceof Intervention);
                if ($intervention->statut->estOuverte()) {
                    $this->interventions->mettreAJour($intervention, $intervention->version, ['statut' => StatutIntervention::Annulee->value, 'commentaire_cloture' => 'Objet sorti']);
                    $this->journal->ecrire($auteur, GestionInterventions::TYPE, 'annulation', ['entite_id' => $intervention->id, 'entite_code' => $intervention->code(), 'commentaire' => 'Objet sorti']);
                }
            }
            $mouvement = $this->mouvements->sortie($objet->id, $objet->lieuId, $type->id, 0 === $tiersId ? null : $tiersId, $prix, $date, '' === $commentaire ? null : $commentaire, $auteur->id);
            if (!$this->objets->marquerSortie($objet, $version, $mouvement, Disponibilite::Sorti)) {
                throw new OperationRefusee('stock.objets.erreurs.conflit');
            }
            $this->journal->ecrire($auteur, GestionObjets::TYPE, 'sortie', [
                'entite_id' => $objet->id,
                'entite_code' => $objet->code,
                'commentaire' => '' === $commentaire ? null : $commentaire,
                'contexte' => array_filter([
                    'type' => $type->libelle,
                    'date' => $date->format('Y-m-d'),
                    'tiers' => 0 === $tiersId ? null : GestionTiers::code($tiersId),
                    'prix' => $prix,
                    'prix_envisage' => $objet->prixVenteEnvisage,
                ], static fn ($v): bool => null !== $v),
            ]);
            if (0 !== $tiersId) {
                $this->tiers->noterInteraction($tiersId);
            }
            if (null !== $paiement && null !== $prix) {
                $this->encaissements->encaisser(new DemandeEncaissement('vente', self::centimes($prix), 0 === $tiersId ? null : $tiersId, $date,
                    self::ENTITE_SORTIE, $mouvement, 'Vente '.$objet->code.' — '.$objet->designation, $paiement), $auteur);
            }
            $this->disponibilites->recalculer($objet->id);
        });

        return [];
    }

    /** Prix décimal (« 12.50 ») en centimes. */
    public static function centimes(string $prix): int
    {
        if (1 !== preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $prix, $m)) {
            return 0;
        }

        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
    }

    /**
     * Encaissement de la vente, s'il y en a un (fiche archivée).
     *
     * @return array{numero: string, montant_centimes: int, date: string, url: string}|null
     */
    public function encaissementDe(int $sortieId): ?array
    {
        return $this->encaissements->pourEntite(self::ENTITE_SORTIE, $sortieId);
    }

    /**
     * Adresse pour encaisser plus tard une vente qui ne l'a pas été.
     *
     * @param array<string, mixed> $sortie détail de la sortie (type_code, prix, tiers_id, date_effet, id)
     */
    public function adresseEncaisser(Objet $objet, array $sortie): ?string
    {
        $prix = \is_string($sortie['prix'] ?? null) ? self::centimes($sortie['prix']) : 0;
        if (self::TYPE_VENTE !== ($sortie['type_code'] ?? null) || $prix <= 0 || !$this->encaissements->disponible()) {
            return null;
        }

        return $this->encaissements->adresseEncaisser(new DemandeEncaissement('vente', $prix, \is_int($sortie['tiers_id'] ?? null) ? $sortie['tiers_id'] : null,
            new \DateTimeImmutable('today'), self::ENTITE_SORTIE, (int) $sortie['id'], 'Vente '.$objet->code.' — '.$objet->designation));
    }

    /** @return array{moyens: list<array{valeur: string, libelle: string}>, caisses: list<array{valeur: string, libelle: string}>, moyen_defaut: string, caisse_defaut: string, moyens_avec_caisse: list<string>}|null */
    public function optionsEncaissement(): ?array
    {
        return $this->encaissements->disponible() ? $this->encaissements->options() : null;
    }

    /**
     * Annulation d'une sortie faite par erreur : l'objet revient en stock dans son lieu.
     *
     * @param array<string, mixed> $saisie version, motif
     *
     * @throws OperationRefusee
     */
    public function annuler(Objet $objet, array $saisie, Utilisateur $auteur): void
    {
        if (!$objet->estArchive() || $objet->supprime) {
            throw new OperationRefusee('stock.sorties.erreurs.pas_sorti');
        }
        $motif = \is_string($saisie['motif'] ?? null) ? trim($saisie['motif']) : '';
        if ('' === $motif || mb_strlen($motif) > 2000) {
            throw new OperationRefusee('stock.sorties.erreurs.motif');
        }
        $version = (int) (\is_scalar($saisie['version'] ?? null) ? $saisie['version'] : 0);
        $this->connexion->transaction(function () use ($objet, $motif, $version, $auteur): void {
            $sortie = null === $objet->sortieId ? null : $this->mouvements->detailSortie($objet->sortieId);
            $this->mouvements->annulationSortie($objet->id, $objet->lieuId, $motif, $auteur->id);
            if (!$this->objets->marquerSortie($objet, $version, null, Disponibilite::Disponible)) {
                throw new OperationRefusee('stock.objets.erreurs.conflit');
            }
            $this->journal->ecrire($auteur, GestionObjets::TYPE, 'annulation_sortie', [
                'entite_id' => $objet->id,
                'entite_code' => $objet->code,
                'commentaire' => $motif,
                'contexte' => ['type' => $sortie['type_sortie'] ?? null, 'date' => $sortie['date_effet'] ?? null],
            ]);
            $this->disponibilites->recalculer($objet->id);
        });
    }

    /**
     * Types de sortie proposés (actifs, sauf « Rendu au propriétaire »).
     *
     * @return list<ValeurListe>
     */
    public function typesProposes(): array
    {
        $liste = $this->listes->liste('stock.type_sortie');
        if (null === $liste) {
            return [];
        }

        return array_values(array_filter($this->listes->valeurs($liste->id), static fn (ValeurListe $v): bool => $v->actif && !$v->estFusionnee() && !\in_array($v->code, ReglesSortie::EXCLUS, true)));
    }

    /** @throws OperationRefusee */
    public function exigerSortable(Objet $objet): void
    {
        if ($objet->estConfie()) {
            throw new OperationRefusee('stock.sorties.erreurs.confie');
        }
        if ($objet->estArchive() || $objet->supprime) {
            throw new OperationRefusee('stock.sorties.erreurs.deja_sorti');
        }
    }

    private function typeSortie(mixed $id): ?ValeurListe
    {
        foreach ($this->typesProposes() as $valeur) {
            if ((string) $valeur->id === (\is_scalar($id) ? (string) $id : '')) {
                return $valeur;
            }
        }

        return null;
    }
}
