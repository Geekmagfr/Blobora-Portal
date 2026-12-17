<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Http;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Modules\Maison_patrimoine\Domain\Echeance;
use Blobora\Modules\Maison_patrimoine\Domain\NatureGarantie;
use Blobora\Modules\Maison_patrimoine\Domain\Rattachement;
use Blobora\Modules\Maison_patrimoine\Infrastructure\ChantierDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\EntretienDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\EquipementDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\GarantieDepot;
use Blobora\Modules\Maison_patrimoine\Service\ConflitDeVersion;
use Blobora\Modules\Maison_patrimoine\Service\GestionEquipements;
use Blobora\Modules\Maison_patrimoine\Service\GestionInterventions;
use Blobora\Modules\Maison_patrimoine\Service\Saisie;
use Blobora\Modules\Maison_patrimoine\Service\SuiviEquipements;

/** Garanties et entretiens préventifs d'un équipement (SPECIFICATION §6). */
final class EcheancesController extends ControleurMaison
{
    public function __construct(
        Policy $policy,
        ChantierDepot $chantiers,
        private readonly Vues $vues,
        private readonly EquipementDepot $equipements,
        private readonly GarantieDepot $garanties,
        private readonly EntretienDepot $entretiens,
        private readonly GestionEquipements $gestion,
        private readonly GestionInterventions $interventions,
    ) {
        parent::__construct($policy, $chantiers);
    }

    public function nouvelleGarantie(Request $requete, string $code): Response
    {
        $e = $this->equipement($code);

        return $this->garantie($requete, $e, null, ['debut' => (string) ($e['date_pose'] ?? '')], [], 200);
    }

    public function creerGarantie(Request $requete, string $code): Response
    {
        return $this->garantir($requete, $this->equipement($code), null);
    }

    public function editionGarantie(Request $requete, string $code, string $id): Response
    {
        [$e, $g] = $this->trouverGarantie($code, $id);

        return $this->garantie($requete, $e, $g, array_map(static fn (mixed $v): string => (string) $v, $g), [], 200);
    }

    public function enregistrerGarantie(Request $requete, string $code, string $id): Response
    {
        return $this->garantir($requete, ...$this->trouverGarantie($code, $id));
    }

    public function supprimerGarantie(Request $requete, string $code, string $id): Response
    {
        [$e, $g] = $this->trouverGarantie($code, $id);
        self::surFiche(fn () => $this->gestion->supprimerGarantie($e, $g, $this->utilisateur($requete)));

        return $this->retour($requete, $e, '#garanties', 'maison_patrimoine.garanties.messages.supprimee');
    }

    public function nouvelEntretien(Request $requete, string $code): Response
    {
        return $this->entretien($requete, $this->equipement($code), null, [], [], 200);
    }

    public function creerEntretien(Request $requete, string $code): Response
    {
        return $this->planifier($requete, $this->equipement($code), null);
    }

    public function editionEntretien(Request $requete, string $code, string $id): Response
    {
        [$e, $m] = $this->trouverEntretien($code, $id);

        return $this->entretien($requete, $e, $m, array_map(static fn (mixed $v): string => (string) $v, $m), [], 200);
    }

    public function enregistrerEntretien(Request $requete, string $code, string $id): Response
    {
        return $this->planifier($requete, ...$this->trouverEntretien($code, $id));
    }

    public function supprimerEntretien(Request $requete, string $code, string $id): Response
    {
        [$e, $m] = $this->trouverEntretien($code, $id);
        self::surFiche(fn () => $this->gestion->supprimerEntretien($e, $m, $this->utilisateur($requete)));

        return $this->retour($requete, $e, '#entretiens', 'maison_patrimoine.entretiens.messages.supprime');
    }

