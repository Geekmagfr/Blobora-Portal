<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Service;

use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\JournalWriter;
use PortailAsso\Core\Infrastructure\Persistence\ListeDepot;
use PortailAsso\Core\Infrastructure\Persistence\TiersDepot;
use PortailAsso\Core\Kernel\Traducteur;
use PortailAsso\Core\Service\GestionTiers;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Modules\Stock\Domain\ActionConfie;
use PortailAsso\Modules\Stock\Domain\DisponibiliteCalculator;
use PortailAsso\Modules\Stock\Domain\EtapeConfie;
use PortailAsso\Modules\Stock\Domain\FaitsDisponibilite;
use PortailAsso\Modules\Stock\Domain\Objet;
use PortailAsso\Modules\Stock\Infrastructure\LieuDepot;
use PortailAsso\Modules\Stock\Infrastructure\MouvementObjetDepot;
use PortailAsso\Modules\Stock\Infrastructure\ObjetDepot;

/**
 * Cycle d'un objet confié par son propriétaire (SPECIFICATION.md §4.3,
 * ACCEPTANCE_TESTS phase 9) : avancement manuel jusqu'aux interventions,
 * restitution, nouveau dépôt sur la même fiche, et don à l'association
 * (proposé par un bénévole, accepté ou refusé par un gestionnaire ; décisions
 * du 20/11/2026). Chaque opération écrit son journal (et son mouvement) dans
 * la même transaction ; la disponibilité est recalculée au même moment.
 */
final class GestionConfies
{
    public function __construct(
        private readonly ObjetDepot $objets,
        private readonly MouvementObjetDepot $mouvements,
        private readonly LieuDepot $lieux,
        private readonly ListeDepot $listes,
        private readonly TiersDepot $tiers,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
        private readonly Traducteur $traducteur,
    ) {
    }

    /**
     * Commencer, terminer, rendre, ou nouveau dépôt (lieu obligatoire).
     *
     * @param array<string, mixed> $saisie version, commentaire, lieu (nouveau dépôt)
     *
     * @return array<string, string> erreurs par champ
     *
     * @throws OperationRefusee action impossible à cette étape, ou fiche modifiée entre-temps
     */
    public function avancer(Objet $objet, ActionConfie $action, array $saisie, Utilisateur $auteur): array
    {
        $avant = $this->etape($objet);
        $apres = $avant->apres($action) ?? throw new OperationRefusee('stock.confies.erreurs.action');
        $commentaire = self::commentaire($saisie);
        $erreurs = [];
        $lieuId = null;
        if (ActionConfie::NouveauDepot === $action) {
            $lieu = $this->lieux->parId((int) (\is_scalar($saisie['lieu'] ?? null) ? $saisie['lieu'] : 0));
            if (null === $lieu || !$lieu->actif) {
                $erreurs['lieu'] = 'stock.objets.erreurs.lieu';
            } else {
                $lieuId = $lieu->id;
            }
            if ($this->proprietaireAnonymise($objet)) {
                $erreurs['general'] = 'stock.confies.erreurs.proprietaire_anonymise';
            }
        }
        if ([] !== $erreurs) {
            return $erreurs;
        }
        $disponibilite = DisponibiliteCalculator::calculer(new FaitsDisponibilite(confie: true, etapeConfie: $apres));
        $this->connexion->transaction(function () use ($objet, $action, $avant, $apres, $saisie, $commentaire, $lieuId, $disponibilite, $auteur): void {
            if (!$this->objets->changerEtape($objet, self::version($saisie), $apres, $disponibilite, $lieuId)) {
                throw new OperationRefusee('stock.objets.erreurs.conflit');
            }
            $proprietaire = (int) $objet->proprietaireId;
            $evenement = match ($action) {
                ActionConfie::Rendre => 'restitution',
                ActionConfie::NouveauDepot => 'depot_confie',
                default => 'changement_etape',
            };
            if (ActionConfie::Rendre === $action) {
                $this->mouvements->retourProprietaire($objet->id, $objet->lieuId, $proprietaire, $this->listes->valeurParCode('stock.type_sortie', 'rendu_proprietaire')?->id, $commentaire, $auteur->id);
                $this->tiers->noterInteraction($proprietaire);
            } elseif (null !== $lieuId) {
                $this->mouvements->depotConfie($objet->id, null, $lieuId, $proprietaire, $commentaire, $auteur->id);
                $this->tiers->noterInteraction($proprietaire);
            }
            $this->journal->ecrire($auteur, GestionObjets::TYPE, $evenement, [
                'entite_id' => $objet->id,
                'entite_code' => $objet->code,
                'champ' => 'etape_confie',
                'ancienne' => $this->traducteur->t('stock.confies.etapes.'.$avant->value),
                'nouvelle' => $this->traducteur->t('stock.confies.etapes.'.$apres->value),
                'commentaire' => $commentaire,
                'contexte' => ['proprietaire' => GestionTiers::code($proprietaire)] + (null === $lieuId ? [] : ['lieu' => $this->lieux->parId($lieuId)?->nom]),
            ]);
        });

        return [];
    }

