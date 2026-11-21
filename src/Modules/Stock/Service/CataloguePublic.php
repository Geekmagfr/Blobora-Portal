<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Service;

use PortailAsso\Core\Domain\Champ\DefinitionChamp;
use PortailAsso\Core\Domain\Fichier\Fichier;
use PortailAsso\Core\Http\AdresseAbsolue;
use PortailAsso\Core\Infrastructure\Persistence\ListeDepot;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Service\ChampsPersonnalises;
use PortailAsso\Core\Service\ConsultationPublique;
use PortailAsso\Core\Service\FichierService;
use PortailAsso\Core\Service\PhotoService;
use PortailAsso\Modules\Stock\Domain\Public\FichePublique;
use PortailAsso\Modules\Stock\Infrastructure\CataloguePublicDepot;
use PortailAsso\Modules\Stock\Infrastructure\CiblesChampsStock;

/**
 * Catalogue public des objets (SPECIFICATION.md §18) : pages `/public/objets`
 * et API `/api/v1/public/*`, mêmes règles pour les deux (ADR 0020).
 */
final class CataloguePublic
{
    public const PUBLICATION = 'stock.objets';

    public const LISTE_DESTINATIONS = 'stock.destination';

    /** Décision du 21/11/2026 : par défaut, Prêt et Vente (SPECIFICATION.md §18). */
    public const DESTINATIONS_PAR_DEFAUT = ['pret', 'vente'];

    /** @var ?list<DefinitionChamp> */
    private ?array $champsPublics = null;

    /** @var ?array<string, bool> */
    private ?array $systemesPublics = null;

    public function __construct(
        private readonly CataloguePublicDepot $depot,
        private readonly ConsultationPublique $consultation,
        private readonly ListeDepot $listes,
        private readonly ChampsPersonnalises $champs,
        private readonly CiblesChampsStock $cibles,
        private readonly PhotoService $photos,
        private readonly FichierService $fichiers,
        private readonly AdresseAbsolue $adresses,
    ) {
    }

    /** @return list<string> codes des destinations publiées */
    public function destinations(): array
    {
        return $this->consultation->choix(self::PUBLICATION, self::DESTINATIONS_PAR_DEFAUT);
    }

    /** @return array<string, string> destinations proposées à la publication : code => libellé */
    public function destinationsProposees(): array
    {
        $choix = [];
        foreach ($this->listes->valeursActives(self::LISTE_DESTINATIONS) as $v) {
            $choix[$v->code] = $v->libelle;
        }

        return $choix;
    }

    /**
     * @param array<string, string> $filtres
     *
     * @return array{0: list<array<string, mixed>>, 1: int} fiches publiques de la page, total
     */
    public function liste(Request $requete, array $filtres, int $page, int $parPage): array
    {
        [$lignes, $total] = $this->depot->liste($this->destinations(), $filtres, $page, $parPage);
        $principales = $this->photos->principales('stock.objet', array_map(static fn (array $l): int => (int) $l['id'], $lignes));
        $fiches = [];
        foreach ($lignes as $l) {
            $uuid = $principales[(int) $l['id']] ?? null;
            $fiches[] = $this->fiche($requete, $l, null === $uuid ? [] : [$uuid]);
        }

        return [$fiches, $total];
    }

    /** @return ?array<string, mixed> fiche publique complète (toutes les photos), ou null si l'objet n'est pas public */
    public function parCode(Request $requete, string $code): ?array
    {
        $ligne = $this->depot->parCode($this->destinations(), $code);
        if (null === $ligne) {
            return null;
        }
        $uuids = array_map(static fn ($p): string => $p->uuid, $this->photos->photos('stock.objet', (int) $ligne['id']));

        return $this->fiche($requete, $ligne, $uuids);
    }

    public function estPublie(string $code): bool
    {
        return $this->consultation->actif() && null !== $this->depot->parCode($this->destinations(), $code);
    }

    public function nombre(): int
    {
        return $this->depot->nombre($this->destinations());
    }

    /**
     * @param list<string> $destinations
     */
    public function nombrePour(array $destinations): int
    {
        return $this->depot->nombre($destinations);
    }

    /**
     * Valeurs des filtres de la liste publique.
     *
     * @return array{categories: list<array<string, mixed>>, tailles: list<string>, destinations: array<string, string>}
     */
    public function filtres(): array
    {
        $destinations = $this->destinations();
        $libelles = $this->destinationsProposees();

        return [
            'categories' => $this->depot->categories($destinations),
            'tailles' => $this->depot->tailles($destinations),
            'destinations' => array_intersect_key($libelles, array_flip($destinations)),
        ];
    }

    /** Fichier d'une photo d'un objet public, ou null (objet non public, photo d'une autre fiche). */
    public function photo(string $code, string $uuid): ?Fichier
    {
        $ligne = $this->depot->parCode($this->destinations(), $code);
        if (null === $ligne) {
            return null;
        }
        foreach ($this->photos->photos('stock.objet', (int) $ligne['id']) as $photo) {
            if ($photo->uuid === $uuid) {
                return $this->fichiers->parUuid($uuid);
            }
        }

        return null;
    }

    public function cheminFichier(Fichier $fichier, bool $miniature): string
    {
        return $this->fichiers->cheminAbsolu($fichier, $miniature);
    }

    /**
     * @param array<string, mixed> $ligne
     * @param list<string> $uuids
     *
     * @return array<string, mixed>
     */
    private function fiche(Request $requete, array $ligne, array $uuids): array
    {
        $this->champsPublics ??= $this->champs->publics($this->cibles->objets());
        $this->systemesPublics ??= $this->champs->systemesPublics($this->cibles->objets());
        $code = (string) $ligne['code'];
        $chemin = '/public/objets/'.rawurlencode($code);
        $caracteristiques = ChampsPersonnalises::valeursPubliques(
            $this->champsPublics,
            (int) $ligne['famille_id'],
            (int) $ligne['categorie_id'],
            ChampsPersonnalises::decoder($ligne['champs_perso'] ?? null),
        );
        $photos = array_map(fn (string $uuid): array => [
            'url' => $this->adresses->pour($requete, $chemin.'/photos/'.$uuid),
            'miniature' => $this->adresses->pour($requete, $chemin.'/photos/'.$uuid.'/miniature'),
        ], $uuids);

        return FichePublique::construire($ligne, $this->systemesPublics, $caracteristiques, $photos, $this->adresses->pour($requete, $chemin));
    }
}
