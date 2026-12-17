<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Http;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Infrastructure\Export\Csv;
use Blobora\Core\Infrastructure\Persistence\ListeDepot;
use Blobora\Core\Infrastructure\Persistence\ParametreDepot;
use Blobora\Core\Infrastructure\Persistence\TiersDepot;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Maison_patrimoine\Domain\EtatChantier;
use Blobora\Modules\Maison_patrimoine\Domain\Montant;
use Blobora\Modules\Maison_patrimoine\Domain\NatureLigne;
use Blobora\Modules\Maison_patrimoine\Infrastructure\ChantierDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\FiltresChantiers;
use Blobora\Modules\Maison_patrimoine\Infrastructure\LigneDepot;
use Blobora\Modules\Maison_patrimoine\Service\ConflitDeVersion;
use Blobora\Modules\Maison_patrimoine\Service\GestionChantiers;
use Blobora\Modules\Maison_patrimoine\Service\GestionCouts;
use Blobora\Modules\Maison_patrimoine\Service\PresentationCouts;

/** Coûts (SPECIFICATION §4.4) : toutes les routes exigent `maison_patrimoine.finances`. */
final class CoutsController extends ControleurMaison
{
    public function __construct(
        Policy $policy,
        ChantierDepot $chantiers,
        private readonly Vues $vues,
        private readonly GestionCouts $gestion,
        private readonly LigneDepot $lignes,
        private readonly TiersDepot $tiers,
        private readonly ListeDepot $listes,
        private readonly ParametreDepot $parametres,
        private readonly Traducteur $traducteur,
    ) {
        parent::__construct($policy, $chantiers);
    }

    public function page(Request $requete): Response
    {
        $filtres = self::filtres($requete);

        $vue = $this->gestion->consolider($this->chantiers->tous(FiltresChantiers::conditions($filtres)));

        return $this->vues->reponse('@maison_patrimoine/couts/page.html.twig', [
            'engages' => $vue['engages'],
            'envisages' => $vue['envisages'],
            'bilans' => array_map(PresentationCouts::bilan(...), $vue['bilans']),
            'total' => PresentationCouts::bilan($vue['total']),
            'total_envisages' => PresentationCouts::bilan($vue['total_envisages']),
            'filtres' => $filtres,
            'parametres' => http_build_query(array_filter($filtres, static fn (string $v): bool => '' !== $v)),
            'types' => $this->listes->valeursActives(GestionChantiers::LISTE_TYPES),
            'annees' => $this->chantiers->annees(),
            'etats' => array_column(EtatChantier::cases(), 'value'),
        ], $requete);
    }

