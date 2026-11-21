<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Demo;

/**
 * Jeu de démonstration d'un module (SPECIFICATION.md §22.5, ADR 0021), déclaré
 * par Module::jeuxDemo(). Le noyau crée les comptes et les tiers de démo, puis
 * appelle charger() de chaque module dans une seule transaction ; à la
 * suppression, il appelle marquer(), puis liens() (aucune donnée réelle ne doit
 * être liée à la démo), supprimer() et apresSuppression(). Chaque composant
 * supprime ses propres tables : le noyau ne lit pas celles des modules.
 */
interface JeuDemoInterface
{
    /**
     * Crée les données du module par ses propres services, en agissant au nom
     * des comptes de démo : tout ce qu'ils créent est marqué ensuite par marquer().
     */
    public function charger(ContexteDemo $contexte): void;

    /**
     * Données réelles du module qui interdisent d'activer la démo.
     *
     * @return array<string, int> clé de traduction du libellé => nombre de fiches réelles
     */
    public function donneesReelles(): array;

    /**
     * Marque `is_demo = 1` sur les fiches du module créées par les comptes de démo
     * et sur celles qui dépendent entièrement d'une fiche de démo (mouvements,
     * interventions d'un objet de démo…), ainsi que sur leurs photos
     * (PhotoService::marquerDemo). Ne touche jamais une fiche réelle.
     *
     * @param list<int> $comptes identifiants des comptes de démo
     */
    public function marquer(array $comptes): void;

    /**
     * Liens entre fiches réelles et fiches de démo du module (ou tiers de démo)
     * qui empêchent la suppression : supprimer la démo modifierait une fiche réelle.
     *
     * @param list<int> $tiersDemo identifiants des tiers de démo
     *
     * @return list<array{cle: string, nombre: int}> clé de traduction du message, nombre de fiches
     */
    public function liens(array $tiersDemo): array;

    /** Supprime les lignes `is_demo = 1` du module, dans l'ordre de leurs dépendances. */
    public function supprimer(): void;

    /** Après suppression (même transaction) : remise en ordre des compteurs du module. */
    public function apresSuppression(): void;
}
