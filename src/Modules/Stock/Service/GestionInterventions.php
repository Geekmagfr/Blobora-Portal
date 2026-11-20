<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Service;

use PortailAsso\Core\Domain\Listes\ValeurListe;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\JournalWriter;
use PortailAsso\Core\Infrastructure\Persistence\ListeDepot;
use PortailAsso\Core\Kernel\Traducteur;
use PortailAsso\Core\Service\GestionTiers;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Modules\Stock\Domain\Disponibilite;
use PortailAsso\Modules\Stock\Domain\DisponibiliteCalculator;
use PortailAsso\Modules\Stock\Domain\EtapeConfie;
use PortailAsso\Modules\Stock\Domain\FaitsDisponibilite;
use PortailAsso\Modules\Stock\Domain\Intervention\Intervention;
use PortailAsso\Modules\Stock\Domain\Intervention\ReglesIntervention;
use PortailAsso\Modules\Stock\Domain\Intervention\SaisieIntervention;
use PortailAsso\Modules\Stock\Domain\Intervention\StatutIntervention;
use PortailAsso\Modules\Stock\Domain\Objet;
use PortailAsso\Modules\Stock\Infrastructure\InterventionDepot;
use PortailAsso\Modules\Stock\Infrastructure\ObjetDepot;
use PortailAsso\Modules\Stock\Infrastructure\PretDepot;

/**
 * Interventions (SPECIFICATION.md §10, ACCEPTANCE_TESTS phase 11) : signaler un
 * problème (éventuellement depuis un retour de prêt dégradé), corriger, prendre
 * en charge, clôturer (avec mise à jour de l'état de l'objet), annuler.
 *
 * Objet confié (décision du 20/11/2026) : ouvrir une intervention le passe « en
 * cours » ; clôturer la dernière intervention ouverte le passe « à récupérer » ;
 * les boutons manuels restent pour une petite réparation faite sans intervention.
 * Chaque opération recalcule la disponibilité et journalise dans la même transaction.
 */
final class GestionInterventions
{
    public const TYPE = 'stock.intervention';

    public function __construct(
        private readonly InterventionDepot $interventions,
        private readonly ObjetDepot $objets,
        private readonly PretDepot $prets,
        private readonly ListeDepot $listes,
        private readonly Disponibilites $disponibilites,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
        private readonly Traducteur $traducteur,
    ) {
    }

    /**
     * Signaler un problème. `$ligne` : ligne de prêt revenue dégradée qui a proposé l'intervention.
     *
     * @param array<string, mixed> $saisie type, priorite, description, bloquante, date_prevue
     *
     * @return array{0: ?int, 1: array<string, string>}
     *
     * @throws OperationRefusee objet sorti, dans la corbeille, ou ligne déjà traitée
     */
    public function signaler(Objet $objet, array $saisie, Utilisateur $auteur, ?int $ligne = null): array
    {
        if ($objet->supprime || Disponibilite::Sorti === $objet->disponibilite) {
            throw new OperationRefusee('stock.interventions.erreurs.objet_sorti');
        }
        [$donnees, $erreurs] = $this->valider($saisie);
        if (null === $donnees || [] !== $erreurs) {
            return [null, $erreurs];
        }
        $id = $this->connexion->transaction(function () use ($objet, $donnees, $auteur, $ligne): int {
            $id = $this->interventions->creer($objet->id, $donnees, $objet->estConfie() ? $objet->proprietaireId : null, $auteur->id);
            if (null !== $ligne && !$this->prets->lierIntervention($ligne, $objet->id, $id)) {
                throw new OperationRefusee('stock.interventions.erreurs.ligne');
            }
            $code = Intervention::codeDe($id);
            $this->journal->ecrire($auteur, self::TYPE, 'creation', [
                'entite_id' => $id,
                'entite_code' => $code,
                'contexte' => ['objet' => $objet->code, 'type' => $this->libelle($donnees->typeId), 'priorite' => $this->libelle($donnees->prioriteId), 'bloquante' => $donnees->bloquante]
                    + ($objet->estConfie() && null !== $objet->proprietaireId ? ['demandeur' => GestionTiers::code($objet->proprietaireId)] : [])
                    + (null === $ligne ? [] : ['ligne_pret' => $ligne]),
            ]);
            $this->journal->ecrire($auteur, GestionObjets::TYPE, 'intervention_ouverte', [
                'entite_id' => $objet->id, 'entite_code' => $objet->code, 'commentaire' => $donnees->description, 'contexte' => ['intervention' => $code],
            ]);
            if (\in_array($objet->etapeConfie, [EtapeConfie::Depose, EtapeConfie::ARecuperer], true)) {
                $this->changerEtape($objet->id, EtapeConfie::EnCours, $auteur, $code);
            }
            $this->disponibilites->recalculer($objet->id);

            return $id;
        });

        return [$id, []];
    }

