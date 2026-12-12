<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Service;

use Blobora\Core\Domain\Public\PublicationInterface;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Core\Service\ConsultationPublique;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Coffre_jouets\Infrastructure\JouetDepot;

/**
 * Coffre à jouets en consultation publique (SPECIFICATION §4.8, ADR 0020) : désactivée par
 * défaut ; l'administrateur choisit dans la page du noyau de publier les jouets marqués
 * « Proposer au public ». Fiche minimale par liste blanche : photo principale, nom, catégorie,
 * état. Jamais de montant, coffre, enfant, proche, note, notice, historique ni prêt.
 */
final class CatalogueCoffre implements PublicationInterface
{
    public const PUBLICATION = 'coffre_jouets.coffre';

    public const CHOIX = ['proposes'];

    public function __construct(
        private readonly ConsultationPublique $consultation,
        private readonly JouetDepot $jouets,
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
        return 'coffre_jouets.public.publication';
    }

    public function libelleChoix(): string
    {
        return 'coffre_jouets.public.contenus_publies';
    }

    public function choix(): array
    {
        return ['proposes' => $this->traducteur->t('coffre_jouets.public.choix.proposes')];
    }

    public function choixParDefaut(): array
    {
        return [];
    }

    public function nombrePublie(array $choix): int
    {
        return \in_array('proposes', $choix, true) ? $this->jouets->nombrePublics() : 0;
    }

    public function routeListe(): string
    {
        return 'coffre_jouets.public';
    }

    /** Les jouets proposés sont-ils publiés (consultation publique du portail et réglage) ? */
    public function publie(): bool
    {
        return \in_array('proposes', $this->consultation->choix(self::PUBLICATION, $this->choixParDefaut()), true);
    }

    /**
     * Un jouet est visible du public s'il est proposé, en possession, hors corbeille et sans prêt.
     *
     * @param array<string, mixed>|null $j
     */
    public function visible(?array $j): bool
    {
        return null !== $j && $this->publie() && 1 === (int) $j['public'] && null === $j['sortie_type'] && null === $j['pret_id'] && null === $j['supprime_le'];
    }

    /**
     * Fiche publique : liste blanche de quatre informations.
     *
     * @param array<string, mixed> $j
     *
     * @return array{code: string, nom: string, categorie: ?string, etat: ?string, photo: bool}
     */
    public function fiche(array $j): array
    {
        $id = (int) $j['id'];

        return ['code' => (string) $j['code'], 'nom' => (string) $j['nom'], 'categorie' => null === $j['categorie'] ? null : (string) $j['categorie'],
            'etat' => null === $j['etat'] ? null : (string) $j['etat'], 'photo' => null !== ($this->photos->principales(GestionJouets::TYPE, [$id])[$id] ?? null)];
    }
}
