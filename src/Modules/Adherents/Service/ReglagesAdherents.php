<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Adherents\Service;

use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\JournalWriter;
use PortailAsso\Core\Infrastructure\Persistence\ParametreDepot;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Modules\Adherents\Domain\Tarif;
use PortailAsso\Modules\Adherents\Infrastructure\TarifDepot;
use PortailAsso\Modules\Caisse\Domain\Montant;

/** Administration → Adhérents : tarifs et seuil « expire bientôt » (§4.4). */
final class ReglagesAdherents
{
    public const TYPE = 'adherents.reglages';

    public const SEUIL = 'adherents.seuil_jours';

    public const SEUIL_DEFAUT = 30;

    public function __construct(
        private readonly TarifDepot $tarifs,
        private readonly ParametreDepot $parametres,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    public function seuilJours(): int
    {
        $seuil = $this->parametres->lire(self::SEUIL, self::SEUIL_DEFAUT);

        return \is_int($seuil) && $seuil >= 1 && $seuil <= 365 ? $seuil : self::SEUIL_DEFAUT;
    }

    /**
     * @param array<string, mixed> $saisie seuil
     *
     * @return array<string, string>
     */
    public function enregistrerSeuil(array $saisie, Utilisateur $auteur): array
    {
        $texte = \is_string($saisie['seuil'] ?? null) ? trim($saisie['seuil']) : '';
        if (1 !== preg_match('/^\d{1,3}$/', $texte) || (int) $texte < 1 || (int) $texte > 365) {
            return ['seuil' => 'adherents.erreurs.seuil'];
        }
        $this->connexion->transaction(function () use ($texte, $auteur): void {
            $this->parametres->ecrire(self::SEUIL, (int) $texte, $auteur);
            $this->journal->ecrire($auteur, self::TYPE, 'modification', ['contexte' => ['seuil_jours' => (int) $texte]]);
        });

        return [];
    }

    /**
     * @param array<string, mixed> $saisie libelle, montant
     *
     * @return array<string, string>
     */
    public function ajouterTarif(array $saisie, Utilisateur $auteur): array
    {
        [$libelle, $montant, $erreurs] = $this->valider($saisie, 0);
        if ([] !== $erreurs || null === $libelle) {
            return $erreurs;
        }
        $this->connexion->transaction(function () use ($libelle, $montant, $auteur): void {
            $id = $this->tarifs->ajouter($libelle, $montant);
            $this->journal->ecrire($auteur, self::TYPE, 'ajout_tarif', ['entite_id' => $id, 'contexte' => ['libelle' => $libelle, 'montant' => Montant::decimal($montant)]]);
        });

        return [];
    }

    /**
     * @param array<string, mixed> $saisie libelle, montant, actif, version
     *
     * @return array<string, string>
     *
     * @throws OperationRefusee
     */
    public function modifierTarif(Tarif $tarif, array $saisie, Utilisateur $auteur): array
    {
        [$libelle, $montant, $erreurs] = $this->valider($saisie, $tarif->id);
        if ([] !== $erreurs || null === $libelle) {
            return $erreurs;
        }
        $actif = '1' === ($saisie['actif'] ?? null);
        if (!$actif && [] === array_filter($this->tarifs->tous(true), static fn (Tarif $t): bool => $t->id !== $tarif->id)) {
            throw new OperationRefusee('adherents.erreurs.dernier_tarif');
        }
        $version = (int) (\is_scalar($saisie['version'] ?? null) ? $saisie['version'] : 0);
        $this->connexion->transaction(function () use ($tarif, $version, $libelle, $montant, $actif, $auteur): void {
            if (!$this->tarifs->modifier($tarif, $version, $libelle, $montant, $actif)) {
                throw new OperationRefusee('adherents.erreurs.conflit');
            }
            $this->journal->ecrire($auteur, self::TYPE, 'modification_tarif', ['entite_id' => $tarif->id,
                'contexte' => ['libelle' => $libelle, 'montant' => Montant::decimal($montant), 'actif' => $actif]]);
        });

        return [];
    }

    /**
     * @param array<string, mixed> $saisie
     *
     * @return array{0: ?string, 1: int, 2: array<string, string>}
     */
    private function valider(array $saisie, int $id): array
    {
        $erreurs = [];
        $libelle = \is_string($saisie['libelle'] ?? null) ? trim($saisie['libelle']) : '';
        if ('' === $libelle || mb_strlen($libelle) > 100) {
            $erreurs['libelle'] = 'adherents.erreurs.libelle';
        } elseif ($this->tarifs->libelleExiste($libelle, $id)) {
            $erreurs['libelle'] = 'adherents.erreurs.libelle_existe';
        }
        $texte = \is_string($saisie['montant'] ?? null) ? trim($saisie['montant']) : '';
        $montant = Montant::lire($texte);
        if (null === $montant) {
            $erreurs['montant'] = 'adherents.erreurs.montant_tarif';
        }

        return [[] === $erreurs ? $libelle : null, $montant ?? 0, $erreurs];
    }
}
