<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Service;

use Blobora\Core\Domain\Fichier\FichierRefuse;
use Blobora\Core\Domain\Fichier\Photo;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Maison_patrimoine\Domain\BilanSinistre;
use Blobora\Modules\Maison_patrimoine\Domain\CodePublic;
use Blobora\Modules\Maison_patrimoine\Domain\EtatSinistre;
use Blobora\Modules\Maison_patrimoine\Domain\Montant;
use Blobora\Modules\Maison_patrimoine\Domain\TypeSinistre;
use Blobora\Modules\Maison_patrimoine\Infrastructure\PieceDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\SinistreDepot;

/**
 * Sinistres de la maison (SPECIFICATION §7). Le dossier (type, date, pièces, circonstances,
 * photos, état) est journalisé sous TYPE, visible de tous ; le suivi d'assurance (dossier,
 * expertise, dépenses, indemnisations) sous TYPE_FINANCE, réservé à `finances`.
 */
final class GestionSinistres
{
    public const TYPE = 'maison_patrimoine.sinistre';

    public const TYPE_FINANCE = 'maison_patrimoine.finance_sinistre';

    /** Photos du constat, puis de la remise en état. */
    public const PHOTOS = ['constat' => 'maison_patrimoine.sinistre_constat', 'remise' => 'maison_patrimoine.sinistre_remise'];

    public const PHOTOS_MAX = 20;

    private const TEXTE_MAX = 4000;

