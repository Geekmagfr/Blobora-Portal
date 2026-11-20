<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Service;

use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\JournalWriter;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Modules\Stock\Domain\Disponibilite;
use PortailAsso\Modules\Stock\Domain\Objet;
use PortailAsso\Modules\Stock\Domain\Regroupement\ReglesRegroupement;
use PortailAsso\Modules\Stock\Domain\Regroupement\Regroupement;
use PortailAsso\Modules\Stock\Domain\Regroupement\StatutRegroupement;
use PortailAsso\Modules\Stock\Domain\Regroupement\TypeRegroupement;
use PortailAsso\Modules\Stock\Infrastructure\ObjetDepot;
use PortailAsso\Modules\Stock\Infrastructure\RegroupementDepot;

/**
 * Ensembles et lots (SPECIFICATION.md §13 ; décisions du 20/11/2026, phase 15).
 *
 * - Un regroupement référence des objets existants ; chaque objet garde sa fiche
 *   et son historique (l'ajout et le retrait y sont notés).
 * - Un objet peut être dans plusieurs lots, mais dans un seul ensemble actif
 *   (index UNIQUE en dernier rempart, message clair avant).
 * - Un objet sorti ou dans la corbeille ne rejoint pas un regroupement ; un
 *   regroupement clos ne change plus de contenu. Clore un ensemble libère ses
 *   objets ; le rouvrir est refusé si l'un d'eux a rejoint un autre ensemble.
 */
final class GestionRegroupements
{
    public const TYPE = 'stock.regroupement';

