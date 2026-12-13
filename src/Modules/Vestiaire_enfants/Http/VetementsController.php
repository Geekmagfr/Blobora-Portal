<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Http;

use Blobora\Core\Domain\Fichier\FichierRefuse;
use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Http\AdresseAbsolue;
use Blobora\Core\Http\Televersements;
use Blobora\Core\Infrastructure\Persistence\JournalLecteur;
use Blobora\Core\Kernel\Environnement;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Vestiaire_enfants\Domain\Age;
use Blobora\Modules\Vestiaire_enfants\Domain\Listes;
use Blobora\Modules\Vestiaire_enfants\Domain\MotifArchivage;
use Blobora\Modules\Vestiaire_enfants\Domain\ReglesPret;
use Blobora\Modules\Vestiaire_enfants\Domain\TypeRegroupement;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\DemandeDepot;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\MouvementDepot;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\PretDepot;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\RegroupementDepot;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\ValeurDepot;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\VetementDepot;
use Blobora\Modules\Vestiaire_enfants\Service\Foyers;
use Blobora\Modules\Vestiaire_enfants\Service\GestionPrets;
use Blobora\Modules\Vestiaire_enfants\Service\GestionVetements;
use Blobora\Modules\Vestiaire_enfants\Service\PorteeEnfants;

/** Vêtements (SPECIFICATION §4.2) : liste et filtres, fiche, ajout, modification, perte, archivage, corbeille, historique. */
final class VetementsController extends ControleurVestiaire
{
    private const FILTRES = ['q', 'enfant', 'categorie', 'taille', 'proprietaire', 'localisation', 'couleur', 'pret', 'ensemble', 'lot', 'statut', 'ou'];

    public function __construct(
        Foyers $foyers,
        Policy $policy,
        PhotoService $photos,
        private readonly Vues $vues,
        private readonly VetementDepot $vetements,
        private readonly ValeurDepot $valeurs,
        private readonly PorteeEnfants $enfants,
        private readonly PretDepot $prets,
        private readonly RegroupementDepot $regroupements,
        private readonly DemandeDepot $demandes,
        private readonly MouvementDepot $mouvements,
        private readonly GestionVetements $gestion,
        private readonly JournalLecteur $journal,
        private readonly AdresseAbsolue $adresse,
        private readonly Kernel $kernel,
    ) {
        parent::__construct($foyers, $policy, $photos);
    }

    public function liste(Request $requete): Response
    {
        $filtres = [];
        foreach (self::FILTRES as $cle) {
            $valeur = $requete->query($cle, '');
            $filtres[$cle] = \is_string($valeur) ? mb_substr(trim($valeur), 0, 100) : '';
        }
        $foyer = $this->foyer($requete);
        $recherche = $filtres;
        if ('chez_moi' === $filtres['ou'] && null !== $foyer) {
            $recherche['localisation'] = (string) $foyer;
        } elseif ('ailleurs' === $filtres['ou'] && null !== $foyer) {
            $recherche['ailleurs'] = (string) $foyer;
        }
        $page = max(1, (int) $requete->query('page', '1'));
        $resultat = $this->vetements->rechercher($recherche, $page, GestionPrets::aujourdhui());
        $retenus = array_filter($filtres, static fn (string $v): bool => '' !== $v);

        return $this->vues->reponse('@vestiaire_enfants/vetements/liste.html.twig', [
            'filtres' => $filtres,
            'filtres_actifs' => \count(array_diff_key($retenus, ['q' => 1, 'statut' => 1])),
            'requete_filtres' => http_build_query($retenus),
            'lignes' => $resultat['elements'],
            'total' => $resultat['total'],
            'page' => $resultat['page'],
            'pages' => $resultat['pages'],
            'miniatures' => $this->miniatures($resultat['elements']),
            'aujourdhui' => GestionPrets::aujourdhui(),
            'foyer' => $foyer,
            'foyers' => $this->annuaire(),
            'enfants' => array_values($this->enfants->enfants()),
            'listes' => $this->listes(true),
            'ensembles' => $this->regroupements->liste(TypeRegroupement::Ensemble, null),
            'lots' => $this->regroupements->liste(TypeRegroupement::Lot, null),
            'corbeille' => $this->vetements->chiffres(GestionPrets::aujourdhui())['corbeille'],
        ], $requete);
    }

    public function nouveau(Request $requete): Response
    {
        $foyer = $this->foyer($requete);

        return $this->formulaire($requete, null, ['proprietaire_id' => null === $foyer ? '' : (string) $foyer], []);
    }

