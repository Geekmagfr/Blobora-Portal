<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Service;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Vestiaire_enfants\Domain\CodePublic;
use Blobora\Modules\Vestiaire_enfants\Domain\StatutDemande;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\DemandeDepot;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\MouvementDepot;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\VetementDepot;

/**
 * Demandes de vêtements entre foyers (SPECIFICATION §4.5) : adressées au foyer qui
 * détient chaque vêtement (l'emprunteur s'il est prêté) et à son propriétaire ;
 * « Je l'apporte », « Impossible », puis « Apporté » (localisé chez le demandeur,
 * sauf s'il est prêté) ; annulation par le demandeur.
 */
final class GestionDemandes
{
    public const TYPE = 'vestiaire_enfants.demande';

    public const MAX = 50;

    public function __construct(
        private readonly DemandeDepot $demandes,
        private readonly VetementDepot $vetements,
        private readonly MouvementDepot $mouvements,
        private readonly Foyers $foyers,
        private readonly Notifications $notifications,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
        private readonly Traducteur $traducteur,
    ) {
    }

    /**
     * Destinataire (détenteur ou propriétaire, jamais le demandeur) ou superviseur.
     *
     * @param array<string, mixed> $demande
     */
    public static function peutRepondre(?int $foyer, array $demande, bool $superviseur): bool
    {
        return $superviseur || (null !== $foyer && $foyer !== (int) $demande['demandeur_id'] && \in_array($foyer, $demande['destinataires'], true));
    }

    /** @param array<string, mixed> $demande */
    public static function peutAnnuler(?int $foyer, array $demande, bool $superviseur): bool
    {
        return $superviseur || (null !== $foyer && $foyer === (int) $demande['demandeur_id']);
    }

    /** @param array<string, mixed> $demande */
    public static function peutVoir(?int $foyer, array $demande, bool $superviseur): bool
    {
        return self::peutRepondre($foyer, $demande, $superviseur) || self::peutAnnuler($foyer, $demande, $superviseur);
    }

    /** @param array<string, mixed> $demande */
    public static function enRetard(array $demande, string $aujourdhui): bool
    {
        return StatutDemande::from((string) $demande['statut'])->ouverte() && null !== $demande['date_souhaitee'] && $demande['date_souhaitee'] < $aujourdhui;
    }

    /**
     * @param list<array<string, mixed>> $vetements fiches (VetementDepot)
     *
     * @return array{code: string, nombre: int, ignores: list<string>, prevenu: bool}
     */
    public function creer(Utilisateur $auteur, array $vetements, ?string $date, ?string $message): array
    {
        $demandeur = $this->foyers->de($auteur) ?? throw new OperationRefusee('vestiaire_enfants.demandes.erreurs.sans_foyer');
        if (null !== $date && (1 !== preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date < GestionPrets::aujourdhui())) {
            throw new OperationRefusee('vestiaire_enfants.demandes.erreurs.date');
        }
        $message = GestionVetements::commentaire($message);
        $ignores = [];
        $retenus = [];
        foreach (\array_slice($vetements, 0, self::MAX) as $v) {
            $titre = ['titre' => VetementDepot::titre($v)];
            $detenteur = null !== $v['pret_emprunteur_id'] ? (int) $v['pret_emprunteur_id'] : (null === $v['localisation_id'] ? null : (int) $v['localisation_id']);
            if ('actif' !== $v['statut']) {
                $ignores[] = $this->traducteur->t('vestiaire_enfants.demandes.ignores.indisponible', $titre);
            } elseif ($detenteur === $demandeur) {
                $ignores[] = $this->traducteur->t('vestiaire_enfants.demandes.ignores.chez_vous', $titre);
            } else {
                $retenus[] = [$v, $detenteur];
            }
        }
        if ([] === $retenus) {
            throw new OperationRefusee('vestiaire_enfants.demandes.erreurs.aucun', ['liste' => implode(' ; ', $ignores)]);
        }

        return $this->connexion->transaction(function () use ($auteur, $demandeur, $retenus, $date, $message, $ignores): array {
            $code = CodePublic::generer();
            $id = $this->demandes->creer($code, $demandeur, $date, $message);
            foreach ($retenus as [$v, $detenteur]) {
                $this->demandes->ajouterVetement($id, (int) $v['id'], $detenteur, null === $v['proprietaire_id'] ? null : (int) $v['proprietaire_id']);
                $this->journal->ecrire($auteur, GestionVetements::TYPE, 'demande', ['entite_id' => (int) $v['id'], 'entite_code' => (string) $v['code'], 'contexte' => ['demande' => $code]]);
            }
            $this->journal->ecrire($auteur, self::TYPE, 'creation', ['entite_id' => $id, 'entite_code' => $code, 'nouvelle' => \count($retenus)]);
            $demande = $this->demandes->parId($id) ?? throw new \LogicException('Demande introuvable après création.');

            return ['code' => $code, 'nombre' => \count($retenus), 'ignores' => $ignores, 'prevenu' => $this->notifications->demandeCreee($demande, $auteur->estDemo)];
        });
    }