    public function __construct(
        private readonly RegroupementDepot $regroupements,
        private readonly ObjetDepot $objets,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /**
     * @param array<string, mixed> $saisie nom, description
     *
     * @return array{0: ?Regroupement, 1: array<string, string>}
     */
    public function creer(TypeRegroupement $type, array $saisie, Utilisateur $auteur): array
    {
        [$donnees, $erreurs] = ReglesRegroupement::valider($saisie);
        if (null === $donnees) {
            return [null, $erreurs];
        }
        $id = $this->connexion->transaction(function () use ($type, $donnees, $auteur): int {
            $id = $this->regroupements->creer($type, $donnees['nom'], $donnees['description'], $auteur->id);
            $this->journal->ecrire($auteur, self::TYPE, 'creation', ['entite_id' => $id, 'entite_code' => Regroupement::codeDe($type, $id), 'nouvelle' => $donnees['nom']]);

            return $id;
        });

        return [$this->regroupements->parId($id), []];
    }

    /**
     * @param array<string, mixed> $saisie nom, description, version
     *
     * @return array<string, string> erreurs
     *
     * @throws OperationRefusee conflit de version
     */
    public function modifier(Regroupement $r, array $saisie, Utilisateur $auteur): array
    {
        [$donnees, $erreurs] = ReglesRegroupement::valider($saisie);
        if (null === $donnees) {
            return $erreurs;
        }
        $version = self::version($saisie);
        $this->connexion->transaction(function () use ($r, $donnees, $version, $auteur): void {
            if (!$this->regroupements->modifier($r, $version, $donnees['nom'], $donnees['description'])) {
                throw new OperationRefusee('stock.regroupements.erreurs.conflit');
            }
            $this->journal->ecrireModifications($auteur, self::TYPE, $r->id, $r->code, [
                'nom' => [$r->nom, $donnees['nom']],
                'description' => [$r->description, $donnees['description']],
            ]);
        });

        return [];
    }

    /**
     * Ajoute les objets saisis ou scannés. Les objets acceptés sont ajoutés, les
     * autres signalés un par un.
     *
     * @return array{0: list<string>, 1: array<string, array{0: string, 1: array<string, string>}>} codes ajoutés, refus (code => [clé du motif, paramètres])
     *
     * @throws OperationRefusee regroupement clos, aucune saisie
     */
    public function ajouterObjets(Regroupement $r, mixed $saisie, Utilisateur $auteur): array
    {
        if (!$r->estActif()) {
            throw new OperationRefusee('stock.regroupements.erreurs.clos');
        }
        $codes = \array_slice(ReglesRegroupement::codes($saisie), 0, ReglesRegroupement::AJOUT_MAX);
        if ([] === $codes) {
            throw new OperationRefusee('stock.regroupements.erreurs.aucun_code');
        }

        return $this->connexion->transaction(function () use ($r, $codes, $auteur): array {
            $refus = [];
            $candidats = [];
            foreach ($codes as $code) {
                $objet = $this->objets->parCode($code);
                if (null === $objet || $objet->supprime) {
                    $refus[$code] = ['stock.regroupements.refus.inconnu', []];
                } elseif (Disponibilite::Sorti === $objet->disponibilite || $objet->estArchive()) {
                    $refus[$code] = ['stock.regroupements.refus.sorti', []];
                } else {
                    $candidats[$objet->id] = $objet;
                }
            }
            $this->objets->verrouiller(array_keys($candidats));
            $presents = array_column($this->regroupements->objets($r->id), 'id');
            $ensembles = $r->estEnsemble() ? $this->regroupements->ensemblesActifs(array_keys($candidats)) : [];
            $ajoutes = [];
            foreach ($candidats as $objet) {
                if (\in_array($objet->id, $presents, true)) {
                    $refus[$objet->code] = ['stock.regroupements.refus.deja_present', []];
                } elseif (isset($ensembles[$objet->id])) {
                    $refus[$objet->code] = ['stock.regroupements.refus.autre_ensemble', ['ensemble' => $ensembles[$objet->id]]];
                } else {
                    $this->regroupements->ajouter($r->id, $objet->id, $r->estEnsemble(), $auteur->id);
                    $this->noter($auteur, $r, $objet, true);
                    $ajoutes[] = $objet->code;
                }
            }

            return [$ajoutes, $refus];
        });
    }

    /** @throws OperationRefusee regroupement clos, objet absent */
    public function retirerObjet(Regroupement $r, Objet $objet, Utilisateur $auteur): void
    {
        if (!$r->estActif()) {
            throw new OperationRefusee('stock.regroupements.erreurs.clos');
        }
        $this->connexion->transaction(function () use ($r, $objet, $auteur): void {
            if (!$this->regroupements->retirer($r->id, $objet->id, $auteur->id)) {
                throw new OperationRefusee('stock.regroupements.erreurs.absent');
            }
            $this->noter($auteur, $r, $objet, false);
        });
    }

    /**
     * @param array<string, mixed> $saisie version
     *
     * @throws OperationRefusee conflit de version
     */
    public function clore(Regroupement $r, array $saisie, Utilisateur $auteur): void
    {
        if (!$r->estActif()) {
            return;
        }
        $this->connexion->transaction(function () use ($r, $saisie, $auteur): void {
            if (!$this->regroupements->changerStatut($r, self::version($saisie), StatutRegroupement::Clos)) {
                throw new OperationRefusee('stock.regroupements.erreurs.conflit');
            }
            if ($r->estEnsemble()) {
                $this->regroupements->libererEnsemble($r->id);
            }
            $this->journal->ecrire($auteur, self::TYPE, 'cloture', ['entite_id' => $r->id, 'entite_code' => $r->code, 'champ' => 'statut', 'ancienne' => 'actif', 'nouvelle' => 'clos']);
        });
    }

    /**
     * @param array<string, mixed> $saisie version
     *
     * @throws OperationRefusee conflit de version, objet entre-temps dans un autre ensemble
     */
    public function rouvrir(Regroupement $r, array $saisie, Utilisateur $auteur): void
    {
        if ($r->estActif()) {
            return;
        }
        $this->connexion->transaction(function () use ($r, $saisie, $auteur): void {
            if ($r->estEnsemble()) {
                $ids = array_column($this->regroupements->objets($r->id), 'id');
                $this->objets->verrouiller($ids);
                $autres = $this->regroupements->ensemblesActifs($ids);
                if ([] !== $autres) {
                    throw new OperationRefusee('stock.regroupements.erreurs.reouverture', ['ensembles' => implode(', ', array_unique($autres))]);
                }
                $this->regroupements->reprendreEnsemble($r->id);
            }
            if (!$this->regroupements->changerStatut($r, self::version($saisie), StatutRegroupement::Actif)) {
                throw new OperationRefusee('stock.regroupements.erreurs.conflit');
            }
            $this->journal->ecrire($auteur, self::TYPE, 'reouverture', ['entite_id' => $r->id, 'entite_code' => $r->code, 'champ' => 'statut', 'ancienne' => 'clos', 'nouvelle' => 'actif']);
        });
    }

    /** L'ajout et le retrait sont notés sur le regroupement et sur l'objet. */
    private function noter(Utilisateur $auteur, Regroupement $r, Objet $objet, bool $ajout): void
    {
        $this->journal->ecrire($auteur, self::TYPE, $ajout ? 'objet_ajoute' : 'objet_retire', ['entite_id' => $r->id, 'entite_code' => $r->code, 'contexte' => ['objet' => $objet->code]]);
        $this->journal->ecrire($auteur, GestionObjets::TYPE, $ajout ? 'regroupement_ajout' : 'regroupement_retrait', ['entite_id' => $objet->id, 'entite_code' => $objet->code, 'contexte' => ['regroupement' => $r->code, 'nom' => $r->nom]]);
    }

    /** @param array<string, mixed> $saisie */
    private static function version(array $saisie): int
    {
        return (int) (\is_scalar($saisie['version'] ?? null) ? $saisie['version'] : 0);
    }
}