    public function __construct(
        private readonly SinistreDepot $sinistres,
        private readonly PieceDepot $pieces,
        private readonly PhotoService $photos,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /**
     * @param array<string, mixed> $saisie
     *
     * @return array{0: ?string, 1: array<string, string>} code, erreurs
     */
    public function creer(array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        [$d, $pieces] = $this->valider($s, null);
        if ([] !== $s->erreurs) {
            return [null, $s->erreurs];
        }
        $code = CodePublic::generer();
        $this->connexion->transaction(function () use ($code, $d, $pieces, $auteur): void {
            $id = $this->sinistres->creer($code, $d, $auteur->id);
            $this->sinistres->definirPieces($id, $pieces);
            $this->journal->ecrire($auteur, self::TYPE, 'creation', ['entite_id' => $id, 'entite_code' => $code, 'commentaire' => $d['type'].', '.$d['survenu_le']]);
        });

        return [$code, []];
    }

    /**
     * @param array<string, mixed> $x
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     *
     * @throws ConflitDeVersion
     */
    public function modifier(array $x, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        [$d, $pieces] = $this->valider($s, $x);
        if ([] !== $s->erreurs) {
            return $s->erreurs;
        }
        $id = (int) $x['id'];
        $this->connexion->transaction(function () use ($x, $d, $pieces, $s, $id, $auteur): void {
            $anciennes = $this->sinistres->pieces($id);
            if (!$this->sinistres->modifier($id, $s->version(), $d)) {
                throw new ConflitDeVersion();
            }
            $this->sinistres->definirPieces($id, $pieces);
            $noms = static fn (array $liste): string => implode(', ', array_column($liste, 'nom'));
            if ($x['etat'] !== $d['etat']) {
                $this->journal->ecrire($auteur, self::TYPE, 'changement_etat', ['entite_id' => $id, 'entite_code' => (string) $x['code'], 'champ' => 'etat', 'ancienne' => $x['etat'], 'nouvelle' => $d['etat']]);
            }
            $this->journal->ecrireModifications($auteur, self::TYPE, $id, (string) $x['code'], [
                'type' => [$x['type'], $d['type']], 'survenu_le' => [substr((string) $x['survenu_le'], 0, 16), substr($d['survenu_le'], 0, 16)],
                'circonstances' => [$x['circonstances'], $d['circonstances']], 'pieces' => [$noms($anciennes), $noms($this->sinistres->pieces($id))],
            ]);
        });

        return [];
    }

    /**
     * Numéro de dossier et expertise : `finances` seulement (vérifié par la route).
     *
     * @param array<string, mixed> $x
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     *
     * @throws ConflitDeVersion
     */
    public function assurance(array $x, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $d = ['numero_dossier' => $s->ligne('numero_dossier', 60), 'expertise_le' => $s->date('expertise_le'), 'expertise' => $s->texte('expertise', self::TEXTE_MAX)];
        if ([] !== $s->erreurs) {
            return $s->erreurs;
        }
        $id = (int) $x['id'];
        $this->connexion->transaction(function () use ($x, $d, $s, $id, $auteur): void {
            $avant = $this->sinistres->assuranceDe($id);
            if (!$this->sinistres->assurance($id, $s->version(), $d)) {
                throw new ConflitDeVersion();
            }
            $this->journal->ecrireModifications($auteur, self::TYPE_FINANCE, $id, (string) $x['code'], [
                'numero_dossier' => [$avant['numero_dossier'], $d['numero_dossier']], 'expertise_le' => [$avant['expertise_le'], $d['expertise_le']], 'expertise' => [$avant['expertise'], $d['expertise']],
            ]);
        });

        return [];
    }

    /**
     * @param array<string, mixed> $x
     * @param array<string, mixed> $saisie nature, libelle, montant, date_montant, percue
     *
     * @return array<string, string> erreurs
     */
    public function ajouterMontant(array $x, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $nature = $s->brut('nature');
        if (!\in_array($nature, ['depense', 'indemnisation'], true)) {
            $s->erreurs['nature'] = 'maison_patrimoine.erreurs.valeur';
        }
        $libelle = $s->ligne('libelle', 150, true);
        $date = $s->date('date_montant');
        if (null === $date && !isset($s->erreurs['date_montant'])) {
            $s->erreurs['date_montant'] = 'maison_patrimoine.erreurs.requis';
        }
        try {
            $montant = Montant::lire($s->brut('montant'));
            if (null === $montant || $montant <= 0) {
                $s->erreurs['montant'] = 'maison_patrimoine.erreurs.montant';
            }
        } catch (\InvalidArgumentException) {
            $s->erreurs['montant'] = 'maison_patrimoine.erreurs.montant';
            $montant = null;
        }
        if ([] !== $s->erreurs || null === $libelle || null === $date || null === $montant) {
            return $s->erreurs;
        }
        $d = ['nature' => $nature, 'libelle' => $libelle, 'montant' => $montant, 'date_montant' => $date, 'percue' => 'depense' === $nature || $s->coche('percue')];
        $this->connexion->transaction(function () use ($x, $d, $auteur): void {
            $this->verrouiller($x);
            $this->sinistres->ajouterMontant((int) $x['id'], $d, $auteur->id);
            $this->journal->ecrire($auteur, self::TYPE_FINANCE, 'montant_ajoute', ['entite_id' => (int) $x['id'], 'entite_code' => (string) $x['code'], 'champ' => 'sinistre_'.$d['nature'],
                'nouvelle' => Montant::versBase($d['montant']), 'commentaire' => $d['libelle'].($d['percue'] ? '' : ' (attendue)')]);
        });

        return [];
    }

    /**
     * @param array<string, mixed> $x
     *
     * @throws OperationRefusee montant d'un autre sinistre
     */
    public function supprimerMontant(array $x, int $montantId, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($x, $montantId, $auteur): void {
            $this->verrouiller($x);
            $m = array_values(array_filter($this->sinistres->montants((int) $x['id']), static fn (array $m): bool => $m['id'] === $montantId))[0]
                ?? throw new OperationRefusee('maison_patrimoine.erreurs.introuvable');
            $this->sinistres->supprimerMontant($montantId);
            $this->journal->ecrire($auteur, self::TYPE_FINANCE, 'montant_supprime', ['entite_id' => (int) $x['id'], 'entite_code' => (string) $x['code'], 'champ' => 'sinistre_'.$m['nature'],
                'ancienne' => Montant::versBase($m['montant']), 'commentaire' => $m['libelle']]);
        });
    }

    /**
     * @param array<string, mixed> $x
     *
     * @return array{dossier: array{numero_dossier: ?string, expertise_le: ?string, expertise: ?string}, montants: list<array<string, mixed>>, bilan: array{depenses: int, percues: int, attendues: int, reste: int}}
     */
    public function suiviAssurance(array $x): array
    {
        $montants = $this->sinistres->montants((int) $x['id']);

        return ['dossier' => $this->sinistres->assuranceDe((int) $x['id']), 'montants' => $montants, 'bilan' => BilanSinistre::calculer($montants)];
    }

    /**
     * Avec des montants, la corbeille exige aussi `finances` (§13), sans en dire le montant.
     *
     * @param array<string, mixed> $x
     *
     * @throws OperationRefusee
     */
    public function mettreALaCorbeille(array $x, Utilisateur $auteur, bool $finances): void
    {
        $this->connexion->transaction(function () use ($x, $auteur, $finances): void {
            $this->verrouiller($x);
            if (!$finances && $this->sinistres->aDesMontants((int) $x['id'])) {
                throw new OperationRefusee('maison_patrimoine.sinistres.erreurs.corbeille_finances');
            }
            $this->sinistres->definirCorbeille((int) $x['id'], true);
            $this->journal->ecrire($auteur, self::TYPE, 'corbeille', ['entite_id' => (int) $x['id'], 'entite_code' => (string) $x['code']]);
        });
    }

