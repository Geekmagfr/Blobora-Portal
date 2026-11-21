<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Controller;

use PortailAsso\Core\Domain\Public\PublicationInterface;
use PortailAsso\Core\Domain\Public\ReglesConsultationPublique;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Kernel;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\ConsultationPublique;
use PortailAsso\Core\Service\Publications;

/**
 * Réglages de la consultation publique (/admin/public, administrateur) et
 * santé de l'API publique (SPECIFICATION.md §18, ARCHITECTURE.md §9).
 */
final class ConsultationPubliqueController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly ConsultationPublique $consultation,
        private readonly Publications $publications,
    ) {
    }

    public function formulaire(Request $requete): Response
    {
        $choix = [];
        foreach ($this->publications->toutes() as $p) {
            $choix[$p->code()] = $this->consultation->choix($p->code(), $p->choixParDefaut());
        }

        return $this->afficher($requete, [
            'actif' => $this->consultation->actif(),
            'contact' => $this->consultation->texteContact(),
            'indexation' => $this->consultation->indexation(),
            'origines' => implode("\n", $this->consultation->origines()),
            'choix' => $choix,
        ], []);
    }

    public function enregistrer(Request $requete): Response
    {
        $actif = '1' === $requete->post('actif');
        $indexation = '1' === $requete->post('indexation');
        [$contact, $erreurContact] = ReglesConsultationPublique::contact(\is_string($requete->post('contact')) ? $requete->post('contact') : '');
        $saisieOrigines = \is_string($requete->post('origines')) ? $requete->post('origines') : '';
        [$origines, $erreurOrigines] = ReglesConsultationPublique::origines($saisieOrigines);
        $saisieChoix = \is_array($requete->post('choix')) ? $requete->post('choix') : [];
        $choix = [];
        foreach ($this->publications->toutes() as $p) {
            $choix[$p->code()] = ReglesConsultationPublique::choix($saisieChoix[$p->code()] ?? [], $p->choix());
        }

        $erreurs = array_filter(['contact' => $erreurContact, 'origines' => $erreurOrigines]);
        if ([] !== $erreurs) {
            return $this->afficher($requete, [
                'actif' => $actif, 'contact' => $contact, 'indexation' => $indexation, 'origines' => $saisieOrigines, 'choix' => $choix,
            ], $erreurs, 422);
        }
        $this->consultation->enregistrer($actif, $contact, $indexation, $origines, $choix, $this->utilisateur($requete));

        return $this->rediriger($requete, '/admin/public', 'core.public.enregistre');
    }

    /** GET /api/v1/public/sante : de quoi vérifier la connexion depuis le plugin WordPress. */
    public function sante(Request $requete): Response
    {
        return Response::json([
            'application' => 'portail-asso',
            'api' => 'v1',
            'version' => Kernel::VERSION,
            'publications' => array_map(static fn (PublicationInterface $p): string => $p->code(), $this->publications->toutes()),
        ]);
    }

    /**
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function afficher(Request $requete, array $valeurs, array $erreurs, int $statut = 200): Response
    {
        $publications = [];
        foreach ($this->publications->toutes() as $p) {
            $retenus = $valeurs['choix'][$p->code()] ?? [];
            $publications[] = [
                'code' => $p->code(),
                'libelle' => $p->libelle(),
                'libelle_choix' => $p->libelleChoix(),
                'choix' => $p->choix(),
                'retenus' => $retenus,
                'nombre' => $p->nombrePublie($retenus),
                'route' => $p->routeListe(),
            ];
        }

        return $this->vues->reponse('admin/public.html.twig', [
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
            'publications' => $publications,
            'origines_max' => ReglesConsultationPublique::ORIGINES_MAX,
            'contact_max' => ReglesConsultationPublique::CONTACT_MAX,
        ], $requete, $statut);
    }
}
