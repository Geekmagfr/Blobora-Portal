<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Service;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\ListeDepot;
use Blobora\Core\Infrastructure\Persistence\TiersDepot;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Maison_patrimoine\Domain\CodePublic;
use Blobora\Modules\Maison_patrimoine\Domain\Dates;
use Blobora\Modules\Maison_patrimoine\Domain\Montant;
use Blobora\Modules\Maison_patrimoine\Domain\Periodicite;
use Blobora\Modules\Maison_patrimoine\Infrastructure\FraisDepot;

/**
 * Frais fixes et leurs montants successifs (SPECIFICATION §8), réservés à `finances`. Un
 * nouveau montant s'ajoute avec sa date d'effet et n'écrase jamais l'ancien ; le montant
 * initial, saisi à la création, prend effet à la première échéance et ne se supprime pas.
 */
final class GestionFrais
{
    public const TYPE = 'maison_patrimoine.frais';

    public const LISTE_CATEGORIES = 'maison_patrimoine.categorie_frais';

    private const LIBELLE_MAX = 150;

    public function __construct(
        private readonly FraisDepot $frais,
        private readonly ListeDepot $listes,
        private readonly TiersDepot $tiers,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /**
     * @param array<string, mixed> $saisie libelle, categorie_id, tiers_id, periodicite, premiere_echeance, fin, montant
     *
     * @return array{0: ?string, 1: array<string, string>} code, erreurs
     */
    public function creer(array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $d = $this->valider($s, null);
        $montant = self::montant($s, 'montant');
        if ([] !== $s->erreurs || null === $montant) {
            return [null, $s->erreurs];
        }
        $code = CodePublic::generer();
        $this->connexion->transaction(function () use ($code, $d, $montant, $auteur): void {
            $id = $this->frais->creer($code, $d, $auteur->id);
            $this->frais->ajouterMontant($id, $d['premiere_echeance'], $montant, $auteur->id);
            $this->journal->ecrire($auteur, self::TYPE, 'creation', ['entite_id' => $id, 'entite_code' => $code, 'commentaire' => $d['libelle']]);
            $this->journal->ecrire($auteur, self::TYPE, 'montant_ajoute', ['entite_id' => $id, 'entite_code' => $code, 'nouvelle' => Montant::versBase($montant), 'commentaire' => $d['premiere_echeance']]);
        });

        return [$code, []];
    }

    /**
     * @param array<string, mixed> $f frais enregistré
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     *
     * @throws ConflitDeVersion
     * @throws OperationRefusee frais mis à la corbeille entre-temps
     */
    public function modifier(array $f, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $d = $this->valider($s, $f);
        if ([] !== $s->erreurs) {
            return $s->erreurs;
        }
        $id = (int) $f['id'];

        return $this->connexion->transaction(function () use ($f, $d, $s, $id, $auteur): array {
            $this->verrouiller($f);
            // Le montant initial doit couvrir la première échéance.
            if ($d['premiere_echeance'] < ($this->frais->montants($id)[0]['date_effet'] ?? '')) {
                return ['premiere_echeance' => 'maison_patrimoine.frais.erreurs.premiere_avant_montant'];
            }
            if (!$this->frais->modifier($id, $s->version(), $d)) {
                throw new ConflitDeVersion();
            }
            $categorie = $this->listes->valeur($d['categorie_id']);
            $this->journal->ecrireModifications($auteur, self::TYPE, $id, (string) $f['code'], [
                'libelle' => [$f['libelle'], $d['libelle']],
                'categorie' => [$f['categorie'], $categorie?->libelle],
                'tiers' => [self::tiersJournal($f['tiers_id']), self::tiersJournal($d['tiers_id'])],
                'periodicite' => [$f['periodicite'], $d['periodicite']],
                'premiere_echeance' => [$f['premiere_echeance'], $d['premiere_echeance']],
                'fin' => [$f['fin'], $d['fin']],
            ]);

            return [];
        });
    }

    /**
     * Nouveau montant à partir d'une date d'effet ; les échéances antérieures ne changent pas.
     *
     * @param array<string, mixed> $f
     * @param array<string, mixed> $saisie date_effet, montant
     *
     * @return array<string, string> erreurs
     *
     * @throws OperationRefusee frais mis à la corbeille entre-temps
     */
    public function ajouterMontant(array $f, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $date = $s->date('date_effet');
        if (null === $date && !isset($s->erreurs['date_effet'])) {
            $s->erreurs['date_effet'] = 'maison_patrimoine.erreurs.requis';
        }
        $montant = self::montant($s, 'montant');
        if ([] !== $s->erreurs || null === $date || null === $montant) {
            return $s->erreurs;
        }

        return $this->connexion->transaction(function () use ($f, $date, $montant, $auteur): array {
            $this->verrouiller($f);
            if (\in_array($date, array_column($this->frais->montants((int) $f['id']), 'date_effet'), true)) {
                return ['date_effet' => 'maison_patrimoine.frais.erreurs.date_prise'];
            }
            $this->frais->ajouterMontant((int) $f['id'], $date, $montant, $auteur->id);
            $this->journal->ecrire($auteur, self::TYPE, 'montant_ajoute', ['entite_id' => (int) $f['id'], 'entite_code' => (string) $f['code'], 'nouvelle' => Montant::versBase($montant), 'commentaire' => $date]);

            return [];
        });
    }

    /**
     * Montant saisi à la création du frais : le premier enregistré, quelle que soit sa date d'effet,
     * pour qu'un montant antidaté par la suite ne prenne pas sa protection.
     *
     * @param list<array{id: int, date_effet: string, centimes: int}> $montants
     */
    public static function initial(array $montants): ?int
    {
        return [] === $montants ? null : min(array_column($montants, 'id'));
    }

    /**
     * Retire un montant saisi par erreur ; le montant initial reste, et la première échéance garde un montant.
     *
     * @param array<string, mixed> $f
     *
     * @throws OperationRefusee montant initial, ou introuvable
     */
    public function supprimerMontant(array $f, int $montantId, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($f, $montantId, $auteur): void {
            $this->verrouiller($f);
            $montants = $this->frais->montants((int) $f['id']);
            $trouve = array_values(array_filter($montants, static fn (array $m): bool => $m['id'] === $montantId))[0] ?? null;
            if (null === $trouve) {
                throw new OperationRefusee('maison_patrimoine.erreurs.introuvable');
            }
            if ($trouve['id'] === self::initial($montants)) {
                throw new OperationRefusee('maison_patrimoine.frais.erreurs.montant_initial');
            }
            $restants = array_values(array_filter($montants, static fn (array $m): bool => $m['id'] !== $montantId));
            if ($restants[0]['date_effet'] > (string) $f['premiere_echeance']) {
                throw new OperationRefusee('maison_patrimoine.frais.erreurs.premiere_sans_montant');
            }
            $this->frais->supprimerMontant($montantId);
            $this->journal->ecrire($auteur, self::TYPE, 'montant_supprime', ['entite_id' => (int) $f['id'], 'entite_code' => (string) $f['code'],
                'ancienne' => Montant::versBase($trouve['centimes']), 'commentaire' => $trouve['date_effet']]);
        });
    }

