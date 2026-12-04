<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Service;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Vestiaire_enfants\Domain\CodePublic;
use Blobora\Modules\Vestiaire_enfants\Domain\ReglesPret;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\MouvementDepot;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\PretDepot;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\VetementDepot;

/**
 * Prêts (SPECIFICATION §4.3) : prêt groupé tout ou rien, retour vers le prêteur,
 * retour en deux temps (l'emprunteur signale, le propriétaire valide ou conteste),
 * rappels des retards. Un seul prêt actif par vêtement, garanti par la base.
 */
final class GestionPrets
{
    public const TYPE = 'vestiaire_enfants.vetement';

    public function __construct(
        private readonly PretDepot $prets,
        private readonly VetementDepot $vetements,
        private readonly MouvementDepot $mouvements,
        private readonly Foyers $foyers,
        private readonly Notifications $notifications,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
        private readonly Traducteur $traducteur,
    ) {
    }

    public static function aujourdhui(): string
    {
        return (new \DateTimeImmutable('today'))->format('Y-m-d');
    }

    /**
     * Prête des vêtements à un même foyer (tout ou rien).
     *
     * @param list<int> $vetementIds
     *
     * @return string lot de prêt
     */
    public function preter(array $vetementIds, int $emprunteur, ?string $retourPrevu, ?string $commentaire, Utilisateur $auteur): string
    {
        $vetementIds = array_values(array_unique(array_filter($vetementIds, static fn (int $id): bool => $id > 0)));
        if ([] === $vetementIds) {
            throw new OperationRefusee('vestiaire_enfants.prets.erreurs.aucun');
        }
        if (\count($vetementIds) > ReglesPret::LOT_MAX) {
            throw new OperationRefusee('vestiaire_enfants.prets.erreurs.trop', ['max' => ReglesPret::LOT_MAX]);
        }
        if (!$this->foyers->estActif($emprunteur)) {
            throw new OperationRefusee('vestiaire_enfants.prets.erreurs.emprunteur');
        }
        if (null !== $retourPrevu && 1 !== preg_match('/^\d{4}-\d{2}-\d{2}$/', $retourPrevu)) {
            throw new OperationRefusee('vestiaire_enfants.prets.erreurs.date');
        }
        $commentaire = GestionVetements::commentaire($commentaire);
        try {
            return $this->connexion->transaction(function () use ($vetementIds, $emprunteur, $retourPrevu, $commentaire, $auteur): string {
                $vetements = [];
                $refus = [];
                foreach ($vetementIds as $id) {
                    $v = $this->vetements->parId($id, false, true) ?? throw new OperationRefusee('vestiaire_enfants.prets.erreurs.disparu');
                    $titre = ['titre' => VetementDepot::titre($v)];
                    if ('actif' !== $v['statut']) {
                        $refus[] = $this->traducteur->t('vestiaire_enfants.prets.refus.indisponible', $titre);
                    } elseif (null !== $v['pret_id']) {
                        $refus[] = $this->traducteur->t('vestiaire_enfants.prets.refus.deja_prete', $titre);
                    } elseif ((int) $v['localisation_id'] === $emprunteur) {
                        $refus[] = $this->traducteur->t('vestiaire_enfants.prets.refus.deja_chez', $titre + ['foyer' => $this->foyers->nom($emprunteur) ?? '']);
                    }
                    $vetements[] = $v;
                }
                if ([] !== $refus) {
                    throw new OperationRefusee('vestiaire_enfants.prets.erreurs.refus', ['liste' => implode(' ; ', $refus)]);
                }
                $lot = CodePublic::generer();
                foreach ($vetements as $v) {
                    $preteur = null === $v['localisation_id'] ? null : (int) $v['localisation_id'];
                    $demo = $auteur->estDemo || 1 === (int) $v['is_demo'];
                    $this->prets->creer($lot, (int) $v['id'], null === $v['proprietaire_id'] ? null : (int) $v['proprietaire_id'], $preteur, $emprunteur, $retourPrevu, $commentaire, $auteur->id, $demo);
                    $this->vetements->mettreAJour((int) $v['id'], ['localisation_id' => $emprunteur]);
                    $this->mouvements->ajouter((int) $v['id'], 'pret', $preteur, $emprunteur, $commentaire, $auteur->id, $demo);
                    $this->journal->ecrire($auteur, self::TYPE, 'pret', ['entite_id' => (int) $v['id'], 'entite_code' => (string) $v['code'], 'commentaire' => $commentaire,
                        'contexte' => ['lot_pret' => $lot, 'retour_prevu' => $retourPrevu]]);
                }

                return $lot;
            });
        } catch (\PDOException $e) {
            if (1062 === (int) ($e->errorInfo[1] ?? 0)) {
                throw new OperationRefusee('vestiaire_enfants.prets.erreurs.concurrence');
            }
            throw $e;
        }
    }

