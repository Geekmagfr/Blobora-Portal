<?php

declare(strict_types=1);

namespace Blobora\Modules\Famille\Http;

use Blobora\Core\Domain\Fichier\FichierRefuse;
use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Http\Controller\ControleurAbstrait;
use Blobora\Core\Http\Televersements;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;
use Blobora\Core\Kernel\Environnement;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\FichierService;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Famille\Domain\Palette;
use Blobora\Modules\Famille\Infrastructure\EnfantDepot;
use Blobora\Modules\Famille\Permissions;
use Blobora\Modules\Famille\Service\GestionEnfants;
use Blobora\Modules\Famille\Service\LiensEnfants;
use Blobora\Modules\Famille\Service\ReferentielFamille;

/**
 * Espace Famille (modules/famille/SPECIFICATION.md §4.1) : les enfants visibles,
 * leur fiche, l'ajout et la modification par un parent rattaché (ou un
 * gestionnaire), la photo et la corbeille. Un enfant non visible n'existe pas (404).
 *
 * @phpstan-import-type LigneEnfant from EnfantDepot
 */
final class EnfantsController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly Policy $policy,
        private readonly EnfantDepot $enfants,
        private readonly ReferentielFamille $referentiel,
        private readonly GestionEnfants $gestion,
        private readonly LiensEnfants $liens,
        private readonly UtilisateurDepot $utilisateurs,
        private readonly PhotoService $photos,
        private readonly FichierService $fichiers,
        private readonly Kernel $kernel,
    ) {
    }

    public function liste(Request $requete): Response
    {
        $moi = $this->utilisateur($requete);
        $archives = '1' === $requete->query('archives');
        $aujourdhui = new \DateTimeImmutable('today');
        $enfants = [];
        foreach ($this->referentiel->visibles($moi, $archives) as $e) {
            $enfants[] = ['id' => $e->id, 'prenom' => $e->prenom, 'couleur' => $e->couleur, 'photo' => $e->photo, 'actif' => $e->actif,
                'age' => $e->age($aujourdhui), 'rattaches' => $e->comptesRattaches, 'compte' => $e->compteEnfant];
        }

        return $this->vues->reponse('@famille/enfants/liste.html.twig', [
            'enfants' => $enfants,
            'archives' => $archives,
            'noms' => $this->noms(),
            'gestionnaire' => $this->gere($moi),
        ], $requete);
    }

    public function fiche(Request $requete, string $id): Response
    {
        $moi = $this->utilisateur($requete);
        $e = $this->visible($moi, (int) $id);
        $valeur = $this->referentiel->enfant($moi, $e['id']) ?? throw HttpException::introuvable();

        return $this->vues->reponse('@famille/enfants/fiche.html.twig', [
            'enfant' => $e,
            'photo' => $valeur->photo,
            'age' => $valeur->age(new \DateTimeImmutable('today')),
            'noms' => $this->noms(),
            'liens' => $this->liens->liens($e['id']),
            'utilisations' => $this->liens->utilisations($e['id']),
            'peut_modifier' => $this->referentiel->peutModifier($moi, $e),
        ], $requete);
    }

    public function nouveau(Request $requete): Response
    {
        $moi = $this->utilisateur($requete);
        $suggeree = Palette::suggerer($this->enfants->couleursUtilisees());

        return $this->formulaire($requete, null, ['couleur' => $suggeree, 'ordre' => '0', 'comptes' => $this->gere($moi) ? [] : [(string) $moi->id]], []);
    }

    public function creer(Request $requete): Response
    {
        $moi = $this->utilisateur($requete);
        [$id, $erreurs] = $this->gestion->enregistrer(null, $requete->toutPost(), $moi, $this->gere($moi));
        if ([] !== $erreurs || null === $id) {
            return $this->formulaire($requete, null, $requete->toutPost(), $erreurs, 422);
        }
        $erreurPhoto = $this->televerserPhoto($requete, $id);
        if (null !== $erreurPhoto) {
            return $this->rediriger($requete, '/famille/enfants/'.$id.'/modifier', $erreurPhoto[0], 'erreur', $erreurPhoto[1]);
        }

        return $this->rediriger($requete, '/famille/enfants/'.$id, 'famille.enfants.messages.cree');
    }

    public function edition(Request $requete, string $id): Response
    {
        $e = $this->modifiable($requete, (int) $id);

        return $this->formulaire($requete, $e, ['prenom' => $e['prenom'], 'date_naissance' => (string) $e['date_naissance'], 'couleur' => $e['couleur'], 'ordre' => (string) $e['ordre'],
            'actif' => $e['actif'] ? '1' : '', 'version' => (string) $e['version'], 'comptes' => array_map('strval', $e['rattaches'])], []);
    }

    public function enregistrer(Request $requete, string $id): Response
    {
        $moi = $this->utilisateur($requete);
        $e = $this->modifiable($requete, (int) $id);
        try {
            [, $erreurs] = $this->gestion->enregistrer($e['id'], $requete->toutPost(), $moi, $this->gere($moi));
        } catch (OperationRefusee $x) {
            $erreurs = ['general' => $x->cleMessage];
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $e, $requete->toutPost(), $erreurs, isset($erreurs['general']) ? 409 : 422);
        }
        $erreurPhoto = $this->televerserPhoto($requete, $e['id']);
        if (null !== $erreurPhoto) {
            return $this->rediriger($requete, '/famille/enfants/'.$e['id'].'/modifier', $erreurPhoto[0], 'erreur', $erreurPhoto[1]);
        }

        return $this->rediriger($requete, '/famille/enfants/'.$e['id'], 'famille.enfants.messages.enregistre');
    }

    public function retirerPhoto(Request $requete, string $id): Response
    {
        $e = $this->modifiable($requete, (int) $id);
        $this->gestion->retirerPhoto($e, $this->utilisateur($requete));

        return $this->rediriger($requete, '/famille/enfants/'.$e['id'].'/modifier', 'famille.enfants.messages.photo_retiree');
    }

    public function corbeille(Request $requete, string $id): Response
    {
        $e = $this->modifiable($requete, (int) $id);
        $version = $requete->post('version');
        try {
            $prenom = $this->gestion->mettreALaCorbeille($e['id'], \is_string($version) && ctype_digit($version) ? (int) $version : 0, $this->utilisateur($requete));
        } catch (OperationRefusee $x) {
            return $this->rediriger($requete, '/famille/enfants/'.$e['id'], $x->cleMessage, 'erreur', $x->parametres);
        }

        return $this->rediriger($requete, '/famille', 'famille.enfants.messages.corbeille', 'succes', ['prenom' => $prenom]);
    }

    public function photo(Request $requete, string $id): Response
    {
        return $this->servir($requete, (int) $id, false);
    }

    public function miniature(Request $requete, string $id): Response
    {
        return $this->servir($requete, (int) $id, true);
    }

    /** Photo de l'enfant, seulement pour un compte qui le voit ; jamais mise en cache partagé. */
    private function servir(Request $requete, int $id, bool $miniature): Response
    {
        $e = $this->visible($this->utilisateur($requete), $id);
        $uuid = $this->photos->principales(GestionEnfants::TYPE, [$e['id']])[$e['id']] ?? null;
        $fichier = null === $uuid ? null : $this->fichiers->parUuid($uuid);
        $contenu = null === $fichier ? false : @file_get_contents($this->fichiers->cheminAbsolu($fichier, $miniature));
        if (null === $fichier || false === $contenu) {
            throw HttpException::introuvable();
        }

        return (new Response($contenu, 200))
            ->avecEntete('Content-Type', $fichier->typeMime)
            ->avecEntete('Content-Length', (string) \strlen($contenu))
            ->avecEntete('Cache-Control', 'private, no-store');
    }

    /**
     * Photo choisie dans le formulaire (facultative) : remplace l'ancienne.
     *
     * @return array{0: string, 1: array<string, scalar>}|null message d'erreur
     */
    private function televerserPhoto(Request $requete, int $id): ?array
    {
        $choisis = Televersements::choisis($requete->fichiers(), ['photo'], 1);
        if ([] === $choisis) {
            return null;
        }
        $e = $this->enfants->parId($id) ?? throw HttpException::introuvable();
        try {
            $this->gestion->remplacerPhoto($e, $choisis[0], $this->utilisateur($requete), Environnement::Test !== $this->kernel->config()->environnement());
        } catch (FichierRefuse $x) {
            return [$x->cleMessage, $x->parametres];
        }

        return null;
    }

    private function gere(Utilisateur $compte): bool
    {
        return $this->policy->autorise($compte, Permissions::GERER);
    }

    /** @return LigneEnfant */
    private function visible(Utilisateur $compte, int $id): array
    {
        $e = $this->enfants->parId($id);
        if (null === $e || !$this->referentiel->voit($compte, $e)) {
            throw HttpException::introuvable();
        }

        return $e;
    }

    /** @return LigneEnfant enfant que ce compte peut modifier (404 s'il ne le voit pas, 403 sinon) */
    private function modifiable(Request $requete, int $id): array
    {
        $moi = $this->utilisateur($requete);
        $e = $this->visible($moi, $id);
        if (!$this->referentiel->peutModifier($moi, $e)) {
            throw HttpException::interdit();
        }

        return $e;
    }

    /** @return array<int, string> identifiant => nom affiché, pour tous les comptes (désactivés compris) */
    private function noms(): array
    {
        $noms = [];
        foreach ($this->utilisateurs->tous() as $u) {
            $noms[$u->id] = $u->nomAffiche;
        }

        return $noms;
    }

    /**
     * @param LigneEnfant|null $enfant
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaire(Request $requete, ?array $enfant, array $valeurs, array $erreurs, int $statut = 200): Response
    {
        $moi = $this->utilisateur($requete);
        $coches = \is_array($valeurs['comptes'] ?? null) ? array_map('strval', $valeurs['comptes']) : [];
        unset($valeurs['comptes'], $valeurs['_csrf']);
        $dejaRattaches = $enfant['rattaches'] ?? [];
        // Comptes proposés : actifs et non anonymisés, plus ceux déjà rattachés (un compte désactivé le reste).
        $comptes = [];
        foreach ($this->utilisateurs->tous() as $u) {
            if (!$u->estAnonymise() && ($u->actif || \in_array($u->id, $dejaRattaches, true))) {
                $comptes[$u->id] = ['nom' => $u->nomAffiche, 'actif' => $u->actif];
            }
        }
        $photo = null === $enfant ? null : ($this->photos->principales(GestionEnfants::TYPE, [$enfant['id']])[$enfant['id']] ?? null);

        return $this->vues->reponse('@famille/enfants/formulaire.html.twig', [
            'enfant' => $enfant,
            'valeurs' => array_map(static fn (mixed $x): string => \is_scalar($x) ? (string) $x : '', $valeurs),
            'comptes' => $comptes,
            'comptes_coches' => $coches,
            'moi' => $moi->id,
            'gestionnaire' => $this->gere($moi),
            'palette' => Palette::COULEURS,
            'erreurs' => $erreurs,
            'aujourdhui' => (new \DateTimeImmutable('today'))->format('Y-m-d'),
            'photo' => null !== $photo,
            'taille_max_mo' => $this->photos->tailleMaximumMo(),
            'utilisations' => null === $enfant ? [] : $this->liens->utilisations($enfant['id']),
        ], $requete, $statut);
    }
}
