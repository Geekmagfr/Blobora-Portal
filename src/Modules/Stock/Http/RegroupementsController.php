<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Http;

use PortailAsso\Core\Http\AdresseAbsolue;
use PortailAsso\Core\Http\Controller\ControleurAbstrait;
use PortailAsso\Core\Infrastructure\Persistence\JournalLecteur;
use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Traducteur;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Modules\Stock\Domain\Disponibilite;
use PortailAsso\Modules\Stock\Domain\Regroupement\Regroupement;
use PortailAsso\Modules\Stock\Domain\Regroupement\TypeRegroupement;
use PortailAsso\Modules\Stock\Infrastructure\ObjetDepot;
use PortailAsso\Modules\Stock\Infrastructure\RegroupementDepot;
use PortailAsso\Modules\Stock\Service\Corbeille\CorbeilleRegroupements;
use PortailAsso\Modules\Stock\Service\GestionRegroupements;

/**
 * Ensembles et lots (SPECIFICATION.md §13) : liste, fiche avec QR code, création
 * et correction, ajout d'objets (codes saisis ou scannés), retrait, clôture,
 * planche d'étiquettes. Consultation : stock.regroupement.consulter ; le reste :
 * stock.regroupement.gerer (vérifiés par le noyau).
 */
final class RegroupementsController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly RegroupementDepot $regroupements,
        private readonly GestionRegroupements $gestion,
        private readonly ObjetDepot $objets,
        private readonly JournalLecteur $journal,
        private readonly AdresseAbsolue $adresses,
        private readonly Traducteur $traducteur,
        private readonly CorbeilleRegroupements $corbeille,
    ) {
    }

    public function liste(Request $requete): Response
    {
        $filtres = [];
        foreach (['type', 'statut', 'q'] as $nom) {
            $valeur = $requete->query($nom);
            $filtres[$nom] = \is_string($valeur) ? mb_substr(trim($valeur), 0, 100) : '';
        }
        $page = max(1, (int) (\is_string($requete->query('page')) ? $requete->query('page') : 1));
        [$lignes, $total] = $this->regroupements->rechercher($filtres, $page);

        return $this->vues->reponse('@stock/regroupements/liste.html.twig', [
            'lignes' => $lignes,
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / RegroupementDepot::PAR_PAGE)),
            'filtres' => $filtres,
        ], $requete);
    }

    public function nouveau(Request $requete): Response
    {
        return $this->formulaire($requete, $this->type($requete->query('type')), null, ['nom' => '', 'description' => ''], []);
    }

    public function creer(Request $requete): Response
    {
        $type = $this->type($requete->post('type'));
        [$r, $erreurs] = $this->gestion->creer($type, $requete->toutPost(), $this->utilisateur($requete));
        if (null === $r) {
            return $this->formulaire($requete, $type, null, $this->saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, '/regroupements/'.$r->code, 'stock.regroupements.messages.cree', 'succes', ['code' => $r->code]);
    }

    public function fiche(Request $requete, string $code): Response
    {
        return $this->afficher($requete, $this->trouver($code));
    }

    public function edition(Request $requete, string $code): Response
    {
        $r = $this->trouver($code);

        return $this->formulaire($requete, $r->type, $r, ['nom' => $r->nom, 'description' => (string) $r->description, 'version' => (string) $r->version], []);
    }

    public function enregistrer(Request $requete, string $code): Response
    {
        $r = $this->trouver($code);
        try {
            $erreurs = $this->gestion->modifier($r, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->formulaire($requete, $r->type, $r, $this->saisie($requete), ['general' => $e->cleMessage], 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $r->type, $r, $this->saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, '/regroupements/'.$r->code, 'stock.regroupements.messages.modifie');
    }

    public function ajouter(Request $requete, string $code): Response
    {
        $r = $this->trouver($code);
        try {
            [$ajoutes, $refus] = $this->gestion->ajouterObjets($r, $requete->post('codes'), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->afficher($requete, $r, ['general' => $e->cleMessage], 422, (string) (\is_string($requete->post('codes')) ? $requete->post('codes') : ''));
        }
        if ([] === $refus) {
            return $this->rediriger($requete, '/regroupements/'.$r->code.'#objets', 'stock.regroupements.messages.ajoutes', 'succes', ['nombre' => \count($ajoutes)]);
        }

        return $this->afficher($requete, $r, [], [] === $ajoutes ? 422 : 200, implode("\n", array_keys($refus)), $refus, $ajoutes);
    }

    /** Ajout depuis la fiche d'un objet : regroupement choisi dans la liste des regroupements actifs. */
    public function ajouterDepuisObjet(Request $requete, string $code): Response
    {
        $objet = $this->objets->parCode(strtoupper($code)) ?? throw HttpException::introuvable();
        $r = $this->regroupements->parId((int) (\is_scalar($requete->post('regroupement')) ? $requete->post('regroupement') : 0));
        if (null === $r) {
            return $this->rediriger($requete, '/objets/'.$objet->code.'#regroupements', 'stock.regroupements.erreurs.choisir', 'erreur');
        }
        try {
            [$ajoutes, $refus] = $this->gestion->ajouterObjets($r, $objet->code, $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/objets/'.$objet->code.'#regroupements', $e->cleMessage, 'erreur');
        }
        if ([] === $ajoutes) {
            [$cle, $parametres] = reset($refus) ?: ['stock.regroupements.erreurs.choisir', []];

            return $this->rediriger($requete, '/objets/'.$objet->code.'#regroupements', $cle, 'erreur', $parametres);
        }

        return $this->rediriger($requete, '/objets/'.$objet->code.'#regroupements', 'stock.regroupements.messages.ajoute_a', 'succes', ['code' => $r->code, 'nom' => $r->nom]);
    }

    public function retirer(Request $requete, string $code, string $objet): Response
    {
        $r = $this->trouver($code);
        $o = $this->objets->parCode(strtoupper($objet)) ?? throw HttpException::introuvable();
        try {
            $this->gestion->retirerObjet($r, $o, $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/regroupements/'.$r->code.'#objets', $e->cleMessage, 'erreur');
        }

        return $this->rediriger($requete, '/regroupements/'.$r->code.'#objets', 'stock.regroupements.messages.retire', 'succes', ['code' => $o->code]);
    }

    public function clore(Request $requete, string $code): Response
    {
        $r = $this->trouver($code);
        try {
            $this->gestion->clore($r, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/regroupements/'.$r->code, $e->cleMessage, 'erreur', $e->parametres);
        }

        return $this->rediriger($requete, '/regroupements/'.$r->code, 'stock.regroupements.messages.clos');
    }

    public function rouvrir(Request $requete, string $code): Response
    {
        $r = $this->trouver($code);
        try {
            $this->gestion->rouvrir($r, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/regroupements/'.$r->code, $e->cleMessage, 'erreur', $e->parametres);
        }

        return $this->rediriger($requete, '/regroupements/'.$r->code, 'stock.regroupements.messages.rouvert');
    }

    /** Mise à la corbeille (gestionnaire). Restauration : /corbeille. */
    public function corbeille(Request $requete, string $code): Response
    {
        $r = $this->trouver($code);
        try {
            $this->corbeille->mettre($r, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/regroupements/'.$r->code, $e->cleMessage, 'erreur');
        }

        return $this->rediriger($requete, '/regroupements', 'stock.corbeille.messages.regroupement', 'succes', ['code' => $r->code]);
    }

    /** Planche d'étiquettes : le regroupement, puis chacun de ses objets. */
    public function etiquettes(Request $requete, string $code): Response
    {
        $r = $this->trouver($code);
        $etiquettes = [['code' => $r->code, 'titre' => $r->nom, 'detail' => $this->traducteur->t('stock.regroupements.types.'.$r->type->value), 'adresse' => $this->adresses->pour($requete, '/regroupements/'.$r->code)]];
        if ('0' !== $requete->query('objets')) {
            foreach ($this->regroupements->objets($r->id) as $o) {
                $etiquettes[] = ['code' => $o['code'], 'titre' => $o['designation'], 'detail' => $o['categorie'], 'adresse' => $this->adresses->pour($requete, '/objets/'.$o['code'])];
            }
        }

        return $this->vues->reponse('@stock/etiquettes.html.twig', ['etiquettes' => $etiquettes, 'retour' => '/regroupements/'.$r->code, 'titre' => $r->code.' — '.$r->nom], $requete);
    }

    /** Étiquette d'un objet seul. */
    public function etiquetteObjet(Request $requete, string $code): Response
    {
        $objet = $this->objets->parCode(strtoupper($code)) ?? throw HttpException::introuvable();
        $nombre = max(1, min(48, (int) (\is_string($requete->query('nombre')) ? $requete->query('nombre') : 1)));
        $etiquette = ['code' => $objet->code, 'titre' => $objet->designation, 'detail' => '', 'adresse' => $this->adresses->pour($requete, '/objets/'.$objet->code)];

        return $this->vues->reponse('@stock/etiquettes.html.twig', ['etiquettes' => array_fill(0, $nombre, $etiquette), 'retour' => '/objets/'.$objet->code, 'titre' => $objet->code, 'nombre' => $nombre], $requete);
    }

    /**
     * @param array<string, string> $erreurs
     * @param array<string, array{0: string, 1: array<string, string>}> $refus
     * @param list<string> $ajoutes
     */
    private function afficher(Request $requete, Regroupement $r, array $erreurs = [], int $statut = 200, string $codes = '', array $refus = [], array $ajoutes = []): Response
    {
        $objets = $this->regroupements->objets($r->id);
        $disponibles = array_values(array_filter($objets, static fn (array $o): bool => Disponibilite::Disponible->value === $o['disponibilite']));

        return $this->vues->reponse('@stock/regroupements/fiche.html.twig', [
            'regroupement' => $r,
            'objets' => $objets,
            'disponibles' => \count($disponibles),
            'adresse' => $this->adresses->pour($requete, '/regroupements/'.$r->code),
            'erreurs' => $erreurs,
            'codes' => $codes,
            'refus' => $refus,
            'ajoutes' => $ajoutes,
            'historique' => $this->journal->historique(GestionRegroupements::TYPE, $r->id, 30),
        ], $requete, $statut);
    }

    /**
     * @param array<string, string> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaire(Request $requete, TypeRegroupement $type, ?Regroupement $r, array $valeurs, array $erreurs, int $statut = 200): Response
    {
        return $this->vues->reponse('@stock/regroupements/formulaire.html.twig', [
            'type' => $type,
            'regroupement' => $r,
            'valeurs' => $valeurs + ['nom' => '', 'description' => '', 'version' => (string) ($r->version ?? 0)],
            'erreurs' => $erreurs,
        ], $requete, $statut);
    }

    /** @return array<string, string> */
    private function saisie(Request $requete): array
    {
        $saisie = [];
        foreach (['nom', 'description', 'version'] as $champ) {
            $valeur = $requete->post($champ);
            $saisie[$champ] = \is_string($valeur) ? $valeur : '';
        }

        return $saisie;
    }

    private function type(mixed $valeur): TypeRegroupement
    {
        return TypeRegroupement::tryFrom(\is_string($valeur) ? $valeur : '') ?? TypeRegroupement::Lot;
    }

    private function trouver(string $code): Regroupement
    {
        return $this->regroupements->parCode($code) ?? throw HttpException::introuvable();
    }
}