    /**
     * @param array<string, mixed> $x
     *
     * @return array<string, list<Photo>> moment => photos
     */
    public function photos(array $x): array
    {
        return array_map(fn (string $type): array => $this->photos->photos($type, (int) $x['id']), self::PHOTOS);
    }

    /**
     * @param array<string, mixed> $x
     * @param list<array<string, mixed>> $televersements
     *
     * @return array{0: int, 1: ?FichierRefuse}
     *
     * @throws OperationRefusee limite atteinte
     */
    public function ajouterPhotos(array $x, string $moment, array $televersements, Utilisateur $auteur, bool $verifierOrigine = true): array
    {
        $type = self::PHOTOS[$moment] ?? throw new OperationRefusee('maison_patrimoine.erreurs.valeur');
        $nombre = 0;
        foreach (\array_slice($televersements, 0, GestionPhotos::PAR_ENVOI) as $televersement) {
            try {
                $this->connexion->transaction(function () use ($x, $type, $televersement, $auteur, $verifierOrigine): void {
                    $this->verrouiller($x);
                    if (\count($this->photos->photos($type, (int) $x['id'])) >= self::PHOTOS_MAX) {
                        throw new OperationRefusee('maison_patrimoine.sinistres.erreurs.limite', ['max' => self::PHOTOS_MAX]);
                    }
                    $this->photos->ajouter($type, (int) $x['id'], (string) $x['code'], $televersement, $auteur, $verifierOrigine);
                });
            } catch (FichierRefuse $e) {
                return [$nombre, $e];
            }
            ++$nombre;
        }

        return [$nombre, null];
    }

    /** @param array<string, mixed> $x */
    public function retirerPhoto(array $x, int $photoId, Utilisateur $auteur): bool
    {
        foreach ($this->photos($x) as $photos) {
            foreach ($photos as $photo) {
                if ($photo->id === $photoId) {
                    $this->photos->retirer($photo, (string) $x['code'], $auteur);

                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $x
     *
     * @throws OperationRefusee
     */
    private function verrouiller(array $x): void
    {
        $this->sinistres->parId((int) $x['id'], false, true) ?? throw new OperationRefusee('maison_patrimoine.erreurs.introuvable');
    }

    /**
     * @param array<string, mixed>|null $actuel
     *
     * @return array{0: array{type: string, survenu_le: string, circonstances: string, etat: string}, 1: list<int>}
     */
    private function valider(Saisie $s, ?array $actuel): array
    {
        $type = TypeSinistre::tryFrom($s->brut('type'));
        $etat = null === $actuel ? EtatSinistre::Ouvert : EtatSinistre::tryFrom($s->brut('etat'));
        $date = $s->date('date', true);
        if (null === $date && !isset($s->erreurs['date'])) {
            $s->erreurs['date'] = 'maison_patrimoine.erreurs.requis';
        }
        $heure = $s->brut('heure');
        if ('' !== $heure && 1 !== preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $heure)) {
            $s->erreurs['heure'] = 'maison_patrimoine.sinistres.erreurs.heure';
        }
        $d = ['type' => $type->value ?? '', 'survenu_le' => ($date ?? '').' '.('' === $heure ? '00:00' : $heure).':00',
            'circonstances' => $s->texte('circonstances', self::TEXTE_MAX, true) ?? '', 'etat' => $etat->value ?? ''];
        if (null === $type) {
            $s->erreurs['type'] = 'maison_patrimoine.erreurs.valeur';
        }
        if (null === $etat) {
            $s->erreurs['etat'] = 'maison_patrimoine.erreurs.valeur';
        }
        $dejaLiees = null === $actuel ? [] : array_column($this->sinistres->pieces((int) $actuel['id']), 'id');
        $pieces = [];
        foreach ($s->ids('pieces') as $id) {
            $piece = $this->pieces->parId($id);
            if (null === $piece || (!$piece['actif'] && !\in_array($id, $dejaLiees, true))) {
                $s->erreurs['pieces'] = 'maison_patrimoine.erreurs.valeur';
                continue;
            }
            $pieces[] = $id;
        }

        return [$d, $pieces];
    }
}
