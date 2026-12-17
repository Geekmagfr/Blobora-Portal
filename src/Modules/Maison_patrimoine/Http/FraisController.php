<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Http;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Infrastructure\Persistence\JournalLecteur;
use Blobora\Core\Infrastructure\Persistence\ListeDepot;
use Blobora\Core\Infrastructure\Persistence\TiersDepot;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Maison_patrimoine\Domain\Montant;
use Blobora\Modules\Maison_patrimoine\Domain\Periodicite;
use Blobora\Modules\Maison_patrimoine\Infrastructure\ChantierDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\FraisDepot;
use Blobora\Modules\Maison_patrimoine\Service\ConflitDeVersion;
use Blobora\Modules\Maison_patrimoine\Service\GestionFrais;
use Blobora\Modules\Maison_patrimoine\Service\Saisie;
use Blobora\Modules\Maison_patrimoine\Service\SuiviFrais;

/** Frais fixes (SPECIFICATION §8) : chaque route exige `finances` (Module::routes). */
final class FraisController extends ControleurMaison
{
    private const LISTE = '/maison-patrimoine/frais';

    /** Années proposées autour de l'année en cours. */
    private const ANNEES = 10;

    public function __construct(
        Policy $policy,
        ChantierDepot $chantiers,
        private readonly Vues $vues,
        private readonly FraisDepot $frais,
        private readonly GestionFrais $gestion,
        private readonly SuiviFrais $suivi,
        private readonly ListeDepot $listes,
        private readonly TiersDepot $tiers,
        private readonly JournalLecteur $journal,
    ) {
        parent::__construct($policy, $chantiers);
    }

    public function liste(Request $requete): Response
    {
        $annee = self::annee($requete);
        $suivi = $this->suivi->annee($annee, self::aujourdhui());

        return $this->vues->reponse('@maison_patrimoine/frais/liste.html.twig', [
            'annee' => $annee,
            'annees' => self::annees(),
            'frais' => array_map(static fn (array $f): array => $f + [
                'montant_affiche' => Montant::afficher($f['montant_actuel']), 'total_affiche' => Montant::afficher($f['total']), 'precedent_affiche' => Montant::afficher($f['precedent']),
            ], $suivi['frais']),
            'categories' => array_map(static fn (array $c): array => $c + ['total_affiche' => Montant::afficher($c['total']), 'precedent_affiche' => Montant::afficher($c['precedent'])], $suivi['categories']),
            'total' => Montant::afficher($suivi['total']),
            'precedent' => Montant::afficher($suivi['precedent']),
        ], $requete);
    }

    public function nouveau(Request $requete): Response
    {
        return $this->formulaire($requete, null, ['periodicite' => Periodicite::Mensuelle->value, 'premiere_echeance' => self::aujourdhui()], [], 200);
    }