    /** Export CSV du détail par chantier, avec les filtres de la page. */
    public function export(Request $requete): Response
    {
        $csv = Csv::depuisReglage((string) $this->parametres->lire(Csv::PARAMETRE, 'point_virgule'));
        $chantiers = $this->chantiers->tous(FiltresChantiers::conditions(self::filtres($requete)));
        $bilans = $this->gestion->bilans($chantiers);
        $montants = ['budget', 'attendu', 'facture', 'paye', 'reste', 'aides_percues', 'aides_attendues', 'net', 'net_apres_aides', 'ecart'];
        $corps = Csv::BOM.$csv->ligne(array_map(fn (string $c): string => $this->traducteur->t('maison_patrimoine.couts.totaux.'.$c), ['code', 'titre', 'type', 'etat', 'annee', ...$montants]));
        foreach ($chantiers as $c) {
            $b = $bilans[(int) $c['id']];
            $valeurs = ['budget' => $b->budget, 'attendu' => $b->attendu, 'facture' => $b->facture, 'paye' => $b->paye, 'reste' => $b->resteAPayer(), 'aides_percues' => $b->aidesPercues,
                'aides_attendues' => $b->aidesAttendues, 'net' => $b->net(), 'net_apres_aides' => $b->netApresAides(), 'ecart' => $b->ecart()];
            $corps .= $csv->ligne([(string) $c['code'], (string) $c['titre'], null === $c['type'] ? null : (string) $c['type'], $this->traducteur->t('maison_patrimoine.etats.'.$c['etat']), (string) $c['annee'],
                ...array_map(static fn (string $m): ?string => null === $valeurs[$m] ? null : $csv->montant(Montant::versBase($valeurs[$m])), $montants)]);
        }

        return new Response($corps, 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="couts-travaux-'.(new \DateTimeImmutable('today'))->format('Y-m-d').'.csv"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function nouvelle(Request $requete, string $code): Response
    {
        $c = $this->chantier($code);

        return $this->formulaire($requete, $c, self::nature($requete->query('nature')), null, [], [], 200);
    }

    public function creer(Request $requete, string $code): Response
    {
        $c = $this->chantier($code);
        $nature = self::nature($requete->post('nature'));
        $erreurs = $this->gestion->creer($c, $nature, $requete->toutPost(), $this->utilisateur($requete));
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $c, $nature, null, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, self::adresse($code, '#couts'), 'maison_patrimoine.couts.messages.ajoutee');
    }

    public function edition(Request $requete, string $code, string $id): Response
    {
        [$c, $l] = $this->trouver($code, $id);
        $valeurs = ['montant' => Montant::saisie(Montant::depuisBase($l['montant']))] + array_map(static fn (mixed $v): string => (string) $v, $l);

        return $this->formulaire($requete, $c, NatureLigne::from((string) $l['nature']), $l, $valeurs, [], 200);
    }

    public function enregistrer(Request $requete, string $code, string $id): Response
    {
        [$c, $l] = $this->trouver($code, $id);
        $nature = NatureLigne::from((string) $l['nature']);
        try {
            $erreurs = $this->gestion->modifier($c, $l, $requete->toutPost(), $this->utilisateur($requete));
        } catch (ConflitDeVersion) {
            return $this->formulaire($requete, $c, $nature, $l, self::saisie($requete), ['general' => ConflitDeVersion::CLE], 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $c, $nature, $l, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, self::adresse($code, '#couts'), 'maison_patrimoine.couts.messages.enregistree');
    }

    public function supprimer(Request $requete, string $code, string $id): Response
    {
        [$c, $l] = $this->trouver($code, $id);
        try {
            $this->gestion->supprimer($c, $l, $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, self::adresse($code, '#couts'), $e->cleMessage, 'erreur', $e->parametres);
        }

        return $this->rediriger($requete, self::adresse($code, '#couts'), 'maison_patrimoine.couts.messages.supprimee');
    }

    /** @return array{0: array<string, mixed>, 1: array<string, mixed>} */
    private function trouver(string $code, string $id): array
    {
        $c = $this->chantier($code);

        return [$c, $this->lignes->parId((int) $id, (int) $c['id']) ?? throw HttpException::introuvable()];
    }

    private static function nature(mixed $valeur): NatureLigne
    {
        return (\is_string($valeur) ? NatureLigne::tryFrom($valeur) : null) ?? throw HttpException::introuvable();
    }

    /** @return array<string, string> état, type et année seulement */
    private static function filtres(Request $requete): array
    {
        return array_intersect_key(FiltresChantiers::lire($requete->query(...)), ['etat' => 1, 'type' => 1, 'annee' => 1]);
    }

    /**
     * @param array<string, mixed> $c
     * @param array<string, mixed>|null $l
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaire(Request $requete, array $c, NatureLigne $nature, ?array $l, array $valeurs, array $erreurs, int $statut): Response
    {
        return $this->vues->reponse('@maison_patrimoine/couts/formulaire.html.twig', [
            'c' => $c, 'l' => $l, 'nature' => $nature->value, 'etats' => $nature->etats(), 'date_requise' => $nature->exigeDate(null),
            'devis' => $nature->accepteDevis() ? $this->gestion->devisRetenus((int) $c['id']) : [], 'accepte_devis' => $nature->accepteDevis(),
            'tiers' => $this->tiers->choix(null === $l || null === $l['tiers_id'] ? null : (int) $l['tiers_id']),
            'valeurs' => $valeurs, 'erreurs' => $erreurs,
        ], $requete, $statut);
    }
}
