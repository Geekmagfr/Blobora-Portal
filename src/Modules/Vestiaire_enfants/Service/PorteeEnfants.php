<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Service;

use Blobora\Core\Domain\Enfant\EnfantsInterface;
use Blobora\Core\Domain\Securite\Utilisateur;

/**
 * Enfants vus par le compte de la requête (VDE-03, docs/specifications/reprise-enfants-vestiaire.md).
 *
 * Le Vestiaire lit les enfants du référentiel commun par EnfantsInterface (colonne
 * `enfant_ref` des vêtements) ; sur décision d'Eric du 12/12/2026, un compte ne voit que
 * les vêtements des enfants qui lui sont visibles (les gestionnaires de Famille : tous).
 * Les anciens enfants du Vestiaire ont disparu avec la migration de rétention 0004 (VDE-04).
 *
 * La portée est fixée pour la requête par PorteeEnfantsMiddleware (écrans, API) ou par
 * l'appelant (tuiles, recherche). Sans compte fixé (tâches, commandes, consultation
 * publique), aucun filtre : ces traitements ne montrent rien à un compte particulier.
 *
 * @phpstan-type EnfantVestiaire array{id: int, prenom: string, date_naissance: ?string, actif: bool}
 */
final class PorteeEnfants
{
    private ?Utilisateur $compte = null;

    /** @var array<int, EnfantVestiaire>|null */
    private ?array $enfants = null;

    public function __construct(private readonly EnfantsInterface $referentiel)
    {
    }

    /** Début de requête (ou de traitement pour un compte) : les enfants visibles sont relus. */
    public function fixer(?Utilisateur $compte): void
    {
        $this->compte = $compte;
        $this->enfants = null;
    }

    public function compte(): ?Utilisateur
    {
        return $this->compte;
    }

    /**
     * Condition SQL de visibilité sur la table des vêtements (alias donné). Les
     * identifiants sont des entiers issus du contrat : écrits tels quels.
     */
    public function condition(string $alias = 'v'): string
    {
        if (null === $this->compte) {
            return '1 = 1';
        }
        $ids = array_keys($this->enfants());

        return [] === $ids ? '0 = 1' : $alias.'.enfant_ref IN ('.implode(', ', array_map('intval', $ids)).')';
    }

    /**
     * Enfants proposés et affichés : ceux que le compte voit dans le référentiel (archivés
     * compris) ; aucun sans compte fixé.
     *
     * @return array<int, EnfantVestiaire> par identifiant, triés par prénom (actifs d'abord)
     */
    public function enfants(): array
    {
        if (null !== $this->enfants) {
            return $this->enfants;
        }
        $liste = [];
        if (null !== $this->compte) {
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
     * Enfants visibles dont le prénom contient ce mot (recherche).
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
     * date de naissance de l'enfant.
     *
     * @param list<array<mixed>> $lignes
     *
     * @return list<array<mixed>>
     */
    public function nommer(array $lignes): array
    {
        return array_map(fn (array $l): array => $this->nommerUne($l), $lignes);
    }

    /**
     * @param array<mixed> $ligne
     *
     * @return array<mixed>
     */
    public function nommerUne(array $ligne): array
    {
        if (!\array_key_exists('enfant_ref', $ligne)) {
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
