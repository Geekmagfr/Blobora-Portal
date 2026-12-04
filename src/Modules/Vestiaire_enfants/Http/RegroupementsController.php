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
use Blobora\Modules\Vestiaire_enfants\Domain\TypeRegroupement;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\RegroupementDepot;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\VetementDepot;
use Blobora\Modules\Vestiaire_enfants\Service\Foyers;
use Blobora\Modules\Vestiaire_enfants\Service\GestionPrets;
use Blobora\Modules\Vestiaire_enfants\Service\GestionRegroupements;

/** Ensembles et lots (SPECIFICATION §4.4) : même écran, paramétré par la sorte de regroupement. */
final class RegroupementsController extends ControleurVestiaire
{
    public function __construct(
        Foyers $foyers,
        Policy $policy,
        PhotoService $photos,
        private readonly Vues $vues,
        private readonly RegroupementDepot $regroupements,
        private readonly VetementDepot $vetements,
        private readonly GestionRegroupements $gestion,
        private readonly JournalLecteur $journal,
        private readonly AdresseAbsolue $adresse,
        private readonly Kernel $kernel,
    ) {
        parent::__construct($foyers, $policy, $photos);
    }

    public function liste(Request $requete): Response
    {
        $type = self::type($requete);
        $archives = '1' === $requete->query('archives');
        $liste = $this->regroupements->liste($type, $archives ? null : 'actif');

        return $this->vues->reponse('@vestiaire_enfants/regroupements/liste.html.twig', [
            'type' => $type->value,
            'regroupements' => $liste,
            'archives' => $archives,
            'miniatures' => $this->miniatures($liste, GestionRegroupements::TYPE),
        ], $requete);
    }

    public function nouveau(Request $requete): Response
    {
        return $this->formulaire($requete, self::type($requete), null, [], []);
    }

    public function creer(Request $requete): Response
    {
        $type = self::type($requete);
        [$code, $erreurs] = $this->gestion->creer($type, $requete->toutPost(), $this->utilisateur($requete));
        if (null === $code) {
            return $this->formulaire($requete, $type, null, $requete->toutPost(), $erreurs, 422);
        }
        $message = $this->photo($requete, $code);

        return $this->rediriger($requete, $type->chemin().'/'.$code, $message[0] ?? 'vestiaire_enfants.regroupements.messages.cree', null === $message ? 'succes' : 'erreur', $message[1] ?? []);
    }

    public function fiche(Request $requete, string $code): Response
    {
        $type = self::type($requete);
        $g = $this->regroupements->parCode($code, $type) ?? throw self::introuvable();
        $contenu = $this->vetements->duRegroupement((int) $g['id']);

        return $this->vues->reponse('@vestiaire_enfants/regroupements/fiche.html.twig', [
            'type' => $type->value,
            'g' => $g,
            'contenu' => $contenu,
            'disponibles' => \count(array_filter($contenu, static fn (array $v): bool => 'actif' === $v['statut'] && null === $v['pret_id'])),
            'miniatures' => $this->miniatures($contenu),
            'photo' => $this->miniatures([$g], GestionRegroupements::TYPE)[(int) $g['id']] ?? null,
            'evenements' => \array_slice($this->journal->historique(GestionRegroupements::TYPE, (int) $g['id']), 0, 20),
            'foyers' => $this->annuaire(),
            'aujourdhui' => GestionPrets::aujourdhui(),
            'lien' => $this->adresse->pour($requete, $type->court().'/'.$g['code']),
        ], $requete);
    }

    public function edition(Request $requete, string $code): Response
    {
        $type = self::type($requete);
        $g = $this->regroupements->parCode($code, $type) ?? throw self::introuvable();

        return $this->formulaire($requete, $type, $g, ['nom' => (string) $g['nom'], 'description' => (string) $g['description'], 'version' => (string) $g['version']], []);
    }

