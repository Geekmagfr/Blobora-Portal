<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Http;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Http\Televersements;
use Blobora\Core\Infrastructure\Persistence\TiersDepot;
use Blobora\Core\Kernel\Environnement;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\FichierService;
use Blobora\Modules\Sco\Domain\RoleAdulte;
use Blobora\Modules\Sco\Domain\TypeRepere;
use Blobora\Modules\Sco\Infrastructure\AnneeDepot;
use Blobora\Modules\Sco\Infrastructure\InscriptionDepot;
use Blobora\Modules\Sco\Permissions;
use Blobora\Modules\Sco\Service\ConflitDeVersion;
use Blobora\Modules\Sco\Service\EnfantsSco;
use Blobora\Modules\Sco\Service\GestionPhotosClasse;

/**
 * Photos de classe et identification (SPECIFICATION §8). Une photo dont aucun enfant n'est visible du compte est introuvable (404) ;
 * son image n'est servie qu'ici, jamais en cache partagé.
 */
final class PhotosClasseController extends ControleurSco
{
    public function __construct(
        Vues $vues,
        EnfantsSco $enfants,
        InscriptionDepot $inscriptions,
        private readonly GestionPhotosClasse $gestion,
        private readonly AnneeDepot $annees,
        private readonly TiersDepot $tiers,
        private readonly FichierService $fichiers,
        private readonly Policy $policy,
        private readonly Kernel $kernel,
    ) {
        parent::__construct($vues, $enfants, $inscriptions);
    }

    /** Liste filtrable : enfant, année, établissement, personne identifiée, photos à identifier. */
    public function liste(Request $requete): Response
    {
        if (null !== ($invitation = $this->invitation($requete))) {
            return $invitation;
        }
        $compte = $this->utilisateur($requete);
        $filtres = ['enfant' => self::entier($requete->query('enfant')), 'annee' => self::entier($requete->query('annee')), 'etablissement' => self::entier($requete->query('etablissement')),
            'personne' => mb_substr(trim((string) $requete->query('personne', '')), 0, 60), 'a_identifier' => '1' === $requete->query('a_identifier')];
        $toutes = $this->gestion->photos($compte);
        $etablissements = [];
        foreach ($toutes as $p) {
            $etablissements += $p['etablissements'];
        }
        asort($etablissements);

        return $this->vues->reponse('@sco/photos_classe/liste.html.twig', ['photos' => $this->gestion->photos($compte, $filtres), 'filtres' => $filtres,
            'enfants' => $this->enfants->visibles($compte), 'annees' => $this->annees->toutes(), 'etablissements' => $etablissements, 'nombre_total' => \count($toutes),
            'peut_creer' => $this->policy->autorise($compte, Permissions::CREER)], $requete);
    }

    /** Modes : groupe (tous les repères), individu (?repere=), photo seule (?mode=photo). */
    public function fiche(Request $requete, string $code): Response
    {
        $compte = $this->utilisateur($requete);
        $p = $this->trouver($requete, $code);
        $mode = 'photo' === $requete->query('mode') ? 'photo' : 'groupe';
        $focus = self::entier($requete->query('repere'));
        if (null !== $focus) {
            $nommes = array_filter($p['reperes'], static fn (array $r): bool => (int) $r['id'] === $focus && '' !== $r['libelle']);
            $mode = [] === $nommes ? $mode : 'individu';
        }

        return $this->vues->reponse('@sco/photos_classe/fiche.html.twig', ['p' => $p, 'mode' => $mode, 'focus' => 'individu' === $mode ? $focus : null,
            'dimensions' => $this->dimensions($p), 'roles' => self::roles(),
            'peut_modifier' => $this->policy->autorise($compte, Permissions::MODIFIER), 'peut_corbeille' => $this->policy->autorise($compte, Permissions::CORBEILLE)], $requete);
    }

    public function nouvelle(Request $requete): Response
    {
        if (null !== ($invitation = $this->invitation($requete))) {
            return $invitation;
        }

        return $this->formulaire($requete, null, ['inscriptions' => array_filter([(string) $requete->query('inscription', '')])], [], 200);
    }