    /**
     * Correction d'une intervention ouverte (type, priorité, description, bloquante, date prévue).
     *
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     *
     * @throws OperationRefusee
     */
    public function modifier(Intervention $intervention, array $saisie, Utilisateur $auteur): array
    {
        $this->exigerOuverte($intervention);
        [$donnees, $erreurs] = $this->valider($saisie);
        if (null === $donnees || [] !== $erreurs) {
            return $erreurs;
        }
        $this->connexion->transaction(function () use ($intervention, $donnees, $saisie, $auteur): void {
            if (!$this->interventions->modifier($intervention, self::version($saisie), $donnees)) {
                throw new OperationRefusee('stock.objets.erreurs.conflit');
            }
            $oui = $this->traducteur->t('stock.interventions.oui');
            $non = $this->traducteur->t('stock.interventions.non');
            $this->journal->ecrireModifications($auteur, self::TYPE, $intervention->id, $intervention->code(), [
                'type' => [$this->libelle($intervention->typeId), $this->libelle($donnees->typeId)],
                'priorite' => [$this->libelle($intervention->prioriteId), $this->libelle($donnees->prioriteId)],
                'description' => [$intervention->description, $donnees->description],
                'bloquante' => [$intervention->bloquante ? $oui : $non, $donnees->bloquante ? $oui : $non],
                'date_prevue' => [$intervention->datePrevue?->format('d/m/Y'), $donnees->datePrevue?->format('d/m/Y')],
            ]);
            $this->disponibilites->recalculer($intervention->objetId);
        });

        return [];
    }

    /**
     * « Je m'en occupe » : à faire → en cours, l'utilisateur devient l'intervenant.
     *
     * @param array<string, mixed> $saisie version
     *
     * @throws OperationRefusee
     */
    public function prendre(Intervention $intervention, array $saisie, Utilisateur $auteur): void
    {
        if (StatutIntervention::AFaire !== $intervention->statut) {
            throw new OperationRefusee('stock.interventions.erreurs.action');
        }
        $this->connexion->transaction(function () use ($intervention, $saisie, $auteur): void {
            if (!$this->interventions->mettreAJour($intervention, self::version($saisie), ['statut' => StatutIntervention::EnCours->value, 'intervenant_id' => $auteur->id])) {
                throw new OperationRefusee('stock.objets.erreurs.conflit');
            }
            $this->journal->ecrire($auteur, self::TYPE, 'prise_en_charge', ['entite_id' => $intervention->id, 'entite_code' => $intervention->code()]);
        });
    }

