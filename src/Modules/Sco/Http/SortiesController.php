<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Http;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Modules\Sco\Domain\StatutAccompagnement;
use Blobora\Modules\Sco\Infrastructure\InscriptionDepot;
use Blobora\Modules\Sco\Permissions;
use Blobora\Modules\Sco\Service\ConflitDeVersion;
use Blobora\Modules\Sco\Service\EnfantsSco;
use Blobora\Modules\Sco\Service\GestionSorties;
use Blobora\Modules\Sco\Service\GestionSouvenirs;
use Blobora\Modules\Sco\Service\Saisie;

/** Sorties scolaires et accompagnement (SPECIFICATION §9). Une sortie d'un enfant invisible est introuvable (404). */
final class SortiesController extends ControleurSco
{
    public function __construct(
        Vues $vues,
        EnfantsSco $enfants,
        InscriptionDepot $inscriptions,
        private readonly GestionSorties $gestion,
        private readonly GestionSouvenirs $souvenirs,
        private readonly Policy $policy,
    ) {
        parent::__construct($vues, $enfants, $inscriptions);
    }

    /** Sorties à venir, puis celles des trois derniers mois. */
    public function liste(Request $requete): Response
    {
        if (null !== ($invitation = $this->invitation($requete))) {
            return $invitation;
        }
        $compte = $this->utilisateur($requete);
        $aujourdhui = Saisie::aujourdhui();
        $avenir = $this->gestion->sorties($compte, $aujourdhui->format('Y-m-d'), $aujourdhui->modify('+1 year')->format('Y-m-d'));
        $passees = array_reverse($this->gestion->sorties($compte, $aujourdhui->modify('-3 months')->format('Y-m-d'), $aujourdhui->modify('-1 day')->format('Y-m-d')));

        return $this->vues->reponse('@sco/sorties/liste.html.twig', ['avenir' => $avenir, 'passees' => $passees,
            'peut_creer' => $this->policy->autorise($compte, Permissions::CREER)], $requete);
    }

    public function fiche(Request $requete, string $code): Response
    {
        $compte = $this->utilisateur($requete);
        $s = $this->trouver($requete, $code);
        $souvenir = GestionSouvenirs::estSouvenir($s);

        return $this->vues->reponse('@sco/sorties/fiche.html.twig', ['s' => $s, 'statuts' => StatutAccompagnement::cases(),
            'souvenir' => $souvenir, 'photos' => $souvenir ? $this->souvenirs->photos($s) : [],
            'peut_modifier' => $this->policy->autorise($compte, Permissions::MODIFIER), 'peut_corbeille' => $this->policy->autorise($compte, Permissions::CORBEILLE)], $requete);
    }

    public function nouvelle(Request $requete): Response
    {
        if (null !== ($invitation = $this->invitation($requete))) {
            return $invitation;
        }
        $jour = self::dateSaisie($requete->query('jour')) ?? Saisie::aujourdhui()->modify('+7 days');

        return $this->formulaire($requete, null, ['inscription' => (string) $requete->query('inscription', ''), 'jour' => $jour->format('Y-m-d')], [], 200);
    }

    public function creer(Request $requete): Response
    {
        $code = (string) $requete->post('inscription', '');
        if (1 !== preg_match('/^[A-Za-z0-9]{10}$/', $code)) {
            return $this->formulaire($requete, null, self::saisie($requete), ['inscription' => 'sco.erreurs.requis'], 422);
        }
        [$i] = $this->inscription($requete, $code);
        [$erreurs, $sortie] = $this->gestion->creer($i, $requete->toutPost(), $this->utilisateur($requete));
        if (null === $sortie) {
            return $this->formulaire($requete, null, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, '/vie-scolaire/sorties/'.$sortie, 'sco.sorties.messages.ajoutee');
    }

    public function edition(Request $requete, string $code): Response
    {
        $s = $this->trouver($requete, $code);
        $valeurs = self::valeurs(array_intersect_key($s, array_flip(['titre', 'jour', 'lieu', 'lien', 'materiel', 'cout', 'reponse_avant', 'commentaire', 'version'])));
        // Heures enregistrées « HH:MM:SS », saisies « HH:MM ».
        $valeurs['depart'] = substr((string) $s['depart'], 0, 5);
        $valeurs['retour'] = substr((string) $s['retour'], 0, 5);
        $valeurs['cout'] = str_replace('.', ',', $valeurs['cout'] ?? '');

        return $this->formulaire($requete, $s, $valeurs, [], 200);
    }

    public function enregistrer(Request $requete, string $code): Response
    {
        $s = $this->trouver($requete, $code);
        try {
            $erreurs = $this->gestion->modifier($s, $requete->toutPost(), $this->utilisateur($requete));
        } catch (ConflitDeVersion) {
            return $this->formulaire($requete, $s, self::saisie($requete), ['general' => ConflitDeVersion::CLE], 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $s, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, '/vie-scolaire/sorties/'.$code, 'sco.sorties.messages.enregistree');
    }

    public function accompagnement(Request $requete, string $code): Response
    {
        $s = $this->trouver($requete, $code);
        if (!$s['rattache']) {
            // Seul un parent rattaché à l'enfant répond pour lui-même.
            throw HttpException::interdit();
        }
        if (!$this->gestion->repondre($s, (string) $requete->post('statut', ''), $this->utilisateur($requete))) {
            return $this->rediriger($requete, '/vie-scolaire/sorties/'.$code, 'sco.sorties.messages.reponse_refusee');
        }

        return $this->rediriger($requete, '/vie-scolaire/sorties/'.$code, 'sco.sorties.messages.reponse');
    }

    public function corbeille(Request $requete, string $code): Response
    {
        $this->gestion->corbeille($this->trouver($requete, $code), $this->utilisateur($requete));

        return $this->rediriger($requete, '/vie-scolaire/sorties', 'sco.sorties.messages.corbeille');
    }

    /** @return array<string, mixed> */
    private function trouver(Request $requete, string $code): array
    {
        return $this->gestion->sortie($this->utilisateur($requete), $code) ?? throw HttpException::introuvable();
    }

    /**
     * @param array<string, mixed>|null $s
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaire(Request $requete, ?array $s, array $valeurs, array $erreurs, int $statut): Response
    {
        $inscriptions = [];
        if (null === $s) {
            foreach ($this->choixInscriptions($requete, self::dateSaisie($valeurs['jour'] ?? null)?->format('Y-m-d')) as $code => $libelle) {
                $inscriptions[] = ['valeur' => $code, 'libelle' => $libelle];
            }
        }

        return $this->vues->reponse('@sco/sorties/formulaire.html.twig', ['s' => $s, 'valeurs' => $valeurs, 'erreurs' => $erreurs, 'inscriptions' => $inscriptions], $requete, $statut);
    }
}
