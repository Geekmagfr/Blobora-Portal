<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Caisse\Service;

use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\JournalWriter;
use PortailAsso\Core\Infrastructure\Persistence\ParametreDepot;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Modules\Caisse\Domain\Caisse;
use PortailAsso\Modules\Caisse\Domain\Montant;
use PortailAsso\Modules\Caisse\Domain\Nature;
use PortailAsso\Modules\Caisse\Infrastructure\ReferentielsCaisseDepot;

/**
 * Administration → Caisse (modules/adherents/SPECIFICATION.md §3, §7.3) :
 * caisses, natures et leurs comptes, comptes des moyens de paiement, seuil de
 * remise en banque. Comptes proposés d'après le plan comptable associatif.
 */
final class ReglagesCaisse
{
    public const TYPE = 'caisse.reglages';

    public const COMPTES = 'caisse.comptes';

    public const SEUIL = 'caisse.seuil_remise_centimes';

    public const SEUIL_DEFAUT = 30_000;

    /** @var array<string, string> */
    public const COMPTES_DEFAUT = ['banque' => '512', 'cheque' => '5112', 'virement' => '512', 'helloasso' => ''];

    public function __construct(
        private readonly ReferentielsCaisseDepot $referentiels,
        private readonly ParametreDepot $parametres,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /** @return array<string, string> banque, cheque, virement, helloasso */
    public function comptes(): array
    {
        $enregistres = $this->parametres->lire(self::COMPTES, []);
        $comptes = self::COMPTES_DEFAUT;
        foreach (array_keys(self::COMPTES_DEFAUT) as $cle) {
            if (\is_array($enregistres) && \is_string($enregistres[$cle] ?? null)) {
                $comptes[$cle] = $enregistres[$cle];
            }
        }

        return $comptes;
    }

    public function seuilRemise(): int
    {
        $seuil = $this->parametres->lire(self::SEUIL, self::SEUIL_DEFAUT);

        return \is_int($seuil) && $seuil > 0 ? $seuil : self::SEUIL_DEFAUT;
    }

    /**
     * @param array<string, mixed> $saisie banque, cheque, virement, helloasso, seuil
     *
     * @return array<string, string> erreurs
     */
    public function enregistrerComptes(array $saisie, Utilisateur $auteur): array
    {
        $erreurs = [];
        $comptes = [];
        foreach (array_keys(self::COMPTES_DEFAUT) as $cle) {
            $compte = self::compte($saisie[$cle] ?? null);
            if (false === $compte) {
                $erreurs[$cle] = 'caisse.erreurs.compte';
            } else {
                $comptes[$cle] = $compte ?? '';
            }
        }
        $seuil = Montant::lire($saisie['seuil'] ?? null);
        if (null === $seuil) {
            $erreurs['seuil'] = 'caisse.erreurs.seuil';
        }
        if ([] !== $erreurs || null === $seuil) {
            return $erreurs;
        }
        $this->connexion->transaction(function () use ($comptes, $seuil, $auteur): void {
            $this->parametres->ecrire(self::COMPTES, $comptes, $auteur);
            $this->parametres->ecrire(self::SEUIL, $seuil, $auteur);
            $this->journal->ecrire($auteur, self::TYPE, 'modification', ['contexte' => $comptes + ['seuil' => Montant::decimal($seuil)]]);
        });

        return [];
    }

    /**
     * @param array<string, mixed> $saisie libelle, compte
     *
     * @return array<string, string> erreurs
     */
    public function ajouterCaisse(array $saisie, Utilisateur $auteur): array
    {
        [$libelle, $compte, $erreurs] = $this->validerCaisse($saisie, 0);
        if ([] !== $erreurs || null === $libelle) {
            return $erreurs;
        }
        $this->connexion->transaction(function () use ($libelle, $compte, $auteur): void {
            $id = $this->referentiels->ajouterCaisse($libelle, $compte);
            $this->journal->ecrire($auteur, self::TYPE, 'ajout_caisse', ['entite_id' => $id, 'contexte' => ['libelle' => $libelle, 'compte' => $compte]]);
        });

        return [];
    }

    /**
     * @param array<string, mixed> $saisie libelle, compte, actif, version
     *
     * @return array<string, string> erreurs
     *
     * @throws OperationRefusee modifiée entre-temps, ou caisse par défaut désactivée
     */
    public function modifierCaisse(Caisse $caisse, array $saisie, Utilisateur $auteur): array
    {
        [$libelle, $compte, $erreurs] = $this->validerCaisse($saisie, $caisse->id);
        if ([] !== $erreurs || null === $libelle) {
            return $erreurs;
        }
        $actif = '1' === ($saisie['actif'] ?? null);
        if (!$actif && $caisse->parDefaut) {
            throw new OperationRefusee('caisse.erreurs.defaut_inactive');
        }
        $version = (int) (\is_scalar($saisie['version'] ?? null) ? $saisie['version'] : 0);
        $this->connexion->transaction(function () use ($caisse, $version, $libelle, $compte, $actif, $auteur): void {
            if (!$this->referentiels->modifierCaisse($caisse, $version, $libelle, $compte, $actif)) {
                throw new OperationRefusee('caisse.erreurs.conflit');
            }
            $this->journal->ecrire($auteur, self::TYPE, 'modification_caisse', ['entite_id' => $caisse->id, 'contexte' => ['libelle' => $libelle, 'compte' => $compte, 'actif' => $actif]]);
        });

        return [];
    }

    /** @throws OperationRefusee caisse inactive */
    public function definirParDefaut(Caisse $caisse, Utilisateur $auteur): void
    {
        if (!$caisse->actif) {
            throw new OperationRefusee('caisse.erreurs.defaut_inactive');
        }
        $this->connexion->transaction(function () use ($caisse, $auteur): void {
            $this->referentiels->definirParDefaut($caisse->id);
            $this->journal->ecrire($auteur, self::TYPE, 'caisse_par_defaut', ['entite_id' => $caisse->id, 'contexte' => ['libelle' => $caisse->libelle]]);
        });
    }

    /**
     * @param array<string, mixed> $saisie libelle, compte, actif, version
     *
     * @return array<string, string> erreurs
     *
     * @throws OperationRefusee
     */
    public function modifierNature(Nature $nature, array $saisie, Utilisateur $auteur): array
    {
        $erreurs = [];
        $libelle = \is_string($saisie['libelle'] ?? null) ? trim($saisie['libelle']) : '';
        if ('' === $libelle || mb_strlen($libelle) > 100) {
            $erreurs['libelle'] = 'caisse.erreurs.libelle';
        }
        $compte = self::compte($saisie['compte'] ?? null);
        if (false === $compte) {
            $erreurs['compte'] = 'caisse.erreurs.compte';
        }
        if ([] !== $erreurs || false === $compte) {
            return $erreurs;
        }
        // Les natures système restent actives : les parcours (vente, cotisation) en dépendent.
        $actif = $nature->systeme || '1' === ($saisie['actif'] ?? null);
        $version = (int) (\is_scalar($saisie['version'] ?? null) ? $saisie['version'] : 0);
        $this->connexion->transaction(function () use ($nature, $version, $libelle, $compte, $actif, $auteur): void {
            if (!$this->referentiels->modifierNature($nature, $version, $libelle, $compte, $actif)) {
                throw new OperationRefusee('caisse.erreurs.conflit');
            }
            $this->journal->ecrire($auteur, self::TYPE, 'modification_nature', ['entite_id' => $nature->id, 'contexte' => ['code' => $nature->code, 'libelle' => $libelle, 'compte' => $compte, 'actif' => $actif]]);
        });

        return [];
    }

    /**
     * @param array<string, mixed> $saisie
     *
     * @return array{0: ?string, 1: ?string, 2: array<string, string>}
     */
    private function validerCaisse(array $saisie, int $id): array
    {
        $erreurs = [];
        $libelle = \is_string($saisie['libelle'] ?? null) ? trim($saisie['libelle']) : '';
        if ('' === $libelle || mb_strlen($libelle) > 100) {
            $erreurs['libelle'] = 'caisse.erreurs.libelle';
        } elseif ($this->referentiels->libelleCaisseExiste($libelle, $id)) {
            $erreurs['libelle'] = 'caisse.erreurs.libelle_existe';
        }
        $compte = self::compte($saisie['compte'] ?? null);
        if (false === $compte) {
            $erreurs['compte'] = 'caisse.erreurs.compte';
        }

        return [[] === $erreurs ? $libelle : null, false === $compte ? null : $compte, $erreurs];
    }

    /** Numéro de compte : chiffres et lettres (512, 5112, 512A), vide accepté (null). */
    private static function compte(mixed $saisie): string|false|null
    {
        $texte = \is_string($saisie) ? strtoupper(trim($saisie)) : '';
        if ('' === $texte) {
            return null;
        }

        return 1 === preg_match('/^[0-9][0-9A-Z]{0,19}$/', $texte) ? $texte : false;
    }
}
