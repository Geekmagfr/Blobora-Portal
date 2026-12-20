<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Http;

use Blobora\Core\Infrastructure\Persistence\ListeDepot;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Modules\Sco\Domain\TypeSignalement;
use Blobora\Modules\Sco\Infrastructure\InscriptionDepot;
use Blobora\Modules\Sco\Infrastructure\JourneeDepot;
use Blobora\Modules\Sco\Service\EnfantsSco;
use Blobora\Modules\Sco\Service\GestionInscriptions;
use Blobora\Modules\Sco\Service\GestionJournee;

/** Fournitures ponctuelles et signalements (SPECIFICATION §4.3). */
final class JourneeController extends ControleurSco
{
    public function __construct(
        Vues $vues,
        EnfantsSco $enfants,
        InscriptionDepot $inscriptions,
        private readonly JourneeDepot $journee,
        private readonly GestionJournee $gestion,
        private readonly ListeDepot $listes,
    ) {
        parent::__construct($vues, $enfants, $inscriptions);
    }

    public function nouvelleFourniture(Request $requete): Response
    {
        return $this->invitation($requete) ?? $this->formulaire($requete, 'fourniture', $this->valeursInitiales($requete), [], 200);
    }

    public function creerFourniture(Request $requete): Response
    {
        $i = $this->inscriptionPostee($requete, 'fourniture');
        if ($i instanceof Response) {
            return $i;
        }
        $erreurs = $this->gestion->ajouterFournitures($i, $requete->toutPost(), $this->utilisateur($requete));

        return [] !== $erreurs ? $this->formulaire($requete, 'fourniture', self::saisie($requete), $erreurs, 422)
            : $this->rediriger($requete, $this->retour($requete), 'sco.fournitures.messages.ajoutee');
    }

    public function nouveauSignalement(Request $requete): Response
    {
        return $this->invitation($requete) ?? $this->formulaire($requete, 'signalement', $this->valeursInitiales($requete) + ['type' => TypeSignalement::Absent->value], [], 200);
    }

    public function creerSignalement(Request $requete): Response
    {
        $i = $this->inscriptionPostee($requete, 'signalement');
        if ($i instanceof Response) {
            return $i;
        }
        $erreurs = $this->gestion->signaler($i, $requete->toutPost(), $this->utilisateur($requete));

        return [] !== $erreurs ? $this->formulaire($requete, 'signalement', self::saisie($requete), $erreurs, 422)
            : $this->rediriger($requete, $this->retour($requete), 'sco.signalements.messages.ajoute');
    }

    public function supprimerFourniture(Request $requete, string $code, string $id): Response
    {
        return $this->supprimer($requete, JourneeDepot::FOURNITURES, $code, $id, 'sco.fournitures.messages.supprimee');
    }

    public function supprimerSignalement(Request $requete, string $code, string $id): Response
    {
        return $this->supprimer($requete, JourneeDepot::SIGNALEMENTS, $code, $id, 'sco.signalements.messages.supprime');
    }

    private function supprimer(Request $requete, string $table, string $code, string $id, string $message): Response
    {
        [$i] = $this->inscription($requete, $code);
        $element = $this->journee->parId($table, (int) $id, (int) $i['id']) ?? throw HttpException::introuvable();
        $this->gestion->supprimer($table, $i, $element, $this->utilisateur($requete));

        return $this->rediriger($requete, self::retourSur($requete->post('retour', '/vie-scolaire')), $message);
    }

    /** @return array<string, mixed>|Response inscription visible, ou formulaire en erreur */
    private function inscriptionPostee(Request $requete, string $nature): array|Response
    {
        $code = (string) $requete->post('inscription', '');
        if (1 !== preg_match('/^[A-Za-z0-9]{10}$/', $code)) {
            return $this->formulaire($requete, $nature, self::saisie($requete), ['inscription' => 'sco.erreurs.requis'], 422);
        }

        return $this->inscription($requete, $code)[0];
    }

    /** @return array<string, string> */
    private function valeursInitiales(Request $requete): array
    {
        return ['jour' => (self::dateSaisie($requete->query('jour')) ?? new \DateTimeImmutable('tomorrow'))->format('Y-m-d'), 'inscription' => (string) $requete->query('inscription', '')];
    }

    private function retour(Request $requete): string
    {
        $jour = self::dateSaisie($requete->post('jour'));
        $aujourdhui = new \DateTimeImmutable('today');

        return match (true) {
            null === $jour => '/vie-scolaire',
            $jour == $aujourdhui => '/vie-scolaire/aujourdhui',
            $jour == $aujourdhui->modify('+1 day') => '/vie-scolaire/demain',
            default => '/vie-scolaire/semaine?date='.$jour->format('Y-m-d'),
        };
    }

    /**
     * @param array<string, mixed>  $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaire(Request $requete, string $nature, array $valeurs, array $erreurs, int $statut): Response
    {
        $inscriptions = [];
        foreach ($this->choixInscriptions($requete, self::dateSaisie($valeurs['jour'] ?? null)?->format('Y-m-d')) as $code => $libelle) {
            $inscriptions[] = ['valeur' => $code, 'libelle' => $libelle];
        }

        return $this->vues->reponse('@sco/journee/'.$nature.'.html.twig', ['valeurs' => $valeurs, 'erreurs' => $erreurs, 'inscriptions' => $inscriptions,
            'fournitures' => $this->listes->valeursActives(GestionInscriptions::FOURNITURES),
            'types' => array_map(static fn (TypeSignalement $t): array => ['valeur' => $t->value, 'libelle' => 'sco.signalements.types.'.$t->value], TypeSignalement::cases())], $requete, $statut);
    }
}
