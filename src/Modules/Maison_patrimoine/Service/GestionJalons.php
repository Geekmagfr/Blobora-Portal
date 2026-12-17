<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Service;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Maison_patrimoine\Domain\Dates;
use Blobora\Modules\Maison_patrimoine\Domain\EtatJalon;
use Blobora\Modules\Maison_patrimoine\Infrastructure\JalonDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\Rangement;

/** Jalons d'un chantier (SPECIFICATION §4.3), journalisés sur la fiche du chantier. */
final class GestionJalons
{
    private const LIBELLE_MAX = 150;

    private const COMMENTAIRE_MAX = 500;

    public function __construct(
        private readonly JalonDepot $jalons,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /**
     * Jalons du chantier avec leur état calculé.
     *
     * @param list<array<string, mixed>> $jalons
     *
     * @return list<array<string, mixed>>
     */
    public static function avecEtat(array $jalons): array
    {
        $jour = Saisie::aujourdhui()->format('Y-m-d');

        return array_map(static fn (array $j): array => $j + ['etat' => EtatJalon::calculer($j['date_prevue'], $j['debut_reel'], $j['fin_reelle'], $jour)->value], $jalons);
    }

    /**
     * Avancement, prochain jalon et retards d'un chantier ; null sans jalon.
     *
     * @param list<array<string, mixed>> $jalons
     *
     * @return array{faits: int, total: int, pourcent: int, retards: int, prochain: ?array<string, mixed>}|null
     */
    public static function avancement(array $jalons): ?array
    {
        if ([] === $jalons) {
            return null;
        }
        $jalons = self::avecEtat($jalons);
        $restants = array_values(array_filter($jalons, static fn (array $j): bool => EtatJalon::Termine->value !== $j['etat']));
        $faits = \count($jalons) - \count($restants);

        return ['faits' => $faits, 'total' => \count($jalons), 'pourcent' => intdiv(100 * $faits, \count($jalons)),
            'retards' => \count(array_filter($jalons, static fn (array $j): bool => EtatJalon::EnRetard->value === $j['etat'])), 'prochain' => $restants[0] ?? null];
    }

    /**
     * @param array<string, mixed> $c chantier
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     */
    public function creer(array $c, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $d = self::valider($s);
        if ([] !== $s->erreurs) {
            return $s->erreurs;
        }
        $this->connexion->transaction(function () use ($c, $d, $auteur): void {
            $this->jalons->creer((int) $c['id'], $d);
            $this->tracer($c, $auteur, 'jalon_ajoute', $d['libelle']);
        });

        return [];
    }

    /**
     * @param array<string, mixed> $c
     * @param array<string, mixed> $j
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     *
     * @throws ConflitDeVersion
     */
    public function modifier(array $c, array $j, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $d = self::valider($s);
        if ([] !== $s->erreurs) {
            return $s->erreurs;
        }
        $this->enregistrer($c, $j, $d, $s->version(), $auteur);

        return [];
    }

    /**
     * « Commencer » et « Terminer » posent la date du jour ; elle se modifie ensuite.
     *
     * @param array<string, mixed> $c
     * @param array<string, mixed> $j
     *
     * @throws OperationRefusee déjà commencé ou terminé, ou modifié entre-temps
     */
    public function avancer(array $c, array $j, bool $terminer, int $version, Utilisateur $auteur): void
    {
        if (null !== $j['fin_reelle'] || (!$terminer && null !== $j['debut_reel'])) {
            throw new OperationRefusee('maison_patrimoine.jalons.erreurs.deja');
        }
        $d = self::donnees($j);
        $d[$terminer ? 'fin_reelle' : 'debut_reel'] = Saisie::aujourdhui()->format('Y-m-d');
        $this->enregistrer($c, $j, $d, $version, $auteur);
    }

    /** @param array<string, mixed> $c */
    public function deplacer(array $c, int $id, int $sens, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($c, $id, $sens, $auteur): void {
            $j = $this->jalons->parId($id, (int) $c['id']);
            if (null !== $j && Rangement::deplacer($this->connexion, Rangement::JALONS, (int) $c['id'], $id, $sens)) {
                $this->tracer($c, $auteur, 'jalon_deplace', (string) $j['libelle']);
            }
        });
    }

    /**
     * @param array<string, mixed> $c
     * @param array<string, mixed> $j
     */
    public function supprimer(array $c, array $j, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($c, $j, $auteur): void {
            $this->jalons->supprimer((int) $j['id']);
            $this->tracer($c, $auteur, 'jalon_supprime', (string) $j['libelle']);
        });
    }

    /**
     * @param array<string, mixed> $c
     * @param array<string, mixed> $j
     * @param array{libelle: string, date_prevue: ?string, debut_reel: ?string, fin_reelle: ?string, commentaire: ?string} $d
     */
    private function enregistrer(array $c, array $j, array $d, int $version, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($c, $j, $d, $version, $auteur): void {
            if (!$this->jalons->modifier((int) $j['id'], $version, $d)) {
                throw new ConflitDeVersion();
            }
            foreach ($d as $champ => $nouvelle) {
                if ($j[$champ] !== $nouvelle) {
                    $this->journal->ecrire($auteur, GestionChantiers::TYPE, 'jalon_modifie', ['entite_id' => (int) $c['id'], 'entite_code' => (string) $c['code'],
                        'champ' => 'jalon_'.$champ, 'ancienne' => $j[$champ], 'nouvelle' => $nouvelle, 'commentaire' => $d['libelle']]);
                }
            }
        });
    }

    /** @return array{libelle: string, date_prevue: ?string, debut_reel: ?string, fin_reelle: ?string, commentaire: ?string} */
    private static function valider(Saisie $s): array
    {
        $d = ['libelle' => $s->ligne('libelle', self::LIBELLE_MAX, true) ?? '', 'date_prevue' => $s->date('date_prevue'), 'debut_reel' => $s->date('debut_reel', true),
            'fin_reelle' => $s->date('fin_reelle', true), 'commentaire' => $s->texte('commentaire', self::COMMENTAIRE_MAX)];
        if (Dates::inversees($d['debut_reel'], $d['fin_reelle'])) {
            $s->erreurs['fin_reelle'] = 'maison_patrimoine.erreurs.dates_inversees';
        }

        return $d;
    }

    /**
     * @param array<string, mixed> $j
     *
     * @return array{libelle: string, date_prevue: ?string, debut_reel: ?string, fin_reelle: ?string, commentaire: ?string}
     */
    private static function donnees(array $j): array
    {
        $texte = static fn (string $champ): ?string => null === $j[$champ] ? null : (string) $j[$champ];

        return ['libelle' => (string) $j['libelle'], 'date_prevue' => $texte('date_prevue'), 'debut_reel' => $texte('debut_reel'), 'fin_reelle' => $texte('fin_reelle'), 'commentaire' => $texte('commentaire')];
    }

    /** @param array<string, mixed> $c */
    private function tracer(array $c, Utilisateur $auteur, string $evenement, string $libelle): void
    {
        $this->journal->ecrire($auteur, GestionChantiers::TYPE, $evenement, ['entite_id' => (int) $c['id'], 'entite_code' => (string) $c['code'], 'commentaire' => $libelle]);
    }
}
