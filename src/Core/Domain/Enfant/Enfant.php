<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Enfant;

/**
 * Enfant du référentiel commun, tel que le contrat le donne aux modules
 * (docs/specifications/referentiel-enfants.md §3.1, ADR 0056). Valeur en
 * lecture seule : on la modifie dans les écrans du module qui fournit le référentiel.
 */
final class Enfant
{
    /**
     * @param list<int> $comptesRattaches comptes du portail rattachés à l'enfant
     * @param ?string $photo adresse de la miniature, servie seulement aux comptes qui voient l'enfant, ou null
     */
    public function __construct(
        public readonly int $id,
        public readonly string $prenom,
        public readonly ?\DateTimeImmutable $dateNaissance,
        public readonly string $couleur,
        public readonly bool $actif,
        public readonly bool $demo,
        public readonly ?string $photo,
        public readonly array $comptesRattaches,
        public readonly ?int $compteEnfant,
    ) {
    }

    /**
     * Âge à la date donnée (règle du Vestiaire) : en années à partir de 2 ans,
     * sinon en mois, sinon en jours ; null sans date de naissance ou si elle est
     * future. Rendu par `t(age[0], {nombre: age[1]})` : « 8 mois », « 2 ans ».
     *
     * @return array{0: string, 1: int}|null clé de traduction, nombre
     */
    public function age(\DateTimeImmutable $le): ?array
    {
        if (null === $this->dateNaissance || $this->dateNaissance > $le) {
            return null;
        }
        $ecart = $this->dateNaissance->diff($le);
        if ($ecart->y >= 2) {
            return ['core.dates.age.ans', $ecart->y];
        }
        $mois = $ecart->y * 12 + $ecart->m;

        return $mois >= 1 ? ['core.dates.age.mois', $mois] : ['core.dates.age.jours', (int) $ecart->d];
    }

    public function estRattache(int $utilisateurId): bool
    {
        return \in_array($utilisateurId, $this->comptesRattaches, true);
    }
}
