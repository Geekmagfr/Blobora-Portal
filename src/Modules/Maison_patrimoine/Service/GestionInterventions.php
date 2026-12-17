<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Service;

use Blobora\Core\Domain\Fichier\FichierRefuse;
use Blobora\Core\Domain\Fichier\Photo;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\TiersDepot;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Maison_patrimoine\Domain\Montant;
use Blobora\Modules\Maison_patrimoine\Domain\Rattachement;
use Blobora\Modules\Maison_patrimoine\Infrastructure\ChantierDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\EntretienDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\EquipementDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\InterventionDepot;

/**
 * Interventions sur un équipement ou un chantier (SPECIFICATION §6), journalisées sur cette
 * fiche. Le coût n'est lu dans la saisie que si $finances est vrai ; il est journalisé sous
 * le type des finances (§13). Un intervenant n'y figure que par son identifiant.
 */
final class GestionInterventions
{
    /** Type des photos dans le noyau. */
    public const TYPE_PHOTOS = 'maison_patrimoine.intervention';

    public const PHOTOS_MAX = 20;

    private const DESCRIPTION_MAX = 2000;

    public function __construct(
        private readonly InterventionDepot $interventions,
        private readonly EntretienDepot $entretiens,
        private readonly EquipementDepot $equipements,
        private readonly ChantierDepot $chantiers,
        private readonly TiersDepot $tiers,
        private readonly PhotoService $photos,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /**
     * Interventions d'une fiche avec leurs photos et, selon les droits, l'intervenant et le coût.
     *
     * @return list<array<string, mixed>>
     */
    public function liste(Rattachement $r, bool $finances, bool $voirTiers): array
    {
        $couts = $finances ? $this->interventions->couts($r) : [];

        return array_map(fn (array $i): array => $i + [
            'cout' => Montant::afficher($couts[(int) $i['id']] ?? null),
            'tiers' => $voirTiers && null !== $i['tiers_id'] ? $this->tiers->nomDe((int) $i['tiers_id']) : null,
            'photos' => $this->photos((int) $i['id']),
        ], $this->interventions->de($r));
    }

    /** @return list<Photo> */
    public function photos(int $id): array
    {
        return $this->photos->photos(self::TYPE_PHOTOS, $id);
    }

    /** Coût en centimes : seulement pour un compte qui a `finances`. */
    public function cout(Rattachement $r, int $id): ?int
    {
        return $this->interventions->couts($r)[$id] ?? null;
    }

    /**
     * @param array<string, mixed> $saisie
     *
     * @return array{0: ?int, 1: array<string, string>} identifiant, erreurs
     *
     * @throws OperationRefusee fiche mise à la corbeille entre-temps
     */
    public function creer(Rattachement $r, array $saisie, Utilisateur $auteur, bool $finances): array
    {
        $s = new Saisie($saisie);
        [$d, $cout] = $this->valider($s, $r, null, $finances);
        if ([] !== $s->erreurs) {
            return [null, $s->erreurs];
        }

        $id = $this->connexion->transaction(function () use ($r, $d, $cout, $auteur): int {
            $this->verrouillerFiche($r);

            return $this->ajouter($r, $d, $cout, $auteur);
        });

        return [$id, []];
    }

    /**
     * « Fait » : crée l'intervention du jour ; la prochaine date s'en déduit.
     *
     * @param array<string, mixed> $m entretien
     *
     * @throws ConflitDeVersion entretien déjà noté ou modifié entre-temps
     * @throws OperationRefusee fiche mise à la corbeille entre-temps
     */
    public function noterFait(Rattachement $r, array $m, int $version, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($r, $m, $version, $auteur): void {
            $this->verrouillerFiche($r);
            if (!$this->entretiens->avancerVersion((int) $m['id'], $version)) {
                throw new ConflitDeVersion();
            }
            $this->ajouter($r, ['date_intervention' => Saisie::aujourdhui()->format('Y-m-d'), 'entretien_id' => (int) $m['id'], 'tiers_id' => null, 'description' => (string) $m['operation']], null, $auteur);
        });
    }