    public function creer(Request $requete): Response
    {
        $auteur = $this->utilisateur($requete);
        [$code, $erreurs] = $this->gestion->creer($requete->toutPost(), $auteur);
        if (null === $code) {
            return $this->formulaire($requete, null, $requete->toutPost(), $erreurs, 422);
        }
        $message = $this->photo($requete, $code);
        if (null !== $message) {
            return $this->rediriger($requete, '/vestiaire-enfants/vetements/'.$code.'/modifier', $message[0], 'erreur', $message[1]);
        }
        if ('1' === $requete->post('encore')) {
            return $this->rediriger($requete, '/vestiaire-enfants/vetements/nouveau', 'vestiaire_enfants.vetements.messages.cree_encore');
        }

        return $this->rediriger($requete, '/vestiaire-enfants/vetements/'.$code, 'vestiaire_enfants.vetements.messages.cree');
    }

    public function fiche(Request $requete, string $code): Response
    {
        $v = $this->vetements->parCode($code) ?? throw self::introuvable();
        $id = (int) $v['id'];
        $foyer = $this->foyer($requete);
        $superviseur = $this->superviseur($requete);
        $pret = null === $v['pret_id'] ? null : $this->prets->parId((int) $v['pret_id']);
        $peutValider = null !== $pret && ReglesPret::peutValider($foyer, null === $pret['proprietaire_id'] ? null : (int) $pret['proprietaire_id'], $superviseur);
        $prets = $this->prets->duVetement($id);
        $naissance = null === $v['enfant_naissance'] ? null : new \DateTimeImmutable((string) $v['enfant_naissance']);

        return $this->vues->reponse('@vestiaire_enfants/vetements/fiche.html.twig', [
            'v' => $v,
            'titre' => VetementDepot::titre($v),
            'photo' => $this->miniatures([$v])[$id] ?? null,
            'age_enfant' => Age::depuis($naissance, new \DateTimeImmutable('today')),
            'pret' => $pret,
            'en_retard' => null !== $pret && ReglesPret::enRetard('actif', $pret['retour_prevu'], $pret['retour_signale_le'], GestionPrets::aujourdhui()),
            'peut_valider' => $peutValider,
            'peut_signaler' => null !== $pret && ReglesPret::peutSignaler($foyer, (int) $pret['emprunteur_id'], $pret['retour_signale_le'], $peutValider),
            'dernier_pret' => $prets[0] ?? null,
            'prets' => $prets,
            'regroupements' => $this->regroupements->duVetement($id),
            'demandes' => $this->demandes->ouvertesDuVetement($id),
            'mouvements' => \array_slice($this->mouvements->duVetement($id), 0, 5),
            'foyer' => $foyer,
            'foyers' => $this->annuaire(),
            'motifs' => array_map(static fn (MotifArchivage $m): string => $m->value, MotifArchivage::cases()),
            'lien' => $this->adresse->pour($requete, '/ve/v/'.$v['code']),
            'ensembles_ouverts' => $this->regroupements->liste(TypeRegroupement::Ensemble),
            'lots_ouverts' => $this->regroupements->liste(TypeRegroupement::Lot),
        ], $requete);
    }

    public function historique(Request $requete, string $code): Response
    {
        $v = $this->vetements->parCode($code) ?? throw self::introuvable();

        return $this->vues->reponse('@vestiaire_enfants/vetements/historique.html.twig', [
            'v' => $v,
            'titre' => VetementDepot::titre($v),
            'mouvements' => $this->mouvements->duVetement((int) $v['id']),
            'evenements' => $this->journal->historique(GestionVetements::TYPE, (int) $v['id']),
            'foyers' => $this->annuaire(),
        ], $requete);
    }

    public function edition(Request $requete, string $code): Response
    {
        $v = $this->vetements->parCode($code) ?? throw self::introuvable();
        $valeurs = [];
        foreach (['nom', 'description', 'enfant_id', 'proprietaire_id', 'localisation_id', 'categorie_id', 'taille_id', 'age_id', 'marque_id', 'couleur_id', 'etat_id', 'version'] as $champ) {
            $valeurs[$champ] = null === $v[$champ] ? '' : (string) $v[$champ];
        }

        return $this->formulaire($requete, $v, $valeurs, []);
    }

