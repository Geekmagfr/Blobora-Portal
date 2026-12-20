<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Service;

use Blobora\Core\Domain\Fichier\FichierRefuse;
use Blobora\Core\Domain\Fichier\Photo;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Sco\Infrastructure\SortieDepot;

/**
 * Souvenirs de sorties et carnet de l'année (SPECIFICATION §10). Une sortie dont la date est arrivée
 * devient une fiche souvenir : récit, mots d'enfants et photos. Les photos sont dans la table `photos`
 * du noyau et ne sont servies que par le module, après vérification de la visibilité de l'enfant (SCO-09.1).
 */
final class GestionSouvenirs
{
    public const MAX_PHOTOS = 30;

    public const LONGUEUR_RECIT = 5000;

    public const LONGUEUR_MOTS = 2000;

    public function __construct(
        private readonly SortieDepot $sorties,
        private readonly GestionSorties $gestion,
        private readonly PhotoService $photos,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /** @param array<string, mixed> $sortie */
    public static function estSouvenir(array $sortie): bool
    {
        return (string) $sortie['jour'] <= Saisie::aujourdhui()->format('Y-m-d');
    }

    /**
     * @param array<string, mixed> $sortie
     *
     * @return list<Photo>
     */
    public function photos(array $sortie): array
    {
        return $this->photos->photos(GestionSorties::TYPE, (int) $sortie['id']);
    }

    /** @param array<string, mixed> $sortie */
    public function photo(array $sortie, int $id): ?Photo
    {
        $photo = $this->photos->photo($id);

        return null !== $photo && GestionSorties::TYPE === $photo->entiteType && (int) $sortie['id'] === $photo->entiteId ? $photo : null;
    }

    /**
     * @param array<string, mixed> $sortie
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     *
     * @throws ConflitDeVersion
     */
    public function enregistrer(array $sortie, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $recit = $s->texte('recit', self::LONGUEUR_RECIT);
        $mots = $s->texte('mots_enfants', self::LONGUEUR_MOTS);
        if ([] !== $s->erreurs) {
            return $s->erreurs;
        }
        $this->connexion->transaction(function () use ($sortie, $recit, $mots, $s, $auteur): void {
            if (!$this->sorties->souvenir((int) $sortie['id'], $s->version(), $recit, $mots)) {
                throw new ConflitDeVersion();
            }
            $this->journal->ecrireModifications($auteur, GestionSorties::TYPE, (int) $sortie['id'], (string) $sortie['code'],
                ['recit' => [self::texte($sortie['recit']), $recit], 'mots_enfants' => [self::texte($sortie['mots_enfants']), $mots]]);
        });

        return [];
    }

    /**
     * Ajoute des photos, dans la limite de MAX_PHOTOS par sortie.
     *
     * @param array<string, mixed> $sortie
     * @param list<array<string, mixed>> $televersements
     *
     * @return array{0: int, 1: ?FichierRefuse} photos ajoutées, et le premier refus éventuel
     */
    public function ajouterPhotos(array $sortie, array $televersements, Utilisateur $auteur, bool $verifierOrigine = true): array
    {
        $place = self::MAX_PHOTOS - \count($this->photos($sortie));
        if ($place < \count($televersements)) {
            return [0, new FichierRefuse('sco.souvenirs.erreurs.trop_de_photos', ['max' => self::MAX_PHOTOS])];
        }
        $ajoutees = 0;
        foreach ($televersements as $t) {
            try {
                $this->photos->ajouter(GestionSorties::TYPE, (int) $sortie['id'], (string) $sortie['code'], $t, $auteur, $verifierOrigine);
                ++$ajoutees;
            } catch (FichierRefuse $refus) {
                return [$ajoutees, $refus];
            }
        }

        return [$ajoutees, null];
    }

    /** @param array<string, mixed> $sortie */
    public function retirerPhoto(array $sortie, Photo $photo, Utilisateur $auteur): void
    {
        $this->photos->retirer($photo, (string) $sortie['code'], $auteur);
    }

    /**
     * Carnet de l'année : sorties passées des enfants visibles dans les dates de l'année, de la plus ancienne à la plus récente,
     * avec la première photo de chacune.
     *
     * @param array<string, mixed> $annee
     *
     * @return list<array<string, mixed>>
     */
    public function carnet(Utilisateur $compte, array $annee, ?int $enfantId): array
    {
        $fin = min((string) $annee['fin'], Saisie::aujourdhui()->format('Y-m-d'));
        $carnet = [];
        foreach ($this->gestion->sorties($compte, (string) $annee['debut'], $fin) as $s) {
            if (null !== $enfantId && (int) $s['enfant_id'] !== $enfantId) {
                continue;
            }
            $photos = $this->photos($s);
            $carnet[] = $s + ['photo' => $photos[0] ?? null, 'nombre_photos' => \count($photos)];
        }

        return $carnet;
    }

    /**
     * Suppression définitive de sorties : détache leurs photos, dans la transaction de l'appelant.
     * Passer le résultat à effacerOrphelins() une fois la transaction validée.
     *
     * @param list<int> $sorties
     *
     * @return list<string> UUID des fichiers détachés
     */
    public function detacherPhotos(array $sorties): array
    {
        $uuids = [];
        foreach ($sorties as $id) {
            array_push($uuids, ...$this->photos->detacherTout(GestionSorties::TYPE, $id));
        }

        return $uuids;
    }

    /** @param list<string> $uuids */
    public function effacerOrphelins(array $uuids): void
    {
        $this->photos->effacerOrphelins($uuids);
    }

    private static function texte(mixed $valeur): ?string
    {
        return null === $valeur ? null : (string) $valeur;
    }
}