    public function creer(Request $requete): Response
    {
        $image = Televersements::choisis($requete->fichiers(), ['image'], 1)[0] ?? null;
        [$erreurs, $code] = $this->gestion->creer($this->utilisateur($requete), $requete->toutPost(), $image, $this->utilisateur($requete),
            Environnement::Test !== $this->kernel->config()->environnement());
        if (null === $code) {
            return $this->formulaire($requete, null, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, '/vie-scolaire/photos-classe/'.$code.'/reperes', 'sco.photos_classe.messages.ajoutee');
    }

    public function edition(Request $requete, string $code): Response
    {
        $p = $this->trouver($requete, $code);

        return $this->formulaire($requete, $p, ['titre' => (string) $p['titre'], 'jour' => (string) ($p['jour'] ?? ''), 'version' => (string) $p['version'],
            'inscriptions' => $p['inscriptions_codes']], [], 200);
    }

    public function enregistrer(Request $requete, string $code): Response
    {
        $p = $this->trouver($requete, $code);
        try {
            $erreurs = $this->gestion->modifier($this->utilisateur($requete), $p, $requete->toutPost(), $this->utilisateur($requete));
        } catch (ConflitDeVersion) {
            return $this->formulaire($requete, $p, self::saisie($requete), ['general' => ConflitDeVersion::CLE], 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $p, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, '/vie-scolaire/photos-classe/'.$code, 'sco.photos_classe.messages.enregistree');
    }

    public function corbeille(Request $requete, string $code): Response
    {
        $this->gestion->corbeille($this->trouver($requete, $code), $this->utilisateur($requete));

        return $this->rediriger($requete, '/vie-scolaire/photos-classe', 'sco.photos_classe.messages.corbeille');
    }

    /** Identification : poser, nommer, déplacer et retirer des repères. */
    public function reperes(Request $requete, string $code): Response
    {
        return $this->identification($requete, $this->trouver($requete, $code), [], [], null, 200);
    }

    public function ajouterRepere(Request $requete, string $code): Response
    {
        $p = $this->trouver($requete, $code);
        $erreurs = $this->gestion->ajouterRepere($this->utilisateur($requete), $p, $requete->toutPost(), $this->utilisateur($requete));
        if ([] !== $erreurs) {
            return $this->identification($requete, $p, self::saisie($requete), $erreurs, null, 422);
        }

        return $this->rediriger($requete, '/vie-scolaire/photos-classe/'.$code.'/reperes', 'sco.photos_classe.messages.repere_ajoute');
    }

    public function modifierRepere(Request $requete, string $code, string $id): Response
    {
        $p = $this->trouver($requete, $code);
        $r = self::repere($p, (int) $id);
        try {
            $erreurs = $this->gestion->modifierRepere($this->utilisateur($requete), $p, $r, $requete->toutPost(), $this->utilisateur($requete));
        } catch (ConflitDeVersion) {
            return $this->identification($requete, $p, self::saisie($requete), ['general' => ConflitDeVersion::CLE], (int) $r['id'], 409);
        }
        if ([] !== $erreurs) {
            return $this->identification($requete, $p, self::saisie($requete), $erreurs, (int) $r['id'], 422);
        }

        return $this->rediriger($requete, '/vie-scolaire/photos-classe/'.$code.'/reperes', 'sco.photos_classe.messages.repere_enregistre');
    }

    public function retirerRepere(Request $requete, string $code, string $id): Response
    {
        $p = $this->trouver($requete, $code);
        $this->gestion->retirerRepere($p, self::repere($p, (int) $id), $this->utilisateur($requete));

        return $this->rediriger($requete, '/vie-scolaire/photos-classe/'.$code.'/reperes', 'sco.photos_classe.messages.repere_retire');
    }

    public function image(Request $requete, string $code): Response
    {
        return $this->servir($requete, $code, false);
    }

    public function miniature(Request $requete, string $code): Response
    {
        return $this->servir($requete, $code, true);
    }

    private function servir(Request $requete, string $code, bool $miniature): Response
    {
        $photo = $this->gestion->image($this->trouver($requete, $code));
        $fichier = null === $photo ? null : $this->fichiers->parUuid($photo->uuid);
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
     * @param array<string, mixed> $p
     * @param array<string, mixed> $valeurs saisie du formulaire en erreur
     * @param array<string, string> $erreurs
     */
    private function identification(Request $requete, array $p, array $valeurs, array $erreurs, ?int $enErreur, int $statut): Response
    {
        $compte = $this->utilisateur($requete);
        $enfants = [];
        foreach ($this->enfants->visibles($compte) as $e) {
            $enfants[] = ['valeur' => (string) $e->id, 'libelle' => $e->prenom];
        }

        return $this->vues->reponse('@sco/photos_classe/reperes.html.twig', ['p' => $p, 'dimensions' => $this->dimensions($p), 'valeurs' => $valeurs, 'erreurs' => $erreurs,
            'en_erreur' => $enErreur, 'types' => TypeRepere::cases(), 'roles' => self::roles(), 'enfants' => $enfants, 'enseignants' => $this->tiers->choix(),
            'enfant_conserve' => GestionPhotosClasse::ENFANT_CONSERVE], $requete, $statut);
    }

    /**
     * @param array<string, mixed>|null $p
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaire(Request $requete, ?array $p, array $valeurs, array $erreurs, int $statut): Response
    {
        return $this->vues->reponse('@sco/photos_classe/formulaire.html.twig', ['p' => $p, 'valeurs' => $valeurs, 'erreurs' => $erreurs,
            'choix' => $this->gestion->choixInscriptions($this->utilisateur($requete)), 'taille_max' => $this->fichiers->tailleMaximumMo()], $requete, $statut);
    }

    /**
     * Largeur et hauteur de l'image : le calque des repères en reprend les proportions.
     *
     * @param array<string, mixed> $p
     *
     * @return array{largeur: int, hauteur: int}
     */
    private function dimensions(array $p): array
    {
        $uuid = $p['image'] ?? null;
        $fichier = \is_string($uuid) ? $this->fichiers->parUuid($uuid) : null;

        return ['largeur' => $fichier->largeur ?? 1000, 'hauteur' => $fichier->hauteur ?? 750];
    }

    /** @return array<string, mixed> */
    private function trouver(Request $requete, string $code): array
    {
        return $this->gestion->photo($this->utilisateur($requete), $code) ?? throw HttpException::introuvable();
    }

    /**
     * @param array<string, mixed> $p
     *
     * @return array<string, mixed>
     */
    private static function repere(array $p, int $id): array
    {
        foreach ($p['reperes'] as $r) {
            if ((int) $r['id'] === $id) {
                return $r;
            }
        }

        throw HttpException::introuvable();
    }

    /** @return list<string> */
    private static function roles(): array
    {
        return array_map(static fn (RoleAdulte $r): string => $r->value, RoleAdulte::cases());
    }

    private static function entier(mixed $valeur): ?int
    {
        return \is_string($valeur) && ctype_digit($valeur) ? (int) $valeur : null;
    }
}
