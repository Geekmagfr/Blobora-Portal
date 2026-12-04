<?php

declare(strict_types=1);

namespace Blobora\Modules\Vetement\Service;

use Blobora\Core\Domain\Public\PublicationInterface;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Core\Service\ConsultationPublique;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Vetement\Domain\TypeRegroupement;
use Blobora\Modules\Vetement\Infrastructure\RegroupementDepot;
use Blobora\Modules\Vetement\Infrastructure\VetementDepot;

/**
 * Garde-robe en consultation publique (SPECIFICATION §4.6, ADR 0020) : l'administrateur
 * choisit ce qui est publié (vêtements, ensembles, lots), rien par défaut. Fiche
 * minimale : photo, nom ou catégorie, taille, couleur. Jamais l'enfant, la
 * localisation, le propriétaire, les prêts, l'historique ni la description ;
 * seulement les vêtements actifs.
 */
final class CataloguePublic implements PublicationInterface
{
    public const PUBLICATION = 'vetement.garde_robe';

    public const CHOIX = ['vetements', 'ensembles', 'lots'];

    public function __construct(
        private readonly ConsultationPublique $consultation,
        private readonly VetementDepot $vetements,
        private readonly RegroupementDepot $regroupements,
        private readonly PhotoService $photos,
        private readonly Traducteur $traducteur,
    ) {
    }

    public function code(): string
    {
        return self::PUBLICATION;
    }

    public function libelle(): string
    {
        return 'vetement.public.publication';
    }

    public function libelleChoix(): string
    {
        return 'vetement.public.contenus_publies';
    }

    public function choix(): array
    {
        $choix = [];
        foreach (self::CHOIX as $c) {
            $choix[$c] = $this->traducteur->t('vetement.public.choix.'.$c);
        }

        return $choix;
    }

    public function choixParDefaut(): array
    {
        return [];
    }

    public function nombrePublie(array $choix): int
    {
        $total = 0;
        if (\in_array('vetements', $choix, true)) {
            $total += $this->vetements->rechercher(['public' => true], 1, GestionPrets::aujourdhui(), 1)['total'];
        }
        foreach ([TypeRegroupement::Ensemble, TypeRegroupement::Lot] as $type) {
            if (\in_array($type->value.'s', $choix, true)) {
                $total += \count($this->regroupements->liste($type));
            }
        }

        return $total;
    }

    public function routeListe(): string
    {
        return 'vetement.public';
    }

    public function publie(string $contenu): bool
    {
        return \in_array($contenu, $this->consultation->choix(self::PUBLICATION, $this->choixParDefaut()), true);
    }

    /** @return array<string, bool> */
    public function contenus(): array
    {
        return ['vetements' => $this->publie('vetements'), 'ensembles' => $this->publie('ensembles'), 'lots' => $this->publie('lots')];
    }

    /**
     * Fiche minimale d'un vêtement actif.
     *
     * @param array<string, mixed> $v
     *
     * @return array{code: string, titre: string, taille: ?string, couleur: ?string, photo: ?string}
     */
    public function fiche(array $v): array
    {
        $photo = $this->photos->principales(GestionVetements::TYPE, [(int) $v['id']])[(int) $v['id']] ?? null;

        return ['code' => (string) $v['code'], 'titre' => VetementDepot::titre($v), 'taille' => null !== $v['taille'] ? (string) $v['taille'] : null,
            'couleur' => null !== $v['couleur'] ? (string) $v['couleur'] : null, 'photo' => $photo];
    }
}
