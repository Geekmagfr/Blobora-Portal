<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Adherents\Service;

use PortailAsso\Core\Domain\Fichier\FichierRefuse;
use PortailAsso\Core\Domain\Fichier\Photo;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\JournalWriter;
use PortailAsso\Core\Service\GestionTiers;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Core\Service\PhotoService;
use PortailAsso\Modules\Adherents\Domain\FicheAnnuaire;
use PortailAsso\Modules\Adherents\Infrastructure\AnnuaireDepot;

/**
 * Annuaire des membres (§5) : la personne, ou un gestionnaire qui a recueilli son
 * accord, enregistre ce qu'elle montre ; retirer l'accord efface tout, photo comprise.
 * La photo passe par le service du noyau (ré-encodée, sans EXIF ni GPS).
 */
final class GestionAnnuaire
{
    public const TYPE = 'adherents.annuaire';

    public const TEXTE_MAX = 140;

    public function __construct(
        private readonly AnnuaireDepot $annuaire,
        private readonly PhotoService $photos,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /**
     * @param array<string, mixed> $saisie accord, accord_le, accord_moyen (gestionnaire), texte, nom_abrege, montrer_*, retirer_photo, version
     * @param array<string, mixed>|null $televersement photo
     *
     * @return array<string, string> erreurs
     *
     * @throws OperationRefusee modifiée entre-temps
     */
    public function enregistrer(int $tiersId, array $saisie, ?array $televersement, bool $parSoi, Utilisateur $auteur, bool $verifierOrigine = true): array
    {
        $erreurs = [];
        $existante = $this->annuaire->fiche($tiersId);
        if ('1' !== ($saisie['accord'] ?? null)) {
            $erreurs['accord'] = $parSoi ? 'adherents.annuaire.erreurs.accord_soi' : 'adherents.annuaire.erreurs.accord';
        }
        $moyen = null;
        $date = new \DateTimeImmutable('today');
        if (!$parSoi) {
            $moyen = \is_string($saisie['accord_moyen'] ?? null) ? trim($saisie['accord_moyen']) : '';
            if ('' === $moyen || mb_strlen($moyen) > 100) {
                $erreurs['accord_moyen'] = 'adherents.annuaire.erreurs.moyen';
            }
            $texteDate = \is_string($saisie['accord_le'] ?? null) ? $saisie['accord_le'] : '';
            $lue = 1 === preg_match('/^\d{4}-\d{2}-\d{2}$/', $texteDate) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $texteDate) : false;
            if (false === $lue || $lue->format('Y-m-d') !== $texteDate || $lue > $date) {
                $erreurs['accord_le'] = 'adherents.annuaire.erreurs.date';
            } else {
                $date = $lue;
            }
        }
        $texte = \is_string($saisie['texte'] ?? null) ? trim($saisie['texte']) : '';
        if (mb_strlen($texte) > self::TEXTE_MAX) {
            $erreurs['texte'] = 'adherents.annuaire.erreurs.texte';
        }
        $avecPhoto = null !== $televersement && UPLOAD_ERR_NO_FILE !== (int) ($televersement['error'] ?? UPLOAD_ERR_NO_FILE);
        if ([] !== $erreurs) {
            return $erreurs;
        }
        // La photo d'abord, hors transaction (fichier ré-encodé) ; elle n'est rattachée qu'avec la fiche.
        $nouvelle = null;
        $anciennes = $this->photos->photos(self::TYPE, $tiersId);
        try {
            if ($avecPhoto) {
                \assert(null !== $televersement);
                $nouvelle = $this->photos->ajouter(self::TYPE, $tiersId, GestionTiers::code($tiersId), $televersement, $auteur, $verifierOrigine);
            }
        } catch (FichierRefuse $e) {
            return ['photo' => $e->cleMessage];
        }
        $donnees = [
            'accord_le' => $parSoi && null !== $existante && 'soi' === $existante->accordPar ? $existante->accordLe->format('Y-m-d') : $date->format('Y-m-d'),
            'accord_par' => $parSoi ? 'soi' : 'gestionnaire',
            'accord_moyen' => $parSoi ? null : $moyen,
            'texte' => '' === $texte ? null : $texte,
            'nom_abrege' => '1' === ($saisie['nom_abrege'] ?? null),
            'montrer_groupes' => '1' === ($saisie['montrer_groupes'] ?? null),
            'montrer_email' => '1' === ($saisie['montrer_email'] ?? null),
            'montrer_telephone' => '1' === ($saisie['montrer_telephone'] ?? null),
        ];
        $version = null === $existante ? null : (int) (\is_scalar($saisie['version'] ?? null) ? $saisie['version'] : 0);
        try {
            $this->connexion->transaction(function () use ($tiersId, $donnees, $version, $auteur, $existante): void {
                if (!$this->annuaire->enregistrer($tiersId, $donnees, $version, $auteur->id)) {
                    throw new OperationRefusee('adherents.erreurs.conflit');
                }
                $this->journal->ecrire($auteur, self::TYPE, null === $existante ? 'accord' : 'modification', [
                    'entite_id' => $tiersId,
                    'entite_code' => GestionTiers::code($tiersId),
                    'contexte' => ['par' => $donnees['accord_par'], 'moyen' => $donnees['accord_moyen'], 'accord_le' => $donnees['accord_le'],
                        'email' => $donnees['montrer_email'], 'telephone' => $donnees['montrer_telephone']],
                ]);
            });
        } catch (OperationRefusee $e) {
            if (null !== $nouvelle) {
                $this->photos->retirer($nouvelle, GestionTiers::code($tiersId), $auteur);
            }
            throw $e;
        }
        // Une seule photo d'annuaire : la nouvelle remplace l'ancienne ; « retirer » l'enlève.
        if (null !== $nouvelle || '1' === ($saisie['retirer_photo'] ?? null)) {
            foreach ($anciennes as $ancienne) {
                $this->photos->retirer($ancienne, GestionTiers::code($tiersId), $auteur);
            }
        }

        return [];
    }

    /**
     * Retrait de l'accord (par la personne, un gestionnaire, ou la tâche qui suit
     * les anonymisations) : la fiche disparaît et la photo d'annuaire est effacée.
     */
    public function retirer(int $tiersId, ?Utilisateur $auteur, string $raison = 'retrait'): void
    {
        $uuids = $this->connexion->transaction(function () use ($tiersId, $auteur, $raison): array {
            $uuids = $this->photos->detacherTout(self::TYPE, $tiersId);
            if ($this->annuaire->supprimer($tiersId)) {
                $this->journal->ecrire($auteur, self::TYPE, $raison, ['entite_id' => $tiersId, 'entite_code' => GestionTiers::code($tiersId)]);
            }

            return $uuids;
        });
        $this->photos->effacerOrphelins($uuids);
    }

    public function photo(int $tiersId): ?Photo
    {
        return $this->photos->photos(self::TYPE, $tiersId)[0] ?? null;
    }

    public function fiche(int $tiersId): ?FicheAnnuaire
    {
        return $this->annuaire->fiche($tiersId);
    }
}