    /**
     * @param array<string, mixed> $i
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     *
     * @throws ConflitDeVersion
     * @throws OperationRefusee fiche mise à la corbeille entre-temps
     */
    public function modifier(Rattachement $r, array $i, array $saisie, Utilisateur $auteur, bool $finances): array
    {
        $s = new Saisie($saisie);
        [$d, $cout] = $this->valider($s, $r, $i, $finances);
        if ([] !== $s->erreurs) {
            return $s->erreurs;
        }
        $id = (int) $i['id'];
        $this->connexion->transaction(function () use ($r, $i, $d, $cout, $finances, $s, $id, $auteur): void {
            $this->verrouillerFiche($r);
            $ancien = $finances ? $this->cout($r, $id) : null;
            if (!$this->interventions->modifier($id, $s->version(), $d)) {
                throw new ConflitDeVersion();
            }
            $operation = null === $d['entretien_id'] ? null : (string) ($this->entretiens->parId($d['entretien_id'], $r->id)['operation'] ?? '');
            foreach (['date' => [$i['date_intervention'], $d['date_intervention']], 'description' => [$i['description'], $d['description']], 'entretien' => [$i['operation'], $operation],
                'tiers' => [self::tiers($i['tiers_id']), self::tiers($d['tiers_id'])]] as $champ => [$ancienne, $nouvelle]) {
                if ($ancienne !== $nouvelle) {
                    $this->journal->ecrire($auteur, self::type($r), 'intervention_modifiee', self::entite($r) + ['champ' => 'intervention_'.$champ, 'ancienne' => $ancienne, 'nouvelle' => $nouvelle]);
                }
            }
            if ($finances && $ancien !== $cout) {
                $this->interventions->definirCout($id, $cout);
                $this->tracerCout($r, $ancien, $cout, $auteur);
            }
        });

        return [];
    }

    /**
     * Supprime l'intervention et ses photos ; avec un coût, `finances` est aussi demandée (§13).
     *
     * @param array<string, mixed> $i
     *
     * @throws OperationRefusee
     */
    public function supprimer(Rattachement $r, array $i, Utilisateur $auteur, bool $finances): void
    {
        $id = (int) $i['id'];
        $fichiers = $this->connexion->transaction(function () use ($r, $i, $id, $auteur, $finances): array {
            $this->verrouillerFiche($r);
            $this->interventions->verrouiller($id);
            if (!$finances && $this->interventions->porteUnCout($r, $id)) {
                throw new OperationRefusee('maison_patrimoine.interventions.erreurs.suppression_finances');
            }
            $cout = $finances ? $this->cout($r, $id) : null;
            $fichiers = $this->photos->detacherTout(self::TYPE_PHOTOS, $id);
            $this->interventions->supprimer($id);
            $this->journal->ecrire($auteur, self::type($r), 'intervention_supprimee', self::entite($r) + ['commentaire' => self::resume((string) $i['description']), 'ancienne' => $i['date_intervention']]);
            if (null !== $cout) {
                $this->tracerCout($r, $cout, null, $auteur);
            }

            return $fichiers;
        });
        $this->photos->effacerOrphelins($fichiers);
    }

    /**
     * Les photos acceptées avant un refus restent enregistrées.
     *
     * @param array<string, mixed> $i
     * @param list<array<string, mixed>> $televersements
     *
     * @return array{0: int, 1: ?FichierRefuse} nombre ajouté, premier refus
     *
     * @throws OperationRefusee limite atteinte
     */
    public function ajouterPhotos(Rattachement $r, array $i, array $televersements, Utilisateur $auteur, bool $verifierOrigine = true): array
    {
        $id = (int) $i['id'];
        $nombre = 0;
        foreach (\array_slice($televersements, 0, GestionPhotos::PAR_ENVOI) as $televersement) {
            try {
                $this->connexion->transaction(function () use ($r, $id, $televersement, $auteur, $verifierOrigine): void {
                    $this->verrouillerFiche($r);
                    $this->interventions->verrouiller($id);
                    $this->interventions->parId($id, $r) ?? throw new OperationRefusee('maison_patrimoine.erreurs.introuvable');
                    if (\count($this->photos($id)) >= self::PHOTOS_MAX) {
                        throw new OperationRefusee('maison_patrimoine.interventions.erreurs.limite', ['max' => self::PHOTOS_MAX]);
                    }
                    $this->photos->ajouter(self::TYPE_PHOTOS, $id, $r->code, $televersement, $auteur, $verifierOrigine);
                });
            } catch (FichierRefuse $e) {
                return [$nombre, $e];
            }
            ++$nombre;
        }

        return [$nombre, null];
    }

    /**
     * @param array<string, mixed> $i
     *
     * @return bool faux si la photo n'est pas celle de cette intervention
     */
    public function retirerPhoto(Rattachement $r, array $i, int $photoId, Utilisateur $auteur): bool
    {
        foreach ($this->photos((int) $i['id']) as $photo) {
            if ($photo->id === $photoId) {
                $this->photos->retirer($photo, $r->code, $auteur);

                return true;
            }
        }

        return false;
    }

