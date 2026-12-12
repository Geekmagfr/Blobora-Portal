<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Http;

use Blobora\Core\Domain\Enfant\EnfantsInterface;
use Blobora\Core\Http\Controller\ControleurAbstrait;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Coffre_jouets\Domain\Palette;
use Blobora\Modules\Coffre_jouets\Infrastructure\CoffreDepot;
use Blobora\Modules\Coffre_jouets\Service\GestionCoffres;
use Blobora\Modules\Coffre_jouets\Service\GestionJouets;
use Blobora\Modules\Coffre_jouets\Service\GestionPrets;

/** Administration → Coffre à jouets (SPECIFICATION §4.1) : coffres et listes de valeurs. */
final class ReglagesController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly CoffreDepot $coffres,
        private readonly GestionCoffres $gestion,
        private readonly EnfantsInterface $enfants,
        private readonly Traducteur $traducteur,
        private readonly GestionPrets $prets,
    ) {
    }

    public function page(Request $requete): Response
    {
        return $this->afficher($requete, [], 200);
    }

    public function creerCoffre(Request $requete): Response
    {
        $erreurs = $this->gestion->creer($requete->toutPost(), $this->utilisateur($requete));
        if ([] !== $erreurs) {
            return $this->afficher($requete, $erreurs, 422);
        }

        return $this->rediriger($requete, '/admin/coffre-jouets', 'coffre_jouets.coffres.messages.cree');
    }

    public function modifierCoffre(Request $requete, string $id): Response
    {
        try {
            $erreurs = $this->gestion->modifier((int) $id, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/admin/coffre-jouets', $e->cleMessage, 'erreur', $e->parametres);
        }
        if ([] !== $erreurs) {
            $textes = array_map(fn (string $cle): string => $this->traducteur->t($cle), array_values(array_unique($erreurs)));

            return $this->rediriger($requete, '/admin/coffre-jouets#coffre-'.$id, 'coffre_jouets.coffres.erreurs.saisie', 'erreur', ['erreurs' => implode(' ', $textes)]);
        }

        return $this->rediriger($requete, '/admin/coffre-jouets#coffre-'.$id, 'coffre_jouets.coffres.messages.enregistre');
    }

    /** Durée proposée pour un prêt (SPECIFICATION §4.5), journalisée. */
    public function reglerPrets(Request $requete): Response
    {
        $erreurs = $this->prets->reglerDuree($requete->post('duree'), $this->utilisateur($requete));
        if ([] !== $erreurs) {
            return $this->afficher($requete, $erreurs, 422);
        }

        return $this->rediriger($requete, '/admin/coffre-jouets#prets', 'coffre_jouets.reglages_prets.enregistre');
    }

    /** @param array<string, string> $erreurs */
    private function afficher(Request $requete, array $erreurs, int $statut): Response
    {
        $coffres = $this->coffres->tous(true);
        $avecCoffre = array_filter(array_map(static fn (array $c): ?int => $c['actif'] ? $c['enfant_id'] : null, $coffres));
        $sansCoffre = [];
        foreach ($this->enfants->visibles($this->utilisateur($requete)) as $e) {
            if (!\in_array($e->id, $avecCoffre, true)) {
                $sansCoffre[] = ['id' => $e->id, 'prenom' => $e->prenom];
            }
        }

        return $this->vues->reponse('@coffre_jouets/admin/page.html.twig', [
            'coffres' => $coffres,
            'enfants' => $sansCoffre,
            'famille' => $this->enfants->disponible(),
            'palette' => Palette::COULEURS,
            'suggestion' => Palette::suggerer($this->coffres->couleursUtilisees()),
            'listes' => [...array_values(GestionJouets::LISTES), GestionJouets::LISTE_MOTIFS],
            'duree_pret' => $this->prets->duree(),
            'erreurs' => $erreurs,
            'valeurs' => array_map(static fn (mixed $x): string => \is_scalar($x) ? (string) $x : '', array_diff_key($requete->toutPost(), ['_csrf' => 1])),
        ], $requete, $statut);
    }
}
