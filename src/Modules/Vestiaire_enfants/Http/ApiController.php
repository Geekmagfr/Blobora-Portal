<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Http;

use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Vestiaire_enfants\Domain\ReglesPret;
use Blobora\Modules\Vestiaire_enfants\Domain\TypeRegroupement;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\RegroupementDepot;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\VetementDepot;
use Blobora\Modules\Vestiaire_enfants\Service\Foyers;
use Blobora\Modules\Vestiaire_enfants\Service\GestionPrets;
use Blobora\Modules\Vestiaire_enfants\Service\GestionVetements;

/** API en lecture du vestiaire des enfants, pour les comptes connectés (`/api/v1/vestiaire-enfants/vetements`, `/ensembles`, `/lots` ; Garde-Robe : `/api/v1/clothing`, `/sets`, `/lots`). */
final class ApiController
{
    public function __construct(
        private readonly VetementDepot $vetements,
        private readonly RegroupementDepot $regroupements,
        private readonly Foyers $foyers,
        private readonly PhotoService $photos,
    ) {
    }

    public function vetements(Request $requete): Response
    {
        $filtres = [];
        foreach (['q', 'enfant', 'categorie', 'taille', 'proprietaire', 'localisation', 'couleur', 'pret', 'ensemble', 'lot', 'statut'] as $cle) {
            $valeur = $requete->query($cle, '');
            $filtres[$cle] = \is_string($valeur) ? mb_substr(trim($valeur), 0, 100) : '';
        }
        $r = $this->vetements->rechercher($filtres, max(1, (int) $requete->query('page', '1')), GestionPrets::aujourdhui());

        return Response::json(['total' => $r['total'], 'page' => $r['page'], 'pages' => $r['pages'], 'vetements' => $this->enJson($r['elements'])])
            ->avecEntete('X-Total-Count', (string) $r['total'])->avecEntete('Cache-Control', 'private, no-store');
    }

    public function vetement(Request $requete, string $code): Response
    {
        $v = $this->vetements->parCode($code) ?? throw HttpException::introuvable();

        return Response::json($this->enJson([$v])[0])->avecEntete('Cache-Control', 'private, no-store');
    }

    public function regroupements(Request $requete, string $type): Response
    {
        $liste = $this->regroupements->liste(TypeRegroupement::depuisChemin($type), null);

        return Response::json(array_map(static fn (array $g): array => ['code' => (string) $g['code'], 'nom' => (string) $g['nom'], 'description' => $g['description'],
            'statut' => (string) $g['statut'], 'nombre' => (int) $g['nombre']], $liste))->avecEntete('Cache-Control', 'private, no-store');
    }

    public function regroupement(Request $requete, string $type, string $code): Response
    {
        $g = $this->regroupements->parCode($code, TypeRegroupement::depuisChemin($type)) ?? throw HttpException::introuvable();

        return Response::json(['code' => (string) $g['code'], 'nom' => (string) $g['nom'], 'description' => $g['description'], 'statut' => (string) $g['statut'],
            'vetements' => $this->enJson($this->vetements->duRegroupement((int) $g['id']))])->avecEntete('Cache-Control', 'private, no-store');
    }

    /**
     * @param list<array<string, mixed>> $vetements
     *
     * @return list<array<string, mixed>>
     */
    private function enJson(array $vetements): array
    {
        $photos = $this->photos->principales(GestionVetements::TYPE, array_map(static fn (array $v): int => (int) $v['id'], $vetements));

        return array_map(fn (array $v): array => [
            'code' => (string) $v['code'],
            'titre' => VetementDepot::titre($v),
            'nom' => $v['nom'],
            'statut' => (string) $v['statut'],
            'enfant' => (string) $v['enfant_prenom'],
            'categorie' => (string) $v['categorie'],
            'taille' => $v['taille'],
            'age' => $v['age'],
            'marque' => $v['marque'],
            'couleur' => $v['couleur'],
            'etat' => $v['etat'],
            'proprietaire' => $this->foyers->nom(null === $v['proprietaire_id'] ? null : (int) $v['proprietaire_id']),
            'localisation' => $this->foyers->nom(null === $v['localisation_id'] ? null : (int) $v['localisation_id']),
            'description' => $v['description'],
            'photo' => isset($photos[(int) $v['id']]) ? '/media/'.$photos[(int) $v['id']] : null,
            'miniature' => isset($photos[(int) $v['id']]) ? '/media/'.$photos[(int) $v['id']].'/miniature' : null,
            'prete' => null !== $v['pret_id'],
            'pret_en_retard' => null !== $v['pret_id'] && ReglesPret::enRetard('actif', $v['pret_retour_prevu'], $v['pret_signale_le'], GestionPrets::aujourdhui()),
            'retour_signale' => null !== $v['pret_signale_le'],
            'modifie_le' => (string) $v['modifie_le'],
        ], $vetements);
    }
}
