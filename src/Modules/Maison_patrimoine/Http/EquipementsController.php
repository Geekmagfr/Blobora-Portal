<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Http;

use Blobora\Core\Domain\Journal\Evenement;
use Blobora\Core\Domain\Securite\PermissionsNoyau;
use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Infrastructure\Persistence\JournalLecteur;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Maison_patrimoine\Domain\Rattachement;
use Blobora\Modules\Maison_patrimoine\Infrastructure\ChantierDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\EquipementDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\PieceDepot;
use Blobora\Modules\Maison_patrimoine\Service\ConflitDeVersion;
use Blobora\Modules\Maison_patrimoine\Service\GestionEquipements;
use Blobora\Modules\Maison_patrimoine\Service\GestionInterventions;
use Blobora\Modules\Maison_patrimoine\Service\Saisie;
use Blobora\Modules\Maison_patrimoine\Service\SuiviEquipements;

/** Liste, fiche et formulaire des équipements (SPECIFICATION §6). */
final class EquipementsController extends ControleurMaison
{
    private const LISTE = '/maison-patrimoine/equipements';

    public function __construct(
        Policy $policy,
        ChantierDepot $chantiers,
        private readonly Vues $vues,
        private readonly EquipementDepot $equipements,
        private readonly PieceDepot $pieces,
        private readonly GestionEquipements $gestion,
        private readonly GestionInterventions $interventions,
        private readonly SuiviEquipements $suivi,
        private readonly JournalLecteur $journal,
    ) {
        parent::__construct($policy, $chantiers);
    }

    public function liste(Request $requete): Response
    {
        $q = $requete->query('q');
        $q = \is_string($q) ? mb_substr(trim($q), 0, 100) : '';
        $piece = $requete->query('piece');
        $piece = \is_string($piece) && 1 === preg_match('/^[1-9]\d{0,17}$/', $piece) ? (int) $piece : null;

        return $this->vues->reponse('@maison_patrimoine/equipements/liste.html.twig', [
            'equipements' => $this->equipements->rechercher($q, $piece),
            'resumes' => $this->suivi->resumes(),
            'a_prevoir' => $this->suivi->aPrevoir(),
            'pieces' => $this->pieces->toutes(true),
            'filtres' => ['q' => $q, 'piece' => $piece],
        ], $requete);
    }

    public function nouveau(Request $requete): Response
    {
        $code = $requete->query('chantier');
        $c = \is_string($code) ? $this->chantiers->parCode($code) : null;

        return $this->formulaire($requete, null, null === $c ? [] : ['chantier_id' => (string) $c['id']], [], 200);
    }

    public function creer(Request $requete): Response
    {
        [$code, $erreurs] = $this->gestion->creer($requete->toutPost(), $this->utilisateur($requete));
        if (null === $code) {
            return $this->formulaire($requete, null, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, self::LISTE.'/'.$code, 'maison_patrimoine.equipements.messages.cree');
    }

    public function fiche(Request $requete, string $code): Response
    {
        $e = $this->equipement($code);
        $id = (int) $e['id'];
        $finances = $this->finances($requete);
        $r = Rattachement::equipement($e);

        return $this->vues->reponse('@maison_patrimoine/equipements/fiche.html.twig', [
            'e' => $e,
            'r' => $r,
            'garanties' => $this->suivi->garanties($id),
            'entretiens' => $this->suivi->entretiens($id),
            'interventions' => $this->interventions->liste($r, $finances, $this->policy->autorise($this->utilisateur($requete), PermissionsNoyau::TIERS_CONSULTER)),
            'finances' => $finances,
            'evenements' => $this->historique($id, $finances),
        ], $requete);
    }

    public function edition(Request $requete, string $code): Response
    {
        $e = $this->equipement($code);

        return $this->formulaire($requete, $e, array_map(static fn (mixed $v): string => (string) $v, $e), [], 200);
    }

    public function enregistrer(Request $requete, string $code): Response
    {
        $e = $this->equipement($code);
        try {
            $erreurs = $this->gestion->modifier($e, $requete->toutPost(), $this->utilisateur($requete));
        } catch (ConflitDeVersion) {
            return $this->formulaire($requete, $e, self::saisie($requete), ['general' => ConflitDeVersion::CLE], 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $e, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, self::LISTE.'/'.$code, 'maison_patrimoine.equipements.messages.enregistre');
    }

    public function corbeille(Request $requete, string $code): Response
    {
        $e = $this->equipement($code);
        try {
            $this->gestion->mettreALaCorbeille($e, $this->utilisateur($requete), $this->finances($requete));
        } catch (OperationRefusee $refus) {
            return $this->rediriger($requete, self::LISTE.'/'.$code, $refus->cleMessage, 'erreur', $refus->parametres);
        }

        return $this->rediriger($requete, self::LISTE, 'maison_patrimoine.equipements.messages.corbeille');
    }

    /** @return array<string, mixed> équipement hors corbeille */
    private function equipement(string $code): array
    {
        return $this->equipements->parCode($code) ?? throw HttpException::introuvable();
    }

    /**
     * Historique de l'équipement ; le coût des interventions seulement avec `finances`.
     *
     * @return list<Evenement>
     */
    private function historique(int $id, bool $finances): array
    {
        $evenements = $this->journal->historique(GestionEquipements::TYPE, $id);
        if ($finances) {
            $evenements = [...$evenements, ...$this->journal->historique(GestionEquipements::TYPE_FINANCE, $id)];
            usort($evenements, static fn (Evenement $a, Evenement $b): int => $b->le <=> $a->le);
        }

        return $evenements;
    }

    /**
     * @param array<string, mixed>|null $e équipement modifié
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaire(Request $requete, ?array $e, array $valeurs, array $erreurs, int $statut): Response
    {
        $pieces = array_map(static fn (array $p): array => ['valeur' => (string) $p['id'], 'libelle' => $p['nom']], $this->pieces->toutes());
        if (null !== $e && null !== $e['piece_id'] && !\in_array((string) $e['piece_id'], array_column($pieces, 'valeur'), true)) {
            $pieces[] = ['valeur' => (string) $e['piece_id'], 'libelle' => (string) $e['piece']];
        }
        $chantiers = array_map(static fn (array $c): array => ['valeur' => (string) $c['id'], 'libelle' => (string) $c['titre']], $this->chantiers->tous());
        if (null !== $e && null !== $e['chantier_id'] && null === $e['chantier_code']) {
            $chantiers[] = ['valeur' => (string) $e['chantier_id'], 'libelle' => 'maison_patrimoine.equipements.chantier_corbeille'];
        }

        return $this->vues->reponse('@maison_patrimoine/equipements/formulaire.html.twig', [
            'e' => $e, 'valeurs' => $valeurs, 'erreurs' => $erreurs, 'pieces' => $pieces, 'chantiers' => $chantiers, 'aujourdhui' => Saisie::aujourdhui()->format('Y-m-d'),
        ], $requete, $statut);
    }
}
