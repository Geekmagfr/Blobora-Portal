<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Http;

use Blobora\Core\Domain\Journal\Evenement;
use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Http\Televersements;
use Blobora\Core\Infrastructure\Persistence\JournalLecteur;
use Blobora\Core\Kernel\Environnement;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Maison_patrimoine\Domain\EtatSinistre;
use Blobora\Modules\Maison_patrimoine\Domain\Montant;
use Blobora\Modules\Maison_patrimoine\Domain\TypeSinistre;
use Blobora\Modules\Maison_patrimoine\Infrastructure\ChantierDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\PieceDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\SinistreDepot;
use Blobora\Modules\Maison_patrimoine\Permissions;
use Blobora\Modules\Maison_patrimoine\Service\ConflitDeVersion;
use Blobora\Modules\Maison_patrimoine\Service\GestionPhotos;
use Blobora\Modules\Maison_patrimoine\Service\GestionSinistres;

/**
 * Sinistres (SPECIFICATION §7) : liste et fiche avec `consulter` ; création avec `creer` ;
 * modification et photos avec `modifier` ; corbeille avec `corbeille` ; suivi d'assurance avec
 * `finances` (Module::routes). Sans `finances`, aucun montant, dossier ni expertise ne sort.
 */
final class SinistresController extends ControleurMaison
{
    private const URL = '/maison-patrimoine/sinistres';

    public function __construct(
        Policy $policy,
        ChantierDepot $chantiers,
        private readonly Vues $vues,
        private readonly Kernel $kernel,
        private readonly Traducteur $traducteur,
        private readonly SinistreDepot $sinistres,
        private readonly PieceDepot $pieces,
        private readonly GestionSinistres $gestion,
        private readonly Images $images,
        private readonly JournalLecteur $journal,
        private readonly PhotoService $photosService,
    ) {
        parent::__construct($policy, $chantiers);
    }

    public function liste(Request $requete): Response
    {
        return $this->vues->reponse('@maison_patrimoine/sinistres/liste.html.twig', [
            'sinistres' => array_map(fn (array $x): array => $x + ['pieces' => $this->sinistres->pieces((int) $x['id'])], $this->sinistres->tous()),
            'peut_creer' => $this->policy->autorise($this->utilisateur($requete), Permissions::CREER),
        ], $requete);
    }

    public function nouveau(Request $requete): Response
    {
        return $this->formulaire($requete, null, ['date' => (new \DateTimeImmutable('today'))->format('Y-m-d')], [], 200);
    }