    public function enregistrer(Request $requete, string $code): Response
    {
        $type = self::type($requete);
        $g = $this->regroupements->parCode($code, $type) ?? throw self::introuvable();
        try {
            $erreurs = $this->gestion->modifier($g, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->formulaire($requete, $type, $g, $requete->toutPost(), ['general' => $e->cleMessage], 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $type, $g, $requete->toutPost(), $erreurs, 422);
        }
        $message = $this->photo($requete, $code);

        return $this->rediriger($requete, $type->chemin().'/'.$code, $message[0] ?? 'vestiaire_enfants.regroupements.messages.enregistre', null === $message ? 'succes' : 'erreur', $message[1] ?? []);
    }

    public function retirer(Request $requete, string $code): Response
    {
        $type = self::type($requete);
        $g = $this->regroupements->parCode($code, $type) ?? throw self::introuvable();
        $ids = array_map(static fn (array $v): int => (int) $v['id'], $this->vetements->parCodes(self::codes($requete)));
        $n = [] === $ids ? 0 : $this->gestion->retirer((int) $g['id'], $ids, $this->utilisateur($requete));

        return $this->rediriger($requete, $type->chemin().'/'.$code, 0 === $n ? 'vestiaire_enfants.regroupements.erreurs.aucun' : 'vestiaire_enfants.regroupements.messages.retires', 0 === $n ? 'erreur' : 'succes', ['nombre' => $n]);
    }

    public function archiver(Request $requete, string $code): Response
    {
        return $this->statut($requete, $code, true);
    }

    public function desarchiver(Request $requete, string $code): Response
    {
        return $this->statut($requete, $code, false);
    }

    public function deplacer(Request $requete, string $code): Response
    {
        $g = $this->regroupements->parCode($code, TypeRegroupement::Lot) ?? throw self::introuvable();
        $foyer = $requete->post('foyer');
        try {
            $r = $this->gestion->deplacer((int) $g['id'], \is_string($foyer) && ctype_digit($foyer) ? (int) $foyer : 0, $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/vestiaire-enfants/lots/'.$code, $e->cleMessage, 'erreur', $e->parametres);
        }

        return $this->rediriger($requete, '/vestiaire-enfants/lots/'.$code, $r['ignores'] > 0 ? 'vestiaire_enfants.regroupements.messages.deplaces_ignores' : 'vestiaire_enfants.regroupements.messages.deplaces', 'succes', $r);
    }

    /** Ranger la sélection dans un ensemble ou un lot, existant ou nouveau. */
    public function composer(Request $requete): Response
    {
        return $this->vues->reponse('@vestiaire_enfants/regroupements/composer.html.twig', $this->contexteComposer($requete, self::codes($requete), [], []), $requete);
    }

    public function rattacher(Request $requete): Response
    {
        $codes = self::codes($requete);
        $ids = array_map(static fn (array $v): int => (int) $v['id'], $this->vetements->parCodes($codes));
        $choix = \is_string($requete->post('regroupement')) ? (string) $requete->post('regroupement') : '';
        $auteur = $this->utilisateur($requete);
        try {
            if (str_starts_with($choix, 'nouveau:')) {
                $type = TypeRegroupement::tryFrom(substr($choix, 8)) ?? throw new OperationRefusee('vestiaire_enfants.regroupements.erreurs.choix');
                [$code, $erreurs] = $this->gestion->creer($type, ['nom' => $requete->post('nom'), 'description' => ''], $auteur);
                if (null === $code) {
                    return $this->vues->reponse('@vestiaire_enfants/regroupements/composer.html.twig', $this->contexteComposer($requete, $codes, $erreurs, $requete->toutPost()), $requete, 422);
                }
            } else {
                $code = $choix;
            }
            $g = $this->regroupements->parCode($code) ?? throw new OperationRefusee('vestiaire_enfants.regroupements.erreurs.choix');
            $r = $this->gestion->ajouter((int) $g['id'], $ids, $auteur);
        } catch (OperationRefusee $e) {
            return $this->vues->reponse('@vestiaire_enfants/regroupements/composer.html.twig', $this->contexteComposer($requete, $codes, ['general' => $e->cleMessage], $requete->toutPost(), $e->parametres), $requete, 409);
        }
        $type = TypeRegroupement::from((string) $g['type']);
        $deplaces = implode(', ', array_map(static fn (string $nom, int $n): string => $nom.' ('.$n.')', array_keys($r['deplaces']), $r['deplaces']));

        return $this->rediriger($requete, $type->chemin().'/'.$g['code'], [] === $r['deplaces'] ? 'vestiaire_enfants.regroupements.messages.ajoutes' : 'vestiaire_enfants.regroupements.messages.ajoutes_deplaces', 'succes',
            ['nombre' => $r['ajoutes'], 'deja' => $r['deja'], 'lots' => $deplaces]);
    }

    private function statut(Request $requete, string $code, bool $archive): Response
    {
        $type = self::type($requete);
        $g = $this->regroupements->parCode($code, $type) ?? throw self::introuvable();
        $this->gestion->archiver((int) $g['id'], $archive, $this->utilisateur($requete));

        return $this->rediriger($requete, $type->chemin().'/'.$code, $archive ? 'vestiaire_enfants.regroupements.messages.archive' : 'vestiaire_enfants.regroupements.messages.desarchive');
    }

    /** @return array{0: string, 1: array<string, scalar>}|null */
    private function photo(Request $requete, string $code): ?array
    {
        $fichiers = Televersements::choisis($requete->fichiers(), ['photo'], 1);
        $g = [] === $fichiers ? null : $this->regroupements->parCode($code);
        if (null === $g) {
            return null;
        }
        try {
            $this->gestion->remplacerPhoto($g, $fichiers[0], $this->utilisateur($requete), Environnement::Test !== $this->kernel->config()->environnement());
        } catch (FichierRefuse $e) {
            return [$e->cleMessage, $e->parametres];
        }

        return null;
    }

    /**
     * @param list<string> $codes
     * @param array<string, string> $erreurs
     * @param array<string, mixed> $saisie
     * @param array<string, scalar> $parametres
     *
     * @return array<string, mixed>
     */
    private function contexteComposer(Request $requete, array $codes, array $erreurs, array $saisie, array $parametres = []): array
    {
        $vetements = $this->vetements->parCodes($codes);

        return [
            'vetements' => $vetements,
            'miniatures' => $this->miniatures($vetements),
            'ensembles' => $this->regroupements->liste(TypeRegroupement::Ensemble),
            'lots' => $this->regroupements->liste(TypeRegroupement::Lot),
            'erreurs' => $erreurs,
            'parametres_erreur' => $parametres,
            'saisie' => array_map(static fn (mixed $x): string => \is_scalar($x) ? (string) $x : '', array_diff_key($saisie, ['v' => 1, '_csrf' => 1])),
            'preselection' => \is_string($requete->query('regroupement')) ? (string) $requete->query('regroupement') : '',
        ];
    }

    /**
     * @param array<string, mixed>|null $g
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaire(Request $requete, TypeRegroupement $type, ?array $g, array $valeurs, array $erreurs, int $statut = 200): Response
    {
        return $this->vues->reponse('@vestiaire_enfants/regroupements/formulaire.html.twig', [
            'type' => $type->value,
            'g' => $g,
            'valeurs' => array_map(static fn (mixed $x): string => \is_scalar($x) ? (string) $x : '', $valeurs),
            'erreurs' => $erreurs,
            'photo' => null === $g ? null : ($this->miniatures([$g], GestionRegroupements::TYPE)[(int) $g['id']] ?? null),
            'taille_max_mo' => $this->photos->tailleMaximumMo(),
        ], $requete, $statut);
    }

    private static function type(Request $requete): TypeRegroupement
    {
        return str_starts_with($requete->chemin(), '/vestiaire-enfants/lots') ? TypeRegroupement::Lot : TypeRegroupement::Ensemble;
    }
}