    /** « Fait » : note l'intervention du jour et annonce la prochaine date. */
    public function fait(Request $requete, string $code, string $id): Response
    {
        [$e, $m] = $this->trouverEntretien($code, $id);
        try {
            self::surFiche(fn () => $this->interventions->noterFait(Rattachement::equipement($e), $m, (int) $requete->post('version', '0'), $this->utilisateur($requete)));
        } catch (ConflitDeVersion) {
            return $this->rediriger($requete, Rattachement::equipement($e)->adresse('#entretiens'), ConflitDeVersion::CLE, 'erreur');
        }
        $relu = SuiviEquipements::avecEcheance($this->trouverEntretien($code, $id)[1]);

        return $this->rediriger($requete, Rattachement::equipement($e)->adresse('#entretiens'), 'maison_patrimoine.entretiens.messages.fait', 'succes',
            ['date' => (new \DateTimeImmutable((string) $relu['prochaine']))->format('d/m/Y')]);
    }

    /**
     * @param array<string, mixed> $e
     * @param array<string, mixed>|null $g
     */
    private function garantir(Request $requete, array $e, ?array $g): Response
    {
        try {
            $erreurs = self::surFiche(fn (): array => $this->gestion->garantir($e, $g, $requete->toutPost(), $this->utilisateur($requete)));
        } catch (ConflitDeVersion) {
            return $this->garantie($requete, $e, $g, self::saisie($requete), ['general' => ConflitDeVersion::CLE], 409);
        }
        if ([] !== $erreurs) {
            return $this->garantie($requete, $e, $g, self::saisie($requete), $erreurs, 422);
        }

        return $this->retour($requete, $e, '#garanties', 'maison_patrimoine.garanties.messages.enregistree');
    }

    /**
     * @param array<string, mixed> $e
     * @param array<string, mixed>|null $m
     */
    private function planifier(Request $requete, array $e, ?array $m): Response
    {
        try {
            $erreurs = self::surFiche(fn (): array => $this->gestion->planifier($e, $m, $requete->toutPost(), $this->utilisateur($requete)));
        } catch (ConflitDeVersion) {
            return $this->entretien($requete, $e, $m, self::saisie($requete), ['general' => ConflitDeVersion::CLE], 409);
        }
        if ([] !== $erreurs) {
            return $this->entretien($requete, $e, $m, self::saisie($requete), $erreurs, 422);
        }

        return $this->retour($requete, $e, '#entretiens', 'maison_patrimoine.entretiens.messages.enregistre');
    }

    /** @param array<string, mixed> $e */
    private function retour(Request $requete, array $e, string $ancre, string $message): Response
    {
        return $this->rediriger($requete, Rattachement::equipement($e)->adresse($ancre), $message);
    }

    /** @return array<string, mixed> */
    private function equipement(string $code): array
    {
        return $this->equipements->parCode($code) ?? throw HttpException::introuvable();
    }

    /** @return array{0: array<string, mixed>, 1: array<string, mixed>} */
    private function trouverGarantie(string $code, string $id): array
    {
        $e = $this->equipement($code);

        return [$e, $this->garanties->parId((int) $id, (int) $e['id']) ?? throw HttpException::introuvable()];
    }

    /** @return array{0: array<string, mixed>, 1: array<string, mixed>} */
    private function trouverEntretien(string $code, string $id): array
    {
        $e = $this->equipement($code);

        return [$e, $this->entretiens->parId((int) $id, (int) $e['id']) ?? throw HttpException::introuvable()];
    }

    /**
     * @param array<string, mixed> $e
     * @param array<string, mixed>|null $g
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function garantie(Request $requete, array $e, ?array $g, array $valeurs, array $erreurs, int $statut): Response
    {
        return $this->vues->reponse('@maison_patrimoine/equipements/garantie.html.twig', [
            'e' => $e, 'g' => $g, 'valeurs' => $valeurs, 'erreurs' => $erreurs, 'natures' => array_column(NatureGarantie::cases(), 'value'), 'mois_max' => Echeance::MOIS_MAX,
        ], $requete, $statut);
    }

    /**
     * @param array<string, mixed> $e
     * @param array<string, mixed>|null $m
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function entretien(Request $requete, array $e, ?array $m, array $valeurs, array $erreurs, int $statut): Response
    {
        return $this->vues->reponse('@maison_patrimoine/equipements/entretien.html.twig', [
            'e' => $e, 'm' => $m, 'valeurs' => $valeurs, 'erreurs' => $erreurs, 'mois_max' => Echeance::MOIS_MAX, 'aujourdhui' => Saisie::aujourdhui()->format('Y-m-d'),
        ], $requete, $statut);
    }
}
