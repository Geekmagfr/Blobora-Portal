<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Adherents\Http;

use PortailAsso\Core\Domain\Securite\Policy;
use PortailAsso\Core\Http\Controller\ControleurAbstrait;
use PortailAsso\Core\Infrastructure\Identite\GroupeDepot;
use PortailAsso\Core\Infrastructure\Persistence\TiersDepot;
use PortailAsso\Core\Kernel\Environnement;
use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Kernel;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\FichierService;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Modules\Adherents\Infrastructure\AnnuaireDepot;
use PortailAsso\Modules\Adherents\Permissions;
use PortailAsso\Modules\Adherents\Service\GestionAnnuaire;

/**
 * Annuaire des membres (§5) : grille, fiche agrandie, photo servie avec les
 * droits de l'annuaire, « Ma fiche », et fiche d'une personne sans compte
 * remplie par un gestionnaire qui a recueilli son accord.
 */
final class AnnuaireController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly AnnuaireDepot $annuaire,
        private readonly GestionAnnuaire $gestion,
        private readonly TiersDepot $tiers,
        private readonly GroupeDepot $groupes,
        private readonly FichierService $fichiers,
        private readonly Policy $policy,
        private readonly Kernel $kernel,
    ) {
    }

    public function grille(Request $requete): Response
    {
        $q = \is_string($requete->query('q')) ? mb_substr(trim($requete->query('q')), 0, 100) : '';
        $groupe = \is_string($requete->query('groupe')) && ctype_digit($requete->query('groupe')) ? (int) $requete->query('groupe') : 0;
        $membres = [];
        $groupesPresents = [];
        foreach ($this->annuaire->visibles(new \DateTimeImmutable('today'), $q) as $l) {
            $membre = $this->membre($l);
            foreach ($membre['groupes'] as $g) {
                $groupesPresents[$g['id']] = $g['nom'];
            }
            if (0 === $groupe || \in_array($groupe, array_column($membre['groupes'], 'id'), true)) {
                $membres[] = $membre;
            }
        }
        asort($groupesPresents);
        $moi = $this->tiers->parUtilisateur($this->utilisateur($requete)->id);

        return $this->vues->reponse('@adherents/annuaire/grille.html.twig', [
            'membres' => $membres,
            'q' => $q,
            'groupe' => $groupe,
            'groupes' => $groupesPresents,
            'ma_fiche' => null === $moi ? null : $this->annuaire->fiche($moi->id),
            'a_un_tiers' => null !== $moi,
        ], $requete);
    }

    public function fiche(Request $requete, string $id): Response
    {
        $tiersId = (int) $id;
        if (!$this->annuaire->estVisible($tiersId, new \DateTimeImmutable('today'))) {
            throw HttpException::introuvable();
        }
        foreach ($this->annuaire->visibles(new \DateTimeImmutable('today')) as $l) {
            if ($l['fiche']->tiersId === $tiersId) {
                return $this->vues->reponse('@adherents/annuaire/fiche.html.twig', ['m' => $this->membre($l)], $requete);
            }
        }
        throw HttpException::introuvable();
    }

    /** Photo d'annuaire : membres qui voient l'annuaire (fiche visible), la personne elle-même, ou un gestionnaire. */
    public function photo(Request $requete, string $id, string $taille = 'miniature'): Response
    {
        $tiersId = (int) $id;
        $utilisateur = $this->utilisateur($requete);
        $moi = $this->tiers->parUtilisateur($utilisateur->id);
        $permis = $this->annuaire->estVisible($tiersId, new \DateTimeImmutable('today'))
            || $moi?->id === $tiersId || $this->policy->autorise($utilisateur, Permissions::ANNUAIRE_GERER);
        $photo = $permis ? $this->gestion->photo($tiersId) : null;
        $fichier = null === $photo ? null : $this->fichiers->parUuid($photo->uuid);
        if (null === $fichier) {
            throw HttpException::introuvable();
        }
        $contenu = @file_get_contents($this->fichiers->cheminAbsolu($fichier, 'miniature' === $taille));
        if (false === $contenu) {
            throw HttpException::introuvable();
        }

        return (new Response($contenu, 200))
            ->avecEntete('Content-Type', $fichier->typeMime)
            ->avecEntete('Cache-Control', 'private, no-store');
    }

    public function photoGrande(Request $requete, string $id): Response
    {
        return $this->photo($requete, $id, 'originale');
    }

    public function maFiche(Request $requete): Response
    {
        $moi = $this->moi($requete);

        return $this->formulaire($requete, $moi, true, [], null);
    }

    public function enregistrerMaFiche(Request $requete): Response
    {
        $moi = $this->moi($requete);

        return $this->enregistrer($requete, $moi, true, '/annuaire/ma-fiche');
    }

    public function retirerMaFiche(Request $requete): Response
    {
        $this->gestion->retirer($this->moi($requete), $this->utilisateur($requete));

        return $this->rediriger($requete, '/annuaire', 'adherents.annuaire.messages.retiree');
    }

    public function ficheGeree(Request $requete, string $id): Response
    {
        return $this->formulaire($requete, $this->tiersExistant($id), false, [], null);
    }

    public function enregistrerFicheGeree(Request $requete, string $id): Response
    {
        return $this->enregistrer($requete, $this->tiersExistant($id), false, '/annuaire/personnes/'.$id);
    }

    public function retirerFicheGeree(Request $requete, string $id): Response
    {
        $this->gestion->retirer($this->tiersExistant($id), $this->utilisateur($requete));

        return $this->rediriger($requete, '/adherents/'.$id, 'adherents.annuaire.messages.retiree');
    }

    private function enregistrer(Request $requete, int $tiersId, bool $parSoi, string $page): Response
    {
        $fichiers = $requete->fichiers();
        $photo = \is_array($fichiers['photo'] ?? null) ? $fichiers['photo'] : null;
        try {
            $erreurs = $this->gestion->enregistrer($tiersId, $requete->toutPost(), $photo, $parSoi, $this->utilisateur($requete),
                Environnement::Test !== $this->kernel->config()->environnement());
        } catch (OperationRefusee $e) {
            return $this->formulaire($requete, $tiersId, $parSoi, ['general' => $e->cleMessage], $requete->toutPost(), 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $tiersId, $parSoi, $erreurs, $requete->toutPost(), 422);
        }

        return $this->rediriger($requete, $page, 'adherents.annuaire.messages.enregistree');
    }

    /**
     * @param array<string, string> $erreurs
     * @param array<string, mixed>|null $saisie
     */
    private function formulaire(Request $requete, int $tiersId, bool $parSoi, array $erreurs, ?array $saisie, int $statut = 200): Response
    {
        $fiche = $this->gestion->fiche($tiersId);
        $tiers = $this->tiers->parId($tiersId);
        $valeurs = null !== $saisie ? $saisie : (null === $fiche ? ['montrer_groupes' => '1', 'accord_le' => (new \DateTimeImmutable('today'))->format('Y-m-d')] : [
            'accord' => '1', 'accord_le' => $fiche->accordLe->format('Y-m-d'), 'accord_moyen' => $fiche->accordMoyen, 'texte' => $fiche->texte,
            'nom_abrege' => $fiche->nomAbrege ? '1' : '', 'montrer_groupes' => $fiche->montrerGroupes ? '1' : '',
            'montrer_email' => $fiche->montrerEmail ? '1' : '', 'montrer_telephone' => $fiche->montrerTelephone ? '1' : '', 'version' => (string) $fiche->version,
        ]);

        return $this->vues->reponse('@adherents/annuaire/formulaire.html.twig', [
            'tiers_id' => $tiersId,
            'nom' => $this->tiers->nomDe($tiersId),
            'email' => $tiers?->email,
            'telephone' => $tiers?->telephone,
            'fiche' => $fiche,
            'photo' => null !== $this->gestion->photo($tiersId),
            'par_soi' => $parSoi,
            'action' => $parSoi ? '/annuaire/ma-fiche' : '/annuaire/personnes/'.$tiersId,
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
            'visible' => $this->annuaire->estVisible($tiersId, new \DateTimeImmutable('today')),
            'aujourdhui' => (new \DateTimeImmutable('today'))->format('Y-m-d'),
        ], $requete, $statut);
    }

    private function moi(Request $requete): int
    {
        $moi = $this->tiers->parUtilisateur($this->utilisateur($requete)->id);
        if (null === $moi || $moi->estAnonymise()) {
            throw HttpException::introuvable('adherents.annuaire.erreurs.sans_tiers');
        }

        return $moi->id;
    }

    private function tiersExistant(string $id): int
    {
        $tiers = $this->tiers->parId((int) $id);
        if (null === $tiers || $tiers->estAnonymise()) {
            throw HttpException::introuvable();
        }

        return $tiers->id;
    }

    /**
     * @param array{fiche: \PortailAsso\Modules\Adherents\Domain\FicheAnnuaire, nom: string, prenom: ?string, email: ?string, telephone: ?string, utilisateur_id: ?int} $l
     *
     * @return array{id: int, nom: string, initiales: string, texte: ?string, email: ?string, telephone: ?string, groupes: list<array{id: int, nom: string}>, photo: bool}
     */
    private function membre(array $l): array
    {
        $f = $l['fiche'];
        $nom = $f->nomAffiche($l['nom'], $l['prenom']);
        $initiales = mb_strtoupper(mb_substr($l['prenom'] ?? $l['nom'], 0, 1).(null === $l['prenom'] ? '' : mb_substr($l['nom'], 0, 1)));

        return [
            'id' => $f->tiersId,
            'nom' => $nom,
            'initiales' => $initiales,
            'texte' => $f->texte,
            'email' => $f->montrerEmail ? $l['email'] : null,
            'telephone' => $f->montrerTelephone ? $l['telephone'] : null,
            'groupes' => $f->montrerGroupes && null !== $l['utilisateur_id'] ? $this->groupes->groupesActifsDe($l['utilisateur_id']) : [],
            'photo' => null !== $this->gestion->photo($f->tiersId),
        ];
    }
}