    /**
     * Clôture : temps passé, commentaire, état de l'objet après l'intervention (appliqué à
     * l'objet s'il change). Objet confié : la dernière clôture le passe « à récupérer ».
     *
     * @param array<string, mixed> $saisie version, temps_passe, commentaire_cloture, etat_apres
     *
     * @return array<string, string> erreurs
     *
     * @throws OperationRefusee
     */
    public function cloturer(Intervention $intervention, array $saisie, Utilisateur $auteur): array
    {
        $this->exigerOuverte($intervention);
        $erreurs = [];
        [$minutes, $erreurTemps] = ReglesIntervention::tempsPasse($saisie['temps_passe'] ?? null);
        if (null !== $erreurTemps) {
            $erreurs['temps_passe'] = $erreurTemps;
        }
        $commentaire = ReglesIntervention::texte($saisie['commentaire_cloture'] ?? null);
        if (mb_strlen($commentaire) > ReglesIntervention::LONGUEUR_COMMENTAIRE) {
            $erreurs['commentaire_cloture'] = 'stock.interventions.erreurs.trop_long';
        }
        $etat = null;
        $etatSaisi = (int) (\is_scalar($saisie['etat_apres'] ?? null) ? $saisie['etat_apres'] : 0);
        if (0 !== $etatSaisi) {
            $etat = $this->valeurDe('stock.etat', $etatSaisi);
            if (null === $etat) {
                $erreurs['etat_apres'] = 'stock.interventions.erreurs.etat';
            }
        }
        if ([] !== $erreurs) {
            return $erreurs;
        }
        $this->connexion->transaction(function () use ($intervention, $saisie, $minutes, $commentaire, $etat, $auteur): void {
            if (!$this->interventions->mettreAJour($intervention, self::version($saisie), [
                'statut' => StatutIntervention::Terminee->value,
                'intervenant_id' => $intervention->intervenantId ?? $auteur->id,
                'temps_passe_min' => $minutes,
                'commentaire_cloture' => '' === $commentaire ? null : $commentaire,
                'etat_apres_id' => $etat?->id,
            ])) {
                throw new OperationRefusee('stock.objets.erreurs.conflit');
            }
            $objet = $this->objets->parId($intervention->objetId) ?? throw new \LogicException('Objet introuvable');
            $changement = null !== $etat && $etat->id !== $objet->etatId;
            if ($changement) {
                $this->objets->changerEtat($objet->id, $etat->id);
            }
            $this->journal->ecrire($auteur, self::TYPE, 'cloture', [
                'entite_id' => $intervention->id,
                'entite_code' => $intervention->code(),
                'commentaire' => '' === $commentaire ? null : $commentaire,
                'contexte' => ['objet' => $objet->code] + (null === $minutes ? [] : ['temps_passe_min' => $minutes]),
            ]);
            $this->journal->ecrire($auteur, GestionObjets::TYPE, 'intervention_cloturee', [
                'entite_id' => $objet->id,
                'entite_code' => $objet->code,
                'champ' => $changement ? 'etat' : null,
                'ancienne' => $changement ? $this->libelle($objet->etatId) : null,
                'nouvelle' => $changement ? $etat->libelle : null,
                'contexte' => ['intervention' => $intervention->code()],
            ]);
            if (EtapeConfie::EnCours === $objet->etapeConfie && 0 === $this->interventions->nombreOuvertes($objet->id)) {
                $this->changerEtape($objet->id, EtapeConfie::ARecuperer, $auteur, $intervention->code());
            }
            $this->disponibilites->recalculer($objet->id);
        });

        return [];
    }

    /**
     * @param array<string, mixed> $saisie version, commentaire_cloture (motif facultatif)
     *
     * @throws OperationRefusee
     */
    public function annuler(Intervention $intervention, array $saisie, Utilisateur $auteur): void
    {
        $this->exigerOuverte($intervention);
        $motif = ReglesIntervention::texte($saisie['commentaire_cloture'] ?? null);
        if (mb_strlen($motif) > ReglesIntervention::LONGUEUR_COMMENTAIRE) {
            throw new OperationRefusee('stock.interventions.erreurs.trop_long');
        }
        $this->connexion->transaction(function () use ($intervention, $saisie, $motif, $auteur): void {
            if (!$this->interventions->mettreAJour($intervention, self::version($saisie), ['statut' => StatutIntervention::Annulee->value, 'commentaire_cloture' => '' === $motif ? null : $motif])) {
                throw new OperationRefusee('stock.objets.erreurs.conflit');
            }
            $objet = $this->objets->parId($intervention->objetId) ?? throw new \LogicException('Objet introuvable');
            $this->journal->ecrire($auteur, self::TYPE, 'annulation', ['entite_id' => $intervention->id, 'entite_code' => $intervention->code(), 'commentaire' => '' === $motif ? null : $motif]);
            $this->journal->ecrire($auteur, GestionObjets::TYPE, 'intervention_annulee', ['entite_id' => $objet->id, 'entite_code' => $objet->code, 'contexte' => ['intervention' => $intervention->code()]]);
            $this->disponibilites->recalculer($objet->id);
        });
    }

