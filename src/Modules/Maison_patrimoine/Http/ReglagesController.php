<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Http;

use Blobora\Core\Http\Controller\ControleurAbstrait;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Maison_patrimoine\Domain\Niveau;
use Blobora\Modules\Maison_patrimoine\Infrastructure\PieceDepot;
use Blobora\Modules\Maison_patrimoine\Service\ConflitDeVersion;
use Blobora\Modules\Maison_patrimoine\Service\GestionChantiers;
use Blobora\Modules\Maison_patrimoine\Service\GestionPieces;

/** Administration → Maison & Patrimoine (SPECIFICATION §4.1) : pièces et listes de valeurs. */
final class ReglagesController extends ControleurAbstrait
{
    private const URL = '/admin/maison-patrimoine';

    public function __construct(
        private readonly Vues $vues,
        private readonly PieceDepot $pieces,
        private readonly GestionPieces $gestion,
        private readonly Traducteur $traducteur,
    ) {
    }

    public function page(Request $requete): Response
    {
        return $this->afficher($requete, [], 200);
    }

    public function creer(Request $requete): Response
    {
        $erreurs = $this->gestion->creer($requete->toutPost(), $this->utilisateur($requete));
        if ([] !== $erreurs) {
            return $this->afficher($requete, $erreurs, 422);
        }

        return $this->rediriger($requete, self::URL, 'maison_patrimoine.pieces.messages.ajoutee');
    }

    public function courantes(Request $requete): Response
    {
        $nombre = $this->gestion->creerCourantes($requete->post('courantes'), $this->utilisateur($requete));

        return 0 === $nombre ? $this->rediriger($requete, self::URL, 'maison_patrimoine.pieces.erreurs.aucune', 'erreur')
            : $this->rediriger($requete, self::URL, 'maison_patrimoine.pieces.messages.ajoutees', 'succes', ['nombre' => $nombre]);
    }

    public function modifier(Request $requete, string $id): Response
    {
        try {
            $erreurs = $this->gestion->modifier((int) $id, $requete->toutPost(), $this->utilisateur($requete));
        } catch (ConflitDeVersion) {
            return $this->afficher($requete, ['general' => ConflitDeVersion::CLE], 409);
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, self::URL, $e->cleMessage, 'erreur', $e->parametres);
        }
        if ([] !== $erreurs) {
            $textes = array_map(fn (string $cle): string => $this->traducteur->t($cle), array_values(array_unique($erreurs)));

            return $this->rediriger($requete, self::URL.'#piece-'.$id, 'maison_patrimoine.pieces.erreurs.saisie', 'erreur', ['erreurs' => implode(' ', $textes)]);
        }

        return $this->rediriger($requete, self::URL.'#piece-'.$id, 'maison_patrimoine.pieces.messages.enregistree');
    }

    public function supprimer(Request $requete, string $id): Response
    {
        try {
            $this->gestion->supprimer((int) $id, $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, self::URL, $e->cleMessage, 'erreur', $e->parametres);
        }

        return $this->rediriger($requete, self::URL, 'maison_patrimoine.pieces.messages.supprimee');
    }

    /** @param array<string, string> $erreurs */
    private function afficher(Request $requete, array $erreurs, int $statut): Response
    {
        return $this->vues->reponse('@maison_patrimoine/admin/page.html.twig', [
            'pieces' => $this->pieces->toutes(true),
            'niveaux' => array_column(Niveau::cases(), 'value'),
            'courantes' => array_keys(GestionPieces::COURANTES),
            'liste_types' => GestionChantiers::LISTE_TYPES,
            'erreurs' => $erreurs,
            'valeurs' => 422 === $statut ? ['nom' => $requete->post('nom'), 'niveau' => $requete->post('niveau')] : [],
        ], $requete, $statut);
    }
}
