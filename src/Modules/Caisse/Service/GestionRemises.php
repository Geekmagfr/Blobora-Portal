<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Caisse\Service;

use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\JournalWriter;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Modules\Caisse\Domain\Caisse;
use PortailAsso\Modules\Caisse\Domain\Encaissement;
use PortailAsso\Modules\Caisse\Domain\Montant;
use PortailAsso\Modules\Caisse\Domain\ReglesEncaissement;
use PortailAsso\Modules\Caisse\Domain\Remise;
use PortailAsso\Modules\Caisse\Domain\TypePiece;
use PortailAsso\Modules\Caisse\Infrastructure\EncaissementDepot;
use PortailAsso\Modules\Caisse\Infrastructure\RemiseDepot;
use PortailAsso\Modules\Caisse\Infrastructure\SequenceDepot;
use PortailAsso\Modules\Caisse\Paheko\PasserellePaheko;

/** Remises en banque (modules/adherents/SPECIFICATION.md §3.4), réservées au gestionnaire. */
final class GestionRemises
{
    public const TYPE = 'caisse.remise';

    public function __construct(
        private readonly RemiseDepot $remises,
        private readonly EncaissementDepot $encaissements,
        private readonly SequenceDepot $sequences,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
        private readonly PasserellePaheko $passerelle,
    ) {
    }

    /**
     * @param array<string, mixed> $saisie encaissements (liste d'ids), date, reference
     *
     * @return array{0: ?string, 1: array<string, string>} numéro de la remise, erreurs
     *
     * @throws OperationRefusee un encaissement a été annulé ou remis entre-temps
     */
    public function remettre(Caisse $caisse, array $saisie, Utilisateur $auteur): array
    {
        $erreurs = [];
        $ids = [];
        foreach (\is_array($saisie['encaissements'] ?? null) ? $saisie['encaissements'] : [] as $id) {
            if (\is_scalar($id) && 1 === preg_match('/^[1-9]\d{0,18}$/', (string) $id)) {
                $ids[] = (int) $id;
            }
        }
        $ids = array_values(array_unique($ids));
        if ([] === $ids) {
            $erreurs['encaissements'] = 'caisse.remises.erreurs.aucun';
        }
        $date = null;
        $texteDate = \is_string($saisie['date'] ?? null) ? $saisie['date'] : '';
        $aujourdhui = new \DateTimeImmutable('today');
        if ('' === $texteDate) {
            $date = $aujourdhui;
        } elseif (1 === preg_match('/^\d{4}-\d{2}-\d{2}$/', $texteDate) && false !== ($lue = \DateTimeImmutable::createFromFormat('!Y-m-d', $texteDate)) && $lue->format('Y-m-d') === $texteDate) {
            $date = $lue;
        }
        if (null === $date) {
            $erreurs['date'] = 'caisse.erreurs.date';
        } elseif ($date > $aujourdhui) {
            $erreurs['date'] = 'caisse.erreurs.date_future';
        }
        $reference = ReglesEncaissement::texte($saisie['reference'] ?? null, 100);
        if (false === $reference) {
            $erreurs['reference'] = 'caisse.erreurs.trop_long';
        }
        if ([] !== $erreurs || null === $date || false === $reference) {
            return [null, $erreurs];
        }
        $numero = $this->connexion->transaction(function () use ($caisse, $ids, $date, $reference, $auteur): string {
            $numero = $this->sequences->suivant(TypePiece::Remise, (int) $date->format('Y'));
            $remiseId = $this->remises->inserer($numero, $date, $caisse->id, $reference, $auteur->id);
            $rattaches = $this->encaissements->rattacherARemise($ids, $caisse->id, $remiseId);
            if (\count($rattaches) !== \count($ids)) {
                throw new OperationRefusee('caisse.remises.erreurs.conflit');
            }
            $totaux = self::totaux($rattaches);
            $this->remises->fixerTotaux($remiseId, $totaux['especes'], $totaux['cheque']);
            $this->journal->ecrire($auteur, self::TYPE, 'creation', [
                'entite_id' => $remiseId,
                'entite_code' => $numero,
                'contexte' => array_filter([
                    'caisse' => $caisse->libelle,
                    'date' => $date->format('Y-m-d'),
                    'reference' => $reference,
                    'especes' => Montant::decimal($totaux['especes']),
                    'cheques' => Montant::decimal($totaux['cheque']),
                    'pieces' => implode(', ', array_map(static fn (Encaissement $e): string => $e->numero, $rattaches)),
                ], static fn ($v): bool => null !== $v),
            ]);

            $this->passerelle->planifier('remise', $remiseId);

            return $numero;
        });

        return [$numero, []];
    }

    /**
     * Les encaissements redeviennent « non remis ».
     *
     * @throws OperationRefusee
     */
    public function annuler(Remise $remise, mixed $motif, Utilisateur $auteur): void
    {
        if ($remise->estAnnulee()) {
            throw new OperationRefusee('caisse.remises.erreurs.deja_annulee');
        }
        $texte = ReglesEncaissement::texte($motif, ReglesEncaissement::COMMENTAIRE_MAX);
        if (null === $texte || false === $texte) {
            throw new OperationRefusee('caisse.erreurs.motif');
        }
        $this->connexion->transaction(function () use ($remise, $texte, $auteur): void {
            $this->remises->verrouiller($remise->id);
            if (!$this->remises->annuler($remise->id, $texte, $auteur->id)) {
                throw new OperationRefusee('caisse.erreurs.conflit');
            }
            $this->encaissements->detacherDeRemise($remise->id);
            $this->passerelle->planifier('remise', $remise->id);
            $this->journal->ecrire($auteur, self::TYPE, 'annulation', [
                'entite_id' => $remise->id,
                'entite_code' => $remise->numero,
                'commentaire' => $texte,
                'contexte' => ['caisse' => $remise->caisseLibelle, 'total' => Montant::decimal($remise->totalCentimes())],
            ]);
        });
    }

    /**
     * @param list<Encaissement> $encaissements
     *
     * @return array{especes: int, cheque: int}
     */
    public static function totaux(array $encaissements): array
    {
        $totaux = ['especes' => 0, 'cheque' => 0];
        foreach ($encaissements as $e) {
            $totaux[$e->moyen->value] = ($totaux[$e->moyen->value] ?? 0) + $e->montantCentimes;
        }

        return ['especes' => $totaux['especes'], 'cheque' => $totaux['cheque']];
    }
}