    /**
     * @param array<string, mixed> $demande
     *
     * @return bool prévenu
     */
    public function accepter(array $demande, ?string $reponse, Utilisateur $auteur): bool
    {
        return $this->repondre($demande, [StatutDemande::Attente], StatutDemande::Acceptee, $reponse, $auteur);
    }

    /**
     * @param array<string, mixed> $demande
     *
     * @return bool prévenu
     */
    public function refuser(array $demande, ?string $reponse, Utilisateur $auteur): bool
    {
        return $this->repondre($demande, [StatutDemande::Attente, StatutDemande::Acceptee], StatutDemande::Refusee, $reponse, $auteur);
    }

    /**
     * @param array<string, mixed> $demande
     *
     * @return bool prévenu
     */
    public function annuler(array $demande, Utilisateur $auteur): bool
    {
        return $this->connexion->transaction(function () use ($demande, $auteur): bool {
            $this->transition($demande, [StatutDemande::Attente, StatutDemande::Acceptee], StatutDemande::Annulee, null, $auteur);

            return $this->notifications->demandeAnnulee($demande, $auteur->estDemo || 1 === (int) $demande['is_demo']);
        });
    }

    /**
     * Vêtements apportés : localisés chez le demandeur (sauf s'ils sont prêtés), demande close.
     *
     * @param array<string, mixed> $demande
     *
     * @return array{deplaces: int, ignores: list<string>, prevenu: bool}
     */
    public function apporter(array $demande, Utilisateur $auteur): array
    {
        return $this->connexion->transaction(function () use ($demande, $auteur): array {
            $this->transition($demande, [StatutDemande::Attente, StatutDemande::Acceptee], StatutDemande::Apportee, null, $auteur);
            $demandeur = (int) $demande['demandeur_id'];
            $deplaces = 0;
            $ignores = [];
            foreach ($demande['vetements'] as $x) {
                $v = $this->vetements->parId((int) $x['vetement_id'], false, true);
                $titre = ['titre' => VetementDepot::titre(['nom' => $x['vetement_nom'], 'categorie' => $x['categorie']])];
                if (null === $v || 'actif' !== $v['statut']) {
                    $ignores[] = $this->traducteur->t('vestiaire_enfants.demandes.ignores.plus_disponible', $titre);
                    continue;
                }
                if (null !== $v['pret_id']) {
                    $ignores[] = $this->traducteur->t('vestiaire_enfants.demandes.ignores.prete', $titre);
                    continue;
                }
                $de = null === $v['localisation_id'] ? null : (int) $v['localisation_id'];
                if ($de !== $demandeur) {
                    $this->vetements->mettreAJour((int) $v['id'], ['localisation_id' => $demandeur]);
                    $this->mouvements->ajouter((int) $v['id'], 'demande', $de, $demandeur, null, $auteur->id, $auteur->estDemo || 1 === (int) $v['is_demo']);
                    $this->journal->ecrire($auteur, GestionVetements::TYPE, 'deplacement', ['entite_id' => (int) $v['id'], 'entite_code' => (string) $v['code'], 'contexte' => ['demande' => (string) $demande['code']]]);
                }
                $this->demandes->noterApport((int) $demande['id'], (int) $v['id']);
                ++$deplaces;
            }

            return ['deplaces' => $deplaces, 'ignores' => $ignores,
                'prevenu' => $this->notifications->demandeRepondue($demande, 'apportee', $auteur->nomAffiche, null, $ignores, $auteur->estDemo || 1 === (int) $demande['is_demo'])];
        });
    }

    /**
     * @param array<string, mixed> $demande
     * @param list<StatutDemande> $depuis
     */
    private function repondre(array $demande, array $depuis, StatutDemande $vers, ?string $reponse, Utilisateur $auteur): bool
    {
        $reponse = GestionVetements::commentaire($reponse);

        return $this->connexion->transaction(function () use ($demande, $depuis, $vers, $reponse, $auteur): bool {
            $this->transition($demande, $depuis, $vers, $reponse, $auteur);

            return $this->notifications->demandeRepondue($demande, $vers->value, $auteur->nomAffiche, $reponse, [], $auteur->estDemo || 1 === (int) $demande['is_demo']);
        });
    }

    /**
     * @param array<string, mixed> $demande
     * @param list<StatutDemande> $depuis
     */
    private function transition(array $demande, array $depuis, StatutDemande $vers, ?string $reponse, Utilisateur $auteur): void
    {
        $actuel = $this->demandes->statutVerrouille((int) $demande['id']) ?? throw new OperationRefusee('vestiaire_enfants.demandes.erreurs.introuvable');
        if (!\in_array($actuel, $depuis, true)) {
            throw new OperationRefusee('vestiaire_enfants.demandes.erreurs.deja_traitee', ['statut' => mb_strtolower($this->traducteur->t('vestiaire_enfants.demandes.statuts.'.$actuel->value))]);
        }
        $this->demandes->changerStatut((int) $demande['id'], $vers, $auteur->id, $reponse, !$vers->ouverte());
        $this->journal->ecrire($auteur, self::TYPE, $vers->value, ['entite_id' => (int) $demande['id'], 'entite_code' => (string) $demande['code'], 'commentaire' => $reponse]);
    }
}
