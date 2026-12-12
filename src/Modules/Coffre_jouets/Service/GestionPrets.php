<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Service;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\ListeDepot;
use Blobora\Core\Infrastructure\Persistence\ParametreDepot;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Coffre_jouets\Domain\ReglesPret;
use Blobora\Modules\Coffre_jouets\Domain\StatutJouet;
use Blobora\Modules\Coffre_jouets\Infrastructure\JouetDepot;
use Blobora\Modules\Coffre_jouets\Infrastructure\MouvementDepot;
use Blobora\Modules\Coffre_jouets\Infrastructure\PretDepot;

/**
 * Prêts (SPECIFICATION §4.5) : prêter (un jouet ou une sélection, tout ou rien), retour,
 * prolongation, rappels des retards. Chaque écriture produit sa ligne de journal dans sa
 * transaction ; le journal ne garde que l'identifiant de l'emprunteur (`T-12`, ADR 0016).
 */
final class GestionPrets
{
    public const TYPE = 'coffre_jouets.pret';

    public function __construct(
        private readonly PretDepot $prets,
        private readonly JouetDepot $jouets,
        private readonly MouvementDepot $mouvements,
        private readonly ListeDepot $listes,
        private readonly ParametreDepot $parametres,
        private readonly Proches $proches,
        private readonly NotificationsCoffre $notifications,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    public function duree(): int
    {
        return ReglesPret::duree($this->parametres->lire(ReglesPret::PARAMETRE_DUREE, ReglesPret::DUREE_DEFAUT));
    }

    /** @return array<string, string> erreurs */
    public function reglerDuree(mixed $saisie, Utilisateur $auteur): array
    {
        if (!\is_string($saisie) || 1 !== preg_match('/^\d{1,3}$/', trim($saisie)) || (int) $saisie < 1 || (int) $saisie > ReglesPret::DUREE_MAX) {
            return ['duree' => 'coffre_jouets.prets.erreurs.duree'];
        }
        // ParametreDepot journalise la modification (entité « parametre »).
        $this->parametres->ecrire(ReglesPret::PARAMETRE_DUREE, (int) $saisie, $auteur);

        return [];
    }

    /**
     * Prête un ou plusieurs jouets à un même emprunteur, tout ou rien.
     *
     * @param list<array<string, mixed>> $jouets
     * @param array<string, mixed> $saisie tiers_id (ou proche_nom / proche_prenom), date_debut, retour_prevu, commentaire
     *
     * @return array<string, string> erreurs de saisie
     *
     * @throws OperationRefusee sélection vide ou trop grande, jouets non prêtables (paramètre `liste`)
     */
    public function preter(array $jouets, array $saisie, Utilisateur $auteur, bool $creerTiers): array
    {
        if ([] === $jouets || \count($jouets) > GestionJouets::SELECTION_MAX) {
            throw new OperationRefusee('coffre_jouets.prets.erreurs.selection', ['maximum' => GestionJouets::SELECTION_MAX]);
        }
        $texte = static fn (string $cle): string => \is_scalar($saisie[$cle] ?? null) ? trim((string) $saisie[$cle]) : '';
        $aujourdhui = GestionJouets::aujourdhui()->format('Y-m-d');
        $debut = '' === $texte('date_debut') ? $aujourdhui : ReglesPret::date($texte('date_debut'));
        $prevu = '' === $texte('retour_prevu') && null !== $debut ? ReglesPret::retourPropose($debut, $this->duree()) : ReglesPret::date($texte('retour_prevu'));
        $erreurs = ReglesPret::verifier($debut, $prevu, $aujourdhui);
        $tiers = 1 === preg_match('/^[1-9]\d*$/', $texte('tiers_id')) ? (int) $texte('tiers_id') : null;
        $nouveau = '' !== $texte('proche_nom');
        if (null === $tiers && !$nouveau) {
            $erreurs['tiers_id'] = 'coffre_jouets.prets.erreurs.emprunteur';
        } elseif (null !== $tiers && !$this->proches->utilisable($tiers, false)) {
            $erreurs['tiers_id'] = 'coffre_jouets.jouets.erreurs.proche';
        } elseif (null === $tiers && !$creerTiers) {
            $erreurs['tiers_id'] = 'coffre_jouets.jouets.erreurs.tiers_interdit';
        }
        if ([] !== $erreurs || null === $debut || null === $prevu) {
            return $erreurs;
        }
        $commentaire = GestionJouets::commentaire($texte('commentaire'));

        return $this->connexion->transaction(function () use ($jouets, $saisie, $tiers, $debut, $prevu, $commentaire, $auteur): array {
            if (null === $tiers) {
                [$tiers, $erreursTiers] = $this->proches->creerRapide($saisie, $auteur);
                if (null === $tiers) {
                    return $erreursTiers;
                }
            }
            $refus = [];
            $verrouilles = [];
            foreach ($jouets as $j) {
                $actuel = $this->jouets->parId((int) $j['id'], false, true);
                if (null === $actuel || null !== $actuel['sortie_type'] || null !== $actuel['pret_id']) {
                    $refus[] = (string) $j['nom'];
                    continue;
                }
                $verrouilles[] = $actuel;
            }
            if ([] !== $refus) {
                throw new OperationRefusee('coffre_jouets.prets.erreurs.refus', ['liste' => implode(', ', $refus)]);
            }
            foreach ($verrouilles as $j) {
                $id = (int) $j['id'];
                try {
                    $pret = $this->prets->creer($id, $tiers, $debut, $prevu, $commentaire, $auteur->id, $auteur->estDemo);
                } catch (\PDOException $e) {
                    // Index unique : un autre prêt vient d'être enregistré pour ce jouet.
                    if ('23000' === $e->getCode()) {
                        throw new OperationRefusee('coffre_jouets.prets.erreurs.refus', ['liste' => (string) $j['nom']]);
                    }
                    throw $e;
                }
                $this->jouets->mettreAJour($id, ['statut_cache' => StatutJouet::Prete->value, 'public' => 0]);
                $this->mouvements->ajouter($id, 'pret', (int) $j['coffre_id'], null, $debut, $auteur->id, $commentaire, $auteur->estDemo);
                $this->journal->ecrire($auteur, self::TYPE, 'creation', ['entite_id' => $pret, 'entite_code' => (string) $j['code'],
                    'contexte' => ['emprunteur' => 'T-'.$tiers, 'date_debut' => $debut, 'retour_prevu' => $prevu]]);
            }

            return [];
        });
    }

    /**
     * Retour d'un prêt ; l'état au retour, s'il est indiqué, devient l'état du jouet.
     *
     * @param array<string, mixed> $saisie date, etat_id, commentaire
     *
     * @return array<string, string> erreurs
     *
     * @throws OperationRefusee prêt introuvable ou déjà rendu
     */
    public function rendre(int $pretId, array $saisie, Utilisateur $auteur): array
    {
        $texte = static fn (string $cle): string => \is_scalar($saisie[$cle] ?? null) ? trim((string) $saisie[$cle]) : '';
        $aujourdhui = GestionJouets::aujourdhui()->format('Y-m-d');
        $date = '' === $texte('date') ? $aujourdhui : ReglesPret::date($texte('date'));
        $erreurs = [];
        $etat = 1 === preg_match('/^[1-9]\d*$/', $texte('etat_id')) ? (int) $texte('etat_id') : null;
        if (null !== $etat && !$this->etatValide($etat)) {
            $erreurs['etat_id'] = 'coffre_jouets.jouets.erreurs.valeur';
        }
        $commentaire = GestionJouets::commentaire($texte('commentaire'));

        return $this->connexion->transaction(function () use ($pretId, $date, $aujourdhui, $etat, $commentaire, $auteur, $erreurs): array {
            $p = $this->prets->parId($pretId, true);
            if (null === $p || 1 !== (int) $p['en_cours']) {
                throw new OperationRefusee('coffre_jouets.prets.erreurs.deja_rendu');
            }
            if (null === $date || $date > $aujourdhui || $date < (string) $p['date_debut']) {
                $erreurs['date'] = 'coffre_jouets.prets.erreurs.date_retour';
            }
            if ([] !== $erreurs || null === $date) {
                return $erreurs;
            }
            $jouet = (int) $p['jouet_id'];
            $this->prets->rendre($pretId, $date, $etat, $commentaire);
            $colonnes = ['statut_cache' => StatutJouet::EnPossession->value];
            if (null !== $etat) {
                $colonnes['etat_id'] = $etat;
            }
            $this->jouets->mettreAJour($jouet, $colonnes);
            $this->mouvements->ajouter($jouet, 'retour', null, (int) $p['coffre_id'], $date, $auteur->id, $commentaire, $auteur->estDemo);
            $this->journal->ecrire($auteur, self::TYPE, 'retour', ['entite_id' => $pretId, 'entite_code' => (string) $p['jouet_code'],
                'contexte' => array_filter(['emprunteur' => 'T-'.$p['tiers_id'], 'date' => $date, 'etat_retour' => $etat], static fn (mixed $v): bool => null !== $v)]);

            return [];
        });
    }

    /**
     * @return array<string, string> erreurs
     *
     * @throws OperationRefusee prêt introuvable ou déjà rendu
     */
    public function prolonger(int $pretId, string $saisie, Utilisateur $auteur): array
    {
        $prevu = ReglesPret::date($saisie);

        return $this->connexion->transaction(function () use ($pretId, $prevu, $auteur): array {
            $p = $this->prets->parId($pretId, true);
            if (null === $p || 1 !== (int) $p['en_cours']) {
                throw new OperationRefusee('coffre_jouets.prets.erreurs.deja_rendu');
            }
            if (null === $prevu || $prevu < (string) $p['date_debut'] || $prevu === (string) $p['retour_prevu']) {
                return ['retour_prevu' => 'coffre_jouets.prets.erreurs.retour_prevu'];
            }
            $this->prets->prolonger($pretId, $prevu);
            $this->journal->ecrire($auteur, self::TYPE, 'prolongation', ['entite_id' => $pretId, 'entite_code' => (string) $p['jouet_code'],
                'ancienne' => (string) $p['retour_prevu'], 'nouvelle' => $prevu]);

            return [];
        });
    }

    /**
     * Rappel quotidien : un courriel par auteur de prêt, listant ses prêts en retard ; un
     * même prêt au plus une fois par semaine. L'emprunteur, simple tiers, ne reçoit rien.
     *
     * @return array{retards: int, courriels: int, ignores: int}
     */
    public function rappeler(): array
    {
        $aujourdhui = GestionJouets::aujourdhui();
        $limite = $aujourdhui->modify('-'.ReglesPret::INTERVALLE_RAPPEL_JOURS.' days')->format('Y-m-d');
        $prets = $this->prets->aRappeler($aujourdhui->format('Y-m-d'), $limite);
        $bilan = ['retards' => \count($prets), 'courriels' => 0, 'ignores' => 0];
        $parAuteur = [];
        foreach ($prets as $p) {
            $parAuteur[(int) ($p['auteur_id'] ?? 0)][] = $p;
        }
        foreach ($parAuteur as $compte => $liste) {
            $envoye = $this->connexion->transaction(function () use ($compte, $liste, $aujourdhui): bool {
                if (0 === $compte || !$this->notifications->rappel($compte, $liste)) {
                    return false;
                }
                $this->prets->noterRappel(array_map(static fn (array $p): int => (int) $p['id'], $liste), $aujourdhui->format('Y-m-d'));

                return true;
            });
            $envoye ? ++$bilan['courriels'] : $bilan['ignores'] += \count($liste);
        }

        return $bilan;
    }

    private function etatValide(int $id): bool
    {
        foreach ($this->listes->valeursActives(GestionJouets::LISTES['etat_id']) as $v) {
            if ($v->id === $id) {
                return true;
            }
        }

        return false;
    }
}
