<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Http;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Infrastructure\Persistence\ListeDepot;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Modules\Sco\Domain\SemaineAlternee;
use Blobora\Modules\Sco\Infrastructure\DevoirDepot;
use Blobora\Modules\Sco\Infrastructure\InscriptionDepot;
use Blobora\Modules\Sco\Permissions;
use Blobora\Modules\Sco\Service\ConflitDeVersion;
use Blobora\Modules\Sco\Service\EnfantsSco;
use Blobora\Modules\Sco\Service\GestionDevoirs;
use Blobora\Modules\Sco\Service\GestionInscriptions;

/** Devoirs de la semaine des enfants visibles (SPECIFICATION §4.3). */
final class DevoirsController extends ControleurSco
{
    public function __construct(
        Vues $vues,
        EnfantsSco $enfants,
        InscriptionDepot $inscriptions,
        private readonly DevoirDepot $devoirs,
        private readonly GestionDevoirs $gestion,
        private readonly ListeDepot $listes,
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
        $lundi = SemaineAlternee::lundi(self::dateSaisie($requete->query('semaine')) ?? new \DateTimeImmutable('today'));
        $enfants = $this->enfants->visibles($compte);
        $inscriptions = [];
        foreach ($this->inscriptions->desEnfants(array_keys($enfants)) as $i) {
            $inscriptions[(int) $i['id']] = $i;
        }
        $lignes = [];
        foreach ($this->devoirs->entre(array_keys($inscriptions), $lundi->format('Y-m-d'), $lundi->modify('+6 days')->format('Y-m-d')) as $d) {
            $i = $inscriptions[(int) $d['inscription_id']];
            $lignes[] = $d + ['prenom' => $enfants[(int) $i['enfant_id']]->prenom, 'code' => $i['code'],
                'peut_cocher' => $this->peutCocher($requete, (int) $i['enfant_id'])];
        }

        return $this->vues->reponse('@sco/devoirs/liste.html.twig', ['devoirs' => $lignes, 'lundi' => $lundi,
            'precedente' => $lundi->modify('-7 days')->format('Y-m-d'), 'suivante' => $lundi->modify('+7 days')->format('Y-m-d'),
            'peut_creer' => $this->policy->autorise($compte, Permissions::CREER), 'peut_modifier' => $this->policy->autorise($compte, Permissions::MODIFIER)], $requete);
    }

    public function nouveau(Request $requete): Response
    {
        if (null !== ($invitation = $this->invitation($requete))) {
            return $invitation;
        }
        $valeurs = ['echeance' => (new \DateTimeImmutable('tomorrow'))->format('Y-m-d'), 'inscription' => (string) $requete->query('inscription', '')];

        return $this->formulaire($requete, null, $valeurs, [], 200);
    }

    public function creer(Request $requete): Response
    {
        $code = (string) $requete->post('inscription', '');
        if (1 !== preg_match('/^[A-Za-z0-9]{10}$/', $code)) {
            return $this->formulaire($requete, null, self::saisie($requete), ['inscription' => 'sco.erreurs.requis'], 422);
        }
        [$i] = $this->inscription($requete, $code);
        $erreurs = $this->gestion->creer($i, $requete->toutPost(), $this->utilisateur($requete));
        if ([] !== $erreurs) {
            return $this->formulaire($requete, null, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, '/vie-scolaire/devoirs?semaine='.$requete->post('echeance'), 'sco.devoirs.messages.ajoute');
    }

    public function edition(Request $requete, string $id): Response
    {
        [, $d] = $this->trouver($requete, $id);

        return $this->formulaire($requete, $d, self::valeurs($d), [], 200);
    }

    public function enregistrer(Request $requete, string $id): Response
    {
        [$i, $d] = $this->trouver($requete, $id);
        try {
            $erreurs = $this->gestion->modifier($i, $d, $requete->toutPost(), $this->utilisateur($requete));
        } catch (ConflitDeVersion) {
            return $this->formulaire($requete, $d, self::saisie($requete), ['general' => ConflitDeVersion::CLE], 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $d, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, '/vie-scolaire/devoirs?semaine='.$requete->post('echeance'), 'sco.devoirs.messages.enregistre');
    }

    /** « Fait » : `sco.modifier`, ou le compte personnel de l'enfant pour ses propres devoirs ; tout autre compte → 403. */
    public function cocher(Request $requete, string $id): Response
    {
        [$i, $d] = $this->trouver($requete, $id);
        if (!$this->peutCocher($requete, (int) $i['enfant_id'])) {
            throw HttpException::interdit();
        }
        try {
            $this->gestion->cocher($i, $d, '1' === $requete->post('fait'), (int) $requete->post('version', 0), $this->utilisateur($requete));
        } catch (ConflitDeVersion) {
            return $this->rediriger($requete, self::retourSur($requete->post('retour')), ConflitDeVersion::CLE, 'erreur');
        }

        return $this->rediriger($requete, self::retourSur($requete->post('retour', '/vie-scolaire/devoirs')));
    }

    public function supprimer(Request $requete, string $id): Response
    {
        [$i, $d] = $this->trouver($requete, $id);
        $this->gestion->supprimer($i, $d, $this->utilisateur($requete));

        return $this->rediriger($requete, '/vie-scolaire/devoirs?semaine='.$d['echeance'], 'sco.devoirs.messages.supprime');
    }

    private function peutCocher(Request $requete, int $enfantId): bool
    {
        $compte = $this->utilisateur($requete);

        return $this->policy->autorise($compte, Permissions::MODIFIER) || $this->enfants->estLeCompteDe($compte, $enfantId);
    }

    /** @return array{0: array<string, mixed>, 1: array<string, mixed>} inscription visible, devoir */
    private function trouver(Request $requete, string $id): array
    {
        $d = $this->devoirs->parId((int) $id);
        $i = null === $d ? null : $this->inscriptions->parId((int) $d['inscription_id']);
        if (null === $d || null === $i || null !== $i['supprime_le'] || null === $this->enfants->enfant($this->utilisateur($requete), (int) $i['enfant_id'])) {
            throw HttpException::introuvable();
        }

        return [$i, $d];
    }

    /**
     * @param array<string, mixed>|null $d
     * @param array<string, mixed>      $valeurs
     * @param array<string, string>     $erreurs
     */
    private function formulaire(Request $requete, ?array $d, array $valeurs, array $erreurs, int $statut): Response
    {
        $inscriptions = [];
        foreach ($this->choixInscriptions($requete, '' !== ($valeurs['echeance'] ?? '') ? (string) $valeurs['echeance'] : null) as $code => $libelle) {
            $inscriptions[] = ['valeur' => $code, 'libelle' => $libelle];
        }
        $matieres = array_merge([['valeur' => '', 'libelle' => 'sco.devoirs.sans_matiere']],
            array_map(static fn ($v): array => ['valeur' => (string) $v->id, 'libelle' => $v->libelle], $this->listes->valeursActives(GestionInscriptions::MATIERES)));

        return $this->vues->reponse('@sco/devoirs/formulaire.html.twig', ['d' => $d, 'valeurs' => $valeurs, 'erreurs' => $erreurs,
            'inscriptions' => $inscriptions, 'matieres' => $matieres], $requete, $statut);
    }
}