    /**
     * Retour (validé par le propriétaire, ou enregistré directement) : le vêtement revient chez le prêteur.
     *
     * @param list<int> $pretIds
     *
     * @return int vêtements rendus
     */
    public function rendre(array $pretIds, Utilisateur $auteur, bool $superviseur): int
    {
        $foyer = $this->foyers->de($auteur);

        return $this->connexion->transaction(function () use ($pretIds, $auteur, $superviseur, $foyer): int {
            $rendus = 0;
            foreach (array_unique($pretIds) as $pretId) {
                $pret = $this->prets->parId($pretId, true);
                if (null === $pret || 'actif' !== $pret['statut']) {
                    continue;
                }
                if (!ReglesPret::peutValider($foyer, null === $pret['proprietaire_id'] ? null : (int) $pret['proprietaire_id'], $superviseur)) {
                    throw new OperationRefusee('vestiaire_enfants.prets.erreurs.valider');
                }
                $retour = null !== $pret['preteur_id'] ? (int) $pret['preteur_id'] : (null !== $pret['proprietaire_id'] ? (int) $pret['proprietaire_id'] : null);
                $this->prets->rendre($pretId, $auteur->id);
                $this->vetements->mettreAJour((int) $pret['vetement_id'], ['localisation_id' => $retour]);
                $this->mouvements->ajouter((int) $pret['vetement_id'], 'retour', (int) $pret['emprunteur_id'], $retour, null, $auteur->id, 1 === (int) $pret['is_demo']);
                $this->journal->ecrire($auteur, self::TYPE, 'retour', ['entite_id' => (int) $pret['vetement_id'], 'entite_code' => (string) $pret['vetement_code'],
                    'contexte' => ['lot_pret' => $pret['lot_pret']] + (null !== $pret['retour_signale_le'] ? ['signale' => true] : [])]);
                ++$rendus;
            }

            return $rendus;
        });
    }

    /**
     * L'emprunteur signale avoir rendu ; le propriétaire est prévenu.
     *
     * @param list<int> $pretIds
     *
     * @return array{nombre: int, prevenu: bool}
     */
    public function signalerRetour(array $pretIds, ?string $commentaire, Utilisateur $auteur, bool $superviseur): array
    {
        $foyer = $this->foyers->de($auteur);
        $commentaire = GestionVetements::commentaire($commentaire);

        return $this->connexion->transaction(function () use ($pretIds, $commentaire, $auteur, $superviseur, $foyer): array {
            $faits = [];
            foreach (array_unique($pretIds) as $pretId) {
                $pret = $this->prets->parId($pretId, true);
                if (null === $pret || 'actif' !== $pret['statut']) {
                    continue;
                }
                $peutValider = ReglesPret::peutValider($foyer, null === $pret['proprietaire_id'] ? null : (int) $pret['proprietaire_id'], $superviseur);
                if (!ReglesPret::peutSignaler($foyer, (int) $pret['emprunteur_id'], $pret['retour_signale_le'], $peutValider)) {
                    throw new OperationRefusee('vestiaire_enfants.prets.erreurs.signaler');
                }
                $this->prets->signaler($pretId, $auteur->id, $commentaire);
                $this->journal->ecrire($auteur, self::TYPE, 'retour_signale', ['entite_id' => (int) $pret['vetement_id'], 'entite_code' => (string) $pret['vetement_code'], 'commentaire' => $commentaire]);
                $faits[] = $pret;
            }

            return ['nombre' => \count($faits), 'prevenu' => [] !== $faits && $this->notifications->retourSignale($faits, $auteur->nomAffiche, $commentaire)];
        });
    }

    /**
     * « Pas reçu » : le prêt redevient un prêt en cours ordinaire ; l'emprunteur est prévenu.
     *
     * @param list<int> $pretIds
     *
     * @return array{nombre: int, prevenu: bool}
     */
    public function refuserRetour(array $pretIds, ?string $commentaire, Utilisateur $auteur, bool $superviseur): array
    {
        $foyer = $this->foyers->de($auteur);
        $commentaire = GestionVetements::commentaire($commentaire);

        return $this->connexion->transaction(function () use ($pretIds, $commentaire, $auteur, $superviseur, $foyer): array {
            $faits = [];
            foreach (array_unique($pretIds) as $pretId) {
                $pret = $this->prets->parId($pretId, true);
                if (null === $pret || 'actif' !== $pret['statut'] || null === $pret['retour_signale_le']) {
                    continue;
                }
                if (!ReglesPret::peutValider($foyer, null === $pret['proprietaire_id'] ? null : (int) $pret['proprietaire_id'], $superviseur)) {
                    throw new OperationRefusee('vestiaire_enfants.prets.erreurs.valider');
                }
                $this->prets->refuserSignalement($pretId);
                $this->journal->ecrire($auteur, self::TYPE, 'retour_conteste', ['entite_id' => (int) $pret['vetement_id'], 'entite_code' => (string) $pret['vetement_code'], 'commentaire' => $commentaire]);
                $faits[] = $pret;
            }

            return ['nombre' => \count($faits), 'prevenu' => [] !== $faits && $this->notifications->retourRefuse($faits, $auteur->nomAffiche, $commentaire)];
        });
    }

    /**
     * Rappels quotidiens : un courriel par propriétaire, un même prêt au plus une fois par semaine.
     *
     * @return array{retards: int, courriels: int, ignores: int}
     */
    public function rappeler(): array
    {
        $limite = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->modify('-'.ReglesPret::INTERVALLE_RAPPEL_JOURS.' days')->format('Y-m-d H:i:s');
        $prets = $this->prets->aRappeler(self::aujourdhui(), $limite);
        $bilan = ['retards' => \count($prets), 'courriels' => 0, 'ignores' => 0];
        $parProprietaire = [];
        foreach ($prets as $p) {
            $parProprietaire[(int) ($p['proprietaire_id'] ?? 0)][] = $p;
        }
        foreach ($parProprietaire as $proprietaire => $liste) {
            $envoye = $this->connexion->transaction(function () use ($proprietaire, $liste): bool {
                if (0 === $proprietaire || !$this->notifications->rappel($proprietaire, $liste)) {
                    return false;
                }
                $this->prets->noterRappel(array_map(static fn (array $p): int => (int) $p['id'], $liste));

                return true;
            });
            $envoye ? ++$bilan['courriels'] : $bilan['ignores'] += \count($liste);
        }

        return $bilan;
    }
}
