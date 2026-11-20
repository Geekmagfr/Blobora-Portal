<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Http;

use PortailAsso\Core\Domain\Listes\ValeurListe;
use PortailAsso\Core\Http\Controller\ControleurAbstrait;
use PortailAsso\Core\Infrastructure\Persistence\JournalLecteur;
use PortailAsso\Core\Infrastructure\Persistence\ListeDepot;
use PortailAsso\Core\Infrastructure\Persistence\TiersDepot;
use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Modules\Stock\Domain\Lieu;
use PortailAsso\Modules\Stock\Infrastructure\LieuDepot;
use PortailAsso\Modules\Stock\Service\GestionReferentiels;

/** Lieux de stockage (permission stock.referentiel.gerer). */
final class LieuxController extends ControleurAbstrait
{
    private const CHAMPS = ['nom', 'type', 'adresse', 'commentaire', 'tiers', 'version'];

    public function __construct(
        private readonly Vues $vues,
        private readonly LieuDepot $lieux,
        private readonly ListeDepot $listes,
        private readonly GestionReferentiels $gestion,
        private readonly JournalLecteur $journal,
        private readonly TiersDepot $tiers,
    ) {
    }

    public function liste(Request $requete): Response
    {
        return $this->vues->reponse('@stock/lieux/liste.html.twig', [
            'lieux' => $this->lieux->tous(),
            'types' => $this->typesParId(),
        ], $requete);
    }

    public function nouveau(Request $requete): Response
    {
        return $this->formulaire($requete, null, ['nom' => '', 'type' => '', 'adresse' => '', 'commentaire' => '', 'tiers' => '', 'version' => ''], []);
    }

    public function creer(Request $requete): Response
    {
        [$id, $erreurs] = $this->gestion->creerLieu($requete->toutPost(), $this->utilisateur($requete));
        if (null === $id) {
            return $this->formulaire($requete, null, $this->saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, '/stock/lieux', 'stock.lieux.messages.cree');
    }

    public function fiche(Request $requete, string $id): Response
    {
        $lieu = $this->trouver($id);

        return $this->formulaire($requete, $lieu, self::valeurs($lieu), []);
    }

    public function modifier(Request $requete, string $id): Response
    {
        $lieu = $this->trouver($id);
        try {
            $erreurs = $this->gestion->modifierLieu($lieu, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            $relu = $this->trouver($id);

            return $this->formulaire($requete, $relu, ['version' => (string) $relu->version] + $this->saisie($requete), ['general' => $e->cleMessage], 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $lieu, $this->saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, '/stock/lieux', 'stock.lieux.messages.modifie');
    }

    public function desactiver(Request $requete, string $id): Response
    {
        $this->gestion->activerLieu($this->trouver($id), false, $this->utilisateur($requete));

        return $this->rediriger($requete, '/stock/lieux/'.$id, 'stock.lieux.messages.desactive');
    }

    public function reactiver(Request $requete, string $id): Response
    {
        $this->gestion->activerLieu($this->trouver($id), true, $this->utilisateur($requete));

        return $this->rediriger($requete, '/stock/lieux/'.$id, 'stock.lieux.messages.reactive');
    }

    public function supprimer(Request $requete, string $id): Response
    {
        try {
            $this->gestion->supprimerLieu($this->trouver($id), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/stock/lieux/'.$id, $e->cleMessage, 'erreur');
        }

        return $this->rediriger($requete, '/stock/lieux', 'stock.lieux.messages.supprime');
    }

    private function trouver(string $id): Lieu
    {
        return $this->lieux->parId((int) $id) ?? throw HttpException::introuvable();
    }

    /** @return array<int, ValeurListe> */
    private function typesParId(): array
    {
        $liste = $this->listes->liste(GestionReferentiels::LISTE_TYPES_LIEU);
        $types = [];
        foreach (null === $liste ? [] : $this->listes->valeurs($liste->id) as $type) {
            $types[$type->id] = $type;
        }

        return $types;
    }

    /** @return array<string, string> */
    private function saisie(Request $requete): array
    {
        $saisie = [];
        foreach (self::CHAMPS as $champ) {
            $valeur = $requete->post($champ);
            $saisie[$champ] = \is_string($valeur) ? $valeur : '';
        }

        return $saisie;
    }

    /** @return array<string, string> */
    private static function valeurs(Lieu $lieu): array
    {
        return ['nom' => $lieu->nom, 'type' => (string) $lieu->typeId, 'adresse' => (string) $lieu->adresse, 'commentaire' => (string) $lieu->commentaire, 'tiers' => (string) $lieu->tiersId, 'version' => (string) $lieu->version];
    }

    /**
     * @param array<string, string> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaire(Request $requete, ?Lieu $lieu, array $valeurs, array $erreurs, int $statut = 200): Response
    {
        $types = $this->typesParId();
        // Options : types actifs, plus le type actuel du lieu s'il a été désactivé depuis.
        $options = [];
        foreach ($types as $type) {
            if ($type->actif || (null !== $lieu && $type->id === $lieu->typeId)) {
                $options[] = ['valeur' => (string) $type->id, 'libelle' => $type->libelle];
            }
        }

        return $this->vues->reponse('@stock/lieux/formulaire.html.twig', [
            'lieu' => $lieu,
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
            'options_types' => $options,
            'options_tiers' => $this->tiers->choix($lieu?->tiersId),
            'utilisations' => null === $lieu ? 0 : $this->gestion->utilisationsLieu($lieu),
            'historique' => null === $lieu ? [] : $this->journal->historique(GestionReferentiels::LIEU, $lieu->id, 20),
        ], $requete, $statut);
    }
}