    /**
     * Suppression définitive de la fiche : détache les photos de ses interventions, dans la
     * transaction de l'appelant, qui efface ensuite les fichiers (PhotoService::effacerOrphelins).
     *
     * @return list<string>
     */
    public function detacherPhotos(Rattachement $r): array
    {
        $fichiers = [];
        foreach ($this->interventions->ids($r) as $id) {
            $fichiers = [...$fichiers, ...$this->photos->detacherTout(self::TYPE_PHOTOS, $id)];
        }

        return $fichiers;
    }

    /**
     * Toute écriture verrouille d'abord la fiche et la relit hors corbeille, comme la mise à la
     * corbeille elle-même : un coût ne s'ajoute pas à une fiche que l'on est en train de retirer.
     *
     * @throws OperationRefusee
     */
    private function verrouillerFiche(Rattachement $r): void
    {
        $fiche = $r->estEquipement() ? $this->equipements->parId($r->id, false, true) : $this->chantiers->parId($r->id, false, true);
        if (null === $fiche) {
            throw new OperationRefusee('maison_patrimoine.erreurs.introuvable');
        }
    }

    /** @param array{date_intervention: string, entretien_id: ?int, tiers_id: ?int, description: string} $d */
    private function ajouter(Rattachement $r, array $d, ?int $cout, Utilisateur $auteur): int
    {
        $id = $this->interventions->creer($r, $d, $cout, $auteur->id);
        $this->journal->ecrire($auteur, self::type($r), 'intervention_ajoutee', self::entite($r) + ['nouvelle' => $d['date_intervention'], 'commentaire' => self::resume($d['description'])]);
        if (null !== $cout) {
            $this->tracerCout($r, null, $cout, $auteur);
        }

        return $id;
    }

    /**
     * @param array<string, mixed>|null $actuelle
     *
     * @return array{0: array{date_intervention: string, entretien_id: ?int, tiers_id: ?int, description: string}, 1: ?int} colonnes, coût en centimes
     */
    private function valider(Saisie $s, Rattachement $r, ?array $actuelle, bool $finances): array
    {
        $date = $s->date('date_intervention', true);
        if (null === $date && !isset($s->erreurs['date_intervention'])) {
            $s->erreurs['date_intervention'] = 'maison_patrimoine.erreurs.requis';
        }
        $d = ['date_intervention' => $date ?? '', 'entretien_id' => $s->id('entretien_id'), 'tiers_id' => $s->id('tiers_id'), 'description' => $s->texte('description', self::DESCRIPTION_MAX, true) ?? ''];
        if ('' !== $s->brut('entretien_id') && (null === $d['entretien_id'] || !$r->estEquipement() || null === $this->entretiens->parId($d['entretien_id'], $r->id))) {
            $s->erreurs['entretien_id'] = 'maison_patrimoine.erreurs.valeur';
        }
        if ('' !== $s->brut('tiers_id')) {
            $tiers = null === $d['tiers_id'] ? null : $this->tiers->parId($d['tiers_id']);
            if (null === $tiers || ($tiers->estAnonymise() && $d['tiers_id'] !== (int) ($actuelle['tiers_id'] ?? 0))) {
                $s->erreurs['tiers_id'] = 'maison_patrimoine.erreurs.valeur';
            }
        }
        $cout = null;
        if ($finances) {
            try {
                $cout = Montant::lire($s->brut('cout'));
            } catch (\InvalidArgumentException) {
                $s->erreurs['cout'] = 'maison_patrimoine.erreurs.montant';
            }
        }

        return [$d, $cout];
    }

    private static function type(Rattachement $r): string
    {
        return $r->estEquipement() ? GestionEquipements::TYPE : GestionChantiers::TYPE;
    }

    /** @return array{entite_id: int, entite_code: string} */
    private static function entite(Rattachement $r): array
    {
        return ['entite_id' => $r->id, 'entite_code' => $r->code];
    }

    private static function tiers(mixed $id): ?string
    {
        return null === $id ? null : 'T-'.$id;
    }

    private static function resume(string $description): string
    {
        return mb_strimwidth(preg_replace('/\s+/u', ' ', $description) ?? '', 0, 150, '…');
    }

    private function tracerCout(Rattachement $r, ?int $ancien, ?int $nouveau, Utilisateur $auteur): void
    {
        $this->journal->ecrireModifications($auteur, $r->estEquipement() ? GestionEquipements::TYPE_FINANCE : GestionCouts::TYPE, $r->id, $r->code,
            ['intervention_cout' => [Montant::versBase($ancien), Montant::versBase($nouveau)]]);
    }
}