    /**
     * @param array<string, mixed> $f
     *
     * @throws OperationRefusee
     */
    public function mettreALaCorbeille(array $f, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($f, $auteur): void {
            $this->verrouiller($f);
            $this->frais->definirCorbeille((int) $f['id'], true);
            $this->journal->ecrire($auteur, self::TYPE, 'corbeille', ['entite_id' => (int) $f['id'], 'entite_code' => (string) $f['code']]);
        });
    }

    /**
     * @param array<string, mixed>|null $actuel
     *
     * @return array{libelle: string, categorie_id: int, tiers_id: ?int, periodicite: string, premiere_echeance: string, fin: ?string}
     */
    private function valider(Saisie $s, ?array $actuel): array
    {
        $periodicite = Periodicite::tryFrom($s->brut('periodicite'));
        if (null === $periodicite) {
            $s->erreurs['periodicite'] = 'maison_patrimoine.erreurs.valeur';
        }
        $d = ['libelle' => $s->ligne('libelle', self::LIBELLE_MAX, true) ?? '', 'categorie_id' => (int) $s->id('categorie_id'), 'tiers_id' => $s->id('tiers_id'),
            'periodicite' => $periodicite->value ?? '', 'premiere_echeance' => $s->date('premiere_echeance') ?? '', 'fin' => $s->date('fin')];
        if ('' === $d['premiere_echeance'] && !isset($s->erreurs['premiere_echeance'])) {
            $s->erreurs['premiere_echeance'] = 'maison_patrimoine.erreurs.requis';
        }
        if ('' !== $d['premiere_echeance'] && Dates::inversees($d['premiere_echeance'], $d['fin'])) {
            $s->erreurs['fin'] = 'maison_patrimoine.erreurs.dates_inversees';
        }
        $valeur = 0 === $d['categorie_id'] ? null : $this->listes->valeur($d['categorie_id']);
        $liste = $this->listes->liste(self::LISTE_CATEGORIES);
        if (null === $valeur || null === $liste || $valeur->listeId !== $liste->id || (!$valeur->actif && $d['categorie_id'] !== (int) ($actuel['categorie_id'] ?? 0))) {
            $s->erreurs['categorie_id'] = 'maison_patrimoine.erreurs.valeur';
        }
        if ('' !== $s->brut('tiers_id')) {
            $tiers = null === $d['tiers_id'] ? null : $this->tiers->parId($d['tiers_id']);
            if (null === $tiers || ($tiers->estAnonymise() && $d['tiers_id'] !== (int) ($actuel['tiers_id'] ?? 0))) {
                $s->erreurs['tiers_id'] = 'maison_patrimoine.erreurs.valeur';
            }
        }

        return $d;
    }

    private static function montant(Saisie $s, string $champ): ?int
    {
        try {
            $centimes = Montant::lire($s->brut($champ)) ?? throw new \InvalidArgumentException('montant');
        } catch (\InvalidArgumentException) {
            $s->erreurs[$champ] = 'maison_patrimoine.erreurs.montant';

            return null;
        }

        return $centimes;
    }

    private static function tiersJournal(mixed $id): ?string
    {
        return null === $id ? null : 'T-'.$id;
    }

    /**
     * Verrouille le frais et le relit hors corbeille.
     *
     * @param array<string, mixed> $f
     *
     * @throws OperationRefusee
     */
    private function verrouiller(array $f): void
    {
        $this->frais->parId((int) $f['id'], false, true) ?? throw new OperationRefusee('maison_patrimoine.erreurs.introuvable');
    }
}
