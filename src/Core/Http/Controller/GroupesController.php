<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Controller;

use PortailAsso\Core\Domain\Identite\Groupe;
use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Core\Infrastructure\Identite\GroupeDepot;
use PortailAsso\Core\Infrastructure\Persistence\UtilisateurDepot;
use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\Identite\GestionGroupes;
use PortailAsso\Core\Service\Identite\GroupesTransmis;

/** Paramètres → Groupes (administrateur, SPECIFICATION.md §17.2). */
final class GroupesController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly GroupeDepot $groupes,
        private readonly GestionGroupes $gestion,
        private readonly GroupesTransmis $transmis,
        private readonly UtilisateurDepot $utilisateurs,
    ) {
    }

    public function liste(Request $requete): Response
    {
        return $this->page($requete, null, [], 200);
    }

    public function prefixe(Request $requete): Response
    {
        $saisie = \is_string($requete->post('prefixe')) ? $requete->post('prefixe') : '';
        $erreurs = $this->gestion->enregistrerPrefixe($saisie, $this->utilisateur($requete));
        if ([] !== $erreurs) {
            return $this->page($requete, $saisie, $erreurs, 422);
        }

        return $this->rediriger($requete, '/admin/groupes', 'core.groupes.prefixe_enregistre');
    }

    public function nouveau(Request $requete): Response
    {
        return $this->formulaire($requete, null, ['nom' => '', 'description' => '', 'actif' => true, 'membres' => []], []);
    }

    public function creer(Request $requete): Response
    {
        $saisie = ['nom' => $requete->post('nom'), 'description' => $requete->post('description')];
        [$id, $erreurs] = $this->gestion->creer($saisie, $this->utilisateur($requete));
        if (null === $id) {
            return $this->formulaire($requete, null, $saisie + ['actif' => true, 'membres' => []], $erreurs, 422);
        }

        return $this->rediriger($requete, '/admin/groupes/'.$id, 'core.groupes.cree');
    }

    public function fiche(Request $requete, string $id): Response
    {
        $groupe = $this->trouver($id);

        return $this->formulaire($requete, $groupe, [
            'nom' => $groupe->nom,
            'description' => $groupe->description ?? '',
            'actif' => $groupe->actif,
            'version' => $groupe->version,
            'membres' => $this->groupes->membres($groupe->id),
        ], []);
    }

    public function modifier(Request $requete, string $id): Response
    {
        $groupe = $this->trouver($id);
        $membres = $requete->post('membres');
        $saisie = [
            'nom' => $requete->post('nom'),
            'description' => $requete->post('description'),
            'actif' => $requete->post('actif'),
            'version' => $requete->post('version'),
            'membres' => \is_array($membres) ? array_values($membres) : [],
        ];
        $erreurs = $this->gestion->modifier($groupe, $saisie, $this->utilisateur($requete));
        if ([] !== $erreurs) {
            $valeurs = ['actif' => '1' === $saisie['actif'], 'membres' => array_map('intval', array_filter($saisie['membres'], 'is_string')), 'version' => isset($erreurs['version']) ? $groupe->version : $saisie['version']] + $saisie;

            return $this->formulaire($requete, $groupe, $valeurs, $erreurs, isset($erreurs['version']) ? 409 : 422);
        }

        return $this->rediriger($requete, '/admin/groupes', 'core.groupes.enregistre');
    }

    /** @param array<string, string> $erreurs */
    private function page(Request $requete, ?string $prefixe, array $erreurs, int $statut): Response
    {
        $comptesParRole = [];
        foreach ($this->utilisateurs->tous() as $compte) {
            if ($compte->actif && !$compte->estAnonymise()) {
                foreach ($compte->role->rolesInclus() as $role) {
                    $comptesParRole[$role->value] = ($comptesParRole[$role->value] ?? 0) + 1;
                }
            }
        }
        $actuel = $this->transmis->prefixe();

        return $this->vues->reponse('admin/groupes/liste.html.twig', [
            'prefixe' => $prefixe ?? $actuel,
            'prefixe_actuel' => $actuel,
            'erreurs' => $erreurs,
            'roles' => array_map(fn (Role $r): array => ['nom' => $this->transmis->nomDuRole($r), 'membres' => $comptesParRole[$r->value] ?? 0], Role::cases()),
            'groupes' => $this->groupes->tous(),
        ], $requete, $statut);
    }

    /**
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaire(Request $requete, ?Groupe $groupe, array $valeurs, array $erreurs, int $statut = 200): Response
    {
        $comptes = array_values(array_filter($this->utilisateurs->tous(), static fn ($c): bool => $c->actif && !$c->estAnonymise()));
        usort($comptes, static fn ($a, $b): int => strcasecmp($a->nomAffiche, $b->nomAffiche));

        return $this->vues->reponse('admin/groupes/formulaire.html.twig', [
            'groupe' => $groupe,
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
            'comptes' => $comptes,
            'prefixe' => $this->transmis->prefixe(),
        ], $requete, $statut);
    }

    private function trouver(string $id): Groupe
    {
        return $this->groupes->parId((int) $id) ?? throw HttpException::introuvable();
    }
}
