<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Http;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Modules\Sco\Infrastructure\InscriptionDepot;
use Blobora\Modules\Sco\Permissions;
use Blobora\Modules\Sco\Service\ConflitDeVersion;
use Blobora\Modules\Sco\Service\EnfantsSco;
use Blobora\Modules\Sco\Service\GestionLiens;

/** Liens scolaires et renvois KeePass (SPECIFICATION §6). Un lien hors de portée du compte est introuvable (404). */
final class LiensController extends ControleurSco
{
    public function __construct(
        Vues $vues,
        EnfantsSco $enfants,
        InscriptionDepot $inscriptions,
        private readonly GestionLiens $gestion,
        private readonly Policy $policy,
    ) {
        parent::__construct($vues, $enfants, $inscriptions);
    }

    public function liste(Request $requete): Response
    {
        if (null !== ($invitation = $this->invitation($requete))) {
            return $invitation;
        }
        $compte = $this->utilisateur($requete);

        return $this->vues->reponse('@sco/liens/liste.html.twig', ['liens' => $this->gestion->visibles($compte),
            'peut_creer' => $this->policy->autorise($compte, Permissions::CREER), 'peut_modifier' => $this->policy->autorise($compte, Permissions::MODIFIER),
            'peut_corbeille' => $this->policy->autorise($compte, Permissions::CORBEILLE)], $requete);
    }

    public function nouveau(Request $requete): Response
    {
        if (null !== ($invitation = $this->invitation($requete))) {
            return $invitation;
        }

        return $this->formulaire($requete, null, ['adresse' => 'https://'], [], 200);
    }

    public function creer(Request $requete): Response
    {
        [$erreurs, $code] = $this->gestion->creer($requete->toutPost(), $this->utilisateur($requete));
        if (null === $code) {
            return $this->formulaire($requete, null, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, '/vie-scolaire/liens', 'sco.liens.messages.ajoute');
    }

    public function edition(Request $requete, string $code): Response
    {
        $l = $this->trouver($requete, $code);
        $valeurs = self::valeurs(array_diff_key($l, array_flip(['niveaux', 'enfants', 'prenoms', 'niveaux_libelles'])));
        $valeurs['niveaux'] = array_map('strval', $l['niveaux']);
        $valeurs['enfants'] = array_map('strval', $l['enfants']);

        return $this->formulaire($requete, $l, $valeurs, [], 200);
    }

    public function enregistrer(Request $requete, string $code): Response
    {
        $l = $this->trouver($requete, $code);
        try {
            $erreurs = $this->gestion->modifier($l, $requete->toutPost(), $this->utilisateur($requete));
        } catch (ConflitDeVersion) {
            return $this->formulaire($requete, $l, self::saisie($requete), ['general' => ConflitDeVersion::CLE], 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $l, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, '/vie-scolaire/liens', 'sco.liens.messages.enregistre');
    }

    public function corbeille(Request $requete, string $code): Response
    {
        $this->gestion->corbeille($this->trouver($requete, $code), $this->utilisateur($requete));

        return $this->rediriger($requete, '/vie-scolaire/liens', 'sco.liens.messages.corbeille');
    }

    /** @return array<string, mixed> */
    private function trouver(Request $requete, string $code): array
    {
        return $this->gestion->lien($this->utilisateur($requete), $code) ?? throw HttpException::introuvable();
    }

    /**
     * @param array<string, mixed>|null $l
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaire(Request $requete, ?array $l, array $valeurs, array $erreurs, int $statut): Response
    {
        $niveaux = [];
        foreach ($this->gestion->niveaux(null === $l ? [] : $l['niveaux']) as $id => $libelle) {
            $niveaux[] = ['valeur' => (string) $id, 'libelle' => $libelle];
        }
        $enfants = [];
        foreach ($this->enfants->visibles($this->utilisateur($requete)) as $e) {
            $enfants[] = ['valeur' => (string) $e->id, 'libelle' => $e->prenom];
        }

        return $this->vues->reponse('@sco/liens/formulaire.html.twig', ['l' => $l, 'valeurs' => $valeurs, 'erreurs' => $erreurs,
            'niveaux' => $niveaux, 'enfants' => $enfants], $requete, $statut);
    }
}