    public function creer(Request $requete): Response
    {
        [$code, $erreurs] = $this->gestion->creer($requete->toutPost(), $this->utilisateur($requete));
        if (null === $code) {
            return $this->formulaire($requete, null, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, self::URL.'/'.$code.'#photos', 'maison_patrimoine.sinistres.messages.cree');
    }

    public function fiche(Request $requete, string $code): Response
    {
        return $this->afficher($requete, $this->trouver($code), [], 200);
    }

    public function edition(Request $requete, string $code): Response
    {
        $x = $this->trouver($code);
        $valeurs = ['type' => $x['type'], 'etat' => $x['etat'], 'date' => substr((string) $x['survenu_le'], 0, 10), 'heure' => substr((string) $x['survenu_le'], 11, 5),
            'circonstances' => $x['circonstances'], 'version' => (string) $x['version'], 'pieces' => array_map(static fn (array $p): string => (string) $p['id'], $this->sinistres->pieces((int) $x['id']))];

        return $this->formulaire($requete, $x, $valeurs, [], 200);
    }

    public function enregistrer(Request $requete, string $code): Response
    {
        $x = $this->trouver($code);
        try {
            $erreurs = $this->gestion->modifier($x, $requete->toutPost(), $this->utilisateur($requete));
        } catch (ConflitDeVersion) {
            return $this->formulaire($requete, $x, self::saisie($requete), ['general' => ConflitDeVersion::CLE], 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $x, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, self::URL.'/'.$code, 'maison_patrimoine.sinistres.messages.enregistre');
    }

    public function assurance(Request $requete, string $code): Response
    {
        $x = $this->trouver($code);
        try {
            $erreurs = $this->gestion->assurance($x, $requete->toutPost(), $this->utilisateur($requete));
        } catch (ConflitDeVersion) {
            return $this->afficher($requete, $x, ['assurance' => ConflitDeVersion::CLE], 409);
        }
        if ([] !== $erreurs) {
            return $this->afficher($requete, $x, $erreurs, 422, self::saisie($requete));
        }

        return $this->rediriger($requete, self::URL.'/'.$code.'#assurance', 'maison_patrimoine.sinistres.messages.assurance');
    }

    public function ajouterMontant(Request $requete, string $code): Response
    {
        $x = $this->trouver($code);
        $erreurs = self::surFiche(fn (): array => $this->gestion->ajouterMontant($x, $requete->toutPost(), $this->utilisateur($requete)));
        if ([] !== $erreurs) {
            return $this->afficher($requete, $x, $erreurs, 422, self::saisie($requete));
        }

        return $this->rediriger($requete, self::URL.'/'.$code.'#assurance', 'maison_patrimoine.sinistres.messages.montant');
    }

    public function supprimerMontant(Request $requete, string $code, string $id): Response
    {
        $x = $this->trouver($code);
        self::surFiche(fn () => $this->gestion->supprimerMontant($x, (int) $id, $this->utilisateur($requete)));

        return $this->rediriger($requete, self::URL.'/'.$code.'#assurance', 'maison_patrimoine.sinistres.messages.montant_retire');
    }

    public function corbeille(Request $requete, string $code): Response
    {
        $x = $this->trouver($code);
        try {
            $this->gestion->mettreALaCorbeille($x, $this->utilisateur($requete), $this->finances($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, self::URL.'/'.$code, $e->cleMessage, 'erreur');
        }

        return $this->rediriger($requete, self::URL, 'maison_patrimoine.sinistres.messages.corbeille');
    }

    public function ajouterPhotos(Request $requete, string $code): Response
    {
        $x = $this->trouver($code);
        $retour = self::URL.'/'.$code.'#photos';
        $fichiers = Televersements::choisis($requete->fichiers(), ['photos', 'photo'], GestionPhotos::PAR_ENVOI + 1);
        if ([] === $fichiers || \count($fichiers) > GestionPhotos::PAR_ENVOI) {
            return $this->afficher($requete, $x, ['photos' => 'maison_patrimoine.photos.erreurs.'.([] === $fichiers ? 'aucune' : 'trop')], 422);
        }
        try {
            [$nombre, $refus] = $this->gestion->ajouterPhotos($x, (string) ($requete->toutPost()['moment'] ?? ''), $fichiers, $this->utilisateur($requete),
                Environnement::Test !== $this->kernel->config()->environnement());
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, $retour, $e->cleMessage, 'erreur', $e->parametres);
        }
        if (null !== $refus) {
            return $this->rediriger($requete, $retour, 'maison_patrimoine.photos.erreurs.refus', 'erreur', ['nombre' => $nombre, 'raison' => $this->traducteur->t($refus->cleMessage, $refus->parametres)]);
        }

        return $this->rediriger($requete, $retour, 'maison_patrimoine.photos.messages.ajoutees', 'succes', ['nombre' => $nombre]);
    }

    public function supprimerPhoto(Request $requete, string $code, string $photo): Response
    {
        $x = $this->trouver($code);
        if (!$this->gestion->retirerPhoto($x, (int) $photo, $this->utilisateur($requete))) {
            throw HttpException::introuvable();
        }

        return $this->rediriger($requete, self::URL.'/'.$code.'#photos', 'maison_patrimoine.photos.messages.supprimee');
    }

    public function image(Request $requete, string $code, string $uuid): Response
    {
        return $this->images->servir($requete, array_merge(...array_values($this->gestion->photos($this->trouver($code)))), $uuid, false);
    }

    public function miniature(Request $requete, string $code, string $uuid): Response
    {
        return $this->images->servir($requete, array_merge(...array_values($this->gestion->photos($this->trouver($code)))), $uuid, true);
    }

    /**
     * @param array<string, mixed> $x
     * @param array<string, string> $erreurs
     * @param array<string, mixed> $valeurs saisie d'assurance ou de montant réaffichée
     */
    private function afficher(Request $requete, array $x, array $erreurs, int $statut, array $valeurs = []): Response
    {
        $u = $this->utilisateur($requete);
        $finances = $this->finances($requete);
        $suivi = $finances ? $this->gestion->suiviAssurance($x) : null;

        return $this->vues->reponse('@maison_patrimoine/sinistres/fiche.html.twig', [
            'x' => $x,
            'dossier' => $suivi['dossier'] ?? null,
            'pieces' => $this->sinistres->pieces((int) $x['id']),
            'photos' => $this->gestion->photos($x),
            'finances' => $finances,
            'montants' => null === $suivi ? [] : array_map(static fn (array $m): array => $m + ['affiche' => Montant::afficher($m['montant'])], $suivi['montants']),
            'bilan' => null === $suivi ? null : array_map(static fn (int $c): string => Montant::afficher($c), $suivi['bilan']),
            'reste_negatif' => null !== $suivi && $suivi['bilan']['reste'] < 0,
            'peut_modifier' => $this->policy->autorise($u, Permissions::MODIFIER),
            'peut_corbeille' => $this->policy->autorise($u, Permissions::CORBEILLE),
            'photos_max' => GestionSinistres::PHOTOS_MAX,
            'par_envoi' => GestionPhotos::PAR_ENVOI,
            'taille_max_mo' => $this->photosService->tailleMaximumMo(),
            'evenements' => $this->historique((int) $x['id'], $finances),
            'erreurs' => $erreurs,
            'valeurs' => $valeurs + ['date_montant' => (new \DateTimeImmutable('today'))->format('Y-m-d'), 'nature' => 'depense'],
        ], $requete, $statut);
    }

    /**
     * @param array<string, mixed>|null $x
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaire(Request $requete, ?array $x, array $valeurs, array $erreurs, int $statut): Response
    {
        return $this->vues->reponse('@maison_patrimoine/sinistres/formulaire.html.twig', [
            'x' => $x,
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
            'types' => array_map(static fn (TypeSinistre $t): array => ['valeur' => $t->value, 'libelle' => 'maison_patrimoine.sinistres.types.'.$t->value], TypeSinistre::cases()),
            'etats' => array_map(static fn (EtatSinistre $e): array => ['valeur' => $e->value, 'libelle' => 'maison_patrimoine.sinistres.etats.'.$e->value], EtatSinistre::cases()),
            'pieces' => array_values(array_filter($this->pieces->toutes(true), static fn (array $p): bool => (bool) $p['actif'] || \in_array((string) $p['id'], (array) ($valeurs['pieces'] ?? []), true))),
        ], $requete, $statut);
    }

    /** @return list<Evenement> */
    private function historique(int $id, bool $finances): array
    {
        $evenements = [];
        foreach ([GestionSinistres::TYPE, ...array_values(GestionSinistres::PHOTOS), ...($finances ? [GestionSinistres::TYPE_FINANCE] : [])] as $type) {
            $evenements = [...$evenements, ...$this->journal->historique($type, $id)];
        }
        usort($evenements, static fn (Evenement $a, Evenement $b): int => $b->le <=> $a->le);

        return $evenements;
    }

    /** @return array<string, mixed> */
    private function trouver(string $code): array
    {
        return $this->sinistres->parCode($code) ?? throw HttpException::introuvable();
    }
}