    public function enregistrer(Request $requete, string $code): Response
    {
        $v = $this->vetements->parCode($code) ?? throw self::introuvable();
        try {
            $erreurs = $this->gestion->modifier($v, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->formulaire($requete, $v, $requete->toutPost(), ['general' => $e->cleMessage], 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $v, $requete->toutPost(), $erreurs, 422);
        }
        $message = $this->photo($requete, $code);
        if (null !== $message) {
            return $this->rediriger($requete, '/vestiaire-enfants/vetements/'.$code.'/modifier', $message[0], 'erreur', $message[1]);
        }

        return $this->rediriger($requete, '/vestiaire-enfants/vetements/'.$code, 'vestiaire_enfants.vetements.messages.enregistre');
    }

    public function retirerPhoto(Request $requete, string $code): Response
    {
        $v = $this->vetements->parCode($code) ?? throw self::introuvable();
        $this->gestion->retirerPhoto($v, $this->utilisateur($requete));

        return $this->rediriger($requete, '/vestiaire-enfants/vetements/'.$code.'/modifier', 'vestiaire_enfants.vetements.messages.photo_retiree');
    }

    public function perdu(Request $requete, string $code): Response
    {
        return $this->action($requete, $code, fn (array $v) => $this->gestion->declarerPerdu((int) $v['id'], self::texte($requete, 'commentaire'), $this->utilisateur($requete)), 'vestiaire_enfants.vetements.messages.perdu');
    }

    public function retrouve(Request $requete, string $code): Response
    {
        $foyer = $requete->post('foyer');

        return $this->action($requete, $code, fn (array $v) => $this->gestion->retrouve((int) $v['id'], \is_string($foyer) && ctype_digit($foyer) ? (int) $foyer : null, $this->utilisateur($requete)), 'vestiaire_enfants.vetements.messages.retrouve');
    }

    public function archiver(Request $requete, string $code): Response
    {
        $motif = $requete->post('motif');

        return $this->action($requete, $code, fn (array $v) => $this->gestion->archiver((int) $v['id'], \is_string($motif) ? $motif : '', self::texte($requete, 'commentaire'), $this->utilisateur($requete)), 'vestiaire_enfants.vetements.messages.archive');
    }

    public function desarchiver(Request $requete, string $code): Response
    {
        return $this->action($requete, $code, fn (array $v) => $this->gestion->desarchiver((int) $v['id'], $this->utilisateur($requete)), 'vestiaire_enfants.vetements.messages.desarchive');
    }

    public function corbeille(Request $requete, string $code): Response
    {
        $v = $this->vetements->parCode($code) ?? throw self::introuvable();
        try {
            $this->gestion->mettreALaCorbeille((int) $v['id'], $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/vestiaire-enfants/vetements/'.$code, $e->cleMessage, 'erreur', $e->parametres);
        }

        return $this->rediriger($requete, '/vestiaire-enfants/vetements', 'vestiaire_enfants.vetements.messages.corbeille', 'succes', ['titre' => VetementDepot::titre($v)]);
    }

    /** @param callable(array<string, mixed>): void $operation */
    private function action(Request $requete, string $code, callable $operation, string $message): Response
    {
        $v = $this->vetements->parCode($code) ?? throw self::introuvable();
        try {
            $operation($v);
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/vestiaire-enfants/vetements/'.$code, $e->cleMessage, 'erreur', $e->parametres);
        }

        return $this->rediriger($requete, '/vestiaire-enfants/vetements/'.$code, $message);
    }

    /**
     * Photo choisie dans le formulaire (facultative) : remplace l'ancienne.
     *
     * @return array{0: string, 1: array<string, scalar>}|null message d'erreur
     */
    private function photo(Request $requete, string $code): ?array
    {
        $fichiers = Televersements::choisis($requete->fichiers(), ['photo'], 1);
        if ([] === $fichiers) {
            return null;
        }
        $v = $this->vetements->parCode($code) ?? throw self::introuvable();
        try {
            $this->gestion->remplacerPhoto($v, $fichiers[0], $this->utilisateur($requete), Environnement::Test !== $this->kernel->config()->environnement());
        } catch (FichierRefuse $e) {
            return [$e->cleMessage, $e->parametres];
        }

        return null;
    }

    /**
     * @param array<string, mixed>|null $v
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaire(Request $requete, ?array $v, array $valeurs, array $erreurs, int $statut = 200): Response
    {
        unset($valeurs['_csrf']);

        return $this->vues->reponse('@vestiaire_enfants/vetements/formulaire.html.twig', [
            'v' => $v,
            'titre' => null === $v ? null : VetementDepot::titre($v),
            'valeurs' => array_map(static fn (mixed $x): string => \is_scalar($x) ? (string) $x : '', $valeurs),
            'erreurs' => $erreurs,
            'enfants' => array_values(array_filter($this->enfants->enfants(), static fn (array $e): bool => $e['actif'] || (int) ($v['enfant_id'] ?? 0) === $e['id'])),
            'foyers' => $this->annuaire(),
            'listes' => $this->listes(false, $v),
            'photo' => null === $v ? null : ($this->miniatures([$v])[(int) $v['id']] ?? null),
            'prete' => null !== $v && null !== $v['pret_id'],
            'taille_max_mo' => $this->photos->tailleMaximumMo(),
        ], $requete, $statut);
    }

    /**
     * Valeurs des listes (actives, plus celles de la fiche modifiée).
     *
     * @param array<string, mixed>|null $v
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function listes(bool $toutes, ?array $v = null): array
    {
        $listes = [];
        foreach (Listes::TYPES as $liste) {
            $listes[$liste] = array_values(array_filter($this->valeurs->deLaListe($liste), static fn (array $x): bool => $toutes || $x['actif'] || $x['id'] === (int) ($v[$liste.'_id'] ?? 0)));
        }

        return $listes;
    }
}