    /**
     * Valeurs proposées : actives, plus la valeur actuelle d'une intervention corrigée.
     *
     * @return list<ValeurListe>
     */
    public function valeursProposees(string $liste, ?int $actuelle = null): array
    {
        $definition = $this->listes->liste($liste);
        if (null === $definition) {
            return [];
        }

        return array_values(array_filter($this->listes->valeurs($definition->id), static fn (ValeurListe $v): bool => !$v->estFusionnee() && ($v->actif || $v->id === $actuelle)));
    }

    /**
     * @param array<string, mixed> $saisie
     *
     * @return array{0: ?SaisieIntervention, 1: array<string, string>}
     */
    private function valider(array $saisie): array
    {
        [$donnees, $erreurs] = ReglesIntervention::valider($saisie);
        if (null !== $donnees) {
            if (null === $this->valeurDe('stock.type_intervention', $donnees->typeId)) {
                $erreurs['type'] = 'stock.interventions.erreurs.type';
            }
            if (null === $this->valeurDe('stock.priorite', $donnees->prioriteId)) {
                $erreurs['priorite'] = 'stock.interventions.erreurs.priorite';
            }
        }

        return [[] === $erreurs ? $donnees : null, $erreurs];
    }

    /** Valeur active (ou non fusionnée) de la liste donnée, sinon null. */
    private function valeurDe(string $liste, int $id): ?ValeurListe
    {
        $valeur = $this->listes->valeur($id);
        $definition = $this->listes->liste($liste);

        return null !== $valeur && null !== $definition && $valeur->listeId === $definition->id && !$valeur->estFusionnee() ? $valeur : null;
    }

    private function exigerOuverte(Intervention $intervention): void
    {
        if (!$intervention->statut->estOuverte()) {
            throw new OperationRefusee('stock.interventions.erreurs.action');
        }
    }

    /** Avancement automatique d'un objet confié, journalisé avec l'intervention qui l'a causé. */
    private function changerEtape(int $objetId, EtapeConfie $etape, Utilisateur $auteur, string $intervention): void
    {
        $objet = $this->objets->parId($objetId) ?? throw new \LogicException('Objet introuvable');
        $avant = $objet->etapeConfie ?? throw new \LogicException('Objet non confié');
        $disponibilite = DisponibiliteCalculator::calculer(new FaitsDisponibilite(confie: true, etapeConfie: $etape));
        if (!$this->objets->changerEtape($objet, $objet->version, $etape, $disponibilite)) {
            throw new OperationRefusee('stock.objets.erreurs.conflit');
        }
        $this->journal->ecrire($auteur, GestionObjets::TYPE, 'changement_etape', [
            'entite_id' => $objet->id,
            'entite_code' => $objet->code,
            'champ' => 'etape_confie',
            'ancienne' => $this->traducteur->t('stock.confies.etapes.'.$avant->value),
            'nouvelle' => $this->traducteur->t('stock.confies.etapes.'.$etape->value),
            'contexte' => ['intervention' => $intervention],
        ]);
    }

    private function libelle(int $valeurId): ?string
    {
        return $this->listes->valeur($valeurId)?->libelle;
    }

    /** @param array<string, mixed> $saisie */
    private static function version(array $saisie): int
    {
        return (int) (\is_scalar($saisie['version'] ?? null) ? $saisie['version'] : 0);
    }
}
