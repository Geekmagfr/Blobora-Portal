<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Service;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Vestiaire_enfants\Domain\CodePublic;
use Blobora\Modules\Vestiaire_enfants\Domain\TypeRegroupement;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\MouvementDepot;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\RegroupementDepot;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\VetementDepot;

/**
 * Ensembles et lots (SPECIFICATION §4.4) : création, contenu (un seul lot par
 * vêtement), archivage, « Déplacer tout le lot ». Chaque ajout ou retrait est
 * inscrit dans l'historique du vêtement et du regroupement.
 */
final class GestionRegroupements
{
    public const TYPE = 'vestiaire_enfants.regroupement';

    public const CONTENU_MAX = 200;

    public function __construct(
        private readonly RegroupementDepot $regroupements,
        private readonly VetementDepot $vetements,
        private readonly MouvementDepot $mouvements,
        private readonly Foyers $foyers,
        private readonly PhotoService $photos,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /**
     * @param array<string, mixed> $saisie nom, description
     *
     * @return array{0: array{nom: string, description: ?string}, 1: array<string, string>}
     */
    public static function valider(array $saisie): array
    {
        $nom = trim(preg_replace('/\s+/u', ' ', \is_string($saisie['nom'] ?? null) ? $saisie['nom'] : '') ?? '');
        $description = trim(str_replace("\r\n", "\n", \is_string($saisie['description'] ?? null) ? $saisie['description'] : ''));
        $erreurs = [];
        if ('' === $nom || mb_strlen($nom) > 80) {
            $erreurs['nom'] = 'vestiaire_enfants.regroupements.erreurs.nom';
        }
        if (mb_strlen($description) > GestionVetements::DESCRIPTION_MAX) {
            $erreurs['description'] = 'vestiaire_enfants.regroupements.erreurs.description';
        }

        return [['nom' => $nom, 'description' => '' === $description ? null : $description], $erreurs];
    }

    /**
     * @param array<string, mixed> $saisie
     *
     * @return array{0: ?string, 1: array<string, string>} code, erreurs
     */
    public function creer(TypeRegroupement $type, array $saisie, Utilisateur $auteur): array
    {
        [$d, $erreurs] = self::valider($saisie);
        if ([] !== $erreurs) {
            return [null, $erreurs];
        }

        return [$this->connexion->transaction(function () use ($type, $d, $auteur): string {
            $code = CodePublic::generer();
            $id = $this->regroupements->creer($type, $code, $d['nom'], $d['description'], $auteur->id);
            $this->journal->ecrire($auteur, self::TYPE, 'creation', ['entite_id' => $id, 'entite_code' => $code, 'contexte' => ['type' => $type->value]]);

            return $code;
        }), []];
    }

    /**
     * @param array<string, mixed> $groupe
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     */
    public function modifier(array $groupe, array $saisie, Utilisateur $auteur): array
    {
        [$d, $erreurs] = self::valider($saisie);
        if ([] !== $erreurs) {
            return $erreurs;
        }
        $this->connexion->transaction(function () use ($groupe, $d, $saisie, $auteur): void {
            if (!$this->regroupements->modifier((int) $groupe['id'], (int) ($saisie['version'] ?? 0), $d['nom'], $d['description'])) {
                throw new OperationRefusee('vestiaire_enfants.erreurs.conflit');
            }
            $this->journal->ecrireModifications($auteur, self::TYPE, (int) $groupe['id'], (string) $groupe['code'], ['nom' => [(string) $groupe['nom'], $d['nom']], 'description' => [$groupe['description'], $d['description']]]);
        });

        return [];
    }

    /**
     * Ajoute des vêtements. Dans un lot, un vêtement rangé ailleurs quitte son lot précédent.
     *
     * @param list<int> $vetementIds
     *
     * @return array{ajoutes: int, deja: int, deplaces: array<string, int>} deplaces : nom du lot quitté => nombre
     */
    public function ajouter(int $groupeId, array $vetementIds, Utilisateur $auteur): array
    {
        $vetementIds = array_values(array_unique(array_filter($vetementIds, static fn (int $id): bool => $id > 0)));
        if ([] === $vetementIds) {
            throw new OperationRefusee('vestiaire_enfants.regroupements.erreurs.aucun');
        }
        if (\count($vetementIds) > self::CONTENU_MAX) {
            throw new OperationRefusee('vestiaire_enfants.regroupements.erreurs.trop', ['max' => self::CONTENU_MAX]);
        }

        return $this->connexion->transaction(function () use ($groupeId, $vetementIds, $auteur): array {
            $groupe = $this->regroupements->parId($groupeId, true) ?? throw new OperationRefusee('vestiaire_enfants.regroupements.erreurs.introuvable');
            $type = TypeRegroupement::from((string) $groupe['type']);
            if ('actif' !== $groupe['statut']) {
                throw new OperationRefusee('vestiaire_enfants.regroupements.erreurs.archive', ['nom' => (string) $groupe['nom']]);
            }
            $resultat = ['ajoutes' => 0, 'deja' => 0, 'deplaces' => []];
            foreach ($vetementIds as $vid) {
                $v = $this->vetements->parId($vid, false, true) ?? throw new OperationRefusee('vestiaire_enfants.prets.erreurs.disparu');
                if ($type->exclusif()) {
                    $actuel = $this->regroupements->lotDuVetement($vid);
                    if (null !== $actuel && $actuel['id'] === $groupeId) {
                        ++$resultat['deja'];
                        continue;
                    }
                    if (null !== $actuel) {
                        $this->regroupements->retirerVetement($actuel['id'], $vid);
                        $resultat['deplaces'][$actuel['nom']] = ($resultat['deplaces'][$actuel['nom']] ?? 0) + 1;
                        $this->journal->ecrire($auteur, self::TYPE, 'vetement_retire', ['entite_id' => $actuel['id'], 'entite_code' => $actuel['code'], 'contexte' => ['vetement' => (string) $v['code'], 'vers' => (string) $groupe['code']]]);
                        $this->journal->ecrire($auteur, GestionVetements::TYPE, 'lot_quitte', ['entite_id' => $vid, 'entite_code' => (string) $v['code'], 'ancienne' => $actuel['nom']]);
                    }
                }
                if (!$this->regroupements->ajouterVetement($groupeId, $type, $vid)) {
                    ++$resultat['deja'];
                    continue;
                }
                ++$resultat['ajoutes'];
                $this->journal->ecrire($auteur, GestionVetements::TYPE, $type->operationAjout(), ['entite_id' => $vid, 'entite_code' => (string) $v['code'], 'nouvelle' => (string) $groupe['nom']]);
            }
            if ($resultat['ajoutes'] > 0) {
                $this->journal->ecrire($auteur, self::TYPE, 'vetements_ajoutes', ['entite_id' => $groupeId, 'entite_code' => (string) $groupe['code'], 'nouvelle' => $resultat['ajoutes']]);
                $this->regroupements->toucher($groupeId);
            }

            return $resultat;
        });
    }

    /**
     * @param list<int> $vetementIds
     *
     * @return int vêtements retirés
     */
    public function retirer(int $groupeId, array $vetementIds, Utilisateur $auteur): int
    {
        return $this->connexion->transaction(function () use ($groupeId, $vetementIds, $auteur): int {
            $groupe = $this->regroupements->parId($groupeId, true) ?? throw new OperationRefusee('vestiaire_enfants.regroupements.erreurs.introuvable');
            $retires = 0;
            $operation = TypeRegroupement::from((string) $groupe['type'])->operationRetrait();
            foreach (array_unique($vetementIds) as $vid) {
                if ($this->regroupements->retirerVetement($groupeId, $vid)) {
                    ++$retires;
                    $v = $this->vetements->parId($vid, true);
                    $this->journal->ecrire($auteur, GestionVetements::TYPE, $operation, ['entite_id' => $vid, 'entite_code' => null === $v ? null : (string) $v['code'], 'ancienne' => (string) $groupe['nom']]);
                }
            }
            if ($retires > 0) {
                $this->journal->ecrire($auteur, self::TYPE, 'vetements_retires', ['entite_id' => $groupeId, 'entite_code' => (string) $groupe['code'], 'nouvelle' => $retires]);
                $this->regroupements->toucher($groupeId);
            }

            return $retires;
        });
    }

    public function archiver(int $groupeId, bool $archive, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($groupeId, $archive, $auteur): void {
            $groupe = $this->regroupements->parId($groupeId, true) ?? throw new OperationRefusee('vestiaire_enfants.regroupements.erreurs.introuvable');
            if (($archive ? 'archive' : 'actif') === $groupe['statut']) {
                return;
            }
            $this->regroupements->definirStatut($groupeId, $archive);
            $this->journal->ecrire($auteur, self::TYPE, $archive ? 'archivage' : 'desarchivage', ['entite_id' => $groupeId, 'entite_code' => (string) $groupe['code']]);
        });
    }

