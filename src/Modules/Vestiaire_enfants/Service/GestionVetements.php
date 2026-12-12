<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Service;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Vestiaire_enfants\Domain\CodePublic;
use Blobora\Modules\Vestiaire_enfants\Domain\Listes;
use Blobora\Modules\Vestiaire_enfants\Domain\MotifArchivage;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\MouvementDepot;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\PretDepot;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\ValeurDepot;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\VetementDepot;

/**
 * Vêtements (SPECIFICATION §4.2) : fiche, photo, perte et retrouvé, archivage,
 * corbeille. Chaque écriture produit sa ligne de journal dans sa transaction.
 */
final class GestionVetements
{
    public const TYPE = 'vestiaire_enfants.vetement';

    public const DESCRIPTION_MAX = 2000;

    public const COMMENTAIRE_MAX = 500;

    /** Champs de la fiche → liste de valeurs. */
    private const VALEURS = ['categorie_id' => 'categorie', 'taille_id' => 'taille', 'age_id' => 'age', 'marque_id' => 'marque', 'couleur_id' => 'couleur', 'etat_id' => 'etat'];

    public function __construct(
        private readonly VetementDepot $vetements,
        private readonly ValeurDepot $valeurs,
        private readonly PorteeEnfants $enfants,
        private readonly PretDepot $prets,
        private readonly MouvementDepot $mouvements,
        private readonly Foyers $foyers,
        private readonly PhotoService $photos,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /**
     * Valide la saisie du formulaire.
     *
     * @param array<string, mixed> $saisie
     * @param array<string, mixed>|null $actuel fiche modifiée (valeurs masquées encore acceptées)
     *
     * @return array{0: array<string, mixed>, 1: array<string, string>} données, erreurs
     */
    public function valider(array $saisie, ?array $actuel = null): array
    {
        $texte = static fn (string $cle): string => \is_scalar($saisie[$cle] ?? null) ? trim((string) $saisie[$cle]) : '';
        $entier = static fn (string $cle): ?int => ctype_digit($texte($cle)) && (int) $texte($cle) > 0 ? (int) $texte($cle) : null;
        $erreurs = [];
        $nom = trim(preg_replace('/\s+/u', ' ', $texte('nom')) ?? '');
        if (mb_strlen($nom) > 80) {
            $erreurs['nom'] = 'vestiaire_enfants.vetements.erreurs.nom';
        }
        $description = str_replace("\r\n", "\n", $texte('description'));
        if (mb_strlen($description) > self::DESCRIPTION_MAX) {
            $erreurs['description'] = 'vestiaire_enfants.vetements.erreurs.description';
        }
        $enfant = $entier('enfant_id');
        // Enfant proposé au compte (avant la reprise : ceux du Vestiaire ; après : ceux qu'il voit dans Famille).
        $fiche = null === $enfant ? null : $this->enfants->enfant($enfant);
        if (null === $fiche || (!$fiche['actif'] && $enfant !== (int) ($actuel['enfant_id'] ?? 0))) {
            $erreurs['enfant_id'] = 'vestiaire_enfants.vetements.erreurs.enfant';
        }
        $donnees = ['nom' => '' === $nom ? null : $nom, 'description' => '' === $description ? null : $description, 'enfant_id' => $enfant];
        $grille = null;
        foreach (self::VALEURS as $champ => $liste) {
            $id = $entier($champ);
            $donnees[$champ] = $id;
            if (null === $id) {
                if ('categorie_id' === $champ) {
                    $erreurs[$champ] = 'vestiaire_enfants.vetements.erreurs.categorie';
                }
                continue;
            }
            $valeur = $this->valeurs->parId($id);
            if (null === $valeur || $valeur['liste'] !== $liste || (!$valeur['actif'] && $id !== (int) ($actuel[$champ] ?? 0))) {
                $erreurs[$champ] = 'vestiaire_enfants.vetements.erreurs.valeur';
                continue;
            }
            if ('categorie_id' === $champ) {
                $grille = $valeur['grille'];
            }
            if ('taille_id' === $champ) {
                $donnees['_grille_taille'] = $valeur['grille'];
            }
        }
        // La taille doit appartenir à la grille de la catégorie (Garde-Robe, phase 5).
        if (null !== $donnees['taille_id'] && !isset($erreurs['taille_id']) && null !== $grille && ('aucune' === $grille || ($donnees['_grille_taille'] ?? null) !== $grille)) {
            $erreurs['taille_id'] = 'vestiaire_enfants.vetements.erreurs.grille';
        }
        unset($donnees['_grille_taille']);
        foreach (['proprietaire_id', 'localisation_id'] as $champ) {
            $id = $entier($champ);
            $donnees[$champ] = $id;
            if (null !== $id && !$this->foyers->estActif($id) && $id !== (int) ($actuel[$champ] ?? 0)) {
                $erreurs[$champ] = 'vestiaire_enfants.vetements.erreurs.foyer';
            }
        }
        $donnees['localisation_id'] ??= $donnees['proprietaire_id'];

        return [$donnees, $erreurs];
    }

    /**
     * @param array<string, mixed> $saisie
     *
     * @return array{0: ?string, 1: array<string, string>} code créé, erreurs
     */
    public function creer(array $saisie, Utilisateur $auteur): array
    {
        [$donnees, $erreurs] = $this->valider($saisie);
        if ([] !== $erreurs) {
            return [null, $erreurs];
        }
        $code = $this->connexion->transaction(function () use ($donnees, $auteur): string {
            $code = CodePublic::generer();
            $id = $this->vetements->creer($code, $donnees, $auteur->id);
            $this->mouvements->ajouter($id, 'creation', null, $donnees['localisation_id'], null, $auteur->id, $auteur->estDemo);
            $this->journal->ecrire($auteur, self::TYPE, 'creation', ['entite_id' => $id, 'entite_code' => $code]);

            return $code;
        });

        return [$code, []];
    }

    /**
     * @param array<string, mixed> $vetement fiche actuelle
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     */
    public function modifier(array $vetement, array $saisie, Utilisateur $auteur): array
    {
        [$donnees, $erreurs] = $this->valider($saisie, $vetement);
        if (null !== $vetement['pret_id']) {
            // Prêté : la localisation suit le prêt.
            $donnees['localisation_id'] = null === $vetement['localisation_id'] ? null : (int) $vetement['localisation_id'];
        }
        if ([] !== $erreurs) {
            return $erreurs;
        }
        $this->connexion->transaction(function () use ($vetement, $donnees, $saisie, $auteur): void {
            if (!$this->vetements->modifier((int) $vetement['id'], (int) ($saisie['version'] ?? 0), $donnees)) {
                throw new OperationRefusee('vestiaire_enfants.erreurs.conflit');
            }
            $changements = [];
            foreach ($donnees as $champ => $nouvelle) {
                $ancienne = null === $vetement[$champ] ? null : (str_ends_with($champ, '_id') ? (int) $vetement[$champ] : (string) $vetement[$champ]);
                if ($ancienne !== $nouvelle && 'localisation_id' !== $champ && 'proprietaire_id' !== $champ && 'enfant_id' !== $champ) {
                    $changements[str_replace('_id', '', $champ)] = [$this->lisible($champ, $ancienne), $this->lisible($champ, $nouvelle)];
                }
            }
            foreach (['proprietaire_id' => 'proprietaire', 'enfant_id' => 'enfant'] as $champ => $nom) {
                if ((int) ($vetement[$champ] ?? 0) !== (int) ($donnees[$champ] ?? 0)) {
                    $changements[$nom] = [null, null];
                }
            }
            $this->journal->ecrireModifications($auteur, self::TYPE, (int) $vetement['id'], (string) $vetement['code'], $changements, ['proprietaire', 'enfant']);
            $de = null === $vetement['localisation_id'] ? null : (int) $vetement['localisation_id'];
            if ($de !== $donnees['localisation_id']) {
                $this->mouvements->ajouter((int) $vetement['id'], 'deplacement', $de, $donnees['localisation_id'], null, $auteur->id, $auteur->estDemo);
            }
        });

        return [];
    }

    /**
     * Remplace la photo (une seule par vêtement, comme Garde-Robe).
     *
     * @param array<string, mixed> $vetement
     * @param array<string, mixed> $televersement
     *
     * @throws \Blobora\Core\Domain\Fichier\FichierRefuse
     */
    public function remplacerPhoto(array $vetement, array $televersement, Utilisateur $auteur, bool $verifierOrigine = true): void
    {
        $anciennes = $this->photos->photos(self::TYPE, (int) $vetement['id']);
        $nouvelle = $this->photos->ajouter(self::TYPE, (int) $vetement['id'], (string) $vetement['code'], $televersement, $auteur, $verifierOrigine);
        foreach ($anciennes as $photo) {
            if ($photo->id !== $nouvelle->id) {
                $this->photos->retirer($photo, (string) $vetement['code'], $auteur);
            }
        }
        $this->connexion->transaction(fn () => $this->vetements->mettreAJour((int) $vetement['id'], ['modifie_le' => gmdate('Y-m-d H:i:s')]));
    }

    /** @param array<string, mixed> $vetement */
    public function retirerPhoto(array $vetement, Utilisateur $auteur): void
    {
        foreach ($this->photos->photos(self::TYPE, (int) $vetement['id']) as $photo) {
            $this->photos->retirer($photo, (string) $vetement['code'], $auteur);
        }
    }

    /** Déclarer perdu : un prêt en cours est clos « perdu » (décision n° 5). */
    public function declarerPerdu(int $id, ?string $commentaire, Utilisateur $auteur): void
    {
        $commentaire = self::commentaire($commentaire);
        $this->connexion->transaction(function () use ($id, $commentaire, $auteur): void {
            $v = $this->verrouiller($id);
            if ('actif' !== $v['statut']) {
                throw new OperationRefusee('vestiaire_enfants.vetements.erreurs.pas_actif');
            }
            $pret = $this->prets->actifDuVetement($id, true);
            if (null !== $pret) {
                $this->prets->perdu((int) $pret['id']);
            }
            $this->vetements->mettreAJour($id, ['statut' => 'perdu', 'perdu_le' => gmdate('Y-m-d H:i:s'), 'perdu_commentaire' => $commentaire]);
            $this->journal->ecrire($auteur, self::TYPE, 'perte', ['entite_id' => $id, 'entite_code' => (string) $v['code'], 'commentaire' => $commentaire,
                'contexte' => null !== $pret ? ['pret_clos' => true] : []]);
        });
    }

    /** Retrouvé : redevient actif, chez le foyer indiqué (sinon là où il était). */
    public function retrouve(int $id, ?int $foyer, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($id, $foyer, $auteur): void {
            $v = $this->verrouiller($id);
            if ('perdu' !== $v['statut']) {
                throw new OperationRefusee('vestiaire_enfants.vetements.erreurs.pas_perdu');
            }
            if (null !== $foyer && !$this->foyers->estActif($foyer)) {
                throw new OperationRefusee('vestiaire_enfants.vetements.erreurs.foyer');
            }
            $de = null === $v['localisation_id'] ? null : (int) $v['localisation_id'];
            $vers = $foyer ?? $de;
            $this->vetements->mettreAJour($id, ['statut' => 'actif', 'perdu_le' => null, 'perdu_commentaire' => null, 'localisation_id' => $vers]);
            $this->mouvements->ajouter($id, 'retrouve', $de, $vers, null, $auteur->id, $auteur->estDemo);
            $this->journal->ecrire($auteur, self::TYPE, 'retrouve', ['entite_id' => $id, 'entite_code' => (string) $v['code']]);
        });
    }

