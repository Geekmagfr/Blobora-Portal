<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Controller;

use PortailAsso\Core\Domain\Listes\Liste;
use PortailAsso\Core\Domain\Listes\ValeurListe;
use PortailAsso\Core\Infrastructure\Persistence\JournalLecteur;
use PortailAsso\Core\Infrastructure\Persistence\ListeDepot;
use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Module\ModuleRegistry;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\GestionListes;
use PortailAsso\Core\Service\OperationRefusee;

/**
 * Administration des listes de valeurs (permission core.liste.gerer, vérifiée
 * par le noyau). Seules les listes du noyau et des modules actifs sont visibles.
 */
final class ListesController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly ListeDepot $depot,
        private readonly GestionListes $gestion,
        private readonly ModuleRegistry $modules,
        private readonly JournalLecteur $journal,
    ) {
    }

    public function index(Request $requete): Response
    {
        $groupes = [];
        foreach ($this->depot->listes($this->composants()) as $liste) {
            $groupes[$liste->composant][] = ['liste' => $liste, 'nombre' => \count(array_filter($this->depot->valeurs($liste->id), static fn (ValeurListe $v): bool => $v->actif))];
        }

        return $this->vues->reponse('admin/listes/index.html.twig', ['groupes' => $groupes], $requete);
    }

    public function liste(Request $requete, string $code): Response
    {
        return $this->afficherListe($requete, $this->trouverListe($code));
    }

    public function ajouter(Request $requete, string $code): Response
    {
        $liste = $this->trouverListe($code);
        [$id, $erreurs] = $this->gestion->ajouter($liste, $requete->toutPost(), $this->utilisateur($requete));
        if (null === $id) {
            return $this->afficherListe($requete, $liste, $erreurs, $requete->toutPost(), 422);
        }

        return $this->rediriger($requete, $this->url($liste), 'core.listes.messages.ajoutee');
    }

    public function valeur(Request $requete, string $code, string $id): Response
    {
        $liste = $this->trouverListe($code);

        return $this->afficherValeur($requete, $liste, $this->trouverValeur($liste, $id));
    }

    public function modifier(Request $requete, string $code, string $id): Response
    {
        $liste = $this->trouverListe($code);
        $valeur = $this->trouverValeur($liste, $id);
        try {
            $erreurs = $this->gestion->modifier($liste, $valeur, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->afficherValeur($requete, $liste, $this->trouverValeur($liste, $id), ['general' => $e->cleMessage], [], 409);
        }
        if ([] !== $erreurs) {
            return $this->afficherValeur($requete, $liste, $valeur, $erreurs, $requete->toutPost(), 422);
        }

        return $this->rediriger($requete, $this->url($liste), 'core.listes.messages.modifiee');
    }

    public function desactiver(Request $requete, string $code, string $id): Response
    {
        return $this->action($requete, $code, $id, fn (Liste $l, ValeurListe $v) => $this->gestion->desactiver($l, $v, $this->utilisateur($requete)), 'core.listes.messages.desactivee');
    }

    public function reactiver(Request $requete, string $code, string $id): Response
    {
        return $this->action($requete, $code, $id, fn (Liste $l, ValeurListe $v) => $this->gestion->reactiver($l, $v, $this->utilisateur($requete)), 'core.listes.messages.reactivee');
    }

    public function monter(Request $requete, string $code, string $id): Response
    {
        return $this->action($requete, $code, $id, fn (Liste $l, ValeurListe $v) => $this->gestion->deplacer($l, $v, -1, $this->utilisateur($requete)), null, '#valeur-'.$id);
    }

    public function descendre(Request $requete, string $code, string $id): Response
    {
        return $this->action($requete, $code, $id, fn (Liste $l, ValeurListe $v) => $this->gestion->deplacer($l, $v, 1, $this->utilisateur($requete)), null, '#valeur-'.$id);
    }

    public function supprimer(Request $requete, string $code, string $id): Response
    {
        $liste = $this->trouverListe($code);
        $valeur = $this->trouverValeur($liste, $id);
        try {
            $this->gestion->supprimer($liste, $valeur, $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, $this->url($liste).'/valeurs/'.$valeur->id, $e->cleMessage, 'erreur');
        }

        return $this->rediriger($requete, $this->url($liste), 'core.listes.messages.supprimee');
    }

    public function fusionner(Request $requete, string $code, string $id): Response
    {
        $liste = $this->trouverListe($code);
        $source = $this->trouverValeur($liste, $id);
        $cible = $this->depot->valeur((int) $requete->post('cible'));
        try {
            $nombre = $this->gestion->fusionner($liste, $source, $cible, $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, $this->url($liste).'/valeurs/'.$source->id, $e->cleMessage, 'erreur');
        }

        return $this->rediriger($requete, $this->url($liste), 'core.listes.messages.fusionnee', 'succes', ['source' => $source->libelle, 'cible' => (string) $cible?->libelle, 'nombre' => $nombre]);
    }

    /** @param \Closure(Liste, ValeurListe): void $operation */
    private function action(Request $requete, string $code, string $id, \Closure $operation, ?string $message, string $ancre = ''): Response
    {
        $liste = $this->trouverListe($code);
        try {
            $operation($liste, $this->trouverValeur($liste, $id));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, $this->url($liste), $e->cleMessage, 'erreur');
        }

        return $this->rediriger($requete, $this->url($liste).$ancre, $message);
    }

    /** @return list<string> */
    private function composants(): array
    {
        return ['core', ...$this->modules->idsActifs()];
    }

    private function trouverListe(string $code): Liste
    {
        $liste = $this->depot->liste($code);
        if (null === $liste || !\in_array($liste->composant, $this->composants(), true)) {
            throw HttpException::introuvable();
        }

        return $liste;
    }

    private function trouverValeur(Liste $liste, string $id): ValeurListe
    {
        $valeur = $this->depot->valeur((int) $id);
        if (null === $valeur || $valeur->listeId !== $liste->id) {
            throw HttpException::introuvable();
        }

        return $valeur;
    }

    private function url(Liste $liste): string
    {
        return '/admin/listes/'.$liste->code;
    }

    /**
     * @param array<string, string> $erreurs
     * @param array<string, mixed> $saisie
     */
    private function afficherListe(Request $requete, Liste $liste, array $erreurs = [], array $saisie = [], int $statut = 200): Response
    {
        return $this->vues->reponse('admin/listes/liste.html.twig', [
            'liste' => $liste,
            'valeurs' => $this->depot->valeurs($liste->id),
            'erreurs' => $erreurs,
            'saisie' => ['libelle' => \is_string($saisie['libelle'] ?? null) ? $saisie['libelle'] : '', 'couleur' => \is_string($saisie['couleur'] ?? null) ? $saisie['couleur'] : ''],
        ], $requete, $statut);
    }

    /**
     * @param array<string, string> $erreurs
     * @param array<string, mixed> $saisie
     */
    private function afficherValeur(Request $requete, Liste $liste, ValeurListe $valeur, array $erreurs = [], array $saisie = [], int $statut = 200): Response
    {
        $valeurs = $this->depot->valeurs($liste->id);
        $parId = [];
        foreach ($valeurs as $v) {
            $parId[$v->id] = $v;
        }

        return $this->vues->reponse('admin/listes/valeur.html.twig', [
            'liste' => $liste,
            'valeur' => $valeur,
            'fusionnee_dans' => null === $valeur->fusionneDansId ? null : ($parId[$valeur->fusionneDansId] ?? null),
            'cibles' => array_values(array_filter($valeurs, static fn (ValeurListe $v): bool => $v->actif && $v->id !== $valeur->id)),
            'utilisations' => $this->gestion->utilisations($valeur),
            'saisie' => [
                'libelle' => \is_string($saisie['libelle'] ?? null) ? $saisie['libelle'] : $valeur->libelle,
                'couleur' => \is_string($saisie['couleur'] ?? null) ? $saisie['couleur'] : (string) $valeur->couleur,
                'version' => (string) $valeur->version,
            ],
            'erreurs' => $erreurs,
            'historique' => $this->journal->historique(GestionListes::TYPE, $valeur->id, 20),
        ], $requete, $statut);
    }
}
