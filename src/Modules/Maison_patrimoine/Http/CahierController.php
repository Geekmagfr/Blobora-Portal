<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Http;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Maison_patrimoine\Domain\MiseEnForme;
use Blobora\Modules\Maison_patrimoine\Domain\Plan\CalculAbri;
use Blobora\Modules\Maison_patrimoine\Domain\Plan\ParametresAbri;
use Blobora\Modules\Maison_patrimoine\Domain\Plan\PlanchesAbri;
use Blobora\Modules\Maison_patrimoine\Domain\Plan\PlanImpossible;
use Blobora\Modules\Maison_patrimoine\Domain\PlanCahier;
use Blobora\Modules\Maison_patrimoine\Infrastructure\CahierDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\ChantierDepot;
use Blobora\Modules\Maison_patrimoine\Service\ConflitDeVersion;
use Blobora\Modules\Maison_patrimoine\Service\GestionCahier;
use Blobora\Modules\Maison_patrimoine\Service\GestionPhotos;
use Blobora\Modules\Maison_patrimoine\Service\ImpressionCahier;

/** Cahier des charges d'un chantier : lecture, planches, maquette 3D, PDF et réglages du plan (SPECIFICATION §4.8). */
final class CahierController extends ControleurMaison
{
    public function __construct(
        Policy $policy,
        ChantierDepot $chantiers,
        private readonly Vues $vues,
        private readonly CahierDepot $cahiers,
        private readonly GestionCahier $gestion,
        private readonly GestionPhotos $photos,
        private readonly ImpressionCahier $impression,
    ) {
        parent::__construct($policy, $chantiers);
    }

    public function page(Request $requete, string $code): Response
    {
        $c = $this->chantier($code);
        $cahier = $this->cahiers->duChantier((int) $c['id']);
        $calcul = null;
        $impossible = null;
        try {
            $calcul = GestionCahier::calcul($cahier);
        } catch (PlanImpossible $e) {
            $impossible = $e;
        }

        return $this->vues->reponse('@maison_patrimoine/cahier/page.html.twig', [
            'c' => $c, 'cahier' => $cahier, 'calcul' => $calcul, 'impossible' => $impossible, 'planches' => null === $calcul ? [] : PlanchesAbri::titres($calcul),
            'rubriques' => array_map(static fn (array $r): array => $r + ['blocs' => MiseEnForme::blocs(null === $r['contenu'] ? null : (string) $r['contenu'])], $this->cahiers->rubriques((int) $c['id'])),
            'photos' => array_column($this->photos->galerie((int) $c['id']), null, 'id'),
            'rubriques_max' => GestionCahier::RUBRIQUES_MAX,
        ], $requete);
    }

    public function creer(Request $requete, string $code): Response
    {
        $c = $this->chantier($code);
        $plan = (string) $requete->post('plan', '');
        if ('' !== $plan && null === PlanCahier::tryFrom($plan)) {
            throw HttpException::introuvable();
        }
        try {
            $this->gestion->creer($c, PlanCahier::tryFrom($plan), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, self::adresse($code, '/cahier'), $e->cleMessage, 'erreur', $e->parametres);
        }

        return $this->rediriger($requete, self::adresse($code, '/cahier'), 'maison_patrimoine.cahier.messages.ouvert');
    }

    public function plan(Request $requete, string $code): Response
    {
        [$c, $cahier] = $this->trouver($code);

        return $this->formulaire($requete, $c, $cahier, ParametresAbri::lire($cahier['parametres'])[0]->valeurs() + ['version' => $cahier['version']], [], null, 200);
    }

    public function enregistrerPlan(Request $requete, string $code): Response
    {
        [$c, $cahier] = $this->trouver($code);
        try {
            $erreurs = $this->gestion->definirPlan($c, $cahier, $requete->toutPost(), $this->utilisateur($requete));
        } catch (ConflitDeVersion) {
            return $this->formulaire($requete, $c, $cahier, self::saisie($requete), [], ConflitDeVersion::CLE, 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $c, $cahier, self::saisie($requete), $erreurs, 'maison_patrimoine.erreurs.formulaire', 422);
        }

        return $this->rediriger($requete, self::adresse($code, '/cahier#planches'), 'maison_patrimoine.cahier.messages.plan');
    }