    public function archiver(int $id, string $motif, ?string $commentaire, Utilisateur $auteur): void
    {
        $motif = MotifArchivage::tryFrom($motif) ?? throw new OperationRefusee('vestiaire_enfants.archivage.erreurs.motif');
        $commentaire = self::commentaire($commentaire);
        $this->connexion->transaction(function () use ($id, $motif, $commentaire, $auteur): void {
            $v = $this->verrouiller($id);
            if (!\in_array($v['statut'], ['actif', 'perdu'], true)) {
                throw new OperationRefusee('vestiaire_enfants.archivage.erreurs.statut');
            }
            if (null !== $this->prets->actifDuVetement($id, true)) {
                throw new OperationRefusee('vestiaire_enfants.archivage.erreurs.prete');
            }
            $this->vetements->mettreAJour($id, ['statut' => 'archive', 'archive_le' => gmdate('Y-m-d H:i:s'), 'archive_motif' => $motif->value, 'archive_commentaire' => $commentaire]);
            $this->journal->ecrire($auteur, self::TYPE, 'archivage', ['entite_id' => $id, 'entite_code' => (string) $v['code'], 'nouvelle' => $motif->value, 'commentaire' => $commentaire]);
        });
    }

    public function desarchiver(int $id, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($id, $auteur): void {
            $v = $this->verrouiller($id);
            if ('archive' !== $v['statut']) {
                throw new OperationRefusee('vestiaire_enfants.archivage.erreurs.pas_archive');
            }
            $this->vetements->mettreAJour($id, ['statut' => 'actif', 'archive_le' => null, 'archive_motif' => null, 'archive_commentaire' => null]);
            $this->journal->ecrire($auteur, self::TYPE, 'desarchivage', ['entite_id' => $id, 'entite_code' => (string) $v['code']]);
        });
    }

    /** Corbeille du noyau ; impossible tant qu'il est prêté (décision de la phase 8). */
    public function mettreALaCorbeille(int $id, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($id, $auteur): void {
            $v = $this->verrouiller($id);
            if (null !== $this->prets->actifDuVetement($id, true)) {
                throw new OperationRefusee('vestiaire_enfants.corbeille.erreurs.prete');
            }
            $this->vetements->mettreAJour($id, ['supprime_le' => gmdate('Y-m-d H:i:s')]);
            $this->journal->ecrire($auteur, self::TYPE, 'corbeille', ['entite_id' => $id, 'entite_code' => (string) $v['code']]);
        });
    }

    /** @return array<string, mixed> */
    private function verrouiller(int $id): array
    {
        return $this->vetements->parId($id, false, true) ?? throw new OperationRefusee('vestiaire_enfants.vetements.erreurs.introuvable');
    }

    private function lisible(string $champ, mixed $valeur): mixed
    {
        if (null === $valeur || !isset(self::VALEURS[$champ])) {
            return $valeur;
        }

        return $this->valeurs->parId((int) $valeur)['libelle'] ?? $valeur;
    }

    public static function commentaire(?string $commentaire): ?string
    {
        $commentaire = trim((string) $commentaire);

        return '' === $commentaire ? null : mb_substr($commentaire, 0, self::COMMENTAIRE_MAX);
    }

    /** @return list<string> types des listes du formulaire */
    public static function listes(): array
    {
        return Listes::TYPES;
    }
}