    /**
     * Déplace tout le lot chez un foyer : seuls les vêtements actifs et non prêtés bougent.
     *
     * @return array{deplaces: int, ignores: int}
     */
    public function deplacer(int $groupeId, int $foyer, Utilisateur $auteur): array
    {
        if (!$this->foyers->estActif($foyer)) {
            throw new OperationRefusee('vestiaire_enfants.regroupements.erreurs.foyer');
        }

        return $this->connexion->transaction(function () use ($groupeId, $foyer, $auteur): array {
            $groupe = $this->regroupements->parId($groupeId, true) ?? throw new OperationRefusee('vestiaire_enfants.regroupements.erreurs.introuvable');
            if ('actif' !== $groupe['statut'] || 'lot' !== $groupe['type']) {
                throw new OperationRefusee('vestiaire_enfants.regroupements.erreurs.archive', ['nom' => (string) $groupe['nom']]);
            }
            $resultat = ['deplaces' => 0, 'ignores' => 0];
            foreach ($this->vetements->duRegroupement($groupeId) as $v) {
                if ('actif' !== $v['statut'] || null !== $v['pret_id']) {
                    ++$resultat['ignores'];
                    continue;
                }
                $de = null === $v['localisation_id'] ? null : (int) $v['localisation_id'];
                if ($de === $foyer) {
                    continue;
                }
                $this->vetements->mettreAJour((int) $v['id'], ['localisation_id' => $foyer]);
                $this->mouvements->ajouter((int) $v['id'], 'lot', $de, $foyer, (string) $groupe['nom'], $auteur->id, $auteur->estDemo || 1 === (int) $v['is_demo']);
                $this->journal->ecrire($auteur, GestionVetements::TYPE, 'deplacement', ['entite_id' => (int) $v['id'], 'entite_code' => (string) $v['code'], 'contexte' => ['lot' => (string) $groupe['code']]]);
                ++$resultat['deplaces'];
            }
            $this->journal->ecrire($auteur, self::TYPE, 'deplacement', ['entite_id' => $groupeId, 'entite_code' => (string) $groupe['code'], 'nouvelle' => $resultat['deplaces']]);

            return $resultat;
        });
    }

    /**
     * @param array<string, mixed> $groupe
     * @param array<string, mixed> $televersement
     */
    public function remplacerPhoto(array $groupe, array $televersement, Utilisateur $auteur, bool $verifierOrigine = true): void
    {
        $anciennes = $this->photos->photos(self::TYPE, (int) $groupe['id']);
        $nouvelle = $this->photos->ajouter(self::TYPE, (int) $groupe['id'], (string) $groupe['code'], $televersement, $auteur, $verifierOrigine);
        foreach ($anciennes as $photo) {
            if ($photo->id !== $nouvelle->id) {
                $this->photos->retirer($photo, (string) $groupe['code'], $auteur);
            }
        }
    }
}