    public function creer(Request $requete): Response
    {
        [$code, $erreurs] = $this->gestion->creer($requete->toutPost(), $this->utilisateur($requete));
        if (null === $code) {
            return $this->formulaire($requete, null, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, self::LISTE.'/'.$code, 'maison_patrimoine.frais.messages.cree');
    }

    public function fiche(Request $requete, string $code): Response
    {
        return $this->afficherFiche($requete, $this->trouver($code), [], [], 200);
    }

    public function edition(Request $requete, string $code): Response
    {
        $f = $this->trouver($code);

        return $this->formulaire($requete, $f, array_map(static fn (mixed $v): string => (string) $v, $f), [], 200);
    }

    public function enregistrer(Request $requete, string $code): Response
    {
        $f = $this->trouver($code);
        try {
            $erreurs = self::surFiche(fn (): array => $this->gestion->modifier($f, $requete->toutPost(), $this->utilisateur($requete)));
        } catch (ConflitDeVersion) {
            return $this->formulaire($requete, $f, self::saisie($requete), ['general' => ConflitDeVersion::CLE], 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $f, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, self::LISTE.'/'.$code, 'maison_patrimoine.frais.messages.enregistre');
    }

    public function ajouterMontant(Request $requete, string $code): Response
    {
        $f = $this->trouver($code);
        $erreurs = self::surFiche(fn (): array => $this->gestion->ajouterMontant($f, $requete->toutPost(), $this->utilisateur($requete)));
        if ([] !== $erreurs) {
            return $this->afficherFiche($requete, $f, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, self::LISTE.'/'.$code.'#montants', 'maison_patrimoine.frais.messages.montant_ajoute');
    }

    public function supprimerMontant(Request $requete, string $code, string $id): Response
    {
        $f = $this->trouver($code);
        try {
            $this->gestion->supprimerMontant($f, (int) $id, $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            if ('maison_patrimoine.erreurs.introuvable' === $e->cleMessage) {
                throw HttpException::introuvable();
            }

            return $this->rediriger($requete, self::LISTE.'/'.$code.'#montants', $e->cleMessage, 'erreur', $e->parametres);
        }

        return $this->rediriger($requete, self::LISTE.'/'.$code.'#montants', 'maison_patrimoine.frais.messages.montant_supprime');
    }

    public function corbeille(Request $requete, string $code): Response
    {
        $f = $this->trouver($code);
        self::surFiche(fn () => $this->gestion->mettreALaCorbeille($f, $this->utilisateur($requete)));

        return $this->rediriger($requete, self::LISTE, 'maison_patrimoine.frais.messages.corbeille');
    }

    /** @return array<string, mixed> frais hors corbeille */
    private function trouver(string $code): array
    {
        return $this->frais->parCode($code) ?? throw HttpException::introuvable();
    }

    private static function aujourdhui(): string
    {
        return Saisie::aujourdhui()->format('Y-m-d');
    }

    private static function annee(Request $requete): int
    {
        $annee = $requete->query('annee');
        $courante = (int) Saisie::aujourdhui()->format('Y');

        return \is_string($annee) && 1 === preg_match('/^(19|2[01])\d{2}$/', $annee) ? (int) $annee : $courante;
    }

    /** @return list<int> */
    private static function annees(): array
    {
        $courante = (int) Saisie::aujourdhui()->format('Y');

        return range($courante + 1, $courante - self::ANNEES);
    }

    /**
     * @param array<string, mixed> $f
     * @param array<string, mixed> $valeurs saisie du nouveau montant
     * @param array<string, string> $erreurs
     */
    private function afficherFiche(Request $requete, array $f, array $valeurs, array $erreurs, int $statut): Response
    {
        $annee = self::annee($requete);
        $fiche = $this->suivi->fiche($f, $annee, self::aujourdhui());
        $initial = GestionFrais::initial($fiche['montants']);

        return $this->vues->reponse('@maison_patrimoine/frais/fiche.html.twig', [
            'f' => $f,
            'annee' => $annee,
            'annees' => self::annees(),
            'fiche' => $fiche,
            'montant_actuel' => Montant::afficher($fiche['montant_actuel']),
            'total' => Montant::afficher($fiche['total']),
            'montants' => array_map(static fn (array $m): array => $m + ['affiche' => Montant::afficher($m['centimes']), 'initial' => $m['id'] === $initial], array_reverse($fiche['montants'])),
            'echeances' => array_map(static fn (array $e): array => $e + ['affiche' => Montant::afficher($e['centimes'])], $fiche['echeances']),
            'valeurs' => $valeurs + ['date_effet' => ''],
            'erreurs' => $erreurs,
            'evenements' => $this->journal->historique(GestionFrais::TYPE, (int) $f['id']),
        ], $requete, $statut);
    }

    /**
     * @param array<string, mixed>|null $f
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaire(Request $requete, ?array $f, array $valeurs, array $erreurs, int $statut): Response
    {
        $categories = array_map(static fn ($v): array => ['valeur' => (string) $v->id, 'libelle' => $v->libelle], $this->listes->valeursActives(GestionFrais::LISTE_CATEGORIES));
        if (null !== $f && !\in_array((string) $f['categorie_id'], array_column($categories, 'valeur'), true)) {
            $categories[] = ['valeur' => (string) $f['categorie_id'], 'libelle' => (string) $f['categorie']];
        }

        return $this->vues->reponse('@maison_patrimoine/frais/formulaire.html.twig', [
            'f' => $f,
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
            'categories' => $categories,
            'periodicites' => array_map(static fn (Periodicite $p): array => ['valeur' => $p->value, 'libelle' => 'maison_patrimoine.periodicites.'.$p->value], Periodicite::cases()),
            'tiers' => $this->tiers->choix(null === $f || null === $f['tiers_id'] ? null : (int) $f['tiers_id']),
        ], $requete, $statut);
    }
}