    public function retirerPlan(Request $requete, string $code): Response
    {
        [$c, $cahier] = $this->trouver($code);
        try {
            $this->gestion->retirerPlan($c, $cahier, (int) $requete->post('version', '0'), $this->utilisateur($requete));
        } catch (ConflitDeVersion) {
            return $this->rediriger($requete, self::adresse($code, '/cahier'), ConflitDeVersion::CLE, 'erreur');
        }

        return $this->rediriger($requete, self::adresse($code, '/cahier'), 'maison_patrimoine.cahier.messages.plan_retire');
    }

    public function planche(Request $requete, string $code, string $numero): Response
    {
        $calcul = $this->calculOuIntrouvable($code);
        if ((int) $numero > \count(PlanchesAbri::titres($calcul))) {
            throw HttpException::introuvable();
        }

        return new Response($this->impression->planche($calcul, (int) $numero), 200, ['Content-Type' => 'image/svg+xml; charset=utf-8', 'Cache-Control' => 'private, no-cache']);
    }

    /** Maquette 3D en données pour la visionneuse. */
    public function maquette(Request $requete, string $code): Response
    {
        $calcul = $this->calculOuIntrouvable($code);

        return new Response(json_encode($this->impression->maquette($calcul), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION), 200, ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'private, no-cache']);
    }

    /** Maquette 3D au format COLLADA, pour SketchUp. */
    public function sketchup(Request $requete, string $code): Response
    {
        $calcul = $this->calculOuIntrouvable($code);

        return new Response($this->impression->collada($calcul), 200, ['Content-Type' => 'model/vnd.collada+xml; charset=utf-8', 'Content-Disposition' => 'attachment; filename="abri-'.$code.'.dae"', 'Cache-Control' => 'private, no-store']);
    }

    public function pdf(Request $requete, string $code): Response
    {
        [$c, $cahier] = $this->trouver($code);
        $id = (int) $c['id'];
        try {
            $calcul = GestionCahier::calcul($cahier);
        } catch (PlanImpossible $e) {
            return $this->rediriger($requete, self::adresse($code, '/cahier'), 'maison_patrimoine.cahier.impossible.'.$e->motif, 'erreur', $e->parametres);
        }
        $corps = $this->impression->pdf($c, array_map(static fn (array $p): string => (string) $p['nom'], array_values($this->chantiers->pieces($id))), $this->cahiers->rubriques($id), $this->photos->galerie($id), $calcul);

        return new Response($corps, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="cahier-des-charges-'.$code.'.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    /** Plan calculable du cahier, sinon 404. */
    private function calculOuIntrouvable(string $code): CalculAbri
    {
        [, $cahier] = $this->trouver($code);
        try {
            $calcul = GestionCahier::calcul($cahier);
        } catch (PlanImpossible) {
            $calcul = null;
        }

        return $calcul ?? throw HttpException::introuvable();
    }

    /** @return array{0: array<string, mixed>, 1: array<string, mixed>} chantier et son cahier */
    private function trouver(string $code): array
    {
        $c = $this->chantier($code);

        return [$c, $this->cahiers->duChantier((int) $c['id']) ?? throw HttpException::introuvable()];
    }

    /**
     * @param array<string, mixed> $c
     * @param array<string, mixed> $cahier
     * @param array<string, mixed> $valeurs
     * @param array<string, array{cle: string, parametres: array<string, scalar>}> $erreurs
     */
    private function formulaire(Request $requete, array $c, array $cahier, array $valeurs, array $erreurs, ?string $alerte, int $statut): Response
    {
        $groupes = array_fill_keys(ParametresAbri::GROUPES, ['choix' => [], 'nombres' => []]);
        foreach (ParametresAbri::CHOIX as $nom => [, $admises, $groupe]) {
            $groupes[$groupe]['choix'][$nom] = array_map(static fn (string $v): array => ['valeur' => $v, 'cle' => ParametresAbri::cleChoix($nom, $v)], $admises);
        }
        foreach (ParametresAbri::NOMBRES as $nom => [, $min, $max, $decimales, $groupe]) {
            $groupes[$groupe]['nombres'][$nom] = ['min' => ParametresAbri::ecrire($min), 'max' => ParametresAbri::ecrire($max), 'decimales' => $decimales,
                'valeur' => \is_float($valeurs[$nom] ?? null) ? ParametresAbri::ecrire($valeurs[$nom]) : (string) ($valeurs[$nom] ?? '')];
        }

        return $this->vues->reponse('@maison_patrimoine/cahier/plan.html.twig', [
            'c' => $c, 'cahier' => $cahier, 'groupes' => $groupes, 'valeurs' => $valeurs, 'erreurs' => $erreurs, 'alerte' => $alerte,
        ], $requete, $statut);
    }
}
