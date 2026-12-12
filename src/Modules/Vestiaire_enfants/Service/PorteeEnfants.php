<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Service;

use Blobora\Core\Domain\Enfant\EnfantsInterface;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\ParametreDepot;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\EnfantDepot;

/**
 * Enfants vus par le compte de la requête (VDE-03, docs/specifications/reprise-enfants-vestiaire.md).
 *
 * Avant la fin de la reprise (`vestiaire_enfants.enfants_repris` à 0), le Vestiaire lit
 * encore ses propres enfants (colonne `enfant_id`) et tout compte voit tous les vêtements,
 * comme avant. Après, il lit les enfants du référentiel commun par EnfantsInterface
 * (colonne `enfant_ref`) et, sur décision d'Eric du 12/12/2026, un compte ne voit que
 * les vêtements des enfants qui lui sont visibles (les gestionnaires de Famille : tous).
 *
 * La portée est fixée pour la requête par PorteeEnfantsMiddleware (écrans, API) ou par
 * l'appelant (tuiles, recherche). Sans compte fixé (tâches, commandes, consultation
 * publique), aucun filtre : ces traitements ne montrent rien à un compte particulier.
 *
 * @phpstan-type EnfantVestiaire array{id: int, prenom: string, date_naissance: ?string, actif: bool}
 */
final class PorteeEnfants
{
    public const PARAMETRE = 'vestiaire_enfants.enfants_repris';

    private ?Utilisateur $compte = null;

    private ?bool $repris = null;

    /** @var array<int, EnfantVestiaire>|null */
    private ?array $enfants = null;

    public function __construct(
        private readonly ParametreDepot $parametres,
        private readonly EnfantsInterface $referentiel,
        private readonly EnfantDepot $anciens,
    ) {
    }

    /** @phpstan-impure la reprise peut basculer pendant la requête */
    public function repris(): bool
    {
        return $this->repris ??= '1' === (string) $this->parametres->lire(self::PARAMETRE, '0');
    }

    /** Après la bascule (même requête) : relire l'état et les enfants. */
    public function oublier(): void
    {
        $this->repris = null;
        $this->enfants = null;
    }

    /** Début de requête (ou de traitement pour un compte) : l'état de la reprise est relu. */
    public function fixer(?Utilisateur $compte): void
    {
        $this->compte = $compte;
        $this->oublier();
    }

    public function compte(): ?Utilisateur
    {
        return $this->compte;
    }

    /** Colonne du vêtement qui désigne l'enfant. */
    public function colonne(): string
    {
        return $this->repris() ? 'enfant_ref' : 'enfant_id';
    }

    /**
     * Condition SQL de visibilité sur la table des vêtements (alias donné). Les
     * identifiants sont des entiers issus du contrat : écrits tels quels.
     */
    public function condition(string $alias = 'v'): string
    {
        if (!$this->repris() || null === $this->compte) {
            return '1 = 1';
        }
        $ids = array_keys($this->enfants());

        return [] === $ids ? '0 = 1' : $alias.'.enfant_ref IN ('.implode(', ', array_map('intval', $ids)).')';
    }

    /**
     * Enfants proposés et affichés : avant la reprise, tous ceux du Vestiaire (hors corbeille) ;
     * après, ceux que le compte voit dans le référentiel (archivés compris).
     *
     * @return array<int, EnfantVestiaire> par identifiant, triés par prénom (actifs d'abord)
     */
    public function enfants(): array
    {
        if (null !== $this->enfants) {
            return $this->enfants;
        }
        $liste = [];
        if (!$this->repris()) {
            foreach ($this->anciens->tous() as $e) {
                $liste[$e['id']] = ['id' => $e['id'], 'prenom' => $e['prenom'], 'date_naissance' => $e['date_naissance'], 'actif' => $e['actif']];
            }
        } elseif (null !== $this->compte) {
            foreach ($this->referentiel->visibles($this->compte, true) as $e) {
                $liste[$e->id] = ['id' => $e->id, 'prenom' => $e->prenom, 'date_naissance' => $e->dateNaissance?->format('Y-m-d'), 'actif' => $e->actif];
            }
        }

        return $this->enfants = $liste;
    }

    /** @return EnfantVestiaire|null */
    public function enfant(int $id): ?array
    {
        return $this->enfants()[$id] ?? null;
    }

    /**
     * Enfants visibles dont le prénom contient ce mot (recherche après la reprise).
     *
     * @return list<int>
     */
    public function parPrenom(string $mot): array
    {
        $mot = mb_strtolower($mot);

        return array_values(array_map(static fn (array $e): int => $e['id'], array_filter($this->enfants(), static fn (array $e): bool => str_contains(mb_strtolower($e['prenom']), $mot))));
    }

    /**
     * Complète des lignes de vêtements (ou de prêts, de demandes) avec le prénom et la
     * date de naissance de l'enfant. Avant la reprise, la jointure SQL les a déjà donnés.
     *
     * @param list<array<mixed>> $lignes
     *
     * @return list<array<mixed>>
     */
    public function nommer(array $lignes): array
    {
        if (!$this->repris()) {
            return $lignes;
        }

        return array_map(fn (array $l): array => $this->nommerUne($l), $lignes);
    }

    /**
     * @param array<mixed> $ligne
     *
     * @return array<mixed>
     */
    public function nommerUne(array $ligne): array
    {
        if (!$this->repris() || !\array_key_exists('enfant_ref', $ligne)) {
            return $ligne;
        }
        $id = null === $ligne['enfant_ref'] ? 0 : (int) $ligne['enfant_ref'];
        $enfant = $this->enfant($id);
        $ligne['enfant_id'] = $id;
        // Sans compte fixé (tâche planifiée), le prénom n'est pas connu : chaîne vide.
        $ligne['enfant_prenom'] = $enfant['prenom'] ?? '';
        $ligne['enfant_naissance'] = $enfant['date_naissance'] ?? null;

        return $ligne;
    }
}
