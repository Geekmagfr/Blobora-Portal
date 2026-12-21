<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Service;

use Blobora\Core\Domain\Fichier\FichierRefuse;
use Blobora\Core\Domain\Fichier\Photo;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Maison_patrimoine\Domain\CodePublic;
use Blobora\Modules\Maison_patrimoine\Infrastructure\JournalMaisonDepot;

/**
 * Journal de la maison (SPECIFICATION §7) : entrées datées avec texte et photos, visibles de
 * tous les membres. Seul l'auteur modifie son entrée ; l'auteur ou un gestionnaire (`gerer`)
 * la met à la corbeille. Distinct du journal technique du noyau, où chaque écriture est aussi
 * tracée sous TYPE.
 */
final class GestionJournalMaison
{
    public const TYPE = 'maison_patrimoine.journal_maison';

    public const TYPE_PHOTOS = 'maison_patrimoine.journal_maison';

    public const PHOTOS_MAX = 20;

    public const PAR_PAGE = 20;

    private const TEXTE_MAX = 8000;

    /** @var array<int, string> */
    private array $auteurs = [];

    public function __construct(
        private readonly JournalMaisonDepot $entrees,
        private readonly UtilisateurDepot $utilisateurs,
        private readonly PhotoService $photos,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /**
     * Une page d'entrées, avec le nom de l'auteur et les photos.
     *
     * @return list<array<string, mixed>>
     */
    public function page(int $page): array
    {
        return array_map(fn (array $e): array => $e + ['auteur' => $this->auteur($e['cree_par']), 'photos' => $this->photos((int) $e['id'])],
            $this->entrees->page(self::PAR_PAGE, (max(1, $page) - 1) * self::PAR_PAGE));
    }

    /** @return list<Photo> */
    public function photos(int $id): array
    {
        return $this->photos->photos(self::TYPE_PHOTOS, $id);
    }

    /** @param array<string, mixed> $e */
    public static function estAuteur(array $e, Utilisateur $u): bool
    {
        return null !== $e['cree_par'] && (int) $e['cree_par'] === $u->id;
    }

    /**
     * @param array<string, mixed> $saisie
     *
     * @return array{0: ?string, 1: array<string, string>} code, erreurs
     */
    public function creer(array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $d = self::valider($s);
        if ([] !== $s->erreurs) {
            return [null, $s->erreurs];
        }
        $code = CodePublic::generer();
        $this->connexion->transaction(function () use ($code, $d, $auteur): void {
            $id = $this->entrees->creer($code, $d, $auteur->id);
            $this->journal->ecrire($auteur, self::TYPE, 'creation', ['entite_id' => $id, 'entite_code' => $code, 'commentaire' => $d['titre']]);
        });

        return [$code, []];
    }

    /**
     * @param array<string, mixed> $e
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     *
     * @throws OperationRefusee pas l'auteur
     * @throws ConflitDeVersion
     */
    public function modifier(array $e, array $saisie, Utilisateur $auteur): array
    {
        if (!self::estAuteur($e, $auteur)) {
            throw new OperationRefusee('maison_patrimoine.journal_maison.erreurs.auteur');
        }
        $s = new Saisie($saisie);
        $d = self::valider($s);
        if ([] !== $s->erreurs) {
            return $s->erreurs;
        }
        $this->connexion->transaction(function () use ($e, $d, $s, $auteur): void {
            if (!$this->entrees->modifier((int) $e['id'], $s->version(), $d)) {
                throw new ConflitDeVersion();
            }
            $this->journal->ecrireModifications($auteur, self::TYPE, (int) $e['id'], (string) $e['code'], [
                'date_entree' => [$e['date_entree'], $d['date_entree']], 'titre' => [$e['titre'], $d['titre']], 'texte' => [$e['texte'], $d['texte']],
            ]);
        });

        return [];
    }

    /**
     * @param array<string, mixed> $e
     *
     * @throws OperationRefusee ni l'auteur ni un gestionnaire
     */
    public function mettreALaCorbeille(array $e, Utilisateur $auteur, bool $gestionnaire): void
    {
        if (!$gestionnaire && !self::estAuteur($e, $auteur)) {
            throw new OperationRefusee('maison_patrimoine.journal_maison.erreurs.auteur');
        }
        $this->connexion->transaction(function () use ($e, $auteur): void {
            $this->entrees->parId((int) $e['id'], false, true) ?? throw new OperationRefusee('maison_patrimoine.erreurs.introuvable');
            $this->entrees->definirCorbeille((int) $e['id'], true);
            $this->journal->ecrire($auteur, self::TYPE, 'corbeille', ['entite_id' => (int) $e['id'], 'entite_code' => (string) $e['code']]);
        });
    }

    /**
     * @param array<string, mixed> $e
     * @param list<array<string, mixed>> $televersements
     *
     * @return array{0: int, 1: ?FichierRefuse}
     *
     * @throws OperationRefusee pas l'auteur, ou limite atteinte
     */
    public function ajouterPhotos(array $e, array $televersements, Utilisateur $auteur, bool $verifierOrigine = true): array
    {
        if (!self::estAuteur($e, $auteur)) {
            throw new OperationRefusee('maison_patrimoine.journal_maison.erreurs.auteur');
        }
        $id = (int) $e['id'];
        $nombre = 0;
        foreach (\array_slice($televersements, 0, GestionPhotos::PAR_ENVOI) as $televersement) {
            try {
                $this->connexion->transaction(function () use ($e, $id, $televersement, $auteur, $verifierOrigine): void {
                    $this->entrees->parId($id, false, true) ?? throw new OperationRefusee('maison_patrimoine.erreurs.introuvable');
                    if (\count($this->photos($id)) >= self::PHOTOS_MAX) {
                        throw new OperationRefusee('maison_patrimoine.sinistres.erreurs.limite', ['max' => self::PHOTOS_MAX]);
                    }
                    $this->photos->ajouter(self::TYPE_PHOTOS, $id, (string) $e['code'], $televersement, $auteur, $verifierOrigine);
                });
            } catch (FichierRefuse $ex) {
                return [$nombre, $ex];
            }
            ++$nombre;
        }

        return [$nombre, null];
    }

    /**
     * @param array<string, mixed> $e
     *
     * @throws OperationRefusee pas l'auteur
     */
    public function retirerPhoto(array $e, int $photoId, Utilisateur $auteur): bool
    {
        if (!self::estAuteur($e, $auteur)) {
            throw new OperationRefusee('maison_patrimoine.journal_maison.erreurs.auteur');
        }
        foreach ($this->photos((int) $e['id']) as $photo) {
            if ($photo->id === $photoId) {
                $this->photos->retirer($photo, (string) $e['code'], $auteur);

                return true;
            }
        }

        return false;
    }

    public function auteur(mixed $id): string
    {
        if (null === $id) {
            return '';
        }
        $id = (int) $id;

        return $this->auteurs[$id] ??= $this->utilisateurs->parId($id)->nomAffiche ?? '';
    }

    /** @return array{date_entree: string, titre: string, texte: string} */
    private static function valider(Saisie $s): array
    {
        $date = $s->date('date_entree');
        if (null === $date && !isset($s->erreurs['date_entree'])) {
            $s->erreurs['date_entree'] = 'maison_patrimoine.erreurs.requis';
        }

        return ['date_entree' => $date ?? '', 'titre' => $s->ligne('titre', 150, true) ?? '', 'texte' => $s->texte('texte', self::TEXTE_MAX, true) ?? ''];
    }
}