    /**
     * Le bénévole propose que l'objet devienne un don (le propriétaire l'a dit) ;
     * `$proposer = false` retire la proposition.
     *
     * @param array<string, mixed> $saisie version, commentaire
     *
     * @throws OperationRefusee
     */
    public function proposerDon(Objet $objet, bool $proposer, array $saisie, Utilisateur $auteur): void
    {
        if (!$this->etape($objet)->donPossible() || $proposer === (null !== $objet->donProposeLe)) {
            throw new OperationRefusee('stock.confies.erreurs.action');
        }
        $commentaire = self::commentaire($saisie);
        $this->connexion->transaction(function () use ($objet, $proposer, $saisie, $commentaire, $auteur): void {
            if (!$this->objets->proposerDon($objet, self::version($saisie), $proposer ? $auteur->id : null)) {
                throw new OperationRefusee('stock.objets.erreurs.conflit');
            }
            $this->journal->ecrire($auteur, GestionObjets::TYPE, $proposer ? 'don_propose' : 'don_proposition_retiree', [
                'entite_id' => $objet->id,
                'entite_code' => $objet->code,
                'commentaire' => $commentaire,
            ]);
        });
    }

    /**
     * Le gestionnaire enregistre le don (proposé ou non) : l'objet devient propriété
     * de l'association, l'ancien propriétaire en devient la provenance, entrée « Don »
     * datée du jour. L'historique du dépôt reste.
     *
     * @param array<string, mixed> $saisie version, commentaire
     *
     * @throws OperationRefusee
     */
    public function accepterDon(Objet $objet, array $saisie, Utilisateur $auteur): void
    {
        if (!$this->etape($objet)->donPossible()) {
            throw new OperationRefusee('stock.confies.erreurs.action');
        }
        $modeDon = $this->listes->valeurParCode('stock.mode_entree', 'don') ?? throw new OperationRefusee('stock.confies.erreurs.mode_don');
        $commentaire = self::commentaire($saisie);
        $disponibilite = DisponibiliteCalculator::calculer(new FaitsDisponibilite(dansLaCorbeille: $objet->supprime));
        $this->connexion->transaction(function () use ($objet, $saisie, $commentaire, $modeDon, $disponibilite, $auteur): void {
            if (!$this->objets->devenirDon($objet, self::version($saisie), $modeDon->id, new \DateTimeImmutable('today'), $disponibilite)) {
                throw new OperationRefusee('stock.objets.erreurs.conflit');
            }
            $this->tiers->noterInteraction((int) $objet->proprietaireId);
            $this->journal->ecrire($auteur, GestionObjets::TYPE, 'don_accepte', [
                'entite_id' => $objet->id,
                'entite_code' => $objet->code,
                'champ' => 'detention',
                'ancienne' => $this->traducteur->t('stock.confies.detention.confie'),
                'nouvelle' => $this->traducteur->t('stock.confies.detention.association'),
                'commentaire' => $commentaire,
                'contexte' => ['ancien_proprietaire' => GestionTiers::code((int) $objet->proprietaireId), 'propose' => null !== $objet->donProposeLe],
            ]);
        });
    }

    /**
     * Le gestionnaire refuse le don proposé : la proposition est retirée, l'objet reste confié.
     *
     * @param array<string, mixed> $saisie version, commentaire
     *
     * @throws OperationRefusee
     */
    public function refuserDon(Objet $objet, array $saisie, Utilisateur $auteur): void
    {
        if (null === $objet->donProposeLe) {
            throw new OperationRefusee('stock.confies.erreurs.action');
        }
        $commentaire = self::commentaire($saisie);
        $this->connexion->transaction(function () use ($objet, $saisie, $commentaire, $auteur): void {
            if (!$this->objets->proposerDon($objet, self::version($saisie), null)) {
                throw new OperationRefusee('stock.objets.erreurs.conflit');
            }
            $this->journal->ecrire($auteur, GestionObjets::TYPE, 'don_refuse', ['entite_id' => $objet->id, 'entite_code' => $objet->code, 'commentaire' => $commentaire]);
        });
    }

    private function etape(Objet $objet): EtapeConfie
    {
        if (!$objet->estConfie() || null === $objet->etapeConfie || $objet->supprime) {
            throw new OperationRefusee('stock.confies.erreurs.pas_confie');
        }

        return $objet->etapeConfie;
    }

    private function proprietaireAnonymise(Objet $objet): bool
    {
        return null === $objet->proprietaireId || (bool) $this->tiers->parId($objet->proprietaireId)?->estAnonymise();
    }

    /** @param array<string, mixed> $saisie */
    private static function version(array $saisie): int
    {
        return (int) (\is_scalar($saisie['version'] ?? null) ? $saisie['version'] : 0);
    }

    /**
     * Commentaire facultatif, 2 000 caractères au plus.
     *
     * @param array<string, mixed> $saisie
     *
     * @throws OperationRefusee commentaire trop long
     */
    private static function commentaire(array $saisie): ?string
    {
        $texte = self::texte($saisie['commentaire'] ?? null);
        if (mb_strlen($texte) > 2000) {
            throw new OperationRefusee('stock.confies.erreurs.commentaire');
        }

        return '' === $texte ? null : $texte;
    }

    private static function texte(mixed $valeur): string
    {
        return \is_string($valeur) ? trim($valeur) : '';
    }
}
